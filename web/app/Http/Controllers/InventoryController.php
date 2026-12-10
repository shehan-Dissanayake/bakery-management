<?php

namespace App\Http\Controllers;

use App\Queries\OutletInventory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class InventoryController extends Controller
{
    public function index(Request $request): View
    {
        $staff = $request->user()->role === 'OUTLET_STAFF';
        $filters = $this->filters($request, $staff);
        $outletId = $staff ? (int) $request->user()->outlet_id : (isset($filters['outlet_id']) ? (int) $filters['outlet_id'] : null);

        return view('inventory.index', [
            'staff' => $staff,
            'outlets' => $staff ? collect() : DB::table('outlets')->orderBy('outlet_name')->orderBy('outlet_id')->get(['outlet_id', 'outlet_name']),
            'assignedOutlet' => $staff ? DB::table('outlets')->where('outlet_id', $outletId)->value('outlet_name') : null,
            'inventoryRoute' => $staff ? 'staff.inventory' : 'owner.inventory',
            'filters' => $filters,
            'items' => OutletInventory::summary($outletId, $filters['q'] ?? '')->appends($filters),
        ]);
    }

    public function batches(Request $request, int $outlet, int $variant): View
    {
        $staff = $request->user()->role === 'OUTLET_STAFF';
        abort_if($staff && (int) $request->user()->outlet_id !== $outlet, 404);

        $batches = OutletInventory::batches($outlet, $variant);
        abort_if($batches->isEmpty(), 404);

        return view('inventory.batches', [
            'batches' => $batches,
            'item' => $batches->first(),
            'inventoryRoute' => $staff ? 'staff.inventory' : 'owner.inventory',
            'filters' => $this->filters($request, $staff),
        ]);
    }

    private function filters(Request $request, bool $staff): array
    {
        $rules = ['q' => ['nullable', 'string', 'max:150'], 'page' => ['nullable', 'integer', 'min:1']];

        if (! $staff) {
            $rules['outlet_id'] = ['nullable', 'integer', 'min:1', 'exists:outlets,outlet_id'];
        }

        return array_filter($request->validate($rules), fn ($value) => $value !== null);
    }
}
