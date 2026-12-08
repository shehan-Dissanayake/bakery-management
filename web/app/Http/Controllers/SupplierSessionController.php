<?php

namespace App\Http\Controllers;

use App\Support\AccountAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class SupplierSessionController extends Controller
{
    public function create(): View|RedirectResponse
    {
        $user = Auth::user();

        if (AccountAccess::allows($user, 'SUPPLIER')) {
            return redirect()->route('supplier.offers');
        }

        return view('supplier.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:72'],
        ]);
        $email = strtolower($data['email']);

        $credentials = [
            'email' => $email,
            'password' => $data['password'],
            'role' => 'SUPPLIER',
            'is_active' => true,
        ];

        if (! Auth::attempt($credentials)) {
            return back()
                ->withErrors(['email' => 'The sign-in details are incorrect.'])
                ->onlyInput('email');
        }

        if (! AccountAccess::allows(Auth::user(), 'SUPPLIER')) {
            Auth::logout();

            return back()
                ->withErrors(['email' => 'The sign-in details are incorrect.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->route('supplier.offers');
    }

    public function destroy(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->role === 'SUPPLIER', 403);

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $redirectRoute = $request->input('redirect_to') === 'customer.login' ? 'customer.login' : 'supplier.login';

        return redirect()->route($redirectRoute);
    }
}
