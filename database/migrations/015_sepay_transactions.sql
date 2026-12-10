-- FR27 / BR19–BR21: lưu báo có một lần và liên kết với phiếu thu khi tự đối soát.
CREATE TABLE sepay_transactions (
    sepay_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    gateway VARCHAR(64) NOT NULL,
    account_number VARCHAR(64) NOT NULL,
    sub_account VARCHAR(64) NOT NULL,
    transaction_at DATETIME NOT NULL,
    amount DECIMAL(18,2) NOT NULL,
    bank_reference VARCHAR(100) NOT NULL,
    content TEXT NOT NULL,
    invoice_id INT NULL,
    payment_id INT NULL,
    review_reason VARCHAR(255) NULL,
    received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_sepay_received (received_at, sepay_id),
    CONSTRAINT fk_sepay_invoice FOREIGN KEY (invoice_id) REFERENCES invoices (id),
    CONSTRAINT fk_sepay_payment FOREIGN KEY (payment_id) REFERENCES payments (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
