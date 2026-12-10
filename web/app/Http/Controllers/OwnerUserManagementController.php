<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AccountAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OwnerUserManagementController extends Controller
{
    private const MANAGED_ROLES = ['OUTLET_STAFF', 'SUPPLIER'];

    public function index(Request $request): View
    {
        $this->authorizeOwner($request);
        $filters = $request->validate(['outlet_id' => ['nullable', 'integer', 'min:1', 'exists:outlets,outlet_id']]);

        $accounts = DB::table('users as u')
            ->leftJoin('outlets as o', 'o.outlet_id', '=', 'u.outlet_id')
            ->leftJoin('suppliers as s', 's.supplier_id', '=', 'u.supplier_id')
            ->whereIn('u.role', self::MANAGED_ROLES)
            ->when(isset($filters['outlet_id']), fn ($query) => $query->where('u.outlet_id', $filters['outlet_id']))
            ->orderBy('u.role')
            ->orderBy('u.email')
            ->get([
                'u.user_id',
                'u.email',
                'u.role',
                'u.outlet_id',
                'u.supplier_id',
                'u.is_active',
                'o.outlet_name',
                'o.is_active as outlet_is_active',
                's.name as supplier_name',
                's.is_active as supplier_is_active',
            ]);

        return view('owner.users', [
            'accounts' => $accounts,
            'filteredOutletId' => $filters['outlet_id'] ?? null,
            'outlets' => DB::table('outlets')
                ->where('is_active', true)
                ->orderBy('outlet_name')
                ->orderBy('outlet_id')
                ->get(['outlet_id', 'outlet_name']),
            'suppliers' => DB::table('suppliers')
                ->where('is_active', true)
                ->orderBy('name')
                ->orderBy('supplier_id')
                ->get(['supplier_id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeOwner($request);

        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $data = $request->validate([
            'account_type' => ['required', Rule::in(self::MANAGED_ROLES)],
            'email' => ['required', 'email', 'max:254', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:72', 'confirmed'],
            'role' => ['prohibited'],
            'outlet_id' => [
                'nullable',
                'required_if:account_type,OUTLET_STAFF',
                'prohibited_unless:account_type,OUTLET_STAFF',
                'integer',
                'min:1',
                Rule::exists('outlets', 'outlet_id')->where('is_active', true),
            ],
            'supplier_id' => [
                'nullable',
                'required_if:account_type,SUPPLIER',
                'prohibited_unless:account_type,SUPPLIER',
                'integer',
                'min:1',
                Rule::exists('suppliers', 'supplier_id')->where('is_active', true),
            ],
        ]);

        DB::transaction(function () use ($data): void {
            if ($data['account_type'] === 'OUTLET_STAFF' && DB::table('outlets')
                ->where('outlet_id', $data['outlet_id'])->where('is_active', true)->lockForUpdate()->first() === null) {
                throw ValidationException::withMessages(['outlet_id' => 'Select an active outlet.']);
            }

            DB::table('users')->insert([
                'email' => $data['email'],
                'password_hash' => Hash::make($data['password']),
                'role' => $data['account_type'],
                'supplier_id' => $data['account_type'] === 'SUPPLIER' ? (int) $data['supplier_id'] : null,
                'outlet_id' => $data['account_type'] === 'OUTLET_STAFF' ? (int) $data['outlet_id'] : null,
                'is_active' => true,
            ]);
        });

        return redirect()
            ->route('owner.users')
            ->with('status', 'Account created.');
    }

    public function updateStatus(Request $request, int $userId): RedirectResponse
    {
        $this->authorizeOwner($request);
        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
            'role' => ['prohibited'],
        ]);

        DB::transaction(function () use ($data, $userId): void {
            $account = User::query()
                ->whereIn('role', self::MANAGED_ROLES)
                ->lockForUpdate()
                ->findOrFail($userId);

            if ((bool) $data['is_active'] && ! AccountAccess::hasValidAssignment($account)) {
                throw ValidationException::withMessages([
                    'is_active' => 'The assigned outlet or supplier must be active before this account can be reactivated.',
                ]);
            }

            DB::table('users')
                ->where('user_id', $account->user_id)
                ->whereIn('role', self::MANAGED_ROLES)
                ->update(['is_active' => (bool) $data['is_active']]);
        });

        return redirect()
            ->route('owner.users')
            ->with('status', $data['is_active'] ? 'Account reactivated.' : 'Account deactivated.');
    }

    private function authorizeOwner(Request $request): void
    {
        abort_unless(AccountAccess::allows($request->user(), 'BUSINESS_OWNER'), 403);
    }
}
