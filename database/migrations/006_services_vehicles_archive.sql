-- FR10-FR12, FR17-FR18 / BR09-BR13: Dịch vụ tòa nhà, phương tiện và lưu trữ cư dân.
ALTER TABLE services
    ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER unit;

ALTER TABLE contract_services
    ADD UNIQUE KEY uq_contract_service (contract_id, service_id);

ALTER TABLE tenants
    ADD COLUMN is_archived TINYINT(1) NOT NULL DEFAULT 0 AFTER cccd_back_key,
    ADD COLUMN archived_at DATETIME NULL AFTER is_archived;

CREATE TABLE vehicles (
    id INT NOT NULL AUTO_INCREMENT,
    contract_id INT NOT NULL,
    tenant_id INT NOT NULL,
    vehicle_type VARCHAR(30) COLLATE utf8mb4_unicode_ci NOT NULL,
    license_plate VARCHAR(20) COLLATE utf8mb4_unicode_ci NOT NULL,
    brand_color VARCHAR(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY fk_vehicles_contract (contract_id),
    KEY fk_vehicles_tenant (tenant_id),
    CONSTRAINT fk_vehicles_contract FOREIGN KEY (contract_id) REFERENCES contracts (id),
    CONSTRAINT fk_vehicles_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
