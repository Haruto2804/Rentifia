-- FR05, FR13-FR16 / BR07, BR09, BR12: Vòng đời hợp đồng, thành viên và biên nhận cọc.
ALTER TABLE contracts
    ADD COLUMN terminated_at DATE NULL AFTER status,
    ADD COLUMN termination_note VARCHAR(255) NULL AFTER terminated_at,
    ADD COLUMN deposit_refund_amount DECIMAL(18,2) NULL AFTER termination_note,
    ADD COLUMN deposit_deduction_amount DECIMAL(18,2) NULL AFTER deposit_refund_amount;

ALTER TABLE contract_members
    ADD COLUMN joined_at DATE NULL AFTER tenant_id,
    ADD COLUMN left_at DATE NULL AFTER joined_at,
    ADD UNIQUE KEY uq_contract_member (contract_id, tenant_id);

CREATE TABLE contract_deposits (
    id INT NOT NULL AUTO_INCREMENT,
    contract_id INT NOT NULL,
    receipt_code VARCHAR(50) COLLATE utf8mb4_unicode_ci NOT NULL,
    amount DECIMAL(18,2) NOT NULL,
    payment_method VARCHAR(30) COLLATE utf8mb4_unicode_ci NOT NULL,
    transaction_ref VARCHAR(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    confirmed_by INT DEFAULT NULL,
    paid_at DATETIME NOT NULL,
    note VARCHAR(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_contract_deposits_code (receipt_code),
    KEY fk_contract_deposits_contract (contract_id),
    KEY fk_contract_deposits_confirmer (confirmed_by),
    CONSTRAINT fk_contract_deposits_contract FOREIGN KEY (contract_id) REFERENCES contracts (id),
    CONSTRAINT fk_contract_deposits_confirmer FOREIGN KEY (confirmed_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
