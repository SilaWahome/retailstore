<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductPortion;
use App\Models\Currency;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\InventoryLog;
use App\Models\Branch;
use App\Models\IoTecTransaction;
use App\Models\User;
use App\Services\IoTecService;
use App\Support\ServerAttribution;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;


class POSController extends Controller
{
    public function index(Request $request)
    {
        $tenantId = auth()->user()->tenant_id;
        $activeBranchId = session('active_branch_id', 'all');

        $query = Product::where('tenant_id', $tenantId)->where('is_active', true)->with('portions')->orderBy('name');
        if ($activeBranchId !== 'all') {
            $query->where(function($q) use ($activeBranchId) {
                $q->where('branch_id', $activeBranchId)->orWhereNull('branch_id');
            });
        }
        $products = $query->get();

        $currencies = Currency::where('tenant_id', $tenantId)->orderBy('code')->get();
        $baseCurrency = Currency::activeForTenant($tenantId);
        $tenant = auth()->user()->tenant;
        
        $editingSale = null;
        $editingSaleData = null;

        if ($request->filled('edit_sale')) {
            $actor = auth()->user();
            $canEditSale = in_array($actor->role, ['admin', 'manager'], true)
                || ($actor->role === 'cashier' && ($tenant?->roleCan('cashier', 'edit_paid_receipts') ?? false));
            if (!$canEditSale) {
                abort(403, 'Only administrators, managers, or authorized cashiers can edit paid sales.');
            }

            $editingSale = Sale::where('tenant_id', $tenantId)
                ->with('items.product')
                ->find($request->edit_sale);

            $isHospitality = $tenant && $tenant->isRestaurantOrHotel();

            if ($editingSale) {
                $editingSaleData = [
                    'id' => $editingSale->id,
                    'customer_name' => $editingSale->customer_name,
                    'customer_phone' => $editingSale->customer_phone,
                    'served_by_name' => $editingSale->served_by_name,
                    'discount' => (float) $editingSale->discount,
                    'tax' => (float) $editingSale->tax,
                    'subtotal' => (float) $editingSale->subtotal,
                    'total' => (float) $editingSale->total,
                    'payment_method' => $editingSale->payment_method,
                    'amount_paid' => (float) $editingSale->amount_paid,
                    'items' => $editingSale->items->map(function ($item) use ($isHospitality) {
                        $restorableStock = (float) (($item->product ? $item->product->quantity : 0) + $item->quantity);

                        return [
                            'product_id'    => $item->product_id,
                            'name'          => $item->product ? $item->product->name : 'Item #' . $item->product_id,
                            'price'         => (float) $item->price,
                            'quantity'      => (float) $item->quantity,
                            'unit_label'    => $item->unit_label ?? 'pcs',
                            'portion_label' => $item->portion_label ?? null,
                            'portion_id'    => null,
                            'stock'         => $isHospitality ? max(999, $restorableStock) : $restorableStock,
                            'sold_by'       => $item->product->sold_by ?? 'unit',
                        ];
                    })->toArray(),
                ];
            }
        }

        $servers = User::tenantServerNames($tenantId);

        return view('pos', compact('products', 'currencies', 'baseCurrency', 'tenant', 'editingSale', 'editingSaleData', 'servers'));
    }

    public function scanProduct(Request $request)
    {
        $sku = $request->query('sku');
        if (! $sku) {
            return response()->json(['error' => 'SKU barcode parameter is required.'], 400);
        }

        $activeBranchId = session('active_branch_id', 'all');
        $query = Product::where('sku', $sku)->where('is_active', true);

        if ($activeBranchId !== 'all') {
            $query->where(function($q) use ($activeBranchId) {
                $q->where('branch_id', $activeBranchId)->orWhereNull('branch_id');
            });
        }

        $product = $query->first();

        if (! $product) {
            return response()->json(['error' => 'Product not found.'], 404);
        }

        return response()->json([
            'id'         => $product->id,
            'name'       => $product->name,
            'sku'        => $product->sku,
            'price'      => (float) $product->price,
            'quantity'   => (float) $product->quantity,
            'sold_by'    => $product->sold_by,
            'base_unit'  => $product->base_unit,
            'portions'   => $product->portions->map(fn($p) => [
                'id'       => $p->id,
                'label'    => $p->label,
                'quantity' => (float) $p->quantity,
                'price'    => (float) $p->price,
            ]),
            'image_path' => $product->image_path ? asset('storage/' . $product->image_path) : null,
        ]);
    }

