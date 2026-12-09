<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AccountAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StockAdjustmentController extends Controller
{
    public function show(Request $request, int $batch): View
    {
        $actor = $request->user();
        $stock = $this->batch($actor, $batch)->first();
        abort_if($stock === null, 404);

        return view('inventory.adjustment', [
            'stock' => $stock,
            'reserved' => $this->reservations($batch)->sum('quantity_reserved'),
            'requestKey' => (string) Str::uuid(),
            'inventoryRoute' => $this->inventoryRoute($actor),
            'history' => DB::table('stock_adjustments as a')
                ->join('users as u', 'u.user_id', '=', 'a.performed_by')
                ->where('a.batch_id', $batch)
                ->where('a.outlet_id', $stock->outlet_id)
                ->orderByDesc('a.id')
                ->limit(20)
                ->get(['a.*', 'u.email']),
        ]);
    }

    public function store(Request $request, int $batch): RedirectResponse
    {
        $actor = $request->user();
        $query = $this->batch($actor, $batch);
        $data = $request->validate([
            'quantity_change' => ['required', 'integer', 'between:-2147483647,2147483647', 'not_in:0'],
            'reason' => ['required', 'string', 'max:255'],
            'request_key' => ['required', 'uuid'],
        ]);

        DB::transaction(function () use ($actor, $batch, $data, $query): void {
            $stock = $query->lockForUpdate()->first();
            abort_if($stock === null, 404);

            $delta = (int) $data['quantity_change'];
            $previous = DB::table('stock_adjustments')
                ->where('batch_id', $batch)
                ->where('request_key', $data['request_key'])
                ->lockForUpdate()
                ->first();

            if ($previous !== null) {
                if ((int) $previous->performed_by !== (int) $actor->user_id
                    || (int) $previous->quantity_change !== $delta
                    || $previous->reason !== $data['reason']) {
                    throw ValidationException::withMessages([
                        'quantity_change' => 'This adjustment was already submitted. Reload the page to record a new adjustment.',
                    ]);
                }

                return;
            }

            $onHand = (int) $stock->quantity_remaining;
            $reservations = $this->reservations($batch)->orderBy('reservation_id')
                ->lockForUpdate()->get(['quantity_reserved'])->sum('quantity_reserved');

            if ($delta < $reservations - $onHand || $delta > (int) $stock->quantity_received - $onHand) {
                throw ValidationException::withMessages([
                    'quantity_change' => 'On-hand stock must stay between the active reserved quantity and the original received quantity.',
                ]);
            }

            $newBalance = $onHand + $delta;

            DB::table('stock_batches')->where('batch_id', $batch)->update(['quantity_remaining' => $newBalance]);
            DB::table('stock_adjustments')->insert([
                'batch_id' => $batch,
                'outlet_id' => $stock->outlet_id,
                'performed_by' => $actor->user_id,
                'quantity_change' => $delta,
                'quantity_before' => $onHand,
                'quantity_after' => $newBalance,
                'reason' => $data['reason'],
                'occurred_at' => now()->format('Y-m-d H:i:s.u'),
                'request_key' => $data['request_key'],
            ]);
        }, 3);

        return redirect()->route('inventory.adjustment.show', $batch)->with('status', 'Stock adjustment recorded.');
    }

    private function batch(User $actor, int $batch): Builder
    {
        abort_unless(AccountAccess::allows($actor, 'BUSINESS_OWNER', 'OUTLET_STAFF'), 403);

        $query = DB::table('stock_batches as b')
            ->join('purchase_lines as pl', 'pl.purchase_line_id', '=', 'b.purchase_line_id')
            ->join('purchases as p', 'p.purchase_id', '=', 'pl.purchase_id')
            ->join('outlets as o', 'o.outlet_id', '=', 'p.receiving_outlet_id')
            ->where('b.batch_id', $batch)
            ->where('o.is_active', true)
            ->select(['b.batch_id', 'b.quantity_remaining', 'b.quantity_received', 'b.expiry_date', 'o.outlet_id', 'o.outlet_name']);

        if ($actor->role === 'OUTLET_STAFF') {
            $query->where('o.outlet_id', $actor->outlet_id);
        }

        return $query;
    }

    private function reservations(int $batch): Builder
    {
        return DB::table('stock_reservations')->where('batch_id', $batch)->where('status', 'ACTIVE');
    }

    private function inventoryRoute(User $actor): string
    {
        return $actor->role === 'OUTLET_STAFF' ? 'staff.inventory' : 'owner.inventory';
    }
}
