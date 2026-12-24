<?php

namespace App\Controllers\Api;

use CodeIgniter\RESTful\ResourceController;
use App\Models\DriverModel;

class UserController extends ResourceController
{
    protected $modelName = 'App\Models\UserModel';
    protected $format    = 'json';

    public function index()
    {
        $role = $this->request->getVar('role');
        $builder = $this->model->where('is_active', true);
        if ($role) {
            $builder->where('role', $role);
        }
        $users = $builder->orderBy('full_name', 'ASC')->findAll();

        foreach ($users as &$user) {
            unset($user->password_hash);
        }

        return $this->respond($users);
    }

    public function create()
    {
        $rules = [
            'username'  => 'required|is_unique[users.username]',
            'password'  => 'required|min_length[6]',
            'full_name' => 'required',
            'role'      => 'required|in_list[admin,gudang,supir]',
        ];

        if (!$this->validate($rules)) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $role = $this->request->getVar('role');
        $db = \Config\Database::connect();
        $db->transStart();

        $data = [
            'username'      => trim((string) $this->request->getVar('username')),
            'password_hash' => password_hash((string) $this->request->getVar('password'), PASSWORD_BCRYPT),
            'full_name'     => trim((string) $this->request->getVar('full_name')),
            'role'          => $role,
            'is_active'     => true,
        ];

        $this->model->insert($data);
        $userId = (int) $this->model->insertID();

        if ($role === 'supir') {
            $last = $db->table('drivers')->select('driver_code')->orderBy('id', 'DESC')->get(1)->getRow();
            $next = $last && preg_match('/(\d+)$/', $last->driver_code, $m) ? ((int) $m[1] + 1) : 1;
            $driverCode = 'DRV-' . str_pad((string) $next, 3, '0', STR_PAD_LEFT);

            (new DriverModel())->insert([
                'user_id'     => $userId,
                'driver_code' => $driverCode,
                'is_active'   => true,
            ]);
        }

        $db->transComplete();

        if ($db->transStatus() === false) {
            return $this->failServerError('Gagal membuat user.');
        }

        return $this->respondCreated(['message' => 'User berhasil dibuat.', 'id' => $userId]);
    }

    public function update($id = null)
    {
        $user = $this->model->find($id);
        if (!$user) {
            return $this->failNotFound('User tidak ditemukan.');
        }

        $rules = [
            'username'  => "required|is_unique[users.username,id,{$id}]",
            'full_name' => 'required',
            'role'      => 'required|in_list[admin,gudang,supir]',
        ];

        if (!$this->validate($rules)) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $role = $this->request->getVar('role');
        if ($this->request->user->id == $id && $role !== 'admin') {
            return $this->fail('Anda tidak dapat mencabut hak akses admin Anda sendiri.');
        }

        $data = [
            'username'  => trim((string) $this->request->getVar('username')),
            'full_name' => trim((string) $this->request->getVar('full_name')),
            'role'      => $role,
        ];

        $password = (string) ($this->request->getVar('password') ?? '');
        if ($password !== '') {
            if (strlen($password) < 6) {
                return $this->failValidationErrors(['password' => 'Password minimal 6 karakter.']);
            }
            $data['password_hash'] = password_hash($password, PASSWORD_BCRYPT);
        }

        $db = \Config\Database::connect();
        $db->transStart();

        $this->model->update($id, $data);

        $driverModel = new DriverModel();
        $existingDriver = $driverModel->where('user_id', $id)->first();
        if ($role === 'supir' && !$existingDriver) {
            $last = $db->table('drivers')->select('driver_code')->orderBy('id', 'DESC')->get(1)->getRow();
            $next = $last && preg_match('/(\d+)$/', $last->driver_code, $m) ? ((int) $m[1] + 1) : 1;
            $driverModel->insert([
                'user_id'     => (int) $id,
                'driver_code' => 'DRV-' . str_pad((string) $next, 3, '0', STR_PAD_LEFT),
                'is_active'   => true,
            ]);
        } elseif ($role === 'supir' && $existingDriver && !$existingDriver->is_active && $user->is_active) {
            $driverModel->update($existingDriver->id, ['is_active' => true]);
        }

        $db->transComplete();

        if ($db->transStatus() === false) {
            return $this->failServerError('Gagal memperbarui user.');
        }

        return $this->respond(['message' => 'User berhasil diperbarui.']);
    }

    public function delete($id = null)
    {
        $user = $this->model->find($id);
        if (!$user) {
            return $this->failNotFound('User tidak ditemukan.');
        }

        if ($user->role === 'admin') {
            $adminCount = $this->model->where('role', 'admin')->where('is_active', true)->countAllResults();
            if ($adminCount <= 1) {
                return $this->fail('Tidak dapat menghapus user admin terakhir.');
            }
        }

        if ($this->request->user->id == $id) {
            return $this->fail('Anda tidak dapat menghapus akun Anda sendiri.');
        }

        $db = \Config\Database::connect();
        if ($user->role === 'supir') {
            $driver = (new DriverModel())->where('user_id', $id)->first();
            if ($driver) {
                $activeDeliveries = $db->table('delivery_orders')
                    ->where('driver_id', $driver->id)
                    ->whereIn('status', ['assigned', 'loaded', 'in_transit'])
                    ->countAllResults();
                if ($activeDeliveries > 0) {
                    return $this->fail('Supir masih memiliki pengiriman aktif dan tidak dapat dinonaktifkan.');
                }
            }
        }

        $db->transStart();
        $this->model->update($id, ['is_active' => false]);
        if ($user->role === 'supir') {
            $db->table('drivers')->where('user_id', $id)->update(['is_active' => false]);
        }
        $db->transComplete();

        if ($db->transStatus() === false) {
            return $this->failServerError('Gagal menghapus user.');
        }

        return $this->respondDeleted(['message' => 'User berhasil dinonaktifkan.']);
    }
}