    public function checkout(Request $request)
    {
        $request->validate([
            'customer_name' => 'nullable|string|max:100',
            'customer_phone' => 'nullable|string|max:50',
            'served_by_name' => 'nullable|string|max:150',
            'mobile_network' => 'nullable|string|in:MTN,Airtel',
            'payment_reference' => 'nullable|string|max:120',
            'order_type' => 'nullable|string|in:dine_in,takeaway',
            'discount' => 'nullable|numeric|min:0',
            'tax_rate' => 'nullable|numeric|min:0',
            'payment_method' => 'required|string',
            'currency_code' => 'required|string|exists:currencies,code',
            'amount_paid' => 'required|numeric|min:0',
            'cart' => 'required|json', // [{"product_id": 1, "qty": 2}]
            'editing_sale_id' => 'nullable|integer',
        ]);

        if ($request->payment_method === 'debt' && (empty($request->customer_name) || empty($request->customer_phone))) {
            if ($request->ajax() || $request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                return response()->json(['success' => false, 'error' => 'Customer Name and Phone Number are required to record a Debt / Credit sale.'], 422);
            }
            return back()->withErrors(['error' => 'Customer Name and Phone Number are required to record a Debt / Credit sale.'])->withInput();
        }

        if ($request->payment_method === 'mobile' && empty($request->customer_phone)) {
            if ($request->ajax() || $request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                return response()->json(['success' => false, 'error' => 'Customer Mobile Number is required for Mobile Money STK push payment.'], 422);
            }
            return back()->withErrors(['error' => 'Customer Mobile Number is required for Mobile Money STK push payment.'])->withInput();
        }

        $isEditing = $request->filled('editing_sale_id');
        $actor = auth()->user();
        $actorTenant = $actor->tenant;
        $canEditSale = in_array($actor->role, ['admin', 'manager'], true)
            || ($actor->role === 'cashier' && ($actorTenant?->roleCan('cashier', 'edit_paid_receipts') ?? false));

        if ($isEditing && !$canEditSale) {
            if ($request->ajax() || $request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                return response()->json(['success' => false, 'error' => 'Only administrators, managers, or authorized cashiers can edit paid sales.'], 403);
            }
            return back()->withErrors(['error' => 'Only administrators, managers, or authorized cashiers can edit paid sales.']);
        }

        $cart = json_decode($request->cart, true);
        if (empty($cart)) {
            if ($request->ajax() || $request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                return response()->json(['success' => false, 'error' => 'Your cart is empty.'], 422);
            }
            return back()->withErrors(['error' => 'Your cart is empty.']);
        }

        $currency = Currency::where('is_base', true)->first() ?: Currency::where('code', $request->currency_code)->firstOrFail();
        $exchangeRate = 1.0000;

        // Resolve branch_id
        $activeBranchId = session('active_branch_id');
        if (!$activeBranchId || $activeBranchId === 'all') {
            $activeBranchId = auth()->user()->branch_id ?? Branch::where('tenant_id', auth()->user()->tenant_id)->first()?->id;
        }

        $tenant = auth()->user()->tenant;
        $isHospitality = $tenant && $tenant->isRestaurantOrHotel();

        DB::beginTransaction();
        try {
            $editingSale = null;
            if ($isEditing) {
                $editingSale = Sale::where('tenant_id', auth()->user()->tenant_id)
                    ->with('items.product')
                    ->findOrFail($request->editing_sale_id);

                // Restore stock from old sale items when tracking physical stock
                if (!$isHospitality) {
                    foreach ($editingSale->items as $oldItem) {
                        if ($oldItem->product) {
                            $oldItem->product->increment('quantity', $oldItem->quantity);
                            InventoryLog::create([
                                'tenant_id' => auth()->user()->tenant_id,
                                'branch_id' => $activeBranchId,
                                'product_id' => $oldItem->product_id,
                                'change_amount' => $oldItem->quantity,
                                'type' => 'adjustment',
                                'description' => 'Restored stock for Sale #' . $editingSale->id . ' edit/redo',
                            ]);
                        }
                    }
                }

                // Delete old items
                $editingSale->items()->delete();
            }

            $subtotalBase = 0;

            // 1. Verify stock and calculate subtotal
            $itemsData = [];
            foreach ($cart as $item) {
                $product = Product::findOrFail($item['product_id']);

                $requestedQty = (float) $item['qty'];
                if (!$isHospitality && (float) $product->quantity < $requestedQty) {
                    $stockLabel = number_format((float) $product->quantity, 3) . ' ' . $product->base_unit;
                    throw new \Exception('Insufficient stock for ' . $product->name . '. Available: ' . $stockLabel);
                }

                // Use custom hospitality line price when editing restaurant/hotel receipts, or portion/product price
                $unitPrice    = ($isEditing && $isHospitality && isset($item['price']) && is_numeric($item['price']) && (float) $item['price'] >= 0)
                    ? (float) $item['price']
                    : (float) $product->price;
                $portionLabel = $item['portion_label'] ?? null;
                if (!empty($item['portion_id'])) {
                    $portion = ProductPortion::find($item['portion_id']);
                    if ($portion && $portion->product_id === $product->id) {
                        $unitPrice    = (float) $portion->price;
                        $portionLabel = $portion->label;
                        // qty is always 1 portion = portion->quantity base units in stock
                        // but cart qty is already the base-unit quantity to deduct
                    }
                }

                $itemSubtotal = $unitPrice * $requestedQty;
                $subtotalBase += $itemSubtotal;

                $itemsData[] = [
                    'product'       => $product,
                    'qty'           => $requestedQty,
                    'price'         => $unitPrice,
                    'total'         => $itemSubtotal,
                    'unit_label'    => $product->base_unit,
                    'portion_label' => $portionLabel,
                ];
            }

            // 2. Calculate discounts/tax in Base Currency
            $discountBase = (float)$request->discount;

            if ($discountBase > 0 && $actor->role === 'cashier') {
                if (!($actorTenant?->roleCan('cashier', 'apply_discounts') ?? false)) {
                    throw new \Exception('Cashiers are not permitted to apply discounts. Ask a manager or owner.');
                }
                $maxDiscPct = $actorTenant?->maxCashierDiscountPct() ?? 0.0;
                $actualDiscPct = $subtotalBase > 0 ? (($discountBase / $subtotalBase) * 100) : 100.0;
                if ($maxDiscPct > 0 && $actualDiscPct > $maxDiscPct) {
                    throw new \Exception("Cashier discount cannot exceed {$maxDiscPct}%.");
                }
            }
            
            // Tax calculation
            $taxRate = (float)$request->tax_rate; // e.g. 5 for 5%
            $taxBase = ($subtotalBase - $discountBase) * ($taxRate / 100);
            $totalBase = $subtotalBase - $discountBase + $taxBase;
            if ($totalBase < 0) {
                $totalBase = 0;
            }

            // 3. Extra 500 UGX charged for Mobile Money checkout
            $mobileFee = 0.00;
            if ($request->payment_method === 'mobile') {
                $mobileFee = 500.00;
                $totalBase += $mobileFee;
            }

            // Convert total to payment currency
            $totalPaymentCurrency = $totalBase * $exchangeRate;
            $amountPaid = (float)$request->amount_paid;

            // For mobile money, if amount paid was exact before fee, adjust to total
            if ($request->payment_method === 'mobile' && $amountPaid < $totalPaymentCurrency) {
                $amountPaid = $totalPaymentCurrency;
            }

            $isDebt = ($request->payment_method === 'debt');
            $isMobile = ($request->payment_method === 'mobile');
            $paymentStatus = 'paid';

            if ($isDebt) {
                if ($amountPaid < $totalPaymentCurrency) {
                    $paymentStatus = 'unpaid';
                }
                $changePaymentCurrency = max(0, $amountPaid - $totalPaymentCurrency);
            } elseif ($isMobile) {
                $paymentStatus = 'pending'; // STK push sent to client, awaiting PIN
                $changePaymentCurrency = 0.00;
            } else {
                if ($amountPaid < $totalPaymentCurrency) {
                    throw new \Exception('Insufficient amount paid. Total in ' . $currency->code . ' is ' . number_format($totalPaymentCurrency, 2));
                }
                $changePaymentCurrency = $amountPaid - $totalPaymentCurrency;
            }

            $servedByName = trim((string) $request->input('served_by_name', '')) ?: null;
            $servedByUserId = $servedByName
                ? ServerAttribution::resolveUserId(auth()->user()->tenant_id, $servedByName)
                : auth()->id();

            // 4. Create or Update Sale
            if ($isEditing && $editingSale) {
                $editingSale->update([
                    'served_by_user_id' => $servedByName ? $servedByUserId : $editingSale->served_by_user_id,
                    'served_by_name' => $servedByName ?? $editingSale->served_by_name,
                    'customer_name' => $request->customer_name,
                    'customer_phone' => $request->customer_phone,
                    'order_type' => $request->input('order_type') ?: ($editingSale->order_type ?: 'dine_in'),
                    'subtotal' => $subtotalBase,
                    'discount' => $discountBase,
                    'tax' => $taxBase,
                    'total' => $totalBase,
                    'currency_code' => $currency->code,
                    'exchange_rate' => $exchangeRate,
                    'amount_paid' => $amountPaid,
                    'change_amount' => $changePaymentCurrency,
                    'payment_method' => $request->payment_method,
                    'mobile_money_provider' => $request->payment_method === 'mobile' ? ($request->input('mobile_network') ?: $editingSale->mobile_money_provider) : null,
                    'payment_reference' => $request->filled('payment_reference') ? trim((string) $request->input('payment_reference')) : $editingSale->payment_reference,
                    'payment_status' => $paymentStatus,
                ]);
                $sale = $editingSale;
            } else {
                $sale = Sale::create([
                    'tenant_id' => auth()->user()->tenant_id,
                    'branch_id' => $activeBranchId,
                    'user_id' => auth()->id(),
                    'served_by_user_id' => $servedByUserId,
                    'served_by_name' => $servedByName,
                    'customer_name' => $request->customer_name,
                    'customer_phone' => $request->customer_phone,
                    'order_type' => $request->input('order_type') ?: 'dine_in',
                    'subtotal' => $subtotalBase,
                    'discount' => $discountBase,
                    'tax' => $taxBase,
                    'total' => $totalBase,
                    'currency_code' => $currency->code,
                    'exchange_rate' => $exchangeRate,
                    'amount_paid' => $amountPaid,
                    'change_amount' => $changePaymentCurrency,
                    'payment_method' => $request->payment_method,
                    'mobile_money_provider' => $request->payment_method === 'mobile' ? ($request->input('mobile_network') ?: null) : null,
                    'payment_reference' => $request->filled('payment_reference') ? trim((string) $request->input('payment_reference')) : null,
                    'payment_status' => $paymentStatus,
                ]);
            }

            // 5. Create SaleItems, decrement inventory, log inventory changes
            foreach ($itemsData as $data) {
                $product = $data['product'];
                
                SaleItem::create([
                    'sale_id'       => $sale->id,
                    'product_id'    => $product->id,
                    'quantity'      => $data['qty'],
                    'unit_label'    => $data['unit_label'],
                    'portion_label' => $data['portion_label'],
                    'price'         => $data['price'],
                    'total'         => $data['total'],
                ]);

                // Decrement stock cleanly for tracked items (clamp at 0 for made-to-order hospitality dishes)
                if ($isHospitality) {
                    if ((float) $product->quantity > 0) {
                        $deduct = min((float) $product->quantity, (float) $data['qty']);
                        if ($deduct > 0) {
                            $product->decrement('quantity', $deduct);
                        }
                    }
                } else {
                    $product->decrement('quantity', $data['qty']);
                }

                // Log change with unit context
                $unitStr = number_format($data['qty'], 3) . ' ' . $data['unit_label'];
                InventoryLog::create([
                    'tenant_id'     => auth()->user()->tenant_id,
                    'branch_id'     => $activeBranchId,
                    'product_id'    => $product->id,
                    'change_amount' => -$data['qty'],
                    'type'          => 'sale',
                    'description'   => $isEditing
                        ? 'Sold ' . $unitStr . ' via Sale #' . $sale->id . ' update'
                        : 'Sold ' . $unitStr . ' via POS checkout (Sale ID: #' . $sale->id . ')',
                ]);
            }

            // 6. Mobile Money STK Push handling via ioTec Pay
            $iotecTx = null;
            if ($request->payment_method === 'mobile') {
                $formattedPhone = IoTecService::formatUgandanPhone($request->customer_phone);
                $network = $request->input('mobile_network') ?: IoTecService::detectNetwork($formattedPhone);
                $externalId = 'POS-COL-' . $sale->id . '-' . time();

                $iotecTx = IoTecTransaction::create([
                    'tenant_id' => auth()->user()->tenant_id,
                    'user_id' => auth()->id(),
                    'sale_id' => $sale->id,
                    'type' => 'collection',
                    'network' => $network,
                    'phone_number' => $formattedPhone,
                    'amount' => $totalBase - $mobileFee,
                    'fee' => $mobileFee,
                    'net_amount' => $totalBase,
                    'currency' => 'UGX',
                    'status' => 'pending',
                    'external_id' => $externalId,
                    'payer_or_payee_name' => $request->customer_name ?: 'Walk-in Customer',
                    'notes' => 'POS Mobile Money Checkout. Extra 500 UGX charged. Sale #' . $sale->id,
                ]);

                $iotecService = app(IoTecService::class);
                $stkRes = $iotecService->initiateCollection(
                    $totalBase,
                    $formattedPhone,
                    $externalId,
                    $request->customer_name ?: 'Customer',
                    'Sale #' . $sale->id . ' Payment',
                    'POS Mobile Checkout'
                );

                if (!empty($stkRes['success'])) {
                    $iotecTx->update([
                        'status' => $stkRes['status'] ?? 'pending',
                        'iotec_request_id' => $stkRes['request_id'] ?? null,
                        'iotec_transaction_id' => $stkRes['transaction_id'] ?? null,
                        'response_data' => $stkRes['data'] ?? null,
                    ]);
                } else {
                    $errorMsg = $stkRes['message'] ?? 'Failed to send Mobile Money STK prompt to customer.';
                    $iotecTx->update([
                        'status' => 'failed',
                        'error_message' => $errorMsg,
                        'response_data' => $stkRes['data'] ?? null,
                    ]);
                    throw new \Exception($errorMsg);
                }
            }

            DB::commit();

            $sale->load('items.product', 'user', 'branch');
            $updatedProducts = [];
            foreach ($sale->items as $saleItem) {
                if ($saleItem->product) {
                    $updatedProducts[$saleItem->product_id] = (float) $saleItem->product->quantity;
                }
            }

            $receiptMsg = $isEditing
                ? 'Sale #' . $sale->id . ' updated successfully!'
                : 'Sale #' . $sale->id . ' initiated.';

            if ($request->payment_method === 'mobile' && $iotecTx) {
                $receiptMsg = 'STK prompt pushed to ' . $iotecTx->phone_number . '. Awaiting customer PIN authorization.';
            }

            if ($request->ajax() || $request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                return response()->json([
                    'success' => true,
                    'is_mobile' => ($request->payment_method === 'mobile'),
                    'message' => $receiptMsg,
                    'sale' => $sale,
                    'updated_products' => $updatedProducts,
                    'iotec_transaction' => $iotecTx,
                    'is_demo' => !empty($stkRes['is_demo']),
                ]);
            }

            return redirect()->route('pos')
                ->with('success', $receiptMsg)
                ->with('receiptSale', $sale);
        } catch (\Exception $e) {
            DB::rollBack();

            if ($request->ajax() || $request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                return response()->json([
                    'success' => false,
                    'error' => 'Checkout failed: ' . $e->getMessage(),
                ], 422);
            }

            return back()->withErrors(['error' => 'Checkout failed: ' . $e->getMessage()])->withInput();
        }
    }

