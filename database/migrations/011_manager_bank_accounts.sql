-- FR24–FR27: mỗi hóa đơn tham chiếu phiên bản tài khoản nhận tiền đã công bố.
CREATE TABLE manager_bank_accounts (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    manager_id INT NOT NULL,
    bank_id CHAR(6) NOT NULL,
    bank_account_no VARCHAR(19) NOT NULL,
    bank_account_name VARCHAR(100) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_manager_bank_version (manager_id, id),
    CONSTRAINT fk_manager_bank_user FOREIGN KEY (manager_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE invoices
    ADD COLUMN manager_bank_account_id INT NULL,
    ADD COLUMN legacy_bank_id VARCHAR(50) NULL,
    ADD COLUMN legacy_bank_account_no VARCHAR(50) NULL,
    ADD COLUMN legacy_bank_account_name VARCHAR(100) NULL,
    ADD CONSTRAINT fk_invoice_manager_bank FOREIGN KEY (manager_bank_account_id) REFERENCES manager_bank_accounts (id);

UPDATE invoices i
JOIN rooms r ON r.id = i.room_id
JOIN floors f ON f.id = r.floor_id
JOIN buildings b ON b.id = f.building_id
SET i.legacy_bank_id = b.bank_id,
    i.legacy_bank_account_no = b.bank_account_no,
    i.legacy_bank_account_name = b.bank_account_name
WHERE NULLIF(TRIM(b.bank_id), '') IS NOT NULL
  AND NULLIF(TRIM(b.bank_account_no), '') IS NOT NULL;
