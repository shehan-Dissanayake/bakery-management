<?php

namespace App\Queries;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class CustomerPurchases
{
    public static function websiteOrders(): Builder
    {
        return DB::table('customer_orders as o')->select('o.*')
            ->selectSub(self::websitePurchaseDate(), 'purchased_at')
            ->selectSub(DB::table('customer_order_lines as l')->whereColumn('l.order_id', 'o.order_id')
                ->selectRaw('SUM(l.quantity_ordered * l.selling_unit_price)'), 'order_total')
            ->selectSub(DB::table('pos_sales as s')->join('pos_sale_lines as l', 'l.sale_id', '=', 's.sale_id')
                ->whereColumn('s.order_id', 'o.order_id')
                ->selectRaw('SUM(l.quantity_sold * l.actual_unit_price)'), 'pos_total');
    }

    public static function walkInSales(): Builder
    {
        return self::walkIns()
            ->leftJoin('outlets as outlet', 'outlet.outlet_id', '=', 's.outlet_id')
            ->leftJoin('dine_in_bookings as b', 'b.booking_id', '=', 's.dine_in_booking_id')
            ->select('s.*', 'outlet.outlet_name', 'b.status as visit_status')
            ->selectSub(DB::table('pos_sale_lines as l')->whereColumn('l.sale_id', 's.sale_id')
                ->selectRaw('SUM(l.quantity_sold * l.actual_unit_price)'), 'sale_total');
    }

    public static function summary(): Builder
    {
        $websiteDates = DB::table('customer_orders as o')
            ->whereNotNull('o.customer_profile_id')->where('o.status', 'FULFILLED')
            ->select('o.customer_profile_id')->selectSub(self::websitePurchaseDate(), 'purchased_at');
        $walkInDates = self::walkIns()->whereNotNull('s.customer_profile_id')
            ->select('s.customer_profile_id', 's.sold_at as purchased_at');

        return DB::query()->fromSub($websiteDates->unionAll($walkInDates), 'purchases')
            ->select('customer_profile_id')
            ->selectRaw('COUNT(*) AS purchase_count, MAX(purchased_at) AS last_purchase_at')
            ->groupBy('customer_profile_id');
    }

    private static function walkIns(): Builder
    {
        return DB::table('pos_sales as s')->whereNull('s.order_id');
    }

    private static function websitePurchaseDate(): Builder
    {
        return DB::query()->selectRaw("CASE WHEN o.status = 'FULFILLED' THEN COALESCE(
            (SELECT MAX(s.sold_at) FROM pos_sales AS s WHERE s.order_id = o.order_id),
            (SELECT MAX(r.closed_at) FROM stock_reservations AS r
             JOIN customer_order_lines AS l ON l.order_line_id = r.order_line_id
             WHERE l.order_id = o.order_id AND r.status = 'FULFILLED')
        ) END");
    }
}
