-- FR24-FR26 / BR15-BR17, BR19: Chống phát hành trùng kỳ, chuyển nợ 1 đích và lưu dấu phát hành.
ALTER TABLE invoices
    ADD COLUMN carried_to_invoice_id INT NULL AFTER due_date,
    ADD COLUMN issued_by INT NULL AFTER carried_to_invoice_id,
    ADD COLUMN issued_at DATETIME NULL AFTER issued_by,
    ADD UNIQUE KEY uq_invoices_contract_period (contract_id, billing_year, billing_month),
    ADD KEY fk_invoices_carried_to (carried_to_invoice_id),
    ADD KEY fk_invoices_issuer (issued_by),
    ADD CONSTRAINT fk_invoices_carried_to FOREIGN KEY (carried_to_invoice_id) REFERENCES invoices (id),
    ADD CONSTRAINT fk_invoices_issuer FOREIGN KEY (issued_by) REFERENCES users (id);
