<?php

namespace App\Http\Controllers;

use App\Models\CustomerProfile;
use App\Models\User;
use App\Support\AccountAccess;
use App\Support\OrderNumber;
use App\Support\SriLankanMobilePhone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerAccountController extends Controller
{
    public function showRegistration(): View|RedirectResponse
    {
        return $this->accountForm('customer.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $this->assertCustomerOrGuest($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:32'],
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'min:12', 'max:72', 'confirmed'],
        ]);
        $normalizedPhone = SriLankanMobilePhone::normalize($data['phone']);

        if ($normalizedPhone === null) {
            throw ValidationException::withMessages([
                'phone' => 'Enter a Sri Lankan mobile number in 07XXXXXXXX or +947XXXXXXXX format.',
            ]);
        }

        $email = strtolower($data['email']);

        if (
            DB::table('customer_profiles')
                ->where('normalized_phone', $normalizedPhone)
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'phone' => 'This phone number already belongs to a customer profile. We cannot link it to an account until phone verification is available.',
            ]);
        }

        try {
            $user = DB::transaction(function () use ($data, $email, $normalizedPhone): User {
                $userId = DB::table('users')->insertGetId([
                    'email' => $email,
                    'password_hash' => Hash::make($data['password']),
                    'role' => 'CUSTOMER',
                    'supplier_id' => null,
                    'outlet_id' => null,
                    'is_active' => true,
                ], 'user_id');

                DB::table('customer_profiles')->insert([
                    'name' => trim($data['name']),
                    'phone' => $normalizedPhone,
                    'normalized_phone' => $normalizedPhone,
                    'user_id' => $userId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return User::query()->findOrFail($userId);
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (DB::table('customer_profiles')->where('normalized_phone', $normalizedPhone)->exists()) {
                throw ValidationException::withMessages([
                    'phone' => 'This phone number already belongs to a customer profile. We cannot link it to an account until phone verification is available.',
                ]);
            }

            if (DB::table('users')->where('email', $email)->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'An account already uses this email address.',
                ]);
            }

            throw $exception;
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('catalog.checkout'));
    }

    public function showLogin(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            return view('customer.login', ['cartCount' => array_sum(session('customer_cart', []))]);
        }

        if ($user->role === 'CUSTOMER' && $user->is_active) {
            return redirect()->route('customer.profile');
        }

        $switchTargets = [
            'BUSINESS_OWNER' => [
                'portalUrl' => route('owner.orders'),
                'logoutUrl' => route('owner.logout'),
                'roleLabel' => 'Business owner',
            ],
            'OUTLET_STAFF' => [
                'portalUrl' => route('staff.dashboard'),
                'logoutUrl' => route('staff.logout'),
                'roleLabel' => 'Outlet staff',
            ],
            'SUPPLIER' => [
                'portalUrl' => route('supplier.offers'),
                'logoutUrl' => route('supplier.logout'),
                'roleLabel' => 'Supplier',
            ],
        ];

        abort_unless($user->is_active && isset($switchTargets[$user->role]), 403);

        return view('customer.switch-account', [
            'cartCount' => array_sum(session('customer_cart', [])),
            'accountName' => $user->name,
            'roleLabel' => $switchTargets[$user->role]['roleLabel'],
            'portalUrl' => $switchTargets[$user->role]['portalUrl'],
            'logoutUrl' => $switchTargets[$user->role]['logoutUrl'],
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $this->assertCustomerOrGuest($request);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:72'],
        ]);

        if (! Auth::attempt([
            'email' => strtolower($data['email']),
            'password' => $data['password'],
            'role' => 'CUSTOMER',
            'is_active' => true,
        ])) {
            return back()
                ->withErrors(['email' => 'The sign-in details are incorrect.'])
                ->onlyInput('email');
        }

        $user = Auth::user();

        if (! AccountAccess::allows($user, 'CUSTOMER')) {
            Auth::logout();

            return back()
                ->withErrors(['email' => 'This customer account is not linked to a profile. Contact the bakery for help.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->intended(route('catalog.checkout'));
    }

    public function profile(Request $request): View
    {
        $profile = $this->customerProfile($request);

        return view('customer.profile', [
            'profile' => $profile,
            'accountEmail' => $request->user()->email,
            'orderCount' => DB::table('customer_orders')->where('customer_profile_id', $profile->customer_profile_id)->count(),
            'cartCount' => array_sum(session('customer_cart', [])),
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $profile = $this->customerProfile($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:32'],
        ]);
        $normalizedPhone = SriLankanMobilePhone::normalize($data['phone']);

        if ($normalizedPhone === null) {
            throw ValidationException::withMessages([
                'phone' => 'Enter a Sri Lankan mobile number in 07XXXXXXXX or +947XXXXXXXX format.',
            ]);
        }

        $otherProfile = DB::table('customer_profiles')
            ->where('normalized_phone', $normalizedPhone)
            ->where('customer_profile_id', '!=', $profile->customer_profile_id)
            ->exists();

        if ($otherProfile) {
            throw ValidationException::withMessages([
                'phone' => 'This phone number belongs to another customer profile and cannot be linked without verification.',
            ]);
        }

        try {
            DB::table('customer_profiles')
                ->where('customer_profile_id', $profile->customer_profile_id)
                ->update([
                    'name' => trim($data['name']),
                    'phone' => $normalizedPhone,
                    'normalized_phone' => $normalizedPhone,
                    'updated_at' => now(),
                ]);
        } catch (UniqueConstraintViolationException $exception) {
            if (
                DB::table('customer_profiles')
                    ->where('normalized_phone', $normalizedPhone)
                    ->where('customer_profile_id', '!=', $profile->customer_profile_id)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'phone' => 'This phone number belongs to another customer profile and cannot be linked without verification.',
                ]);
            }

            throw $exception;
        }

        return redirect()
            ->route('customer.profile')
            ->with('status', 'Your profile has been updated.');
    }

    public function orders(Request $request): View
    {
        $profile = $this->customerProfile($request);
        $orders = DB::table('customer_orders')
            ->where('customer_profile_id', $profile->customer_profile_id)
            ->orderByDesc('submitted_at')
            ->orderByDesc('order_id')
            ->paginate(10, [
                'order_id',
                'status',
                'submitted_at',
            ]);

        $linesByOrder = DB::table('customer_order_lines as line')
            ->leftJoin('product_variants as variant', 'variant.variant_id', '=', 'line.variant_id')
            ->leftJoin('products as product', 'product.product_id', '=', 'variant.product_id')
            ->whereIn('line.order_id', $orders->getCollection()->pluck('order_id'))
            ->orderBy('line.order_line_id')
            ->get([
                'line.order_id', 'line.quantity_ordered', 'line.selling_unit_price',
                'variant.weight_grams', 'product.name as product_name',
                DB::raw('line.quantity_ordered * line.selling_unit_price AS line_total'),
            ])
            ->groupBy('order_id');

        $orders->through(function ($order) use ($linesByOrder) {
            $order->number = OrderNumber::fromId($order->order_id);
            $order->items = $linesByOrder->get($order->order_id, collect());
            $order->total = $order->items->sum('line_total');

            return $order;
        });

        return view('customer.orders', [
            'orders' => $orders,
            'cartCount' => array_sum(session('customer_cart', [])),
        ]);
    }

    public function logout(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->role === 'CUSTOMER', 403);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('storefront.home');
    }

    private function accountForm(string $view): View|RedirectResponse
    {
        if (Auth::check()) {
            abort_unless(
                Auth::user()?->role === 'CUSTOMER' && Auth::user()?->is_active,
                403,
            );

            return redirect()->route('customer.profile');
        }

        return view($view, ['cartCount' => array_sum(session('customer_cart', []))]);
    }

    private function assertCustomerOrGuest(Request $request): void
    {
        abort_unless(
            $request->user() === null
            || ($request->user()->role === 'CUSTOMER' && $request->user()->is_active),
            403,
        );
    }

    private function customerProfile(Request $request): CustomerProfile
    {
        abort_unless(
            $request->user()?->role === 'CUSTOMER' && $request->user()->is_active,
            403,
        );

        $profile = CustomerProfile::query()
            ->where('user_id', $request->user()->user_id)
            ->first();

        abort_if($profile === null, 403);

        return $profile;
    }
}
