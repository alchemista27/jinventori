<?php

namespace App\Models;

use CodeIgniter\Model;

class DriverModel extends Model
{
    protected $table            = 'drivers';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'object';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'user_id',
        'driver_code',
        'phone',
        'vehicle_type',
        'vehicle_plate',
        'license_number',
        'is_active',
    ];

    protected $useTimestamps = false;
}
