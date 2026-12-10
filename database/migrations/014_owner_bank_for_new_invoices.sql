-- FR24–FR27: lưu tài khoản chủ trọ tại thời điểm hóa đơn có thông tin nhận tiền.
ALTER TABLE invoices
    ADD COLUMN uses_owner_bank TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN owner_bank_id CHAR(6) NULL,
    ADD COLUMN owner_bank_account_no VARCHAR(19) NULL,
    ADD COLUMN owner_bank_account_name VARCHAR(100) NULL;
