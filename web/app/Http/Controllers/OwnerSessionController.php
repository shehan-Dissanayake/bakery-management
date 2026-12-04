<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OwnerSessionController extends Controller
{
    public function create(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('owner.orders');
        }

        return view('owner.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:72'],
        ]);

        $credentials['email'] = strtolower($credentials['email']);
        $credentials['role'] = 'BUSINESS_OWNER';
        $credentials['is_active'] = true;

        if (! Auth::attempt($credentials)) {
            return back()
                ->withErrors(['email' => 'The sign-in details are incorrect.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->route('owner.orders');
    }

    public function orders(Request $request): View
    {
        $user = $request->user();

        abort_unless($user->role === 'BUSINESS_OWNER' && $user->is_active, 403);

        $orders = DB::table('customer_orders')
            ->select('order_reference', 'status', 'submitted_at')
            ->orderByDesc('submitted_at')
            ->orderByDesc('order_id')
            ->paginate(25);

        return view('owner.orders', ['orders' => $orders]);
    }

    public function orderDetails(Request $request, string $order_reference): View
    {
        $user = $request->user();

        abort_unless($user->role === 'BUSINESS_OWNER' && $user->is_active, 403);

        $order = DB::table('customer_orders')
            ->where('order_reference', $order_reference)
            ->first([
                'order_id',
                'order_reference',
                'status',
                'submitted_at',
                'customer_name',
                'customer_phone',
            ]);

        abort_if($order === null, 404);

        $totalMinorUnits = '0';
        $lines = DB::table('customer_order_lines as l')
            ->join('product_variants as v', 'v.variant_id', '=', 'l.variant_id')
            ->join('products as p', 'p.product_id', '=', 'v.product_id')
            ->where('l.order_id', $order->order_id)
            ->orderBy('l.order_line_id')
            ->get([
                'p.name as product_name',
                'v.weight_grams',
                'l.variant_id',
                'l.quantity_ordered',
                'l.selling_unit_price',
            ])
            ->map(function ($line) use (&$totalMinorUnits) {
                $unitPriceMinorUnits = $this->toMinorUnits((string) $line->selling_unit_price);
                $lineTotalMinorUnits = $this->multiplyMinorUnits(
                    $unitPriceMinorUnits,
                    (int) $line->quantity_ordered,
                );
                $weight = (string) $line->weight_grams;

                $line->formatted_unit_price = $this->formatMinorUnits($unitPriceMinorUnits);
                $line->formatted_line_total = $this->formatMinorUnits($lineTotalMinorUnits);
                $line->formatted_weight = str_contains($weight, '.')
                    ? rtrim(rtrim($weight, '0'), '.')
                    : $weight;
                $totalMinorUnits = $this->addMinorUnits($totalMinorUnits, $lineTotalMinorUnits);

                return $line;
            });

        $variantIds = $lines->pluck('variant_id')->unique()->values();
        $offersByVariant = collect();

        if ($variantIds->isNotEmpty()) {
            $offersByVariant = DB::table('supplier_offers as o')
                ->join('suppliers as s', 's.supplier_id', '=', 'o.supplier_id')
                ->whereIn('o.variant_id', $variantIds)
                ->where('o.is_active', true)
                ->where('s.is_active', true)
                ->orderBy('o.variant_id')
                ->orderBy('o.unit_cost')
                ->orderBy('s.name')
                ->orderBy('o.offer_id')
                ->get([
                    'o.variant_id',
                    'o.unit_cost',
                    's.name as supplier_name',
                ])
                ->groupBy('variant_id');
        }

        $lines->each(function ($line) use ($offersByVariant) {
            $offers = $offersByVariant->get($line->variant_id, collect());
            $lowestPriceMinorUnits = $offers->isEmpty()
                ? null
                : $this->toMinorUnits((string) $offers->first()->unit_cost);
            $lowestPriceCount = $lowestPriceMinorUnits === null
                ? 0
                : $offers->filter(function ($offer) use ($lowestPriceMinorUnits) {
                    return $this->toMinorUnits((string) $offer->unit_cost) === $lowestPriceMinorUnits;
                })->count();

            $line->offers = $offers->map(function ($offer) use ($lowestPriceMinorUnits, $lowestPriceCount) {
                $offerPriceMinorUnits = $this->toMinorUnits((string) $offer->unit_cost);
                $offer->formatted_unit_cost = $this->formatMinorUnits($offerPriceMinorUnits);
                $offer->is_lowest_price = $offerPriceMinorUnits === $lowestPriceMinorUnits;
                $offer->lowest_price_is_tied = $offer->is_lowest_price && $lowestPriceCount > 1;

                return $offer;
            });
        });

        return view('owner.order-details', [
            'order' => $order,
            'lines' => $lines,
            'formatted_order_total' => $this->formatMinorUnits($totalMinorUnits),
        ]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function toMinorUnits(string $amount): string
    {
        if (! preg_match('/\A([0-9]+)(?:\.([0-9]{1,2}))?\z/', $amount, $matches)) {
            throw new \UnexpectedValueException('Stored order price is not a valid decimal amount.');
        }

        $whole = ltrim($matches[1], '0');
        $fraction = str_pad($matches[2] ?? '', 2, '0');
        $minorUnits = ltrim(($whole === '' ? '0' : $whole).$fraction, '0');

        return $minorUnits === '' ? '0' : $minorUnits;
    }

    private function multiplyMinorUnits(string $minorUnits, int $quantity): string
    {
        $carry = 0;
        $product = '';

        for ($index = strlen($minorUnits) - 1; $index >= 0; $index--) {
            $digitProduct = ((int) $minorUnits[$index] * $quantity) + $carry;
            $product = (string) ($digitProduct % 10).$product;
            $carry = intdiv($digitProduct, 10);
        }

        while ($carry > 0) {
            $product = (string) ($carry % 10).$product;
            $carry = intdiv($carry, 10);
        }

        $product = ltrim($product, '0');

        return $product === '' ? '0' : $product;
    }

    private function addMinorUnits(string $left, string $right): string
    {
        $leftIndex = strlen($left) - 1;
        $rightIndex = strlen($right) - 1;
        $carry = 0;
        $sum = '';

        while ($leftIndex >= 0 || $rightIndex >= 0 || $carry > 0) {
            $digitSum = $carry;

            if ($leftIndex >= 0) {
                $digitSum += (int) $left[$leftIndex--];
            }

            if ($rightIndex >= 0) {
                $digitSum += (int) $right[$rightIndex--];
            }

            $sum = (string) ($digitSum % 10).$sum;
            $carry = intdiv($digitSum, 10);
        }

        $sum = ltrim($sum, '0');

        return $sum === '' ? '0' : $sum;
    }

    private function formatMinorUnits(string $minorUnits): string
    {
        $minorUnits = str_pad($minorUnits, 3, '0', STR_PAD_LEFT);
        $whole = substr($minorUnits, 0, -2);
        $fraction = substr($minorUnits, -2);
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole);

        return $whole.'.'.$fraction;
    }
}
