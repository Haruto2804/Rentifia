-- FR24–FR27: gắn tài khoản Manager cho hóa đơn còn nợ chưa có người nhận theo tài khoản quản lý.
UPDATE invoices i
JOIN rooms r ON r.id = i.room_id
JOIN buildings b ON b.id = r.building_id
JOIN (
    SELECT manager_id, MAX(id) AS account_id
    FROM manager_bank_accounts
    GROUP BY manager_id
) receiving ON receiving.manager_id = b.manager_id
SET i.manager_bank_account_id = receiving.account_id
WHERE i.manager_bank_account_id IS NULL
  AND i.carried_to_invoice_id IS NULL
  AND i.status IN ('UNPAID', 'PARTIAL', 'OVERDUE')
  AND i.total_amount > COALESCE(i.paid_amount, 0);
