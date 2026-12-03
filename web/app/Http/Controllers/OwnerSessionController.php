<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OwnerSessionController extends Controller
{
    public function create(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('owner.orders');
        }

        return view('owner.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:72'],
        ]);

        $credentials['email'] = strtolower($credentials['email']);
        $credentials['role'] = 'BUSINESS_OWNER';
        $credentials['is_active'] = true;

        if (! Auth::attempt($credentials)) {
            return back()
                ->withErrors(['email' => 'The sign-in details are incorrect.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->route('owner.orders');
    }

    public function orders(Request $request): View
    {
        $user = $request->user();

        abort_unless($user->role === 'BUSINESS_OWNER' && $user->is_active, 403);

        $orders = DB::table('customer_orders')
            ->select('order_reference', 'status', 'submitted_at')
            ->orderByDesc('submitted_at')
            ->orderByDesc('order_id')
            ->paginate(25);

        return view('owner.orders', ['orders' => $orders]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}