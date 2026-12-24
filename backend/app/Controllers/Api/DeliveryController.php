<?php

namespace App\Controllers\Api;

use CodeIgniter\RESTful\ResourceController;
use App\Models\DeliveryOrderModel;
use App\Models\DeliveryItemModel;
use App\Models\InventoryLogModel;
use App\Libraries\CloudinaryService;

class DeliveryController extends ResourceController
{
    protected $format = 'json';

    private array $allowedProofMimes = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    private function getCurrentDriverId($db): ?int
    {
        $userId = (int) ($this->request->user->id ?? 0);
        if (!$userId) {
            return null;
        }
        $row = $db->table('drivers')->select('id')->where('user_id', $userId)->where('is_active', true)->get()->getRow();
        return $row ? (int) $row->id : null;
    }

    private function ensureDriverOwnsOrder($db, object $order): bool
    {
        $role = $this->request->user->role ?? '';
        if ($role !== 'supir') {
            return true;
        }
        $driverId = $this->getCurrentDriverId($db);
        return $driverId !== null && (int) $order->driver_id === $driverId;
    }

    private function generateTrackingNumber($db): string
    {
        $date = date('Ymd');
        $prefix = "SJ-{$date}-";
        $last = $db->table('delivery_orders')
            ->select('tracking_number')
            ->like('tracking_number', $prefix, 'after')
            ->orderBy('tracking_number', 'DESC')
            ->get(1)
            ->getRow();
        $sequence = $last ? ((int) substr($last->tracking_number, -4) + 1) : 1;
        return $prefix . str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    private function validateAndBuildItems($db, array $rawItems): array
    {
        if (empty($rawItems)) {
            return ['error' => 'Minimal harus ada 1 barang dalam pengiriman.', 'items' => []];
        }

        $seen = [];
        $items = [];
        foreach ($rawItems as $row) {
            $productId = (int) ($row['product_id'] ?? 0);
            $qty = (int) ($row['quantity'] ?? 0);

            if ($productId <= 0 || $qty <= 0) {
                return ['error' => 'Setiap barang harus memiliki produk valid dan jumlah lebih dari 0.', 'items' => []];
            }
            if (isset($seen[$productId])) {
                return ['error' => 'Terdapat duplikasi barang dalam satu surat jalan. Gabungkan jumlahnya.', 'items' => []];
            }
            $seen[$productId] = true;

            $product = $db->table('products p')
                ->select('p.id, p.sku, p.name, p.unit, p.is_active, COALESCE(i.stock_quantity, 0) AS stock_quantity, COALESCE(i.held_quantity, 0) AS held_quantity')
                ->join('inventory i', 'i.product_id = p.id', 'left')
                ->where('p.id', $productId)
                ->where('p.is_active', true)
                ->get()
                ->getRow();

            if (!$product) {
                return ['error' => "Barang dengan ID {$productId} tidak ditemukan atau nonaktif.", 'items' => []];
            }

            $items[] = [
                'product_id'            => (int) $product->id,
                'product_name_snapshot' => $product->name,
                'sku_snapshot'          => $product->sku,
                'unit_snapshot'         => $product->unit,
                'quantity'              => $qty,
            ];
        }

        return ['error' => null, 'items' => $items];
    }

    private function lockInventoryForItems($db, array $items): array
    {
        $productIds = array_map(static fn ($item) => (int) $item->product_id, $items);
        sort($productIds);

        $locked = [];
        foreach ($productIds as $pid) {
            $row = $db->query(
                'SELECT id, product_id, stock_quantity, held_quantity FROM inventory WHERE product_id = ? FOR UPDATE',
                [$pid]
            )->getRow();
            if ($row) {
                $locked[$pid] = $row;
            }
        }
        return $locked;
    }

    public function index()
    {
        $db = \Config\Database::connect();
        $role = $this->request->user->role ?? '';

        $builder = $db->table('delivery_orders d')
            ->select(
                'd.*, u.full_name AS creator_name, ' .
                'du.full_name AS driver_name, drv.driver_code, drv.vehicle_type, drv.vehicle_plate, drv.phone AS driver_phone, ' .
                'c.customer_code, c.city AS customer_city, ' .
                'COALESCE(item_stats.item_count, 0) AS item_count, ' .
                'COALESCE(item_stats.total_quantity, 0) AS total_quantity, ' .
                'dp.id AS proof_id, dp.secure_url AS proof_url'
            )
            ->join('users u', 'u.id = d.created_by', 'left')
            ->join('drivers drv', 'drv.id = d.driver_id', 'left')
            ->join('users du', 'du.id = drv.user_id', 'left')
            ->join('customers c', 'c.id = d.customer_id', 'left')
            ->join('delivery_proofs dp', 'dp.delivery_order_id = d.id', 'left')
            ->join(
                '(SELECT delivery_order_id, COUNT(*) AS item_count, SUM(quantity) AS total_quantity
                  FROM delivery_items
                  GROUP BY delivery_order_id) item_stats',
                'item_stats.delivery_order_id = d.id',
                'left'
            );

        if ($role === 'supir') {
            $driverId = $this->getCurrentDriverId($db);
            if ($driverId === null) {
                return $this->respond([]);
            }
            $builder->where('d.driver_id', $driverId);
        } else {
            if ($driverFilter = $this->request->getVar('driver_id')) {
                $builder->where('d.driver_id', (int) $driverFilter);
            }
            if ($customerFilter = $this->request->getVar('customer_id')) {
                $builder->where('d.customer_id', (int) $customerFilter);
            }
        }

        if ($status = $this->request->getVar('status')) {
            $statuses = array_filter(array_map('trim', explode(',', (string) $status)));
            if (count($statuses) === 1) {
                $builder->where('d.status', $statuses[0]);
            } elseif (count($statuses) > 1) {
                $builder->whereIn('d.status', $statuses);
            }
        }

        if ($search = trim((string) ($this->request->getVar('search') ?? ''))) {
            $builder->groupStart()
                ->like('d.tracking_number', $search, 'both', null, true)
                ->orLike('d.customer_name', $search, 'both', null, true)
                ->orLike('d.delivery_address', $search, 'both', null, true)
                ->orLike('du.full_name', $search, 'both', null, true)
                ->groupEnd();
        }

        $builder->orderBy('d.created_at', 'DESC');
        $builder->orderBy('d.id', 'DESC');

        $rows = $builder->get()->getResult();
        foreach ($rows as $row) {
            $row->has_proof = !empty($row->proof_id);
            unset($row->proof_id);
            $row->item_count = (int) ($row->item_count ?? 0);
            $row->total_quantity = (int) ($row->total_quantity ?? 0);
        }

        return $this->respond($rows);
    }

