<?php

namespace App\Controllers\Api;

use CodeIgniter\RESTful\ResourceController;
use App\Models\DriverModel;
use App\Models\UserModel;

class DriverController extends ResourceController
{
    protected $modelName = 'App\Models\DriverModel';
    protected $format    = 'json';

    private function generateCode($db): string
    {
        $last = $db->table('drivers')->select('driver_code')->orderBy('id', 'DESC')->get(1)->getRow();
        $next = $last && preg_match('/(\d+)$/', (string) $last->driver_code, $m) ? ((int) $m[1] + 1) : 1;
        return 'DRV-' . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }

    public function index()
    {
        $search = trim((string) ($this->request->getVar('search') ?? ''));
        $db = \Config\Database::connect();

        $builder = $db->table('drivers d');
        $builder->select(
            "d.*, u.username, u.full_name, u.is_active AS user_active,
            COALESCE(active_stats.active_deliveries, 0) AS active_deliveries"
        );
        $builder->join('users u', 'u.id = d.user_id');
        $builder->join(
            "(SELECT driver_id, COUNT(*) AS active_deliveries
              FROM delivery_orders
              WHERE status IN ('assigned', 'loaded', 'in_transit')
              GROUP BY driver_id) active_stats",
            'active_stats.driver_id = d.id',
            'left'
        );
        $builder->where('d.is_active', true);
        $builder->where('u.is_active', true);

        if ($search !== '') {
            $builder->groupStart()
                ->like('u.full_name', $search, 'both', null, true)
                ->orLike('u.username', $search, 'both', null, true)
                ->orLike('d.driver_code', $search, 'both', null, true)
                ->orLike('d.vehicle_plate', $search, 'both', null, true)
                ->orLike('d.phone', $search, 'both', null, true)
                ->groupEnd();
        }

