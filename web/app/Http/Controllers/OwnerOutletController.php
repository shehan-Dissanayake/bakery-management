<?php

namespace App\Http\Controllers;

use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OwnerOutletController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:150'], 'status' => ['nullable', 'in:active,inactive']]);
        $query = DB::table('outlets');
        if (isset($filters['q'])) {
            $term = '%'.strtr(mb_strtolower($filters['q']), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->whereRaw("(LOWER(outlet_name) LIKE ? ESCAPE '!' OR LOWER(address) LIKE ? ESCAPE '!')", [$term, $term]);
        }
        if (isset($filters['status'])) {
            $query->where('is_active', $filters['status'] === 'active');
        }

        return view('owner.outlets', [
            'outlets' => $query->orderBy('outlet_name')->orderBy('outlet_id')->paginate(20)->appends($filters),
            'filters' => $filters,
        ]);
    }

    public function show(int $outlet): View
    {
        $record = DB::table('outlets')->where('outlet_id', $outlet)->first();
        abort_if($record === null, 404);

        return view('owner.outlet-details', [
            'outlet' => $record,
            'staffCount' => DB::table('users')->where('outlet_id', $outlet)->count(),
            'tableCount' => DB::table('dining_tables')->where('outlet_id', $outlet)->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        DB::table('outlets')->insert($this->details($request) + ['is_active' => true]);

        return redirect()->route('owner.outlets')->with('status', 'Outlet added.');
    }

    public function update(Request $request, int $outlet): RedirectResponse
    {
        $details = $this->details($request);
        DB::transaction(function () use ($outlet, $details): void {
            $this->lockOutlet($outlet);
            DB::table('outlets')->where('outlet_id', $outlet)->update($details);
        }, 3);

        return redirect()->route('owner.outlets.show', $outlet)->with('status', 'Outlet details saved.');
    }

    public function updateStatus(Request $request, int $outlet): RedirectResponse
    {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $active = (bool) $data['is_active'];

        DB::transaction(function () use ($outlet, $active): void {
            $current = $this->lockOutlet($outlet);
            if ((bool) $current->is_active === $active) {
                return;
            }

            if (! $active) {
                $this->ensureCanDeactivate($outlet);
            }

            DB::table('outlets')->where('outlet_id', $outlet)->update(['is_active' => $active]);
        }, 3);

        return redirect()->route('owner.outlets.show', $outlet)->with('status', $active ? 'Outlet reactivated.' : 'Outlet deactivated.');
    }

    public function destroy(Request $request, int $outlet): RedirectResponse
    {
        $request->validate(['confirm_delete' => ['accepted']]);

        try {
            DB::transaction(function () use ($outlet): void {
                $this->lockOutlet($outlet);
                foreach ([
                    'users' => 'outlet_id',
                    'dining_tables' => 'outlet_id',
                    'dine_in_bookings' => 'outlet_id',
                    'customer_orders' => 'fulfilling_outlet_id',
                    'purchases' => 'receiving_outlet_id',
                    'pos_item_mappings' => 'outlet_id',
                    'pos_sale_imports' => 'outlet_id',
                    'pos_sales' => 'outlet_id',
                    'stock_adjustments' => 'outlet_id',
                ] as $table => $column) {
                    if (DB::table($table)->where($column, $outlet)->exists()) {
                        throw $this->cannotDelete();
                    }
                }

                DB::table('outlets')->where('outlet_id', $outlet)->delete();
            }, 3);
        } catch (QueryException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) !== 1451) {
                throw $exception;
            }

            throw $this->cannotDelete();
        }

        return redirect()->route('owner.outlets')->with('status', 'Outlet permanently deleted.');
    }

    private function details(Request $request): array
    {
        return $request->validate([
            'outlet_name' => ['required', 'string', 'max:150'],
            'address' => ['required', 'string', 'max:255'],
        ]);
    }

    private function lockOutlet(int $outlet): object
    {
        $record = DB::table('outlets')->where('outlet_id', $outlet)->lockForUpdate()->first();
        abort_if($record === null, 404);

        return $record;
    }

    private function ensureCanDeactivate(int $outlet): void
    {
        $bookings = DB::table('dine_in_bookings')->where('outlet_id', $outlet);
        $purchaseLines = DB::table('purchase_lines as pl')
            ->join('purchases as p', 'p.purchase_id', '=', 'pl.purchase_id')
            ->where('p.receiving_outlet_id', $outlet);
        $batches = (clone $purchaseLines)->join('stock_batches as b', 'b.purchase_line_id', '=', 'pl.purchase_line_id');

        $blockers = [
            'Resolve outstanding customer orders.' => DB::table('customer_orders')
                ->where('fulfilling_outlet_id', $outlet)
                ->whereIn('status', ['SUBMITTED', 'SOURCING', 'CONFIRMED'])->exists(),
            'Release or fulfill active stock reservations.' => (clone $batches)
                ->join('stock_reservations as r', 'r.batch_id', '=', 'b.batch_id')
                ->where('r.status', 'ACTIVE')->exists(),
            'Complete the visits at occupied tables.' => (clone $bookings)->where('status', 'SEATED')->exists(),
            'Resolve customers on the waiting list.' => (clone $bookings)->where('status', 'WAITING')->exists(),
            'Resolve pending supplier receipts.' => (clone $purchaseLines)
                ->leftJoin('stock_batches as b', 'b.purchase_line_id', '=', 'pl.purchase_line_id')
                ->whereNull('b.batch_id')
                ->whereNotExists(fn ($query) => $query->from('supplier_allocations as allocation')
                    ->whereColumn('allocation.purchase_line_id', 'pl.purchase_line_id')->where('allocation.status', 'CANCELLED'))
                ->exists(),
            'Clear remaining inventory, including expired stock.' => $batches->where('b.quantity_remaining', '>', 0)->exists(),
        ];

        $reasons = array_keys(array_filter($blockers));
        if ($reasons !== []) {
            throw ValidationException::withMessages(['is_active' => $reasons]);
        }
    }

    private function cannotDelete(): ValidationException
    {
        return ValidationException::withMessages([
            'confirm_delete' => 'This outlet has linked records or transaction history and cannot be deleted.',
        ]);
    }
}
