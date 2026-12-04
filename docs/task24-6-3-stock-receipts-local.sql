-- FOURTECH Task 24.6.3: local test schema only.
-- Verify connection is local MySQL, never iNET.
-- Types, nullability and ENUM follow the ERD. AUTO_INCREMENT, unique
-- public_id, default draft and explicit foreign keys are local proposals.
-- No stock movements, inventory balance updates or IMEI allocation.
USE fourtech_admin_test;

CREATE TABLE IF NOT EXISTS fourtech_admin_test.stock_receipts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    public_id CHAR(36) NOT NULL,
    warehouse_id BIGINT UNSIGNED NOT NULL,
    supplier_id BIGINT UNSIGNED NULL,
    status ENUM('draft','submitted','approved','rejected') NOT NULL DEFAULT 'draft',
    approved_by BIGINT UNSIGNED NULL,
    approved_at DATETIME(6) NULL,
    reference VARCHAR(100) NULL,
    created_at DATETIME(6) NOT NULL,
    updated_at DATETIME(6) NOT NULL,
    deleted_at DATETIME(6) NULL,
    created_by BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    UNIQUE KEY uq_stock_receipt_public_id (public_id),
    FOREIGN KEY (warehouse_id) REFERENCES fourtech_admin_test.warehouses(id),
    FOREIGN KEY (supplier_id) REFERENCES fourtech_admin_test.suppliers(id),
    FOREIGN KEY (approved_by) REFERENCES fourtech_admin_test.users(id),
    FOREIGN KEY (created_by) REFERENCES fourtech_admin_test.users(id),
    FOREIGN KEY (updated_by) REFERENCES fourtech_admin_test.users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fourtech_admin_test.stock_receipt_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    receipt_id BIGINT UNSIGNED NOT NULL,
    variant_id BIGINT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    unit_cost DECIMAL(15,2) NOT NULL,
    created_at DATETIME(6) NOT NULL,
    updated_at DATETIME(6) NOT NULL,
    deleted_at DATETIME(6) NULL,
    created_by BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    FOREIGN KEY (receipt_id) REFERENCES fourtech_admin_test.stock_receipts(id),
    FOREIGN KEY (variant_id) REFERENCES fourtech_admin_test.product_variants(id),
    FOREIGN KEY (created_by) REFERENCES fourtech_admin_test.users(id),
    FOREIGN KEY (updated_by) REFERENCES fourtech_admin_test.users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
