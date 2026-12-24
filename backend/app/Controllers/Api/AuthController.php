<?php

namespace App\Controllers\Api;

use CodeIgniter\RESTful\ResourceController;
use App\Models\UserModel;
use App\Models\DriverModel;
use App\Libraries\JwtService;

class AuthController extends ResourceController
{
    private function buildUserPayload(object $user): array
    {
        $payload = [
            'id'        => (int) $user->id,
            'username'  => $user->username,
            'full_name' => $user->full_name,
            'role'      => $user->role,
            'driver_id' => null,
        ];

        if ($user->role === 'supir') {
            $driverModel = new DriverModel();
            $driver = $driverModel->where('user_id', $user->id)->where('is_active', true)->first();
            $payload['driver_id'] = $driver ? (int) $driver->id : null;
        }

        return $payload;
    }

    public function login()
    {
        $rules = [
            'username' => 'required',
            'password' => 'required',
        ];

        if (!$this->validate($rules)) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $username = trim((string) $this->request->getVar('username'));
        $password = (string) $this->request->getVar('password');

        $userModel = new UserModel();
        $user = $userModel->where('username', $username)->where('is_active', true)->first();

        if (!$user || !password_verify($password, $user->password_hash)) {
            return $this->failUnauthorized('Username atau password salah.');
        }

        $userData = $this->buildUserPayload($user);
        $jwtService = new JwtService();
        $token = $jwtService->encode($userData);

        return $this->respond([
            'message' => 'Login berhasil',
            'token'   => $token,
            'user'    => $userData,
        ]);
    }

    public function logout()
    {
        return $this->respond(['message' => 'Logout berhasil']);
    }

    public function me()
    {
        $userModel = new UserModel();
        $user = $userModel->where('id', $this->request->user->id)->where('is_active', true)->first();

        if (!$user) {
            return $this->failUnauthorized('Akun tidak ditemukan atau sudah dinonaktifkan.');
        }

        return $this->respond([
            'user' => $this->buildUserPayload($user),
        ]);
    }
}
