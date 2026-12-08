<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Queries\OutletInventory;
use App\Support\AccountAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OutletStaffController extends Controller
{
    public function dashboard(Request $request): View
    {
        $staff = $this->activeStaff($request);
        $outlet = $this->outletFor($staff);

        return view('staff.dashboard', ['outlet' => $outlet]);
    }

    public function inventory(Request $request): View
    {
        $staff = $this->activeStaff($request);
        $outlet = $this->outletFor($staff);

        return view('staff.inventory', [
            'outlet' => $outlet,
            'inventoryByOutlet' => OutletInventory::byOutlet((int) $staff->outlet_id),
        ]);
    }

    private function activeStaff(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && AccountAccess::allows($user, 'OUTLET_STAFF'), 403);

        return $user;
    }

    private function outletFor(User $staff): object
    {
        $outlet = DB::table('outlets')
            ->where('outlet_id', $staff->outlet_id)
            ->where('is_active', true)
            ->first(['outlet_id', 'outlet_name']);

        abort_unless($outlet !== null, 403);

        return $outlet;
    }
}