    public function show($id = null)
    {
        $db = \Config\Database::connect();
        $order = $db->table('delivery_orders d')
            ->select(
                'd.*, u.full_name AS creator_name, ' .
                'du.full_name AS driver_name, drv.driver_code, drv.vehicle_type, drv.vehicle_plate, drv.phone AS driver_phone, ' .
                'c.customer_code, c.contact_person AS customer_contact, c.city AS customer_city, ' .
                'dp.mime_type AS proof_mime_type, dp.file_name AS proof_file_name, dp.created_at AS proof_uploaded_at, ' .
                'dp.id AS proof_id, dp.secure_url AS proof_url'
            )
            ->join('users u', 'u.id = d.created_by', 'left')
            ->join('drivers drv', 'drv.id = d.driver_id', 'left')
            ->join('users du', 'du.id = drv.user_id', 'left')
            ->join('customers c', 'c.id = d.customer_id', 'left')
            ->join('delivery_proofs dp', 'dp.delivery_order_id = d.id', 'left')
            ->where('d.id', $id)
            ->get()
            ->getRow();

        if (!$order) {
            return $this->failNotFound('Surat jalan tidak ditemukan.');
        }

        $order->has_proof = !empty($order->proof_id);
        unset($order->proof_id);

        if (!$this->ensureDriverOwnsOrder($db, $order)) {
            return $this->failForbidden('Anda tidak memiliki akses ke pengiriman ini.');
        }

        $order->items = $db->table('delivery_items di')
            ->select(
                'di.*, COALESCE(i.stock_quantity, 0) AS current_stock, ' .
                'COALESCE(i.held_quantity, 0) AS current_held, ' .
                '(COALESCE(i.stock_quantity, 0) - COALESCE(i.held_quantity, 0)) AS current_available'
            )
            ->join('inventory i', 'i.product_id = di.product_id', 'left')
            ->where('di.delivery_order_id', $id)
            ->orderBy('di.id', 'ASC')
            ->get()
            ->getResult();

        $order->history = $db->table('delivery_status_logs l')
            ->select('l.*, u.full_name AS changed_by_name, u.role AS changed_by_role')
            ->join('users u', 'u.id = l.changed_by', 'left')
            ->where('l.delivery_order_id', $id)
            ->orderBy('l.created_at', 'ASC')
            ->orderBy('l.id', 'ASC')
            ->get()
            ->getResult();

        return $this->respond($order);
    }