    /**
     * Check STK push collection transaction status (AJAX polling).
     */
    public function checkStkStatus(IoTecTransaction $transaction)
    {
        if ($transaction->tenant_id !== auth()->user()->tenant_id && auth()->user()->role !== 'superadmin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $iotecService = app(IoTecService::class);
        $res = $iotecService->getCollectionStatus(
            $transaction->external_id,
            $transaction->iotec_transaction_id ?: $transaction->iotec_request_id
        );

        if ($res['success'] && isset($res['status'])) {
            $newStatus = $res['status'];
            $transaction->update([
                'status' => $newStatus,
                'response_data' => $res['data'] ?? $transaction->response_data,
            ]);

            if ($newStatus === 'complete' && $transaction->sale) {
                $transaction->sale->update([
                    'payment_status' => 'paid',
                ]);
            } elseif (in_array($newStatus, ['failed', 'rejected', 'cancelled', 'expired']) && $transaction->sale) {
                $transaction->sale->update([
                    'payment_status' => 'failed',
                ]);
            }
        }

        return response()->json([
            'status' => $transaction->status,
            'message' => 'Status is ' . strtoupper($transaction->status),
            'transaction' => $transaction,
            'sale' => $transaction->sale ? $transaction->sale->load('items.product', 'user', 'branch') : null,
        ]);
    }

    /**
     * Cancel an active STK push transaction and restore stock.
     */
    public function cancelStk(IoTecTransaction $transaction)
    {
        $user = auth()->user();
        if ($transaction->tenant_id !== $user->tenant_id && $user->role !== 'superadmin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $result = \Illuminate\Support\Facades\DB::transaction(function () use ($transaction, $user) {
            $lockedTx = IoTecTransaction::where('id', $transaction->id)->lockForUpdate()->firstOrFail();

            if ($lockedTx->status !== 'pending') {
                return [
                    'conflict' => true,
                    'status' => $lockedTx->status,
                ];
            }

            $lockedTx->update([
                'status' => 'cancelled',
                'notes' => ($lockedTx->notes ? $lockedTx->notes . ' | ' : '') . 'Cancelled by cashier',
            ]);

            if ($lockedTx->sale_id) {
                $sale = Sale::withoutGlobalScopes()->where('id', $lockedTx->sale_id)->lockForUpdate()->first();
                if ($sale && $sale->payment_status !== 'cancelled') {
                    foreach ($sale->items()->with('product')->get() as $item) {
                        if ($item->product) {
                            $item->product->increment('quantity', $item->quantity);
                            InventoryLog::create([
                                'tenant_id' => $sale->tenant_id,
                                'branch_id' => $sale->branch_id,
                                'product_id' => $item->product_id,
                                'change_amount' => $item->quantity,
                                'type' => 'adjustment',
                                'description' => 'Stock restored after cancelled STK push (Sale #' . $sale->id . ')',
                            ]);
                        }
                    }

                    $sale->update([
                        'payment_status' => 'cancelled',
                    ]);
                }
            }

            return [
                'conflict' => false,
                'status' => 'cancelled',
            ];
        });

        if ($result['conflict']) {
            return response()->json([
                'success' => false,
                'status' => $result['status'],
                'error' => 'Transaction cannot be cancelled because its status is already ' . $result['status'] . '.',
            ], 409);
        }

        return response()->json([
            'success' => true,
            'status' => 'cancelled',
            'message' => 'STK Push was cancelled and stock has been restored.',
        ]);
    }

