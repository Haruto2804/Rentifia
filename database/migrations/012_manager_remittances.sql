-- FR27 / BR19–BR21: lưu người giữ tiền từ phiếu thu và xác nhận khoản nộp chủ trọ.
ALTER TABLE payments
    ADD COLUMN collection_building_id INT NULL,
    ADD COLUMN recipient_role ENUM('MANAGER', 'OWNER') NULL,
    ADD COLUMN recipient_manager_id INT NULL,
    ADD KEY ix_payment_manager_funds (recipient_manager_id, collection_building_id),
    ADD KEY ix_payment_collection_building (collection_building_id, recipient_manager_id),
    ADD CONSTRAINT fk_payment_collection_building FOREIGN KEY (collection_building_id) REFERENCES buildings (id),
    ADD CONSTRAINT fk_payment_recipient_manager FOREIGN KEY (recipient_manager_id) REFERENCES users (id),
    ADD CONSTRAINT chk_payment_recipient CHECK (
        (recipient_role IS NULL AND recipient_manager_id IS NULL)
        OR (recipient_role IS NOT NULL AND collection_building_id IS NOT NULL AND (
            (recipient_role = 'OWNER' AND recipient_manager_id IS NULL)
            OR (recipient_role = 'MANAGER' AND recipient_manager_id IS NOT NULL)
        ))
    );

CREATE TABLE manager_remittances (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    building_id INT NOT NULL,
    manager_id INT NOT NULL,
    amount DECIMAL(18,2) NOT NULL,
    transaction_ref VARCHAR(100) NOT NULL,
    transfer_date DATE NOT NULL,
    owner_bank_id VARCHAR(50) NOT NULL,
    owner_bank_account_no VARCHAR(50) NOT NULL,
    owner_bank_account_name VARCHAR(100) NULL,
    status ENUM('PENDING', 'CONFIRMED', 'REJECTED') NOT NULL DEFAULT 'PENDING',
    manager_note VARCHAR(255) NULL,
    review_note VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME NULL,
    reviewed_by INT NULL,
    reserved_transaction_ref VARCHAR(100) GENERATED ALWAYS AS (
        CASE WHEN status = 'REJECTED' THEN NULL ELSE transaction_ref END
    ) STORED,
    UNIQUE KEY uq_remittance_transaction (reserved_transaction_ref),
    KEY ix_remittance_manager_building (manager_id, building_id, status),
    CONSTRAINT chk_remittance_positive_amount CHECK (amount > 0),
    CONSTRAINT fk_remittance_building FOREIGN KEY (building_id) REFERENCES buildings (id),
    CONSTRAINT fk_remittance_manager FOREIGN KEY (manager_id) REFERENCES users (id),
    CONSTRAINT fk_remittance_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
