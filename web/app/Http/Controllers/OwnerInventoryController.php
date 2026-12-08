<?php

namespace App\Http\Controllers;

use App\Queries\OutletInventory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OwnerInventoryController extends Controller
{
    public function index(Request $request): View
    {
        $owner = $request->user();
        abort_unless($owner->role === 'BUSINESS_OWNER' && $owner->is_active, 403);

        $filters = $request->validate([
            'outlet_id' => ['nullable', 'integer', 'min:1', 'exists:outlets,outlet_id'],
        ]);
        $selectedOutletId = isset($filters['outlet_id']) ? (int) $filters['outlet_id'] : null;

        $outlets = DB::table('outlets')
            ->orderBy('outlet_name')
            ->orderBy('outlet_id')
            ->get(['outlet_id', 'outlet_name']);

        $inventoryByOutlet = OutletInventory::byOutlet($selectedOutletId);

        return view('owner.inventory', [
            'outlets' => $outlets,
            'selectedOutletId' => $selectedOutletId,
            'inventoryByOutlet' => $inventoryByOutlet,
        ]);
    }
}
