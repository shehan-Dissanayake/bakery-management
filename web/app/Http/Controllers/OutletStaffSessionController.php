<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OutletStaffSessionController extends Controller
{
    public function create(): View|RedirectResponse
    {
        $user = Auth::user();

        if (
            $user !== null
            && $user->is_active
            && in_array($user->role, ['BUSINESS_OWNER', 'OUTLET_STAFF'], true)
            && (
                $user->role === 'BUSINESS_OWNER'
                || ($user->outlet_id !== null
                    && DB::table('outlets')
                        ->where('outlet_id', $user->outlet_id)
                        ->where('is_active', true)
                        ->exists())
            )
        ) {
            return redirect()->route('dine-in.bookings');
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
        $eligibleStaffAccount = DB::table('users as u')
            ->join('outlets as o', 'o.outlet_id', '=', 'u.outlet_id')
            ->where('u.email', $email)
            ->where('u.role', 'OUTLET_STAFF')
            ->where('u.is_active', true)
            ->where('o.is_active', true)
            ->exists();
        $credentials = [
            'email' => $email,
            'password' => $data['password'],
            'role' => 'OUTLET_STAFF',
            'is_active' => true,
        ];

        if (! $eligibleStaffAccount || ! Auth::attempt($credentials)) {
            return back()
                ->withErrors(['email' => 'The sign-in details are incorrect.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->route('dine-in.bookings');
    }

    public function destroy(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->role === 'OUTLET_STAFF', 403);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('staff.login');
    }
}
