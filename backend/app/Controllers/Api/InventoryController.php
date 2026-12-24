<?php

namespace App\Controllers\Api;

use CodeIgniter\RESTful\ResourceController;
use App\Models\InventoryLogModel;

class InventoryController extends ResourceController
{
    protected $format = 'json';

    public function index()
    {
        $search = trim((string) ($this->request->getVar('search') ?? ''));
        $lowStock = $this->request->getVar('low_stock');

        $db = \Config\Database::connect();
        $builder = $db->table('inventory i');
        $builder->select(
            'p.id AS product_id, p.sku, p.name AS product_name, p.unit, ' .
            'i.id AS inventory_id, i.stock_quantity, i.held_quantity, ' .
            '(i.stock_quantity - i.held_quantity) AS available_quantity, ' .
            'i.low_stock_threshold, i.last_updated'
        );
        $builder->join('products p', 'p.id = i.product_id');
        $builder->where('p.is_active', true);

        if ($lowStock === 'true') {
            $builder->where('(i.stock_quantity - i.held_quantity) <= i.low_stock_threshold', null, false);
        }

        if ($search !== '') {
            $builder->groupStart()
                ->like('p.name', $search, 'both', null, true)
                ->orLike('p.sku', $search, 'both', null, true)
                ->groupEnd();
        }

        $builder->orderBy('p.name', 'ASC');
        return $this->respond($builder->get()->getResult());
    }

    public function adjust()
    {
        $rules = [
            'product_id'      => 'required|is_natural_no_zero',
            'adjustment_type' => 'required|in_list[restock,damage,correction,return,other]',
            'quantity_change' => 'required|integer|not_in_list[0]',
            'notes'           => 'permit_empty|string',
        ];

        if (!$this->validate($rules)) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $productId = (int) $this->request->getVar('product_id');
        $qtyChange = (int) $this->request->getVar('quantity_change');
        $adjType = (string) $this->request->getVar('adjustment_type');
        $notes = trim((string) ($this->request->getVar('notes') ?? '')) ?: null;

        $db = \Config\Database::connect();
        $db->transBegin();

        try {
            $inventory = $db->query(
                'SELECT id, product_id, stock_quantity, held_quantity FROM inventory WHERE product_id = ? FOR UPDATE',
                [$productId]
            )->getRow();

            if (!$inventory) {
                $db->transRollback();
                return $this->failNotFound('Data stok barang tidak ditemukan.');
            }

            $stockBefore = (int) $inventory->stock_quantity;
            $heldQty = (int) $inventory->held_quantity;
            $stockAfter = $stockBefore + $qtyChange;

            if ($stockAfter < 0) {
                $db->transRollback();
                return $this->fail('Penyesuaian ditolak: stok tidak boleh minus.', 409);
            }

            if ($stockAfter < $heldQty) {
                $db->transRollback();
                return $this->fail(
                    "Penyesuaian ditolak: stok akhir ({$stockAfter}) tidak boleh lebih kecil dari stok yang sedang di-hold ({$heldQty}).",
                    409
                );
            }

            $db->table('inventory')->where('id', $inventory->id)->update([
                'stock_quantity' => $stockAfter,
                'last_updated'   => date('Y-m-d H:i:s'),
            ]);

            (new InventoryLogModel())->insert([
                'product_id'      => $productId,
                'user_id'         => (int) $this->request->user->id,
                'adjustment_type' => $adjType,
                'quantity_change' => $qtyChange,
                'stock_before'    => $stockBefore,
                'stock_after'     => $stockAfter,
                'held_change'     => 0,
                'held_before'     => $heldQty,
                'held_after'      => $heldQty,
                'reference_type'  => 'manual',
                'reference_id'    => null,
                'notes'           => $notes,
            ]);

            if ($db->transStatus() === false) {
                $db->transRollback();
                return $this->failServerError('Gagal menyesuaikan stok.');
            }

            $db->transCommit();
            return $this->respond([
                'message'            => 'Stok berhasil disesuaikan.',
                'new_stock'          => $stockAfter,
                'held_quantity'      => $heldQty,
                'available_quantity' => $stockAfter - $heldQty,
            ]);
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Inventory adjust failed: ' . $e->getMessage());
            return $this->failServerError('Terjadi kesalahan saat menyesuaikan stok.');
        }
    }

    public function logs()
    {
        $productId = $this->request->getVar('product_id');
        $adjustmentType = $this->request->getVar('adjustment_type');

        $db = \Config\Database::connect();
        $builder = $db->table('inventory_logs l');
        $builder->select('l.*, p.sku, p.name AS product_name, p.unit, u.full_name AS user_name');
        $builder->join('products p', 'p.id = l.product_id');
        $builder->join('users u', 'u.id = l.user_id');

        if ($productId) {
            $builder->where('l.product_id', $productId);
        }
        if ($adjustmentType) {
            $builder->where('l.adjustment_type', $adjustmentType);
        }

        $builder->orderBy('l.created_at', 'DESC');
        $builder->orderBy('l.id', 'DESC');
        $builder->limit(150);

        return $this->respond($builder->get()->getResult());
    }
}
