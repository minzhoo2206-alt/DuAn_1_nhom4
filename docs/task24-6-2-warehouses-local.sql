-- FOURTECH Task 24.6.2: local test schema only.
-- Not a production migration. Verify the target is the local MySQL server.
-- Column names, types and nullability follow the team's ERD.
-- AUTO_INCREMENT, unique code and explicit FK constraints are local proposals.
USE fourtech_admin_test;

CREATE TABLE IF NOT EXISTS fourtech_admin_test.warehouses (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(40) NOT NULL,
    name VARCHAR(150) NOT NULL,
    address VARCHAR(255) NOT NULL,
    created_at DATETIME(6) NOT NULL,
    updated_at DATETIME(6) NOT NULL,
    deleted_at DATETIME(6) NULL,
    created_by BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    UNIQUE KEY uq_warehouse_code (code),
    FOREIGN KEY (created_by) REFERENCES fourtech_admin_test.users(id),
    FOREIGN KEY (updated_by) REFERENCES fourtech_admin_test.users(id)
) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;

DESCRIBE fourtech_admin_test.warehouses;
