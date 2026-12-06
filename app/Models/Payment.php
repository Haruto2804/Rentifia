<?php

namespace App\Model;

use DomainException;
use PDO;
use PDOException;
use Throwable;

require_once __DIR__ . '/Building.php';

final class Payment
{
    public const METHODS = [
        'CASH' => 'Tiền mặt',
        'BANK_TRANSFER' => 'Chuyển khoản xác nhận thủ công',
    ];

    public static function recordInternal(
        PDO $db,
        User $user,
        int $invoiceId,
        string $amountPaid,
        string $method,
        ?string $transactionRef = null,
        string $note = ''
    ): array {
        $method = strtoupper(trim($method));
        if (!isset(self::METHODS[$method])) {
            throw new DomainException('Hình thức thu tiền không hợp lệ.');
        }
        $amount = round((float) $amountPaid, 2);
        if ($amount <= 0) {
            throw new DomainException('Số tiền thu phải lớn hơn 0.');
        }

        $txRef = $transactionRef !== null ? trim($transactionRef) : null;
        if ($txRef === '') {
            $txRef = null;
        }

        $db->beginTransaction();
        try {
            $stmt = $db->prepare('SELECT i.*, r.building_id
                FROM invoices i
                JOIN rooms r ON r.id = i.room_id
                WHERE i.id = :id
                FOR UPDATE OF i');
            $stmt->execute(['id' => $invoiceId]);
            $invoice = $stmt->fetch();
            if (!$invoice || !Building::visible($db, $user, (int) $invoice['building_id'])) {
                throw new DomainException('Không tìm thấy hóa đơn trong phạm vi quản lý.');
            }

            $status = strtoupper($invoice['status'] ?? '');
            if (in_array($status, ['PAID', 'ROLLED_OVER', 'CANCELLED'], true)) {
                throw new DomainException('Hóa đơn không ở trạng thái có thể ghi nhận thu tiền.');
            }

            $total = round((float) $invoice['total_amount'], 2);
            $paid = round((float) ($invoice['paid_amount'] ?? 0), 2);
            $remaining = round(max(0.0, $total - $paid), 2);
            if ($amount > $remaining + 0.001) {
                throw new DomainException('Số tiền thu vượt quá dư nợ còn lại (' . number_format($remaining, 0, ',', '.') . ' đ).');
            }

            $receiptCode = 'PT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
            $insert = $db->prepare('INSERT INTO payments (
                    receipt_code, invoice_id, amount_paid, payment_method, transaction_ref, confirmed_by, paid_at, note
                ) VALUES (
                    :receipt_code, :invoice_id, :amount_paid, :payment_method, :transaction_ref, :confirmed_by, NOW(), :note
                )');
            $insert->execute([
                'receipt_code' => $receiptCode,
                'invoice_id' => $invoiceId,
                'amount_paid' => number_format($amount, 2, '.', ''),
                'payment_method' => $method,
                'transaction_ref' => $txRef,
                'confirmed_by' => $user->getId(),
                'note' => trim($note) === '' ? null : trim($note),
            ]);
            $paymentId = (int) $db->lastInsertId();

            $newPaid = round($paid + $amount, 2);
            $newRemaining = round(max(0.0, $total - $newPaid), 2);
            $newStatus = $newRemaining <= 0.001 ? 'PAID' : 'PARTIAL';

            $upd = $db->prepare('UPDATE invoices SET paid_amount = :paid_amount, status = :status WHERE id = :id');
            $upd->execute([
                'paid_amount' => number_format($newPaid, 2, '.', ''),
                'status' => $newStatus,
                'id' => $invoiceId,
            ]);

            $db->commit();
            return [
                'payment_id' => $paymentId,
                'receipt_code' => $receiptCode,
                'paid_amount' => number_format($newPaid, 2, '.', ''),
                'remaining' => number_format($newRemaining, 2, '.', ''),
                'status' => $newStatus,
            ];
        } catch (PDOException $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ((int) ($failure->errorInfo[1] ?? 0) === 1062) {
                throw new DomainException('Mã giao dịch hoặc mã phiếu thu đã tồn tại.', 0, $failure);
            }
            throw $failure;
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }
}