    public function create()
    {
        $payload = $this->request->getJSON(true) ?? [];
        $customerId = (int) ($payload['customer_id'] ?? 0);
        $driverId = (int) ($payload['driver_id'] ?? 0);
        $rawItems = $payload['items'] ?? [];

        if ($customerId <= 0) {
            return $this->failValidationErrors(['customer_id' => 'Konsumen tujuan wajib dipilih.']);
        }
        if ($driverId <= 0) {
            return $this->failValidationErrors(['driver_id' => 'Supir wajib dipilih.']);
        }

        $db = \Config\Database::connect();

        $customer = $db->table('customers')->where('id', $customerId)->where('is_active', true)->get()->getRow();
        if (!$customer) {
            return $this->failValidationErrors(['customer_id' => 'Konsumen tidak ditemukan atau tidak aktif.']);
        }

        $driver = $db->table('drivers drv')
            ->select('drv.*, u.full_name')
            ->join('users u', 'u.id = drv.user_id')
            ->where('drv.id', $driverId)
            ->where('drv.is_active', true)
            ->where('u.is_active', true)
            ->get()
            ->getRow();
        if (!$driver) {
            return $this->failValidationErrors(['driver_id' => 'Supir tidak ditemukan atau tidak aktif.']);
        }

        $validated = $this->validateAndBuildItems($db, is_array($rawItems) ? $rawItems : []);
        if ($validated['error'] !== null) {
            return $this->failValidationErrors(['items' => $validated['error']]);
        }

        $db->transBegin();
        try {
            $tracking = $this->generateTrackingNumber($db);
            $scheduledAt = !empty($payload['scheduled_at']) ? $payload['scheduled_at'] : null;

            $orderModel = new DeliveryOrderModel();
            $orderModel->insert([
                'tracking_number'  => $tracking,
                'customer_id'      => $customerId,
                'driver_id'        => $driverId,
                'customer_name'    => $customer->name,
                'customer_phone'   => $customer->phone,
                'delivery_address' => $customer->address . ($customer->city ? ', ' . $customer->city : ''),
                'courier_name'     => $driver->full_name,
                'status'           => 'assigned',
                'scheduled_at'     => $scheduledAt,
                'notes'            => trim((string) ($payload['notes'] ?? '')) ?: null,
                'created_by'       => (int) $this->request->user->id,
            ]);
            $orderId = (int) $orderModel->insertID();

            $itemModel = new DeliveryItemModel();
            foreach ($validated['items'] as $item) {
                $item['delivery_order_id'] = $orderId;
                $itemModel->insert($item);
            }

            $db->table('delivery_status_logs')->insert([
                'delivery_order_id' => $orderId,
                'status'            => 'assigned',
                'notes'             => 'Surat jalan dibuat dan ditugaskan ke ' . $driver->full_name . ' (stok belum di-hold).',
                'changed_by'        => (int) $this->request->user->id,
            ]);

            if ($db->transStatus() === false) {
                $db->transRollback();
                return $this->failServerError('Gagal membuat surat jalan.');
            }

            $db->transCommit();
            return $this->respondCreated([
                'id'              => $orderId,
                'tracking_number' => $tracking,
                'status'          => 'assigned',
                'message'         => 'Surat jalan berhasil dibuat. Menunggu konfirmasi muat oleh supir.',
            ]);
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Delivery create failed: ' . $e->getMessage());
            return $this->failServerError('Terjadi kesalahan saat membuat surat jalan.');
        }
    }

