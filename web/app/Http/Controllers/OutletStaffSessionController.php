<?php

namespace App\Http\Controllers;

use App\Support\AccountAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class OutletStaffSessionController extends Controller
{
    public function create(): View|RedirectResponse
    {
        $user = Auth::user();

        if (AccountAccess::allows($user, 'OUTLET_STAFF')) {
            return redirect()->route('staff.dashboard');
        }

        return view('staff.login');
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
            'role' => 'OUTLET_STAFF',
            'is_active' => true,
        ];

        if (! Auth::attempt($credentials)) {
            return back()
                ->withErrors(['email' => 'The sign-in details are incorrect.'])
                ->onlyInput('email');
        }

        if (! AccountAccess::allows(Auth::user(), 'OUTLET_STAFF')) {
            Auth::logout();

            return back()
                ->withErrors(['email' => 'The sign-in details are incorrect.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->route('staff.dashboard');
    }

    public function destroy(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->role === 'OUTLET_STAFF', 403);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $redirectRoute = $request->input('redirect_to') === 'customer.login' ? 'customer.login' : 'staff.login';

        return redirect()->route($redirectRoute);
    }
}
