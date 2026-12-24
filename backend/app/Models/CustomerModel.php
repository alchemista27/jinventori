<?php

namespace App\Models;

use CodeIgniter\Model;

class CustomerModel extends Model
{
    protected $table            = 'customers';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'object';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'customer_code',
        'name',
        'contact_person',
        'phone',
        'address',
        'city',
        'notes',
        'is_active',
    ];

    protected $useTimestamps = false;
}
