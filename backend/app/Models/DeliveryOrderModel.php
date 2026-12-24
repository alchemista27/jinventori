<?php

namespace App\Models;

use CodeIgniter\Model;

class DeliveryOrderModel extends Model
{
    protected $table            = 'delivery_orders';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'object';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'tracking_number',
        'customer_id',
        'driver_id',
        'customer_name',
        'customer_phone',
        'delivery_address',
        'courier_name',
        'status',
        'scheduled_at',
        'loaded_at',
        'departed_at',
        'delivered_at',
        'cancelled_at',
        'delivery_notes',
        'notes',
        'created_by',
    ];

    protected $useTimestamps = false;
}
