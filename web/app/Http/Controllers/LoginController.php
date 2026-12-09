<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AccountAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user instanceof User) {
            $destination = $this->workspaceRouteFor($user);

            if ($destination !== null) {
                return redirect()->route($destination);
            }

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return view('auth.login', [
            'cartCount' => array_sum(session('customer_cart', [])),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:72'],
        ]);

        if (! Auth::attemptWhen([
            'email' => strtolower($data['email']),
            'password' => $data['password'],
            'is_active' => true,
        ], fn (User $user): bool => $this->workspaceRouteFor($user) !== null)) {
            return back()
                ->withErrors(['email' => 'The sign-in details are incorrect.'])
                ->onlyInput('email');
        }

        $user = Auth::user();

        if (! $user instanceof User) {
            Auth::logout();

            return back()
                ->withErrors(['email' => 'The sign-in details are incorrect.'])
                ->onlyInput('email');
        }

        $destination = $this->workspaceRouteFor($user);

        if ($destination === null) {
            Auth::logout();

            return back()
                ->withErrors(['email' => 'The sign-in details are incorrect.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        if ($user->role === 'CUSTOMER') {
            return redirect()->intended(route('storefront.home'));
        }

        return redirect()->route($destination);
    }

    private function workspaceRouteFor(User $user): ?string
    {
        $destination = match ($user->role) {
            'CUSTOMER' => 'storefront.home',
            'BUSINESS_OWNER' => 'owner.orders',
            'OUTLET_STAFF' => 'staff.dashboard',
            'SUPPLIER' => 'supplier.offers',
            default => null,
        };

        return $destination !== null && AccountAccess::allows($user, $user->role) ? $destination : null;
    }
}
