<?php

namespace App\Controllers\Api;

use CodeIgniter\RESTful\ResourceController;

class DashboardController extends ResourceController
{
    protected $format = 'json';

    public function summary()
    {
        $db = \Config\Database::connect();
        $today = date('Y-m-d');

        $statusRows = $db->table('delivery_orders')
            ->select('status, COUNT(*) AS total')
            ->groupBy('status')
            ->get()
            ->getResult();

        $counts = [
            'assigned'   => 0,
            'loaded'     => 0,
            'in_transit' => 0,
            'delivered'  => 0,
            'cancelled'  => 0,
        ];
        foreach ($statusRows as $row) {
            if (isset($counts[$row->status])) {
                $counts[$row->status] = (int) $row->total;
            }
        }

        $deliveredToday = (int) $db->table('delivery_orders')
            ->where('status', 'delivered')
            ->where('DATE(delivered_at)', $today)
            ->countAllResults();

        $invAgg = $db->table('inventory i')
            ->select(
                'COUNT(p.id) AS total_products, ' .
                'COALESCE(SUM(i.stock_quantity), 0) AS total_stock_units, ' .
                'COALESCE(SUM(i.held_quantity), 0) AS total_held_units, ' .
                'SUM(CASE WHEN (i.stock_quantity - i.held_quantity) <= i.low_stock_threshold THEN 1 ELSE 0 END) AS low_stock_count'
            )
            ->join('products p', 'p.id = i.product_id')
            ->where('p.is_active', true)
            ->get()
            ->getRow();

        $activeDeliveries = $db->table('delivery_orders d')
            ->select(
                'd.id, d.tracking_number, d.status, d.customer_name, d.delivery_address, ' .
                'd.loaded_at, d.departed_at, d.scheduled_at, ' .
                'du.full_name AS driver_name, drv.vehicle_type, drv.vehicle_plate, drv.phone AS driver_phone, ' .
                'COALESCE(item_stats.item_count, 0) AS item_count, ' .
                'COALESCE(item_stats.total_quantity, 0) AS total_quantity'
            )
            ->join('drivers drv', 'drv.id = d.driver_id', 'left')
            ->join('users du', 'du.id = drv.user_id', 'left')
            ->join(
                '(SELECT delivery_order_id, COUNT(*) AS item_count, SUM(quantity) AS total_quantity
                  FROM delivery_items
                  GROUP BY delivery_order_id) item_stats',
                'item_stats.delivery_order_id = d.id',
                'left'
            )
            ->whereIn('d.status', ['in_transit', 'loaded', 'assigned'])
            ->orderBy("CASE d.status WHEN 'in_transit' THEN 1 WHEN 'loaded' THEN 2 ELSE 3 END", 'ASC', false)
            ->orderBy('COALESCE(d.departed_at, d.loaded_at, d.created_at)', 'DESC', false)
            ->limit(15)
            ->get()
            ->getResult();

        $lowStockItems = $db->table('inventory i')
            ->select(
                'p.id AS product_id, p.sku, p.name AS product_name, p.unit, ' .
                'i.stock_quantity, i.held_quantity, ' .
                '(i.stock_quantity - i.held_quantity) AS available_quantity, ' .
                'i.low_stock_threshold'
            )
            ->join('products p', 'p.id = i.product_id')
            ->where('p.is_active', true)
            ->where('(i.stock_quantity - i.held_quantity) <= i.low_stock_threshold', null, false)
            ->orderBy('(i.stock_quantity - i.held_quantity)', 'ASC', false)
            ->limit(10)
            ->get()
            ->getResult();

        return $this->respond([
            'kpi' => [
                'assigned_count'        => $counts['assigned'],
                'loaded_count'          => $counts['loaded'],
                'in_transit_count'      => $counts['in_transit'],
                'delivered_today_count' => $deliveredToday,
                'total_products'        => (int) ($invAgg->total_products ?? 0),
                'total_stock_units'     => (int) ($invAgg->total_stock_units ?? 0),
                'total_held_units'      => (int) ($invAgg->total_held_units ?? 0),
                'low_stock_count'       => (int) ($invAgg->low_stock_count ?? 0),
            ],
            'active_deliveries' => $activeDeliveries,
            'low_stock_items'   => $lowStockItems,
        ]);
    }
}
