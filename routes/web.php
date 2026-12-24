<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\POSController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SaaSController;
use App\Http\Controllers\SupportTicketController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\DisbursementController;
use App\Http\Controllers\RestaurantController;
use App\Http\Controllers\RestaurantPerishableController;
use App\Http\Controllers\HotelController;
use App\Http\Controllers\SubscriptionBillingController;
use App\Http\Controllers\BiometricAttendanceController;
use App\Http\Controllers\NonSellableInventoryController;
use App\Http\Controllers\PayrollController;
use App\Http\Middleware\CheckSubscription;

// Fallback route to serve uploaded files from storage/app/public when public/storage symlink is unavailable
Route::get('/storage/{path}', function (string $path) {
    $normalized = ltrim(str_replace('\\', '/', $path), '/');
    if ($normalized === '' || str_contains($normalized, '..') || str_contains($normalized, "\0")) {
        abort(404);
    }

    $disk = \Illuminate\Support\Facades\Storage::disk('public');
    if (!$disk->exists($normalized)) {
        abort(404);
    }

    $realBase = realpath($disk->path(''));
    $realFile = realpath($disk->path($normalized));
    if (!$realBase || !$realFile || !str_starts_with($realFile, rtrim($realBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
        abort(404);
    }

    $headers = [
        'Cache-Control' => 'public, max-age=604800',
        'X-Content-Type-Options' => 'nosniff',
    ];

    if (strtolower(pathinfo($realFile, PATHINFO_EXTENSION)) === 'svg') {
        $headers['Content-Security-Policy'] = "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; sandbox";
    }

    return response()->file($realFile, $headers);
})->where('path', '.*')->name('storage.public');

// Redirect homepage based on role & business type
Route::get('/', function () {
    if (! auth()->check()) {
        return redirect()->route('login');
    }

    $user = auth()->user();
    $role = $user->role;
    $tenant = $user->tenant;

    if ($role === 'superadmin') {
        return redirect()->route('saas');
    }

    if ($role === 'kitchen') {
        return redirect()->route('restaurant.kds');
    }

    if ($role === 'receptionist') {
        return redirect()->route('hotel.rooms');
    }

    if ($role === 'accountant') {
        return redirect()->route('reports.index');
    }

    if ($role === 'cashier') {
        if ($tenant && $tenant->isRestaurantOrHotel()) {
            return redirect()->route('restaurant.tables');
        }
        return redirect()->route('cashier.dashboard');
    }

    if (in_array($role, ['admin', 'manager'])) {
        if ($tenant && $tenant->isHotel()) {
            return redirect()->route('hotel.rooms');
        }
        if ($tenant && $tenant->isRestaurantOrHotel()) {
            return redirect()->route('restaurant.tables');
        }
        return redirect()->route('sales');
    }

    return redirect()->route('cashier.dashboard');
});

// Guest Routes
Route::middleware('guest')->group(function () {
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/login/fingerprint', [AuthController::class, 'loginWithFingerprint'])->name('login.fingerprint');
});

// Dedicated Rotating Fingerprint Kiosk (accessible to both kiosk terminals and signed-in managers)
Route::get('/attendance/kiosk', [AuthController::class, 'showFingerprintKiosk'])->name('attendance.kiosk');
Route::post('/attendance/kiosk-checkin', [AuthController::class, 'fingerprintCheckInOnly'])->name('attendance.kiosk_checkin');

// Auth Routes
Route::middleware('auth')->group(function () {
    Route::post('/onboarding/complete', [AuthController::class, 'completeOnboarding'])->name('onboarding.complete');
    Route::post('/onboarding/reset', [AuthController::class, 'resetOnboarding'])->name('onboarding.reset');
});

Route::middleware(['auth', CheckSubscription::class])->group(function () {
    Route::get('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/logout', [AuthController::class, 'logout']);
    
    Route::get('/password', [AuthController::class, 'showPasswordChangeForm'])->name('password.change');
    Route::post('/password', [AuthController::class, 'changePassword'])->name('password.update');
    
    Route::post('/attendance/toggle', [AuthController::class, 'toggleAttendance'])->name('attendance.toggle');

    // POS routes (Cashier & Staff — dynamic redirect for Restaurant/Hotel)
    Route::get('/pos', function (\Illuminate\Http\Request $request) {
        $tenant = auth()->user()->tenant;
        if ($tenant && $tenant->isRestaurantOrHotel() && !$request->filled('edit_sale')) {
            return redirect()->route('restaurant.tables');
        }
        return app(POSController::class)->index($request);
    })->name('pos');
    Route::get('/pos/scan', [POSController::class, 'scanProduct'])->name('pos.scan');
    Route::post('/pos/checkout', [POSController::class, 'checkout'])->name('pos.checkout');
    Route::get('/pos/stk-status/{transaction}', [POSController::class, 'checkStkStatus'])->name('pos.stk-status');
    Route::post('/pos/stk-cancel/{transaction}', [POSController::class, 'cancelStk'])->name('pos.stk-cancel');
    Route::post('/pos/stk-simulate/{transaction}', [POSController::class, 'simulateStk'])->name('pos.stk-simulate');

    // Cashier Dashboard
    Route::get('/cashier/dashboard', [DashboardController::class, 'cashierDashboard'])->name('cashier.dashboard');

    // Reports & Financial Exports (Admins, Managers & Accountants)
    Route::middleware('can:view-reports')->group(function () {
        Route::get('/reports', [DashboardController::class, 'reports'])->name('reports.index');
        Route::get('/reports/export', [DashboardController::class, 'exportCSV'])->name('reports.export');
        Route::get('/reports/export-pdf', [DashboardController::class, 'exportPDF'])->name('reports.export-pdf');
        Route::get('/reports/balance-sheet/export', [DashboardController::class, 'exportBalanceSheet'])
            ->middleware('can:view-financials')
            ->name('reports.export-balance-sheet');

        // Purchase Orders (XPOs)
        Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase_orders.index');
        Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->name('purchase_orders.store');
        Route::match(['get', 'post'], '/purchase-orders/{po}/receive', [PurchaseOrderController::class, 'receive'])->name('purchase_orders.receive');
        Route::match(['get', 'post'], '/purchase-orders/{po}/cancel', [PurchaseOrderController::class, 'cancel'])->name('purchase_orders.cancel');
        Route::match(['get', 'post'], '/purchase-orders/{po}/pay-vendor', [PurchaseOrderController::class, 'payVendor'])->name('purchase_orders.pay-vendor');
    });

    // Products & Inventory Management (Admins & Managers)
    Route::middleware('can:manage-inventory')->group(function () {
        Route::get('/sales', [DashboardController::class, 'index'])->name('sales');
        Route::match(['get', 'post'], '/sales/{sale}/settle-debt', [DashboardController::class, 'settleDebt'])->name('sales.settle-debt');
        Route::match(['post', 'delete'], '/sales/{sale}/soft-delete', [DashboardController::class, 'softDelete'])->name('sales.soft-delete');
        Route::match(['post', 'patch'], '/sales/{id}/restore', [DashboardController::class, 'restoreSale'])->name('sales.restore');
        Route::get('/sales/math-challenge', [DashboardController::class, 'generateMathChallenge'])->name('sales.math-challenge');

        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::post('/products/in-house-batch', [ProductController::class, 'storeBatch'])->name('products.in-house-batch');
        Route::post('/products/bulk-in-house', [ProductController::class, 'bulkInHouse'])->name('products.bulk-in-house');
        Route::match(['get', 'post'], '/products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::match(['get', 'post'], '/products/{product}/update-stock', [ProductController::class, 'updateStock'])->name('products.update-stock');
        Route::post('/products/{product}/toggle-active', [ProductController::class, 'toggleActive'])->name('products.toggle-active');
        Route::match(['get', 'post'], '/products/{product}/delete', [ProductController::class, 'destroy'])->name('products.delete');

        // Non-Sellable Inventory (Plates, Cutlery, Supplies, Equipment — excluded from POS)
        Route::get('/non-sellable-inventory', [NonSellableInventoryController::class, 'index'])->name('non_sellable.index');
        Route::post('/non-sellable-inventory', [NonSellableInventoryController::class, 'store'])->name('non_sellable.store');
        Route::post('/non-sellable-inventory/{item}', [NonSellableInventoryController::class, 'update'])->name('non_sellable.update');
        Route::post('/non-sellable-inventory/{item}/adjust', [NonSellableInventoryController::class, 'adjustStock'])->name('non_sellable.adjust');
        Route::post('/non-sellable-inventory/{item}/delete', [NonSellableInventoryController::class, 'destroy'])->name('non_sellable.destroy');
        
        // Categories Management
        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::post('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::match(['get', 'post'], '/categories/{category}/delete', [CategoryController::class, 'destroy'])->name('categories.delete');
    });

    // User Management (Admins only)
    Route::middleware('can:manage-users')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::post('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::match(['get', 'post'], '/users/{user}/delete', [UserController::class, 'destroy'])->name('users.delete');
    });

    Route::get('/users/{user}/profile', [UserController::class, 'show'])->name('users.show');

    // Quotations (accessible by all roles)
    Route::get('/quotations', [QuotationController::class, 'index'])->name('quotations.index');
    Route::post('/quotations', [QuotationController::class, 'store'])->name('quotations.store');
    Route::match(['get', 'post'], '/quotations/{quotation}/status', [QuotationController::class, 'updateStatus'])->name('quotations.status');

    // Daily Expenses
    Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
    Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->middleware('can:delete-financial-records')->name('expenses.destroy');

    // Branch Switcher (Auth users)
    Route::match(['get', 'post'], '/switch-branch', [BranchController::class, 'switchBranch'])->name('branches.switch');

    // Biometrics (AFIS), QR Attendance & Shop Geofence
    Route::get('/attendance/biometrics', [BiometricAttendanceController::class, 'index'])->name('attendance.biometrics.index');
    Route::post('/attendance/biometrics/enroll', [BiometricAttendanceController::class, 'enrollFingerprint'])->name('attendance.biometrics.enroll');
    Route::get('/attendance/biometrics/{template}/image', [BiometricAttendanceController::class, 'showFingerprintImage'])->name('attendance.biometrics.image');
    Route::post('/attendance/biometrics/{template}/toggle-login-access', [BiometricAttendanceController::class, 'toggleLoginAccess'])->name('attendance.biometrics.toggle_login_access');
    Route::post('/attendance/biometrics/{template}/revoke', [BiometricAttendanceController::class, 'toggleRevoke'])->name('attendance.biometrics.revoke');
    Route::post('/attendance/biometrics/fingerprint-clock-in', [BiometricAttendanceController::class, 'fingerprintClockIn'])->name('attendance.biometrics.clock_in');
    Route::post('/attendance/biometrics/branches/{branch}/geofence', [BiometricAttendanceController::class, 'updateBranchGeofence'])->name('attendance.biometrics.geofence');
    Route::get('/attendance/biometrics/export-attendance', [BiometricAttendanceController::class, 'exportAttendanceCsv'])->name('attendance.biometrics.export_attendance');
    Route::get('/attendance/biometrics/export-attendance-pdf', [BiometricAttendanceController::class, 'exportAttendancePdf'])->name('attendance.biometrics.export_attendance_pdf');
    Route::post('/attendance/biometrics/holidays', [BiometricAttendanceController::class, 'storePublicHoliday'])->name('attendance.biometrics.holidays.store');
    Route::post('/attendance/biometrics/holidays/{holiday}/delete', [BiometricAttendanceController::class, 'destroyPublicHoliday'])->name('attendance.biometrics.holidays.delete');
    Route::get('/attendance/biometrics/export-scans', [BiometricAttendanceController::class, 'exportScanLogsCsv'])->name('attendance.biometrics.export_scans');
    Route::post('/attendance/qr-scan', [BiometricAttendanceController::class, 'qrScan'])->name('attendance.qr_scan');

    // Currency Switcher (Auth users — session-based display currency)
    Route::match(['get', 'post'], '/switch-currency', [SettingController::class, 'switchCurrency'])->name('currency.switch');

    // Settings & Branches (Admins only)
    Route::middleware('can:manage-settings')->group(function () {
        Route::get('/branches', [BranchController::class, 'index'])->name('branches.index');
        Route::post('/branches', [BranchController::class, 'store'])->name('branches.store');
        Route::match(['get', 'post'], '/branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
        Route::match(['get', 'post'], '/branches/{branch}/toggle', [BranchController::class, 'destroy'])->name('branches.toggle');

        Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
        Route::post('/settings', [SettingController::class, 'update'])->name('settings.update');
        Route::post('/settings/role-permissions', [SettingController::class, 'updateRolePermissions'])->name('settings.role-permissions.update');
        Route::post('/settings/mobile-app-config', [SettingController::class, 'updateMobileAppConfig'])->name('settings.mobile-app.update');
        Route::post('/settings/business-mode', [SettingController::class, 'switchBusinessMode'])->name('settings.business-mode');
        Route::get('/receipt-simulator', [SettingController::class, 'receiptSimulator'])->name('receipt.simulator');
        Route::match(['get', 'post'], '/settings/currency', [SettingController::class, 'addCurrency'])->name('settings.add-currency');
        Route::match(['get', 'post'], '/settings/currency/set-base', [SettingController::class, 'setBaseCurrency'])->name('settings.set-base-currency');
        Route::match(['get', 'post'], '/settings/currency/{currency}/update', [SettingController::class, 'updateCurrency'])->name('settings.update-currency');
        Route::match(['get', 'post'], '/settings/currency/{currency}/delete', [SettingController::class, 'deleteCurrency'])->name('settings.delete-currency');
    });

    // Finances & Mobile Money Withdrawals (Admins & Managers)
    Route::middleware('can:manage-inventory')->group(function () {
        Route::get('/finances/withdrawals', [DisbursementController::class, 'index'])->name('finances.disbursements');
        Route::post('/finances/withdrawals', [DisbursementController::class, 'withdraw'])->name('finances.withdraw');
        Route::get('/finances/withdrawals/{transaction}/status', [DisbursementController::class, 'checkStatus'])->name('finances.check-status');
    });

    // Payroll & Disbursement Journals (RBAC enforced in PayrollController)
    Route::get('/payroll', [PayrollController::class, 'index'])->name('payroll.index');
    Route::post('/payroll/policy', [PayrollController::class, 'updatePolicy'])->name('payroll.policy.update');
    Route::post('/payroll/profiles', [PayrollController::class, 'storeProfile'])->name('payroll.profiles.store');
    Route::post('/payroll/advances', [PayrollController::class, 'storeAdvance'])->name('payroll.advances.store');
    Route::post('/payroll/advances/{advance}/cancel', [PayrollController::class, 'cancelAdvance'])->name('payroll.advances.cancel');
    Route::post('/payroll/runs', [PayrollController::class, 'storeRun'])->name('payroll.runs.store');
    Route::get('/payroll/runs/{run}', [PayrollController::class, 'showRun'])->name('payroll.runs.show');
    Route::post('/payroll/runs/{run}/rates', [PayrollController::class, 'updateRunRates'])->name('payroll.runs.rates');
    Route::post('/payroll/runs/{run}/items/{item}', [PayrollController::class, 'updateRunItem'])->name('payroll.runs.items.update');
    Route::post('/payroll/runs/{run}/approve', [PayrollController::class, 'approveRun'])->name('payroll.runs.approve');
    Route::post('/payroll/runs/{run}/journal', [PayrollController::class, 'postJournal'])->name('payroll.runs.journal');
    Route::post('/payroll/runs/{run}/mark-paid', [PayrollController::class, 'markPaid'])->name('payroll.runs.mark_paid');
    Route::post('/payroll/runs/{run}/mark-statutory-paid', [PayrollController::class, 'markStatutoryPaid'])->name('payroll.runs.mark_statutory_paid');
    Route::get('/payroll/runs/{run}/export-journal', [PayrollController::class, 'exportJournalCsv'])->name('payroll.runs.export_journal');
    Route::get('/payroll/runs/{run}/export-tax', [PayrollController::class, 'exportTaxCsv'])->name('payroll.runs.export_tax');
    Route::get('/payroll/runs/{run}/export-payroll', [PayrollController::class, 'exportPayrollCsv'])->name('payroll.runs.export_payroll');
    Route::get('/payroll/my-payslips', [PayrollController::class, 'myPayslips'])->name('payroll.my_payslips');
    Route::get('/payroll/payslips/{item}', [PayrollController::class, 'showPayslip'])->name('payroll.payslip.show');

    // SaaS Superadmin Dashboard
    Route::middleware('can:manage-saas')->group(function () {
        Route::get('/saas', [SaaSController::class, 'index'])->name('saas');
        Route::post('/saas/pricing-settings', [SaaSController::class, 'updatePricingSettings'])->name('saas.pricing-settings');
        Route::match(['get', 'post'], '/saas/clients/{tenant}/subscription', [SaaSController::class, 'updateSubscription'])->name('saas.clients.subscription');
        Route::match(['get', 'post'], '/saas/clients/{tenant}/status', [SaaSController::class, 'toggleStatus'])->name('saas.clients.status');
        Route::match(['get', 'post'], '/saas/clients/{tenant}/renew', [SaaSController::class, 'renewSubscription'])->name('saas.clients.renew');
        Route::get('/saas/sales/{sale}/print-deleted-receipt', [SaaSController::class, 'printDeletedReceipt'])->name('saas.sales.print-deleted');
        Route::match(['get', 'post'], '/saas/tickets/{ticket}/resolve', [SaaSController::class, 'resolveTicket'])->name('saas.tickets.resolve');
        Route::match(['get', 'post'], '/saas/impersonate/{tenant}', [SaaSController::class, 'impersonate'])->name('saas.impersonate');
    });

    Route::get('/saas/stop-impersonation', [SaaSController::class, 'stopImpersonation'])->name('saas.stop-impersonation');

    // Support Tickets & On-Site Subscription Self-Payment
    Route::get('/support', [SupportTicketController::class, 'index'])->name('support.index');
    Route::post('/support', [SupportTicketController::class, 'store'])->name('support.store');
    Route::post('/billing/pay', [SubscriptionBillingController::class, 'initiatePayment'])->name('billing.pay');
    Route::get('/billing/status/{transaction}', [SubscriptionBillingController::class, 'checkStatus'])->name('billing.status');

    // Restaurant Module (Feature-gated + Role-gated)
    Route::prefix('restaurant')->name('restaurant.')->middleware('feature:table_management')->group(function () {
        Route::middleware('role:admin,manager,cashier,receptionist')->group(function () {
            Route::get('/tables', [RestaurantController::class, 'tables'])->name('tables');
            Route::post('/areas', [RestaurantController::class, 'storeArea'])->name('areas.store');
            Route::patch('/areas/{area}', [RestaurantController::class, 'updateArea'])->name('areas.update');
            Route::post('/areas/{area}/layout', [RestaurantController::class, 'saveLayout'])->name('areas.layout');
            Route::post('/zones', [RestaurantController::class, 'storeZone'])->name('zones.store');
            Route::delete('/zones/{zone}', [RestaurantController::class, 'destroyZone'])->name('zones.destroy');
            Route::post('/tables', [RestaurantController::class, 'storeTable'])->name('tables.store');
            Route::patch('/tables/{table}/status', [RestaurantController::class, 'updateTableStatus'])->name('tables.status');
            Route::post('/orders/fire', [RestaurantController::class, 'fireOrder'])->name('orders.fire');
            Route::patch('/orders/{order}/items/{item}', [RestaurantController::class, 'updateOrderItem'])->name('orders.items.update');
            Route::delete('/orders/{order}/items/{item}', [RestaurantController::class, 'removeOrderItem'])->name('orders.items.remove');
            Route::post('/orders/{order}/print-bill', [RestaurantController::class, 'printBill'])->name('orders.print-bill');
            Route::post('/orders/{order}/settle', [RestaurantController::class, 'settleOrder'])->name('orders.settle');
        });

        Route::middleware('role:admin,manager,kitchen')->group(function () {
            Route::get('/kds', [RestaurantController::class, 'kds'])->name('kds');
            Route::get('/kds/tickets', [RestaurantController::class, 'kdsTickets'])->name('kds.tickets');
            Route::patch('/kds/tickets/{ticket}/status', [RestaurantController::class, 'updateTicketStatus'])->name('kds.status');
        });

        Route::middleware('role:admin,manager')->group(function () {
            Route::delete('/tables/{table}', [RestaurantController::class, 'destroyTable'])->name('tables.destroy');
            Route::patch('/tables/{table}/transfer-area', [RestaurantController::class, 'transferTableArea'])->name('tables.transfer-area');
            Route::get('/menu-setup', [RestaurantController::class, 'menuSetup'])->name('menu-setup');
            Route::post('/menu-items', [RestaurantController::class, 'storeMenuItem'])->name('menu-items.store');
            Route::post('/menu-items/{menuItem}/image', [RestaurantController::class, 'updateMenuItemImage'])->name('menu-items.image');
            Route::patch('/menu-items/{menuItem}/station', [RestaurantController::class, 'updateMenuItemStation'])->name('menu-items.station');
            Route::patch('/menu-items/{menuItem}/modifier-groups', [RestaurantController::class, 'syncMenuItemModifierGroups'])->name('menu-items.modifier-groups');
            Route::post('/modifier-groups', [RestaurantController::class, 'storeModifierGroup'])->name('modifier-groups.store');
            Route::post('/modifier-groups/{group}/options', [RestaurantController::class, 'storeModifierOption'])->name('modifier-groups.options.store');
            Route::patch('/modifiers/{modifier}', [RestaurantController::class, 'updateModifierOption'])->name('modifiers.update');
            Route::delete('/modifiers/{modifier}', [RestaurantController::class, 'destroyModifierOption'])->name('modifiers.destroy');
            Route::post('/station-printers', [RestaurantController::class, 'saveStationPrinter'])->name('station-printers.save');

            Route::middleware('feature:recipe_bom')->group(function () {
                Route::post('/ingredients', [RestaurantController::class, 'storeIngredient'])->name('ingredients.store');
                Route::post('/recipes', [RestaurantController::class, 'storeRecipe'])->name('recipes.store');
            });

            Route::get('/perishable', [RestaurantPerishableController::class, 'index'])->name('perishable.index');
            Route::post('/perishable/suppliers', [RestaurantPerishableController::class, 'storeSupplier'])->name('perishable.suppliers.store');
            Route::post('/perishable/par-levels', [RestaurantPerishableController::class, 'storeParLevel'])->name('perishable.par-levels.store');
            Route::post('/perishable/ingredients/{ingredient}', [RestaurantPerishableController::class, 'updateIngredient'])->name('perishable.ingredients.update');
            Route::post('/perishable/ingredients/{ingredient}/delete', [RestaurantPerishableController::class, 'destroyIngredient'])->name('perishable.ingredients.delete');
            Route::post('/perishable/recipes/{recipe}', [RestaurantPerishableController::class, 'updateRecipe'])->name('perishable.recipes.update');
            Route::post('/perishable/recipes/{recipe}/delete', [RestaurantPerishableController::class, 'destroyRecipe'])->name('perishable.recipes.delete');
            Route::post('/perishable/deliveries', [RestaurantPerishableController::class, 'storeDelivery'])->name('perishable.deliveries.store');
            Route::post('/perishable/requisitions', [RestaurantPerishableController::class, 'storeRequisition'])->name('perishable.requisitions.store');
            Route::post('/perishable/waste', [RestaurantPerishableController::class, 'storeWasteLog'])->name('perishable.waste.store');
            Route::post('/perishable/physical-counts', [RestaurantPerishableController::class, 'storePhysicalCount'])->name('perishable.physical-counts.store');
            Route::post('/perishable/eightysix/{menuItem}', [RestaurantPerishableController::class, 'toggleEightysix'])->name('perishable.eightysix.toggle');
        });
    });

    // Hotel & Rooms Module (Feature-gated + Role-gated)
    Route::prefix('hotel')->name('hotel.')->middleware('feature:room_booking')->group(function () {
        Route::middleware('role:admin,manager,receptionist')->group(function () {
            Route::get('/rooms', [HotelController::class, 'rooms'])->name('rooms');
            Route::get('/availability', [HotelController::class, 'availabilityCalendar'])->name('availability');
            Route::post('/room-types', [HotelController::class, 'storeRoomType'])->name('room-types.store');
            Route::post('/rooms', [HotelController::class, 'storeRoom'])->name('rooms.store');
            Route::patch('/rooms/{room}/status', [HotelController::class, 'updateRoomStatus'])->name('rooms.status');
            Route::post('/cancellation-policies', [HotelController::class, 'storeCancellationPolicy'])->name('cancellation-policies.store');
            Route::post('/rate-plans', [HotelController::class, 'storeRatePlan'])->name('rate-plans.store');
            Route::post('/rate-calendar', [HotelController::class, 'storeRateCalendar'])->name('rate-calendar.store');
            Route::post('/overbooking-buffers', [HotelController::class, 'storeOverbookingBuffer'])->name('overbooking-buffers.store');
            Route::post('/bookings', [HotelController::class, 'storeBooking'])->name('bookings.store');
            Route::post('/bookings/{booking}/check-in', [HotelController::class, 'checkIn'])->name('bookings.check-in');
            Route::post('/bookings/{booking}/check-out', [HotelController::class, 'checkOut'])->name('bookings.check-out');
            Route::post('/bookings/{booking}/cancel', [HotelController::class, 'cancelBooking'])->name('bookings.cancel');
            Route::post('/bookings/{booking}/no-show', [HotelController::class, 'markNoShow'])->name('bookings.no-show');
            Route::post('/bookings/{booking}/walk', [HotelController::class, 'walkGuest'])->name('bookings.walk');

            Route::middleware('feature:guest_folio')->group(function () {
                Route::get('/bookings/{booking}/folio', [HotelController::class, 'showFolio'])->name('bookings.folio');
                Route::post('/folios/{folio}/charges', [HotelController::class, 'addFolioCharge'])->name('folios.charges');
                Route::post('/folios/{folio}/payments', [HotelController::class, 'addFolioPayment'])->name('folios.payments');
            });
        });

        Route::post('/charge-to-room', [HotelController::class, 'chargeToRoom'])
            ->middleware(['feature:charge_to_room', 'role:admin,manager,cashier,receptionist'])
            ->name('charge-to-room');
    });
});
