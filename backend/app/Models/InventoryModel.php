<?php

namespace App\Models;

use CodeIgniter\Model;

class InventoryModel extends Model
{
    protected $table            = 'inventory';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'object';
    protected $protectFields    = true;
    protected $allowedFields    = ['product_id', 'stock_quantity', 'held_quantity', 'low_stock_threshold', 'last_updated'];

    protected $useTimestamps = false;
}