    /**
     * Simulate customer approving or declining PIN in Sandbox/Demo mode.
     */
    public function simulateStk(IoTecTransaction $transaction, Request $request)
    {
        if (!config('app.debug') || !config('services.iotec.enable_stk_simulation', false)) {
            return response()->json([
                'error' => 'Simulated approvals are disabled for security. Real customer telecom PIN confirmation is required.'
            ], 403);
        }

        if ($transaction->tenant_id !== auth()->user()->tenant_id && auth()->user()->role !== 'superadmin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $action = $request->input('action', 'complete');

        if ($action === 'complete') {
            $transaction->update([
                'status' => 'complete',
                'response_data' => array_merge((array) $transaction->response_data, [
                    'simulated' => true,
                    'status' => 'Success',
                    'authorized_at' => now()->toIso8601String(),
                ]),
            ]);

            if ($transaction->sale) {
                $transaction->sale->update([
                    'payment_status' => 'paid',
                ]);
            }
        } else {
            $transaction->update([
                'status' => 'failed',
                'error_message' => 'Simulated: Customer entered incorrect PIN or cancelled prompt on handset.',
            ]);

            if ($transaction->sale) {
                foreach ($transaction->sale->items as $item) {
                    if ($item->product) {
                        $item->product->increment('quantity', $item->quantity);
                    }
                }
                $transaction->sale->update([
                    'payment_status' => 'failed',
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'status' => $transaction->status,
            'transaction' => $transaction,
            'sale' => $transaction->sale ? $transaction->sale->load('items.product', 'user', 'branch') : null,
        ]);
    }
}
