<?php

namespace App\Controllers\Api;

use CodeIgniter\RESTful\ResourceController;
use App\Models\InventoryModel;
use App\Models\InventoryLogModel;

class ProductController extends ResourceController
{
    protected $modelName = 'App\Models\ProductModel';
    protected $format    = 'json';

    public function index()
    {
        $search = $this->request->getVar('search');
        $categoryId = $this->request->getVar('category_id');

        $db = \Config\Database::connect();
        $builder = $db->table('products p');
        $builder->select(
            'p.*, c.name AS category_name, ' .
            'COALESCE(i.stock_quantity, 0) AS stock_quantity, ' .
            'COALESCE(i.held_quantity, 0) AS held_quantity, ' .
            '(COALESCE(i.stock_quantity, 0) - COALESCE(i.held_quantity, 0)) AS available_quantity, ' .
            'COALESCE(i.low_stock_threshold, 10) AS low_stock_threshold'
        );
        $builder->join('categories c', 'c.id = p.category_id', 'left');
        $builder->join('inventory i', 'i.product_id = p.id', 'left');
        $builder->where('p.is_active', true);

        if ($categoryId) {
            $builder->where('p.category_id', $categoryId);
        }

        if ($search) {
            $builder->groupStart()
                ->like('p.name', $search, 'both', null, true)
                ->orLike('p.sku', $search, 'both', null, true)
                ->orLike('p.barcode', $search, 'both', null, true)
                ->groupEnd();
        }

        $builder->orderBy('p.name', 'ASC');
        return $this->respond($builder->get()->getResult());
    }

    public function show($id = null)
    {
        $db = \Config\Database::connect();
        $product = $db->table('products p')
            ->select(
                'p.*, c.name AS category_name, ' .
                'COALESCE(i.stock_quantity, 0) AS stock_quantity, ' .
                'COALESCE(i.held_quantity, 0) AS held_quantity, ' .
                '(COALESCE(i.stock_quantity, 0) - COALESCE(i.held_quantity, 0)) AS available_quantity, ' .
                'COALESCE(i.low_stock_threshold, 10) AS low_stock_threshold'
            )
            ->join('categories c', 'c.id = p.category_id', 'left')
            ->join('inventory i', 'i.product_id = p.id', 'left')
            ->where('p.id', $id)
            ->get()
            ->getRow();

        if (!$product) {
            return $this->failNotFound('Barang tidak ditemukan.');
        }

        return $this->respond($product);
    }

    public function create()
    {
        $rules = [
            'sku'                 => 'required|is_unique[products.sku]',
            'name'                => 'required',
            'category_id'         => 'required|is_natural_no_zero',
            'cost_price'          => 'permit_empty|numeric|greater_than_equal_to[0]',
            'selling_price'       => 'permit_empty|numeric|greater_than_equal_to[0]',
            'unit'                => 'required',
            'initial_stock'       => 'permit_empty|is_natural',
            'low_stock_threshold' => 'permit_empty|is_natural',
        ];

        if (!$this->validate($rules)) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $db = \Config\Database::connect();
        $db->transStart();

        $productData = [
            'sku'           => trim((string) $this->request->getVar('sku')),
            'barcode'       => trim((string) ($this->request->getVar('barcode') ?? '')) ?: null,
            'name'          => trim((string) $this->request->getVar('name')),
            'category_id'   => (int) $this->request->getVar('category_id'),
            'cost_price'    => $this->request->getVar('cost_price') !== '' && $this->request->getVar('cost_price') !== null ? $this->request->getVar('cost_price') : 0,
            'selling_price' => $this->request->getVar('selling_price') !== '' && $this->request->getVar('selling_price') !== null ? $this->request->getVar('selling_price') : 0,
            'unit'          => trim((string) $this->request->getVar('unit')),
            'is_active'     => true,
        ];

        $this->model->insert($productData);
        $productId = (int) $this->model->insertID();

        $initialStock = (int) ($this->request->getVar('initial_stock') ?? 0);
        $lowStockThreshold = (int) ($this->request->getVar('low_stock_threshold') ?? 10);

        (new InventoryModel())->insert([
            'product_id'          => $productId,
            'stock_quantity'      => $initialStock,
            'held_quantity'       => 0,
            'low_stock_threshold' => $lowStockThreshold,
        ]);

        if ($initialStock > 0) {
            (new InventoryLogModel())->insert([
                'product_id'      => $productId,
                'user_id'         => (int) $this->request->user->id,
                'adjustment_type' => 'initial',
                'quantity_change' => $initialStock,
                'stock_before'    => 0,
                'stock_after'     => $initialStock,
                'held_change'     => 0,
                'held_before'     => 0,
                'held_after'      => 0,
                'reference_type'  => 'product',
                'reference_id'    => $productId,
                'notes'           => 'Stok awal saat barang ditambahkan',
            ]);
        }

        $db->transComplete();

        if ($db->transStatus() === false) {
            return $this->failServerError('Gagal menambahkan barang dan menginisialisasi stok.');
        }

        return $this->respondCreated(['message' => 'Barang berhasil ditambahkan.', 'id' => $productId]);
    }

    public function update($id = null)
    {
        $product = $this->model->find($id);
        if (!$product) {
            return $this->failNotFound('Barang tidak ditemukan.');
        }

        $rules = [
            'sku'                 => "required|is_unique[products.sku,id,{$id}]",
            'name'                => 'required',
            'category_id'         => 'required|is_natural_no_zero',
            'cost_price'          => 'permit_empty|numeric|greater_than_equal_to[0]',
            'selling_price'       => 'permit_empty|numeric|greater_than_equal_to[0]',
            'unit'                => 'required',
            'low_stock_threshold' => 'permit_empty|is_natural',
        ];

        if (!$this->validate($rules)) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $db = \Config\Database::connect();
        $db->transStart();

        $data = [
            'sku'           => trim((string) $this->request->getVar('sku')),
            'barcode'       => trim((string) ($this->request->getVar('barcode') ?? '')) ?: null,
            'name'          => trim((string) $this->request->getVar('name')),
            'category_id'   => (int) $this->request->getVar('category_id'),
            'cost_price'    => $this->request->getVar('cost_price') !== '' && $this->request->getVar('cost_price') !== null ? $this->request->getVar('cost_price') : 0,
            'selling_price' => $this->request->getVar('selling_price') !== '' && $this->request->getVar('selling_price') !== null ? $this->request->getVar('selling_price') : 0,
            'unit'          => trim((string) $this->request->getVar('unit')),
        ];

        $this->model->update($id, $data);

        $threshold = $this->request->getVar('low_stock_threshold');
        if ($threshold !== null && $threshold !== '') {
            $db->table('inventory')->where('product_id', $id)->update([
                'low_stock_threshold' => (int) $threshold,
            ]);
        }

        $db->transComplete();

        if ($db->transStatus() === false) {
            return $this->failServerError('Gagal memperbarui data barang.');
        }

        return $this->respond(['message' => 'Data barang berhasil diperbarui.']);
    }

    public function delete($id = null)
    {
        $product = $this->model->find($id);
        if (!$product) {
            return $this->failNotFound('Barang tidak ditemukan.');
        }

        $db = \Config\Database::connect();
        $inv = $db->table('inventory')->where('product_id', $id)->get()->getRow();
        if ($inv && (int) $inv->held_quantity > 0) {
            return $this->fail('Barang tidak dapat dihapus karena masih memiliki stok yang sedang di-hold untuk pengiriman.', 409);
        }

        $this->model->update($id, ['is_active' => false]);
        return $this->respondDeleted(['message' => 'Barang berhasil dinonaktifkan.']);
    }
}