    public function update($id = null)
    {
        $db = \Config\Database::connect();
        $order = $db->table('delivery_orders')->where('id', $id)->get()->getRow();
        if (!$order) {
            return $this->failNotFound('Surat jalan tidak ditemukan.');
        }
        if ($order->status !== 'assigned') {
            return $this->fail('Surat jalan hanya dapat diubah saat masih berstatus Menunggu Muat.', 409);
        }

        $payload = $this->request->getJSON(true) ?? [];
        $customerId = (int) ($payload['customer_id'] ?? $order->customer_id);
        $driverId = (int) ($payload['driver_id'] ?? $order->driver_id);

        $customer = $db->table('customers')->where('id', $customerId)->where('is_active', true)->get()->getRow();
        if (!$customer) {
            return $this->failValidationErrors(['customer_id' => 'Konsumen tidak ditemukan atau tidak aktif.']);
        }

        $driver = $db->table('drivers drv')
            ->select('drv.*, u.full_name')
            ->join('users u', 'u.id = drv.user_id')
            ->where('drv.id', $driverId)
            ->where('drv.is_active', true)
            ->where('u.is_active', true)
            ->get()
            ->getRow();
        if (!$driver) {
            return $this->failValidationErrors(['driver_id' => 'Supir tidak ditemukan atau tidak aktif.']);
        }

        $validated = null;
        if (array_key_exists('items', $payload)) {
            $validated = $this->validateAndBuildItems($db, is_array($payload['items']) ? $payload['items'] : []);
            if ($validated['error'] !== null) {
                return $this->failValidationErrors(['items' => $validated['error']]);
            }
        }

        $db->transBegin();
        try {
            $updateData = [
                'customer_id'      => $customerId,
                'driver_id'        => $driverId,
                'customer_name'    => $customer->name,
                'customer_phone'   => $customer->phone,
                'delivery_address' => $customer->address . ($customer->city ? ', ' . $customer->city : ''),
                'courier_name'     => $driver->full_name,
                'scheduled_at'     => array_key_exists('scheduled_at', $payload) ? ($payload['scheduled_at'] ?: null) : $order->scheduled_at,
                'notes'            => array_key_exists('notes', $payload) ? (trim((string) $payload['notes']) ?: null) : $order->notes,
                'updated_at'       => date('Y-m-d H:i:s'),
            ];
            $db->table('delivery_orders')->where('id', $id)->update($updateData);

            if ($validated !== null) {
                $db->table('delivery_items')->where('delivery_order_id', $id)->delete();
                $itemModel = new DeliveryItemModel();
                foreach ($validated['items'] as $item) {
                    $item['delivery_order_id'] = (int) $id;
                    $itemModel->insert($item);
                }
            }

            $db->table('delivery_status_logs')->insert([
                'delivery_order_id' => (int) $id,
                'status'            => 'assigned',
                'notes'             => 'Surat jalan diperbarui oleh gudang/admin.',
                'changed_by'        => (int) $this->request->user->id,
            ]);

            if ($db->transStatus() === false) {
                $db->transRollback();
                return $this->failServerError('Gagal memperbarui surat jalan.');
            }

            $db->transCommit();
            return $this->respond(['message' => 'Surat jalan berhasil diperbarui.']);
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Delivery update failed: ' . $e->getMessage());
            return $this->failServerError('Terjadi kesalahan saat memperbarui surat jalan.');
        }
    }

