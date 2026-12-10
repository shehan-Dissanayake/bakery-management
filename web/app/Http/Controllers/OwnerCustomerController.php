<?php

namespace App\Http\Controllers;

use App\Models\CustomerProfile;
use App\Models\User;
use App\Queries\CustomerPurchases;
use App\Services\UpdateCustomerProfile;
use App\Support\AccountAccess;
use App\Support\SriLankanMobilePhone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OwnerCustomerController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'type' => ['nullable', 'in:online,walk-in'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);
        $query = DB::table('customer_profiles as c')
            ->leftJoin('users as u', fn ($join) => $join->on('u.user_id', '=', 'c.user_id')->where('u.role', 'CUSTOMER'))
            ->leftJoinSub(CustomerPurchases::summary(), 'p', 'p.customer_profile_id', '=', 'c.customer_profile_id')
            ->select('c.customer_profile_id', 'c.name', 'c.phone', 'u.user_id', 'u.is_active', 'p.last_purchase_at')
            ->selectRaw('COALESCE(p.purchase_count, 0) AS purchase_count');

        if (isset($filters['q'])) {
            $search = $filters['q'];
            $namePattern = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $compact = preg_replace('/[\s().-]/u', '', $search);
            $phone = SriLankanMobilePhone::normalize($search) ?? $compact;
            if (str_starts_with((string) $phone, '07')) {
                $phone = '+94'.substr($phone, 1);
            }

            $query->where(function ($where) use ($namePattern, $phone): void {
                $where->whereRaw("LOWER(c.name) LIKE ? ESCAPE '!'", [$namePattern]);
                if (is_string($phone) && preg_match('/\A\+?[0-9]+\z/', $phone)) {
                    $where->orWhere('c.normalized_phone', 'like', '%'.$phone.'%');
                }
            });
        }

        match ($filters['type'] ?? null) {
            'online' => $query->whereNotNull('u.user_id'),
            'walk-in' => $query->whereNull('u.user_id'),
            default => null,
        };
        if (isset($filters['status'])) {
            $query->where('u.is_active', $filters['status'] === 'active');
        }

        return view('owner.customers.index', [
            'customers' => $query->orderBy('c.name')->orderBy('c.customer_profile_id')->paginate(20)->appends($filters),
            'filters' => $filters,
        ]);
    }

    public function show(CustomerProfile $customer): View
    {
        $profileId = $customer->customer_profile_id;
        $account = $customer->user()->where('role', 'CUSTOMER')->first(['user_id', 'email', 'is_active']);

        return view('owner.customers.show', [
            'customer' => $customer,
            'account' => $account,
            'orders' => CustomerPurchases::websiteOrders()->where('o.customer_profile_id', $profileId)
                ->orderByDesc('o.submitted_at')->orderByDesc('o.order_id')->paginate(10, ['*'], 'orders_page')->withQueryString(),
            'sales' => CustomerPurchases::walkInSales()->where('s.customer_profile_id', $profileId)
                ->orderByDesc('s.sold_at')->orderByDesc('s.sale_id')->paginate(10, ['*'], 'sales_page')->withQueryString(),
        ]);
    }

    public function update(Request $request, CustomerProfile $customer, UpdateCustomerProfile $updateProfile): RedirectResponse
    {
        $updateProfile->handle($request, (int) $customer->customer_profile_id);

        return redirect()->route('owner.customers.show', $customer)->with('status', 'Customer profile updated.');
    }

    public function updateStatus(Request $request, CustomerProfile $customer): RedirectResponse
    {
        $active = (bool) $request->validate(['is_active' => ['required', 'boolean']])['is_active'];
        DB::transaction(function () use ($customer, $active): void {
            $profile = CustomerProfile::query()->lockForUpdate()->findOrFail($customer->getKey());
            $account = User::query()->whereKey($profile->user_id)->where('role', 'CUSTOMER')->lockForUpdate()->first();
            abort_if($account === null, 404);

            if ($active && ! AccountAccess::hasValidAssignment($account)) {
                throw ValidationException::withMessages(['is_active' => 'This customer account has an invalid assignment.']);
            }

            $account->forceFill(['is_active' => $active])->save();
        }, 3);

        return redirect()->route('owner.customers.show', $customer)
            ->with('status', $active ? 'Customer login reactivated.' : 'Customer login deactivated.');
    }
}
