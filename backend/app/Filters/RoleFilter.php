<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class RoleFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (!isset($request->user) || !isset($request->user->role)) {
            $response = Services::response();
            return $response->setJSON(['error' => 'Unauthorized'])->setStatusCode(401);
        }

        if (!empty($arguments) && !in_array($request->user->role, $arguments, true)) {
            $response = Services::response();
            return $response->setJSON(['error' => 'Forbidden: Insufficient role permissions'])->setStatusCode(403);
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