    public function load($id = null)
    {
        $db = \Config\Database::connect();
        $db->transBegin();

        try {
            $order = $db->query('SELECT * FROM delivery_orders WHERE id = ? FOR UPDATE', [(int) $id])->getRow();
            if (!$order) {
                $db->transRollback();
                return $this->failNotFound('Surat jalan tidak ditemukan.');
            }
            if (!$this->ensureDriverOwnsOrder($db, $order)) {
                $db->transRollback();
                return $this->failForbidden('Hanya supir yang ditugaskan yang dapat mengonfirmasi barang masuk mobil.');
            }
            if ($order->status !== 'assigned') {
                $db->transRollback();
                return $this->fail('Konfirmasi muat hanya dapat dilakukan untuk pengiriman berstatus Menunggu Muat.', 409);
            }

            $items = $db->table('delivery_items')->where('delivery_order_id', $id)->orderBy('product_id', 'ASC')->get()->getResult();
            if (empty($items)) {
                $db->transRollback();
                return $this->fail('Surat jalan tidak memiliki daftar barang.', 409);
            }

            $locked = $this->lockInventoryForItems($db, $items);
            $shortages = [];
            foreach ($items as $item) {
                $inv = $locked[(int) $item->product_id] ?? null;
                $available = $inv ? ((int) $inv->stock_quantity - (int) $inv->held_quantity) : 0;
                if (!$inv || $available < (int) $item->quantity) {
                    $shortages[] = "{$item->product_name_snapshot} (butuh {$item->quantity}, tersedia {$available} {$item->unit_snapshot})";
                }
            }

            if (!empty($shortages)) {
                $db->transRollback();
                return $this->fail('Stok tersedia tidak mencukupi untuk di-hold: ' . implode(', ', $shortages), 409);
            }

            $logModel = new InventoryLogModel();
            $now = date('Y-m-d H:i:s');
            foreach ($items as $item) {
                $inv = $locked[(int) $item->product_id];
                $qty = (int) $item->quantity;
                $stock = (int) $inv->stock_quantity;
                $heldBefore = (int) $inv->held_quantity;
                $heldAfter = $heldBefore + $qty;

                $db->table('inventory')->where('id', $inv->id)->update([
                    'held_quantity' => $heldAfter,
                    'last_updated'  => $now,
                ]);

                $logModel->insert([
                    'product_id'      => (int) $item->product_id,
                    'user_id'         => (int) $this->request->user->id,
                    'adjustment_type' => 'hold',
                    'quantity_change' => 0,
                    'stock_before'    => $stock,
                    'stock_after'     => $stock,
                    'held_change'     => $qty,
                    'held_before'     => $heldBefore,
                    'held_after'      => $heldAfter,
                    'reference_type'  => 'delivery',
                    'reference_id'    => (int) $id,
                    'notes'           => "Hold stok - {$order->tracking_number} masuk mobil",
                ]);
            }

            $payload = $this->request->getJSON(true) ?? [];
            $notes = trim((string) ($payload['notes'] ?? '')) ?: 'Barang dikonfirmasi masuk mobil, stok di-hold.';

            $db->table('delivery_orders')->where('id', $id)->update([
                'status'     => 'loaded',
                'loaded_at'  => $now,
                'updated_at' => $now,
            ]);

            $db->table('delivery_status_logs')->insert([
                'delivery_order_id' => (int) $id,
                'status'            => 'loaded',
                'notes'             => $notes,
                'changed_by'        => (int) $this->request->user->id,
            ]);

            if ($db->transStatus() === false) {
                $db->transRollback();
                return $this->failServerError('Gagal mengonfirmasi barang masuk mobil.');
            }

            $db->transCommit();
            return $this->respond([
                'message' => 'Barang dikonfirmasi masuk mobil. Stok berhasil di-hold.',
                'status'  => 'loaded',
            ]);
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Delivery load failed: ' . $e->getMessage());
            return $this->failServerError('Terjadi kesalahan saat konfirmasi muat.');
        }
    }

