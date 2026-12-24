<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class TransformToInventorySystem extends Migration
{
    private function hasColumn(string $table, string $column): bool
    {
        return (bool) $this->db->query(
            'SELECT 1 FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ? AND column_name = ?',
            [$table, $column]
        )->getRow();
    }

    private function hasTable(string $table): bool
    {
        return (bool) $this->db->query(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = ?',
            [$table]
        )->getRow();
    }

    private function hasConstraint(string $table, string $constraintName): bool
    {
        return (bool) $this->db->query(
            'SELECT 1 FROM pg_constraint c JOIN pg_class t ON t.oid = c.conrelid JOIN pg_namespace n ON n.oid = t.relnamespace WHERE n.nspname = current_schema() AND t.relname = ? AND c.conname = ?',
            [$table, $constraintName]
        )->getRow();
    }

    private function dropCheckConstraintsOnColumn(string $table, string $column): void
    {
        $rows = $this->db->query(
            "SELECT c.conname
             FROM pg_constraint c
             JOIN pg_class t ON t.oid = c.conrelid
             JOIN pg_namespace n ON n.oid = t.relnamespace
             JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = ANY(c.conkey)
             WHERE n.nspname = current_schema()
               AND t.relname = ?
               AND c.contype = 'c'
               AND a.attname = ?",
            [$table, $column]
        )->getResult();

        foreach ($rows as $row) {
            $conName = $row->conname;
            $this->db->query("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS \"{$conName}\"");
        }
    }

    private function dropForeignKeysOnColumn(string $table, string $column): void
    {
        $rows = $this->db->query(
            "SELECT c.conname
             FROM pg_constraint c
             JOIN pg_class t ON t.oid = c.conrelid
             JOIN pg_namespace n ON n.oid = t.relnamespace
             JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = ANY(c.conkey)
             WHERE n.nspname = current_schema()
               AND t.relname = ?
               AND c.contype = 'f'
               AND a.attname = ?",
            [$table, $column]
        )->getResult();

        foreach ($rows as $row) {
            $conName = $row->conname;
            $this->db->query("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS \"{$conName}\"");
        }
    }

    public function up()
    {
        // 1. Ensure updated_at trigger function exists
        $this->db->query("
            CREATE OR REPLACE FUNCTION update_updated_at_column()
            RETURNS TRIGGER AS $$
            BEGIN
                NEW.updated_at = CURRENT_TIMESTAMP;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        ");

        // 2. Update users.role constraint: admin | gudang | supir
        $this->dropCheckConstraintsOnColumn('users', 'role');
        $this->db->query("UPDATE users SET role = 'gudang' WHERE role = 'cashier'");
        $this->db->query("ALTER TABLE users ALTER COLUMN role SET DEFAULT 'gudang'");
        $this->db->query("ALTER TABLE users ADD CONSTRAINT chk_users_role CHECK (role IN ('admin', 'gudang', 'supir'))");

        // 3. Create drivers table (1:1 with users where role = 'supir')
        if (!$this->hasTable('drivers')) {
            $this->db->query("
                CREATE TABLE drivers (
                    id              SERIAL PRIMARY KEY,
                    user_id         INT          NOT NULL UNIQUE REFERENCES users(id) ON DELETE CASCADE,
                    driver_code     VARCHAR(30)  NOT NULL UNIQUE,
                    phone           VARCHAR(30),
                    vehicle_type    VARCHAR(60),
                    vehicle_plate   VARCHAR(30),
                    license_number  VARCHAR(50),
                    is_active       BOOLEAN      NOT NULL DEFAULT TRUE,
                    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
                )
            ");
            $this->db->query('CREATE INDEX idx_drivers_active ON drivers (is_active)');
            $this->db->query("
                CREATE TRIGGER trg_drivers_updated_at
                    BEFORE UPDATE ON drivers
                    FOR EACH ROW EXECUTE FUNCTION update_updated_at_column()
            ");
        }

        // 4. Create customers table
        if (!$this->hasTable('customers')) {
            $this->db->query("
                CREATE TABLE customers (
                    id              SERIAL PRIMARY KEY,
                    customer_code   VARCHAR(30)  NOT NULL UNIQUE,
                    name            VARCHAR(150) NOT NULL,
                    contact_person  VARCHAR(120),
                    phone           VARCHAR(30),
                    address         TEXT         NOT NULL,
                    city            VARCHAR(100),
                    notes           TEXT,
                    is_active       BOOLEAN      NOT NULL DEFAULT TRUE,
                    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
                )
            ");
            $this->db->query('CREATE INDEX idx_customers_active ON customers (is_active)');
            $this->db->query('CREATE INDEX idx_customers_name ON customers (name)');
            $this->db->query("
                CREATE TRIGGER trg_customers_updated_at
                    BEFORE UPDATE ON customers
                    FOR EACH ROW EXECUTE FUNCTION update_updated_at_column()
            ");
        }

        // 5. Update products defaults so prices are optional for pure inventory
        $this->db->query('ALTER TABLE products ALTER COLUMN cost_price SET DEFAULT 0');
        $this->db->query('ALTER TABLE products ALTER COLUMN selling_price SET DEFAULT 0');

        // 6. Add held_quantity to inventory
        if (!$this->hasColumn('inventory', 'held_quantity')) {
            $this->db->query('ALTER TABLE inventory ADD COLUMN held_quantity INT NOT NULL DEFAULT 0');
        }
        if (!$this->hasConstraint('inventory', 'chk_inventory_held_non_negative')) {
            $this->db->query('ALTER TABLE inventory ADD CONSTRAINT chk_inventory_held_non_negative CHECK (held_quantity >= 0)');
        }
        if (!$this->hasConstraint('inventory', 'chk_inventory_held_lte_stock')) {
            $this->db->query('ALTER TABLE inventory ADD CONSTRAINT chk_inventory_held_lte_stock CHECK (held_quantity <= stock_quantity)');
        }

        // 7. Extend inventory_logs for hold, hold_release, delivery_out
        if (!$this->hasColumn('inventory_logs', 'held_change')) {
            $this->db->query('ALTER TABLE inventory_logs ADD COLUMN held_change INT NOT NULL DEFAULT 0');
        }
        if (!$this->hasColumn('inventory_logs', 'held_before')) {
            $this->db->query('ALTER TABLE inventory_logs ADD COLUMN held_before INT');
        }
        if (!$this->hasColumn('inventory_logs', 'held_after')) {
            $this->db->query('ALTER TABLE inventory_logs ADD COLUMN held_after INT');
        }
        $this->dropCheckConstraintsOnColumn('inventory_logs', 'adjustment_type');
        $this->db->query("
            ALTER TABLE inventory_logs
            ADD CONSTRAINT chk_inv_logs_adjustment_type
            CHECK (adjustment_type IN ('restock', 'sale', 'void', 'damage', 'correction', 'return', 'initial', 'other', 'hold', 'hold_release', 'delivery_out'))
        ");

        // 8. Update delivery_orders table
        if ($this->hasColumn('delivery_orders', 'transaction_id')) {
            $this->dropForeignKeysOnColumn('delivery_orders', 'transaction_id');
            $this->db->query('ALTER TABLE delivery_orders DROP COLUMN transaction_id');
        }

        $deliveryColumns = [
            'customer_id'    => 'INT REFERENCES customers(id) ON DELETE SET NULL',
            'driver_id'      => 'INT REFERENCES drivers(id) ON DELETE SET NULL',
            'loaded_at'      => 'TIMESTAMP',
            'departed_at'    => 'TIMESTAMP',
            'cancelled_at'   => 'TIMESTAMP',
            'delivery_notes' => 'TEXT',
        ];
        foreach ($deliveryColumns as $col => $def) {
            if (!$this->hasColumn('delivery_orders', $col)) {
                $this->db->query("ALTER TABLE delivery_orders ADD COLUMN {$col} {$def}");
            }
        }

        $this->dropCheckConstraintsOnColumn('delivery_orders', 'status');
        $this->db->query("UPDATE delivery_orders SET status = 'assigned' WHERE status IN ('pending', 'processing')");
        $this->db->query("UPDATE delivery_orders SET status = 'in_transit' WHERE status = 'shipped'");
        $this->db->query("ALTER TABLE delivery_orders ALTER COLUMN status SET DEFAULT 'assigned'");
        $this->db->query("
            ALTER TABLE delivery_orders
            ADD CONSTRAINT chk_delivery_orders_status
            CHECK (status IN ('assigned', 'loaded', 'in_transit', 'delivered', 'cancelled'))
        ");

        $this->db->query('CREATE INDEX IF NOT EXISTS idx_delivery_driver_status ON delivery_orders (driver_id, status)');
        $this->db->query('CREATE INDEX IF NOT EXISTS idx_delivery_customer ON delivery_orders (customer_id)');

        $this->db->query('DROP TRIGGER IF EXISTS trg_delivery_orders_updated_at ON delivery_orders');
        $this->db->query("
            CREATE TRIGGER trg_delivery_orders_updated_at
                BEFORE UPDATE ON delivery_orders
                FOR EACH ROW EXECUTE FUNCTION update_updated_at_column()
        ");

        // 9. Create delivery_items table
        if (!$this->hasTable('delivery_items')) {
            $this->db->query("
                CREATE TABLE delivery_items (
                    id                    SERIAL PRIMARY KEY,
                    delivery_order_id     INT          NOT NULL REFERENCES delivery_orders(id) ON DELETE CASCADE,
                    product_id            INT          NOT NULL REFERENCES products(id),
                    product_name_snapshot VARCHAR(255) NOT NULL,
                    sku_snapshot          VARCHAR(50)  NOT NULL,
                    unit_snapshot         VARCHAR(20)  NOT NULL,
                    quantity              INT          NOT NULL CHECK (quantity > 0),
                    created_at            TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    CONSTRAINT uq_delivery_item_product UNIQUE (delivery_order_id, product_id)
                )
            ");
            $this->db->query('CREATE INDEX idx_delivery_items_order ON delivery_items (delivery_order_id)');
            $this->db->query('CREATE INDEX idx_delivery_items_product ON delivery_items (product_id)');
        }

        // 10. Create delivery_proofs table (portable storage for local + Vercel/Neon)
        if (!$this->hasTable('delivery_proofs')) {
            $this->db->query("
                CREATE TABLE delivery_proofs (
                    id                SERIAL PRIMARY KEY,
                    delivery_order_id INT          NOT NULL UNIQUE REFERENCES delivery_orders(id) ON DELETE CASCADE,
                    mime_type         VARCHAR(100) NOT NULL,
                    file_name         VARCHAR(255) NOT NULL,
                    file_size         INT          NOT NULL CHECK (file_size > 0),
                    content_base64    TEXT         NOT NULL,
                    uploaded_by       INT          NOT NULL REFERENCES users(id),
                    created_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
                )
            ");
        }
    }

    public function down()
    {
        $this->db->query('DROP TABLE IF EXISTS delivery_proofs CASCADE');
        $this->db->query('DROP TABLE IF EXISTS delivery_items CASCADE');
        $this->db->query('DROP TRIGGER IF EXISTS trg_delivery_orders_updated_at ON delivery_orders');
        $this->db->query('DROP INDEX IF EXISTS idx_delivery_driver_status');
        $this->db->query('DROP INDEX IF EXISTS idx_delivery_customer');

        $this->dropCheckConstraintsOnColumn('delivery_orders', 'status');
        $this->db->query("UPDATE delivery_orders SET status = 'pending' WHERE status IN ('assigned', 'loaded')");
        $this->db->query("UPDATE delivery_orders SET status = 'shipped' WHERE status = 'in_transit'");
        $this->db->query("ALTER TABLE delivery_orders ALTER COLUMN status SET DEFAULT 'pending'");
        $this->db->query("ALTER TABLE delivery_orders ADD CHECK (status IN ('pending', 'processing', 'shipped', 'delivered', 'cancelled'))");

        foreach (['customer_id', 'driver_id', 'loaded_at', 'departed_at', 'cancelled_at', 'delivery_notes'] as $col) {
            if ($this->hasColumn('delivery_orders', $col)) {
                $this->db->query("ALTER TABLE delivery_orders DROP COLUMN {$col}");
            }
        }
        if (!$this->hasColumn('delivery_orders', 'transaction_id') && $this->hasTable('transactions')) {
            $this->db->query('ALTER TABLE delivery_orders ADD COLUMN transaction_id INT REFERENCES transactions(id) ON DELETE SET NULL');
        }

        $this->dropCheckConstraintsOnColumn('inventory_logs', 'adjustment_type');
        $this->db->query("DELETE FROM inventory_logs WHERE adjustment_type IN ('hold', 'hold_release', 'delivery_out')");
        $this->db->query("ALTER TABLE inventory_logs ADD CHECK (adjustment_type IN ('restock', 'sale', 'void', 'damage', 'correction', 'return', 'initial', 'other'))");
        foreach (['held_change', 'held_before', 'held_after'] as $col) {
            if ($this->hasColumn('inventory_logs', $col)) {
                $this->db->query("ALTER TABLE inventory_logs DROP COLUMN {$col}");
            }
        }

        $this->db->query('ALTER TABLE inventory DROP CONSTRAINT IF EXISTS chk_inventory_held_lte_stock');
        $this->db->query('ALTER TABLE inventory DROP CONSTRAINT IF EXISTS chk_inventory_held_non_negative');
        if ($this->hasColumn('inventory', 'held_quantity')) {
            $this->db->query('ALTER TABLE inventory DROP COLUMN held_quantity');
        }

        $this->db->query('DROP TABLE IF EXISTS customers CASCADE');
        $this->db->query('DROP TABLE IF EXISTS drivers CASCADE');

        $this->dropCheckConstraintsOnColumn('users', 'role');
        $this->db->query("UPDATE users SET role = 'cashier' WHERE role IN ('gudang', 'supir')");
        $this->db->query("ALTER TABLE users ALTER COLUMN role SET DEFAULT 'cashier'");
        $this->db->query("ALTER TABLE users ADD CHECK (role IN ('admin', 'cashier'))");
    }
}
