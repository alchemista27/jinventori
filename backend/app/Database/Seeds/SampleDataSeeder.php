<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class SampleDataSeeder extends Seeder
{
    public function run()
    {
        $this->db->transStart();

        $categories = [
            ['name' => 'Makanan', 'description' => 'Produk makanan dan bahan pokok'],
            ['name' => 'Minuman', 'description' => 'Minuman kemasan dan botol'],
            ['name' => 'Snack', 'description' => 'Makanan ringan dan cemilan'],
            ['name' => 'Rokok', 'description' => 'Rokok dan produk tembakau'],
            ['name' => 'Toiletries', 'description' => 'Sabun, sampo, dan kebutuhan mandi'],
            ['name' => 'ATK', 'description' => 'Alat tulis kantor'],
            ['name' => 'Lainnya', 'description' => 'Produk lain-lain'],
        ];
        foreach ($categories as $cat) {
            $existing = $this->db->table('categories')->where('name', $cat['name'])->get()->getRow();
            if (!$existing) {
                $this->db->table('categories')->insert($cat);
            }
        }

        $categoryMap = [];
        foreach ($this->db->table('categories')->get()->getResult() as $row) {
            $categoryMap[$row->name] = $row->id;
        }

        $products = [
            ['sku' => 'PRD-001', 'name' => 'Indomie Goreng', 'category_id' => $categoryMap['Makanan'] ?? null, 'cost_price' => 2500, 'selling_price' => 3500, 'unit' => 'dus'],
            ['sku' => 'PRD-002', 'name' => 'Indomie Kuah Soto', 'category_id' => $categoryMap['Makanan'] ?? null, 'cost_price' => 2500, 'selling_price' => 3500, 'unit' => 'dus'],
            ['sku' => 'PRD-003', 'name' => 'Aqua 600ml', 'category_id' => $categoryMap['Minuman'] ?? null, 'cost_price' => 2000, 'selling_price' => 3000, 'unit' => 'dus'],
            ['sku' => 'PRD-004', 'name' => 'Teh Botol Sosro 350ml', 'category_id' => $categoryMap['Minuman'] ?? null, 'cost_price' => 3000, 'selling_price' => 4500, 'unit' => 'dus'],
            ['sku' => 'PRD-005', 'name' => 'Chitato 68g', 'category_id' => $categoryMap['Snack'] ?? null, 'cost_price' => 8000, 'selling_price' => 10000, 'unit' => 'box'],
            ['sku' => 'PRD-006', 'name' => 'Surya 16', 'category_id' => $categoryMap['Rokok'] ?? null, 'cost_price' => 22000, 'selling_price' => 25000, 'unit' => 'slop'],
            ['sku' => 'PRD-007', 'name' => 'Lifebuoy Sabun Cair', 'category_id' => $categoryMap['Toiletries'] ?? null, 'cost_price' => 12000, 'selling_price' => 15000, 'unit' => 'box'],
            ['sku' => 'PRD-008', 'name' => 'Pulpen Pilot', 'category_id' => $categoryMap['ATK'] ?? null, 'cost_price' => 3000, 'selling_price' => 5000, 'unit' => 'box'],
        ];

        foreach ($products as $prod) {
            $existing = $this->db->table('products')->where('sku', $prod['sku'])->get()->getRow();
            if (!$existing) {
                $this->db->table('products')->insert($prod);
                $productId = $this->db->insertID();

                $this->db->table('inventory')->insert([
                    'product_id'          => $productId,
                    'stock_quantity'      => 100,
                    'held_quantity'       => 0,
                    'low_stock_threshold' => 15,
                ]);
            }
        }

        if (!$this->db->table('users')->where('username', 'gudang1')->get()->getRow()) {
            $this->db->table('users')->insert([
                'username'      => 'gudang1',
                'password_hash' => password_hash('gudang123', PASSWORD_BCRYPT),
                'full_name'     => 'Petugas Gudang',
                'role'          => 'gudang',
                'is_active'     => true,
            ]);
        }

        $drivers = [
            [
                'username'       => 'supir1',
                'password'       => 'supir123',
                'full_name'      => 'Dedi Kurniawan',
                'driver_code'    => 'DRV-001',
                'phone'          => '081234567801',
                'vehicle_type'   => 'Pickup Box',
                'vehicle_plate'  => 'B 9412 KQA',
                'license_number' => 'SIM-B1-0001',
            ],
            [
                'username'       => 'supir2',
                'password'       => 'supir123',
                'full_name'      => 'Rizal Firmansyah',
                'driver_code'    => 'DRV-002',
                'phone'          => '081234567802',
                'vehicle_type'   => 'Truk Engkel',
                'vehicle_plate'  => 'B 9684 KQB',
                'license_number' => 'SIM-B1-0002',
            ],
        ];

        foreach ($drivers as $drv) {
            $user = $this->db->table('users')->where('username', $drv['username'])->get()->getRow();
            if (!$user) {
                $this->db->table('users')->insert([
                    'username'      => $drv['username'],
                    'password_hash' => password_hash($drv['password'], PASSWORD_BCRYPT),
                    'full_name'     => $drv['full_name'],
                    'role'          => 'supir',
                    'is_active'     => true,
                ]);
                $userId = $this->db->insertID();
            } else {
                $userId = $user->id;
            }

            if (!$this->db->table('drivers')->where('user_id', $userId)->get()->getRow()) {
                $this->db->table('drivers')->insert([
                    'user_id'        => $userId,
                    'driver_code'    => $drv['driver_code'],
                    'phone'          => $drv['phone'],
                    'vehicle_type'   => $drv['vehicle_type'],
                    'vehicle_plate'  => $drv['vehicle_plate'],
                    'license_number' => $drv['license_number'],
                    'is_active'      => true,
                ]);
            }
        }

        $customers = [
            [
                'customer_code'  => 'CST-001',
                'name'           => 'Warung Grosir Kemayoran',
                'contact_person' => 'Darwis Hakim',
                'phone'          => '081298760001',
                'address'        => 'Jl. Benyamin Sueb No. 14',
                'city'           => 'Jakarta Pusat',
                'notes'          => 'Buka jam 08.00 - 17.00',
            ],
            [
                'customer_code'  => 'CST-002',
                'name'           => 'UD Cakung Distribusi',
                'contact_person' => 'Nadia Puspita',
                'phone'          => '081298760002',
                'address'        => 'Jl. Raya Cakung Cilincing Km. 4',
                'city'           => 'Jakarta Timur',
                'notes'          => 'Konfirmasi via telepon sebelum bongkar muat',
            ],
            [
                'customer_code'  => 'CST-003',
                'name'           => 'Toko Sembako Beji',
                'contact_person' => 'Taufik Hidayatullah',
                'phone'          => '081298760003',
                'address'        => 'Jl. Nusantara Raya No. 61',
                'city'           => 'Depok',
                'notes'          => 'Akses truk lewat pintu belakang',
            ],
        ];

        foreach ($customers as $cust) {
            if (!$this->db->table('customers')->where('customer_code', $cust['customer_code'])->get()->getRow()) {
                $this->db->table('customers')->insert($cust);
            }
        }

        $this->db->transComplete();
    }
}
