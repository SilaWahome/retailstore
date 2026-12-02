<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Branch;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    private const ROLE_LABELS = [
        'admin' => 'Admin (Full Rights)',
        'manager' => 'Manager (Inventory & Sales)',
        'accountant' => 'Accountant (Financial Reports & Expenses)',
        'cashier' => 'Cashier / Server (POS & Tables)',
        'kitchen' => 'Kitchen Staff (KDS & KOTs)',
        'receptionist' => 'Receptionist (Hotel Rooms & Folios)',
    ];

    private function assignableRolesFor(User $actor): array
    {
        if ($actor->role === 'manager') {
            return ['accountant', 'cashier', 'kitchen', 'receptionist'];
        }

        return ['admin', 'manager', 'accountant', 'cashier', 'kitchen', 'receptionist'];
    }

    private function canModifyTarget(User $actor, User $target): bool
    {
        if ($target->role === 'superadmin') {
            return false;
        }

        if ($actor->role === 'superadmin') {
            return true;
        }

        if ($target->tenant_id !== $actor->tenant_id) {
            return false;
        }

        if ($actor->role === 'manager' && in_array($target->role, ['admin', 'manager'], true)) {
            return false;
        }

        return true;
    }

    public function index(Request $request)
    {
        $actor = auth()->user();
        $isSuperadmin = $actor->role === 'superadmin';
        $selectedTenantId = $isSuperadmin ? $request->input('tenant_id') : $actor->tenant_id;

        $usersQuery = User::withoutGlobalScopes()
            ->with(['branch', 'tenant'])
            ->where('role', '!=', 'superadmin')
            ->orderBy('name');
        if ($selectedTenantId) {
            $usersQuery->where('tenant_id', $selectedTenantId);
        }
        $users = $usersQuery->get();

        $branchesQuery = Branch::where('is_active', true)->orderBy('name');
        if ($selectedTenantId) {
            $branchesQuery->where('tenant_id', $selectedTenantId);
        }
        $branches = $branchesQuery->get();

        $tenants = $isSuperadmin ? Tenant::orderBy('name')->get(['id', 'name']) : collect();

        $allowedRoleKeys = $this->assignableRolesFor($actor);
        $roles = array_intersect_key(self::ROLE_LABELS, array_flip($allowedRoleKeys));

        return view('users.index', compact('users', 'roles', 'branches', 'tenants', 'selectedTenantId', 'isSuperadmin'));
    }

    public function store(Request $request)
    {
        $actor = auth()->user();
        $isSuperadmin = $actor->role === 'superadmin';

        if ($isSuperadmin) {
            $request->validate([
                'tenant_id' => 'required|exists:tenants,id',
            ]);
            $targetTenantId = (int) $request->input('tenant_id');
        } else {
            $targetTenantId = $actor->tenant_id;
        }

        $allowedRoles = $this->assignableRolesFor($actor);

        $request->validate([
            'name' => 'required|string|max:191',
            'email' => 'required|string|email|max:191|unique:users,email',
            'password' => 'required|string|min:6',
            'role' => ['required', Rule::in($allowedRoles)],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('tenant_id', $targetTenantId)],
        ]);

        User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => $request->role,
            'branch_id' => $request->branch_id ?: null,
            'tenant_id' => $targetTenantId,
        ]);

        return redirect()
            ->route('users.index', $isSuperadmin ? ['tenant_id' => $targetTenantId] : [])
            ->with('success', 'Staff member created successfully!');
    }

    public function update(Request $request, User $user)
    {
        $actor = auth()->user();
        if (!$this->canModifyTarget($actor, $user)) {
            abort(403);
        }

        $allowedRoles = $this->assignableRolesFor($actor);

        $request->validate([
            'name' => 'required|string|max:191',
            'email' => ['required', 'string', 'email', 'max:191', Rule::unique('users')->ignore($user->id)],
            'role' => ['required', Rule::in($allowedRoles)],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('tenant_id', $user->tenant_id)],
            'password' => 'nullable|string|min:6',
        ]);

        $data = [
            'name' => $request->name,
            'email' => $request->email,
            'role' => $request->role,
            'branch_id' => $request->branch_id ?: null,
        ];

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $user->update($data);

        return redirect()
            ->route('users.index', $actor->role === 'superadmin' ? ['tenant_id' => $user->tenant_id] : [])
            ->with('success', 'Staff member updated successfully!');
    }

    public function destroy(User $user)
    {
        $actor = auth()->user();
        if (!$this->canModifyTarget($actor, $user)) {
            abort(403);
        }

        if ($user->id === auth()->id()) {
            return back()->withErrors(['error' => 'You cannot delete your own user account.']);
        }

        $user->delete();

        return redirect()->route('users.index')->with('success', 'Staff member removed successfully!');
    }
}
