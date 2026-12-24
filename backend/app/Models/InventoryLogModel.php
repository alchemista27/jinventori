<?php

namespace App\Models;

use CodeIgniter\Model;

class InventoryLogModel extends Model
{
    protected $table            = 'inventory_logs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'object';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'product_id',
        'user_id',
        'adjustment_type',
        'quantity_change',
        'stock_before',
        'stock_after',
        'held_change',
        'held_before',
        'held_after',
        'reference_type',
        'reference_id',
        'notes',
    ];

    protected $useTimestamps = false;
}
