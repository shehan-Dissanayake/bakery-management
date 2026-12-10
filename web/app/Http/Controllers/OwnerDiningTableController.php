<?php

namespace App\Http\Controllers;

use App\Support\AccountAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OwnerDiningTableController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(AccountAccess::allows($user, 'BUSINESS_OWNER', 'OUTLET_STAFF'), 403);
        $canManage = $user->role === 'BUSINESS_OWNER';
        $filters = $canManage ? $request->validate(['outlet_id' => ['nullable', 'integer', 'min:1', 'exists:outlets,outlet_id']]) : [];

        $outlets = $canManage ? DB::table('outlets')
            ->orderBy('outlet_name')
            ->orderBy('outlet_id')
            ->get(['outlet_id', 'outlet_name', 'is_active']) : collect();
        $tables = DB::table('dining_tables as t')
            ->join('outlets as o', 'o.outlet_id', '=', 't.outlet_id')
            ->leftJoin('dine_in_bookings as b', function ($join): void {
                $join->on('b.dining_table_id', '=', 't.dining_table_id')
                    ->where('b.status', 'SEATED');
            })
            ->when(! $canManage, fn ($query) => $query->where('t.outlet_id', $user->outlet_id))
            ->when(isset($filters['outlet_id']), fn ($query) => $query->where('t.outlet_id', $filters['outlet_id']))
            ->orderBy('o.outlet_name')
            ->orderBy('t.table_label')
            ->orderBy('t.dining_table_id')
            ->get([
                't.dining_table_id',
                't.outlet_id',
                't.table_label',
                't.seating_capacity',
                't.is_active',
                'o.outlet_name',
                'o.is_active as outlet_is_active',
                'b.booking_id as current_booking_id',
                'b.party_name as current_party_name',
            ]);

        return view('owner.dining-tables', [
            'outlets' => $outlets,
            'tables' => $tables,
            'canManage' => $canManage,
            'filteredOutletId' => $filters['outlet_id'] ?? null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeOwner($request);
        $data = $request->validate([
            'outlet_id' => ['required', 'integer', 'min:1'],
            'table_label' => ['required', 'string', 'max:80'],
            'seating_capacity' => ['required', 'integer', 'min:1', 'max:65535'],
        ]);

        DB::transaction(function () use ($data): void {
            $outlet = DB::table('outlets')
                ->where('outlet_id', $data['outlet_id'])
                ->where('is_active', true)
                ->lockForUpdate()
                ->first(['outlet_id']);

            if ($outlet === null) {
                throw ValidationException::withMessages([
                    'outlet_id' => 'Select an active outlet.',
                ]);
            }

            $tableLabel = trim($data['table_label']);
            if (
                DB::table('dining_tables')
                    ->where('outlet_id', $outlet->outlet_id)
                    ->where('table_label', $tableLabel)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'table_label' => 'That table label is already used at this outlet.',
                ]);
            }

            DB::table('dining_tables')->insert([
                'outlet_id' => $outlet->outlet_id,
                'table_label' => $tableLabel,
                'seating_capacity' => (int) $data['seating_capacity'],
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 3);

        return redirect()
            ->route('owner.dining-tables')
            ->with('status', 'Dining table added.');
    }

    public function updateCapacity(Request $request, int $dining_table_id): RedirectResponse
    {
        $this->authorizeOwner($request);
        $data = $request->validate([
            'new_seating_capacity' => ['required', 'integer', 'min:1', 'max:65535'],
        ]);
        $capacity = (int) $data['new_seating_capacity'];

        DB::transaction(function () use ($dining_table_id, $capacity): void {
            $table = DB::table('dining_tables')->where('dining_table_id', $dining_table_id)
                ->lockForUpdate()->first(['dining_table_id']);
            abort_if($table === null, 404);

            $seatedParty = DB::table('dine_in_bookings')
                ->where('dining_table_id', $dining_table_id)
                ->where('status', 'SEATED')
                ->lockForUpdate()->first(['party_size']);

            if ($seatedParty !== null && $capacity < $seatedParty->party_size) {
                throw ValidationException::withMessages([
                    'new_seating_capacity' => 'Seating capacity cannot be smaller than the seated party.',
                ]);
            }

            DB::table('dining_tables')->where('dining_table_id', $dining_table_id)
                ->update(['seating_capacity' => $capacity, 'updated_at' => now()]);
        }, 3);

        return redirect()->route('owner.dining-tables')->with('status', 'Seating capacity updated.');
    }

    public function updateStatus(Request $request, int $dining_table_id): RedirectResponse
    {
        $owner = $this->authorizeOwner($request);
        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);
        $isActive = in_array($data['is_active'], [true, 1, '1'], true);

        DB::transaction(function () use ($dining_table_id, $isActive): void {
            $table = DB::table('dining_tables')
                ->where('dining_table_id', $dining_table_id)
                ->lockForUpdate()
                ->first(['dining_table_id', 'outlet_id', 'is_active']);

            abort_if($table === null, 404);

            if ($isActive && ! DB::table('outlets')
                ->where('outlet_id', $table->outlet_id)
                ->where('is_active', true)
                ->exists()) {
                throw ValidationException::withMessages([
                    'is_active' => 'A table can only be activated at an active outlet.',
                ]);
            }

            if (
                ! $isActive
                && DB::table('dine_in_bookings')
                    ->where('dining_table_id', $table->dining_table_id)
                    ->where('status', 'SEATED')
                    ->lockForUpdate()
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'is_active' => 'A table cannot be deactivated while a party is seated.',
                ]);
            }

            DB::table('dining_tables')
                ->where('dining_table_id', $table->dining_table_id)
                ->update([
                    'is_active' => $isActive,
                    'updated_at' => now(),
                ]);
        }, 3);

        return redirect()
            ->route('owner.dining-tables')
            ->with('status', $isActive ? 'Dining table activated.' : 'Dining table deactivated.');
    }

    private function authorizeOwner(Request $request): object
    {
        $owner = $request->user();
        abort_unless($owner !== null && $owner->role === 'BUSINESS_OWNER' && $owner->is_active, 403);

        return $owner;
    }
}
