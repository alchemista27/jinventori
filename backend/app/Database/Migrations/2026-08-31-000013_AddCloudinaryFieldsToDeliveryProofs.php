<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddCloudinaryFieldsToDeliveryProofs extends Migration
{
    private function hasColumn(string $table, string $column): bool
    {
        return (bool) $this->db->query(
            'SELECT 1 FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ? AND column_name = ?',
            [$table, $column]
        )->getRow();
    }

    public function up()
    {
        if (!$this->hasColumn('delivery_proofs', 'storage_provider')) {
            $this->db->query("ALTER TABLE delivery_proofs ADD COLUMN storage_provider VARCHAR(20) NOT NULL DEFAULT 'database'");
        }
        if (!$this->hasColumn('delivery_proofs', 'cloudinary_public_id')) {
            $this->db->query('ALTER TABLE delivery_proofs ADD COLUMN cloudinary_public_id VARCHAR(255)');
        }
        if (!$this->hasColumn('delivery_proofs', 'secure_url')) {
            $this->db->query('ALTER TABLE delivery_proofs ADD COLUMN secure_url TEXT');
        }
        $this->db->query('ALTER TABLE delivery_proofs ALTER COLUMN content_base64 DROP NOT NULL');
    }

    public function down()
    {
        $this->db->query("DELETE FROM delivery_proofs WHERE content_base64 IS NULL");
        $this->db->query('ALTER TABLE delivery_proofs ALTER COLUMN content_base64 SET NOT NULL');
        foreach (['secure_url', 'cloudinary_public_id', 'storage_provider'] as $col) {
            if ($this->hasColumn('delivery_proofs', $col)) {
                $this->db->query("ALTER TABLE delivery_proofs DROP COLUMN {$col}");
            }
        }
    }
}