    public function depart($id = null)
    {
        $db = \Config\Database::connect();
        $db->transBegin();

        try {
            $order = $db->query('SELECT * FROM delivery_orders WHERE id = ? FOR UPDATE', [(int) $id])->getRow();
            if (!$order) {
                $db->transRollback();
                return $this->failNotFound('Surat jalan tidak ditemukan.');
            }
            if (!$this->ensureDriverOwnsOrder($db, $order)) {
                $db->transRollback();
                return $this->failForbidden('Hanya supir yang ditugaskan yang dapat mengonfirmasi keberangkatan.');
            }
            if ($order->status !== 'loaded') {
                $db->transRollback();
                return $this->fail('Konfirmasi jalan hanya dapat dilakukan setelah barang dikonfirmasi masuk mobil.', 409);
            }

            $payload = $this->request->getJSON(true) ?? [];
            $notes = trim((string) ($payload['notes'] ?? '')) ?: 'Supir berangkat menuju lokasi tujuan.';
            $now = date('Y-m-d H:i:s');

            $db->table('delivery_orders')->where('id', $id)->update([
                'status'      => 'in_transit',
                'departed_at' => $now,
                'updated_at'  => $now,
            ]);

            $db->table('delivery_status_logs')->insert([
                'delivery_order_id' => (int) $id,
                'status'            => 'in_transit',
                'notes'             => $notes,
                'changed_by'        => (int) $this->request->user->id,
            ]);

            if ($db->transStatus() === false) {
                $db->transRollback();
                return $this->failServerError('Gagal mengonfirmasi keberangkatan.');
            }

            $db->transCommit();
            return $this->respond([
                'message' => 'Keberangkatan dikonfirmasi. Status tampil di dashboard admin & gudang.',
                'status'  => 'in_transit',
            ]);
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Delivery depart failed: ' . $e->getMessage());
            return $this->failServerError('Terjadi kesalahan saat konfirmasi keberangkatan.');
        }
    }

