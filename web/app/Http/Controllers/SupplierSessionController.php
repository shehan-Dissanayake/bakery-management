<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SupplierSessionController extends Controller
{
    public function create(): View|RedirectResponse
    {
        $user = Auth::user();

        if (
            $user !== null
            && $user->role === 'SUPPLIER'
            && $user->is_active
            && $user->supplier_id !== null
            && DB::table('suppliers')
                ->where('supplier_id', $user->supplier_id)
                ->where('is_active', true)
                ->exists()
        ) {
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

        $eligibleSupplierAccount = DB::table('users as u')
            ->join('suppliers as s', 's.supplier_id', '=', 'u.supplier_id')
            ->where('u.email', $email)
            ->where('u.role', 'SUPPLIER')
            ->where('u.is_active', true)
            ->where('s.is_active', true)
            ->exists();
        $credentials = [
            'email' => $email,
            'password' => $data['password'],
            'role' => 'SUPPLIER',
            'is_active' => true,
        ];

        if (! $eligibleSupplierAccount || ! Auth::attempt($credentials)) {
            return back()
                ->withErrors(['email' => 'The sign-in details are incorrect.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->route('supplier.offers');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('supplier.login');
    }
}
