-- FR27-FR29 / BR19-BR21: Ràng buộc tham chiếu giao dịch thanh toán và nhật ký xử lý phản ánh.
ALTER TABLE payments
    ADD UNIQUE KEY uq_payments_tx_ref (transaction_ref);

ALTER TABLE feedbacks
    ADD COLUMN handled_by INT NULL AFTER manager_reply,
    ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER handled_by,
    ADD COLUMN updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP AFTER created_at,
    ADD KEY fk_feedbacks_handler (handled_by),
    ADD CONSTRAINT fk_feedbacks_handler FOREIGN KEY (handled_by) REFERENCES users (id);
