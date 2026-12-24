<?php

namespace App\Controllers\Api;

use CodeIgniter\RESTful\ResourceController;

class CustomerController extends ResourceController
{
    protected $modelName = 'App\Models\CustomerModel';
    protected $format    = 'json';

    private function generateCode($db): string
    {
        $last = $db->table('customers')->select('customer_code')->orderBy('id', 'DESC')->get(1)->getRow();
        $next = $last && preg_match('/(\d+)$/', (string) $last->customer_code, $m) ? ((int) $m[1] + 1) : 1;
        return 'CST-' . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }

    public function index()
    {
        $search = trim((string) ($this->request->getVar('search') ?? ''));
        $db = \Config\Database::connect();

        $builder = $db->table('customers');
        $builder->where('is_active', true);

        if ($search !== '') {
            $builder->groupStart()
                ->like('name', $search, 'both', null, true)
                ->orLike('customer_code', $search, 'both', null, true)
                ->orLike('contact_person', $search, 'both', null, true)
                ->orLike('phone', $search, 'both', null, true)
                ->orLike('city', $search, 'both', null, true)
                ->groupEnd();
        }

        $builder->orderBy('name', 'ASC');
        return $this->respond($builder->get()->getResult());
    }

    public function show($id = null)
    {
        $customer = $this->model->find($id);
        if (!$customer) {
            return $this->failNotFound('Data konsumen tidak ditemukan.');
        }

        return $this->respond($customer);
    }

    public function create()
    {
        $rules = [
            'customer_code'  => 'permit_empty|is_unique[customers.customer_code]',
            'name'           => 'required|min_length[2]',
            'contact_person' => 'permit_empty|max_length[120]',
            'phone'          => 'permit_empty|max_length[30]',
            'address'        => 'required',
            'city'           => 'permit_empty|max_length[100]',
            'notes'          => 'permit_empty|string',
        ];

        if (!$this->validate($rules)) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $db = \Config\Database::connect();
        $code = trim((string) ($this->request->getVar('customer_code') ?? ''));
        if ($code === '') {
            $code = $this->generateCode($db);
        }

        $data = [
            'customer_code'  => $code,
            'name'           => trim((string) $this->request->getVar('name')),
            'contact_person' => trim((string) ($this->request->getVar('contact_person') ?? '')) ?: null,
            'phone'          => trim((string) ($this->request->getVar('phone') ?? '')) ?: null,
            'address'        => trim((string) $this->request->getVar('address')),
            'city'           => trim((string) ($this->request->getVar('city') ?? '')) ?: null,
            'notes'          => trim((string) ($this->request->getVar('notes') ?? '')) ?: null,
            'is_active'      => true,
        ];

        $this->model->insert($data);
        return $this->respondCreated([
            'message'       => 'Data konsumen berhasil ditambahkan.',
            'id'            => (int) $this->model->insertID(),
            'customer_code' => $code,
        ]);
    }

    public function update($id = null)
    {
        $customer = $this->model->find($id);
        if (!$customer) {
            return $this->failNotFound('Data konsumen tidak ditemukan.');
        }

        $rules = [
            'customer_code'  => "required|is_unique[customers.customer_code,id,{$id}]",
            'name'           => 'required|min_length[2]',
            'contact_person' => 'permit_empty|max_length[120]',
            'phone'          => 'permit_empty|max_length[30]',
            'address'        => 'required',
            'city'           => 'permit_empty|max_length[100]',
            'notes'          => 'permit_empty|string',
        ];

        if (!$this->validate($rules)) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $data = [
            'customer_code'  => trim((string) $this->request->getVar('customer_code')),
            'name'           => trim((string) $this->request->getVar('name')),
            'contact_person' => trim((string) ($this->request->getVar('contact_person') ?? '')) ?: null,
            'phone'          => trim((string) ($this->request->getVar('phone') ?? '')) ?: null,
            'address'        => trim((string) $this->request->getVar('address')),
            'city'           => trim((string) ($this->request->getVar('city') ?? '')) ?: null,
            'notes'          => trim((string) ($this->request->getVar('notes') ?? '')) ?: null,
        ];

        $this->model->update($id, $data);
        return $this->respond(['message' => 'Data konsumen berhasil diperbarui.']);
    }

    public function delete($id = null)
    {
        $customer = $this->model->find($id);
        if (!$customer) {
            return $this->failNotFound('Data konsumen tidak ditemukan.');
        }

        $this->model->update($id, ['is_active' => false]);
        return $this->respondDeleted(['message' => 'Data konsumen berhasil dihapus.']);
    }
}