        $builder->orderBy('u.full_name', 'ASC');
        $rows = $builder->get()->getResult();
        foreach ($rows as $row) {
            $row->active_deliveries = (int) ($row->active_deliveries ?? 0);
        }
        return $this->respond($rows);
    }

    public function show($id = null)
    {
        $db = \Config\Database::connect();
        $driver = $db->table('drivers d')
            ->select('d.*, u.username, u.full_name, u.is_active AS user_active')
            ->join('users u', 'u.id = d.user_id')
            ->where('d.id', $id)
            ->get()
            ->getRow();

        if (!$driver) {
            return $this->failNotFound('Data supir tidak ditemukan.');
        }

        return $this->respond($driver);
    }

    public function create()
    {
        $rules = [
            'full_name'      => 'required|min_length[2]',
            'username'       => 'required|min_length[3]|is_unique[users.username]',
            'password'       => 'required|min_length[6]',
            'driver_code'    => 'permit_empty|is_unique[drivers.driver_code]',
            'phone'          => 'permit_empty|max_length[30]',
            'vehicle_type'   => 'permit_empty|max_length[60]',
            'vehicle_plate'  => 'permit_empty|max_length[30]',
            'license_number' => 'permit_empty|max_length[50]',
        ];

        if (!$this->validate($rules)) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $db = \Config\Database::connect();
        $db->transBegin();

        try {
            $userModel = new UserModel();
            $userModel->insert([
                'username'      => trim((string) $this->request->getVar('username')),
                'password_hash' => password_hash((string) $this->request->getVar('password'), PASSWORD_BCRYPT),
                'full_name'     => trim((string) $this->request->getVar('full_name')),
                'role'          => 'supir',
                'is_active'     => true,
            ]);
            $userId = (int) $userModel->insertID();

            $driverCode = trim((string) ($this->request->getVar('driver_code') ?? ''));
            if ($driverCode === '') {
                $driverCode = $this->generateCode($db);
            }

            $this->model->insert([
                'user_id'        => $userId,
                'driver_code'    => $driverCode,
                'phone'          => trim((string) ($this->request->getVar('phone') ?? '')) ?: null,
                'vehicle_type'   => trim((string) ($this->request->getVar('vehicle_type') ?? '')) ?: null,
                'vehicle_plate'  => trim((string) ($this->request->getVar('vehicle_plate') ?? '')) ?: null,
                'license_number' => trim((string) ($this->request->getVar('license_number') ?? '')) ?: null,
                'is_active'      => true,
            ]);
            $driverId = (int) $this->model->insertID();

            if ($db->transStatus() === false) {
                $db->transRollback();
                return $this->failServerError('Gagal menyimpan data supir.');
            }

            $db->transCommit();
            return $this->respondCreated([
                'message'     => 'Data supir berhasil ditambahkan.',
                'id'          => $driverId,
                'user_id'     => $userId,
                'driver_code' => $driverCode,
            ]);
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Driver create failed: ' . $e->getMessage());
            return $this->failServerError('Terjadi kesalahan saat menyimpan data supir.');
        }
    }

    public function update($id = null)
    {
        $driver = $this->model->find($id);
        if (!$driver) {
            return $this->failNotFound('Data supir tidak ditemukan.');
        }

        $rules = [
            'full_name'      => 'required|min_length[2]',
            'username'       => "required|min_length[3]|is_unique[users.username,id,{$driver->user_id}]",
            'driver_code'    => "required|is_unique[drivers.driver_code,id,{$id}]",
            'phone'          => 'permit_empty|max_length[30]',
            'vehicle_type'   => 'permit_empty|max_length[60]',
            'vehicle_plate'  => 'permit_empty|max_length[30]',
            'license_number' => 'permit_empty|max_length[50]',
        ];

        if (!$this->validate($rules)) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $password = (string) ($this->request->getVar('password') ?? '');
        if ($password !== '' && strlen($password) < 6) {
            return $this->failValidationErrors(['password' => 'Password minimal 6 karakter.']);
        }

        $db = \Config\Database::connect();
        $db->transBegin();

        try {
            $userData = [
                'full_name' => trim((string) $this->request->getVar('full_name')),
                'username'  => trim((string) $this->request->getVar('username')),
            ];
            if ($password !== '') {
                $userData['password_hash'] = password_hash($password, PASSWORD_BCRYPT);
            }

            (new UserModel())->update($driver->user_id, $userData);

            $this->model->update($id, [
                'driver_code'    => trim((string) $this->request->getVar('driver_code')),
                'phone'          => trim((string) ($this->request->getVar('phone') ?? '')) ?: null,
                'vehicle_type'   => trim((string) ($this->request->getVar('vehicle_type') ?? '')) ?: null,
                'vehicle_plate'  => trim((string) ($this->request->getVar('vehicle_plate') ?? '')) ?: null,
                'license_number' => trim((string) ($this->request->getVar('license_number') ?? '')) ?: null,
            ]);

            if ($db->transStatus() === false) {
                $db->transRollback();
                return $this->failServerError('Gagal memperbarui data supir.');
            }

            $db->transCommit();
            return $this->respond(['message' => 'Data supir berhasil diperbarui.']);
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Driver update failed: ' . $e->getMessage());
            return $this->failServerError('Terjadi kesalahan saat memperbarui data supir.');
        }
    }

    public function delete($id = null)
    {
        $driver = $this->model->find($id);
        if (!$driver) {
            return $this->failNotFound('Data supir tidak ditemukan.');
        }

        $db = \Config\Database::connect();
        $activeCount = $db->table('delivery_orders')
            ->where('driver_id', $id)
            ->whereIn('status', ['assigned', 'loaded', 'in_transit'])
            ->countAllResults();

        if ($activeCount > 0) {
            return $this->fail("Supir masih memiliki {$activeCount} pengiriman aktif dan tidak dapat dinonaktifkan.", 409);
        }

        $db->transStart();
        $this->model->update($id, ['is_active' => false]);
        (new UserModel())->update($driver->user_id, ['is_active' => false]);
        $db->transComplete();

        if ($db->transStatus() === false) {
            return $this->failServerError('Gagal menonaktifkan supir.');
        }

        return $this->respondDeleted(['message' => 'Supir berhasil dinonaktifkan.']);
    }
}