    public function deliver($id = null)
    {
        $file = $this->request->getFile('proof_photo');
        if (!$file || !$file->isValid()) {
            return $this->failValidationErrors(['proof_photo' => 'Foto bukti terkirim wajib diunggah.']);
        }

        if ($file->getSize() > 5 * 1024 * 1024) {
            return $this->failValidationErrors(['proof_photo' => 'Ukuran foto maksimal 5 MB.']);
        }

        $tmpPath = $file->getTempName();
        $imgInfo = @getimagesize($tmpPath);
        if ($imgInfo === false) {
            return $this->failValidationErrors(['proof_photo' => 'File yang diunggah bukan gambar yang valid.']);
        }

        $mimeType = $file->getMimeType();
        if (!in_array($mimeType, $this->allowedProofMimes, true)) {
            return $this->failValidationErrors(['proof_photo' => 'Format foto harus JPG, PNG, atau WebP.']);
        }

        $rawBytes = @file_get_contents($tmpPath);
        if ($rawBytes === false || $rawBytes === '') {
            return $this->failServerError('Gagal membaca file foto bukti.');
        }

        $uploadedPublicId = null;
        $cloudinary = new CloudinaryService();
        $db = \Config\Database::connect();
        $db->transBegin();

        try {
            $order = $db->query('SELECT * FROM delivery_orders WHERE id = ? FOR UPDATE', [(int) $id])->getRow();
            if (!$order) {
                $db->transRollback();
                return $this->failNotFound('Surat jalan tidak ditemukan.');
            }
            if (!$this->ensureDriverOwnsOrder($db, $order)) {
                $db->transRollback();
                return $this->failForbidden('Hanya supir yang ditugaskan yang dapat mengonfirmasi barang terkirim.');
            }
            if ($order->status !== 'in_transit') {
                $db->transRollback();
                return $this->fail('Konfirmasi terkirim hanya dapat dilakukan untuk pengiriman yang sedang dalam perjalanan.', 409);
            }

            $items = $db->table('delivery_items')->where('delivery_order_id', $id)->orderBy('product_id', 'ASC')->get()->getResult();
            if (empty($items)) {
                $db->transRollback();
                return $this->fail('Surat jalan tidak memiliki daftar barang.', 409);
            }

            $locked = $this->lockInventoryForItems($db, $items);
            foreach ($items as $item) {
                $inv = $locked[(int) $item->product_id] ?? null;
                $qty = (int) $item->quantity;
                if (!$inv || (int) $inv->held_quantity < $qty || (int) $inv->stock_quantity < $qty) {
                    $db->transRollback();
                    return $this->fail("Data stok hold tidak konsisten untuk barang {$item->product_name_snapshot}.", 409);
                }
            }

            $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', (string) $file->getClientName()) ?: 'proof.jpg';
            $proofRecord = [
                'delivery_order_id' => (int) $id,
                'mime_type'         => $mimeType,
                'file_name'         => $safeName,
                'file_size'         => strlen($rawBytes),
                'uploaded_by'       => (int) $this->request->user->id,
            ];

            if ($cloudinary->isConfigured()) {
                $publicId = strtolower($order->tracking_number) . '-' . time();
                $uploaded = $cloudinary->uploadImage($tmpPath, $safeName, $mimeType, $publicId);
                $uploadedPublicId = $uploaded['public_id'];
                $proofRecord['storage_provider'] = 'cloudinary';
                $proofRecord['cloudinary_public_id'] = $uploaded['public_id'];
                $proofRecord['secure_url'] = $uploaded['secure_url'];
                $proofRecord['file_size'] = $uploaded['bytes'] > 0 ? $uploaded['bytes'] : strlen($rawBytes);
                $proofRecord['content_base64'] = null;
            } else {
                $proofRecord['storage_provider'] = 'database';
                $proofRecord['content_base64'] = base64_encode($rawBytes);
            }

            $now = date('Y-m-d H:i:s');
            $logModel = new InventoryLogModel();
            foreach ($items as $item) {
                $inv = $locked[(int) $item->product_id];
                $qty = (int) $item->quantity;
                $stockBefore = (int) $inv->stock_quantity;
                $stockAfter = $stockBefore - $qty;
                $heldBefore = (int) $inv->held_quantity;
                $heldAfter = $heldBefore - $qty;

                $db->table('inventory')->where('id', $inv->id)->update([
                    'stock_quantity' => $stockAfter,
                    'held_quantity'  => $heldAfter,
                    'last_updated'   => $now,
                ]);

                $logModel->insert([
                    'product_id'      => (int) $item->product_id,
                    'user_id'         => (int) $this->request->user->id,
                    'adjustment_type' => 'delivery_out',
                    'quantity_change' => -$qty,
                    'stock_before'    => $stockBefore,
                    'stock_after'     => $stockAfter,
                    'held_change'     => -$qty,
                    'held_before'     => $heldBefore,
                    'held_after'      => $heldAfter,
                    'reference_type'  => 'delivery',
                    'reference_id'    => (int) $id,
                    'notes'           => "Pengurangan stok permanen - {$order->tracking_number} terkirim",
                ]);
            }

            $db->table('delivery_proofs')->insert($proofRecord);

            $deliveryNotes = trim((string) ($this->request->getPost('notes') ?? '')) ?: null;

            $db->table('delivery_orders')->where('id', $id)->update([
                'status'         => 'delivered',
                'delivered_at'   => $now,
                'delivery_notes' => $deliveryNotes,
                'updated_at'     => $now,
            ]);

            $db->table('delivery_status_logs')->insert([
                'delivery_order_id' => (int) $id,
                'status'            => 'delivered',
                'notes'             => $deliveryNotes ? "Barang terkirim dengan foto bukti. {$deliveryNotes}" : 'Barang terkirim dengan foto bukti. Stok dikurangi permanen.',
                'changed_by'        => (int) $this->request->user->id,
            ]);

            if ($db->transStatus() === false) {
                $db->transRollback();
                if ($uploadedPublicId !== null) {
                    $cloudinary->deleteImage($uploadedPublicId);
                }
                return $this->failServerError('Gagal menyimpan konfirmasi terkirim.');
            }

            $db->transCommit();
            return $this->respond([
                'message'   => 'Barang dikonfirmasi terkirim. Foto bukti tersimpan dan stok telah dikurangi permanen.',
                'status'    => 'delivered',
                'proof_url' => $proofRecord['secure_url'] ?? null,
            ]);
        } catch (\Throwable $e) {
            $db->transRollback();
            if ($uploadedPublicId !== null) {
                $cloudinary->deleteImage($uploadedPublicId);
            }
            log_message('error', 'Delivery deliver failed: ' . $e->getMessage());
            return $this->failServerError('Terjadi kesalahan saat konfirmasi barang terkirim: ' . $e->getMessage());
        }
    }

