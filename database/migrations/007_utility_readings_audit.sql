-- FR19-FR23 / BR14, BR16: Chốt và hiệu chỉnh chỉ số điện nước theo kỳ (mỗi hợp đồng 1 bản chốt/kỳ).
ALTER TABLE utility_readings
    ADD COLUMN adjusted_by INT NULL AFTER recorded_at,
    ADD COLUMN adjusted_at DATETIME NULL AFTER adjusted_by,
    ADD COLUMN adjustment_reason VARCHAR(255) COLLATE utf8mb4_unicode_ci NULL AFTER adjusted_at,
    ADD UNIQUE KEY uq_utility_contract_period (contract_id, billing_year, billing_month),
    ADD KEY fk_utility_readings_adjuster (adjusted_by),
    ADD CONSTRAINT fk_utility_readings_adjuster FOREIGN KEY (adjusted_by) REFERENCES users (id);