    public function cancel($id = null)
    {
        $payload = $this->request->getJSON(true) ?? [];
        $reason = trim((string) ($payload['notes'] ?? ''));
        if ($reason === '') {
            return $this->failValidationErrors(['notes' => 'Alasan pembatalan wajib diisi.']);
        }

        $db = \Config\Database::connect();
        $db->transBegin();

        try {
            $order = $db->query('SELECT * FROM delivery_orders WHERE id = ? FOR UPDATE', [(int) $id])->getRow();
            if (!$order) {
                $db->transRollback();
                return $this->failNotFound('Surat jalan tidak ditemukan.');
            }
            if (in_array($order->status, ['delivered', 'cancelled'], true)) {
                $db->transRollback();
                return $this->fail('Pengiriman yang sudah selesai atau dibatalkan tidak dapat dibatalkan lagi.', 409);
            }

            $now = date('Y-m-d H:i:s');
            $releaseMessage = '';

            if (in_array($order->status, ['loaded', 'in_transit'], true)) {
                $items = $db->table('delivery_items')->where('delivery_order_id', $id)->orderBy('product_id', 'ASC')->get()->getResult();
                $locked = $this->lockInventoryForItems($db, $items);
                $logModel = new InventoryLogModel();

                foreach ($items as $item) {
                    $inv = $locked[(int) $item->product_id] ?? null;
                    if (!$inv) {
                        continue;
                    }
                    $qty = (int) $item->quantity;
                    $stock = (int) $inv->stock_quantity;
                    $heldBefore = (int) $inv->held_quantity;
                    $heldAfter = max(0, $heldBefore - $qty);
                    $actualRelease = $heldBefore - $heldAfter;

                    $db->table('inventory')->where('id', $inv->id)->update([
                        'held_quantity' => $heldAfter,
                        'last_updated'  => $now,
                    ]);

                    if ($actualRelease > 0) {
                        $logModel->insert([
                            'product_id'      => (int) $item->product_id,
                            'user_id'         => (int) $this->request->user->id,
                            'adjustment_type' => 'hold_release',
                            'quantity_change' => 0,
                            'stock_before'    => $stock,
                            'stock_after'     => $stock,
                            'held_change'     => -$actualRelease,
                            'held_before'     => $heldBefore,
                            'held_after'      => $heldAfter,
                            'reference_type'  => 'delivery',
                            'reference_id'    => (int) $id,
                            'notes'           => "Lepas hold - {$order->tracking_number} dibatalkan: {$reason}",
                        ]);
                    }
                }
                $releaseMessage = ' Stok hold telah dikembalikan ke stok tersedia.';
            }

            $db->table('delivery_orders')->where('id', $id)->update([
                'status'       => 'cancelled',
                'cancelled_at' => $now,
                'updated_at'   => $now,
            ]);

            $db->table('delivery_status_logs')->insert([
                'delivery_order_id' => (int) $id,
                'status'            => 'cancelled',
                'notes'             => "Dibatalkan: {$reason}{$releaseMessage}",
                'changed_by'        => (int) $this->request->user->id,
            ]);

            if ($db->transStatus() === false) {
                $db->transRollback();
                return $this->failServerError('Gagal membatalkan surat jalan.');
            }

            $db->transCommit();
            return $this->respond([
                'message' => 'Surat jalan dibatalkan.' . $releaseMessage,
                'status'  => 'cancelled',
            ]);
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Delivery cancel failed: ' . $e->getMessage());
            return $this->failServerError('Terjadi kesalahan saat membatalkan surat jalan.');
        }
    }

    public function proof($id = null)
    {
        $db = \Config\Database::connect();
        $order = $db->table('delivery_orders')->where('id', $id)->get()->getRow();
        if (!$order) {
            return $this->failNotFound('Surat jalan tidak ditemukan.');
        }
        if (!$this->ensureDriverOwnsOrder($db, $order)) {
            return $this->failForbidden('Anda tidak memiliki akses ke foto bukti ini.');
        }

        $proof = $db->table('delivery_proofs')->where('delivery_order_id', $id)->get()->getRow();
        if (!$proof) {
            return $this->failNotFound('Foto bukti belum tersedia.');
        }

        if (!empty($proof->secure_url)) {
            return $this->response->redirect($proof->secure_url, 'auto', 302);
        }

        $binary = base64_decode((string) $proof->content_base64, true);
        if ($binary === false) {
            return $this->failServerError('Data foto bukti rusak.');
        }

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', $proof->mime_type)
            ->setHeader('Content-Disposition', 'inline; filename="' . $proof->file_name . '"')
            ->setHeader('Cache-Control', 'private, max-age=3600')
            ->setBody($binary);
    }
}
