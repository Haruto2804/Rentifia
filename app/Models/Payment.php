<?php

namespace App\Model;

use DomainException;
use PDO;
use PDOException;
use Throwable;

require_once __DIR__ . '/Building.php';
require_once __DIR__ . '/Invoice.php';

final class Payment
{
    public const METHODS = [
        'CASH' => 'Tiền mặt',
        'BANK_TRANSFER' => 'Chuyển khoản xác nhận thủ công',
        'SEPAY' => 'Chuyển khoản qua SePay',
    ];

    public static function recordInternal(
        PDO $db,
        User $user,
        int $invoiceId,
        string $amountPaid,
        string $method,
        ?string $transactionRef = null,
        string $note = '',
        string $bankDestination = ''
    ): array {
        $method = strtoupper(trim($method));
        if (!isset(self::METHODS[$method]) || $method === 'SEPAY') {
            throw new DomainException('Hình thức thu tiền không hợp lệ.');
        }
        $amount = trim($amountPaid);
        if (!preg_match('/^[0-9]{1,16}(?:\.[0-9]{1,2})?$/D', $amount) || trim($amount, '0.') === '') {
            throw new DomainException('Số tiền thu phải lớn hơn 0.');
        }

        $txRef = trim($transactionRef ?? '');
        if (($method === 'BANK_TRANSFER' && $txRef === '') || mb_strlen($txRef, 'UTF-8') > 100) {
            throw new DomainException('Phiếu thu chuyển khoản cần mã giao dịch trên sao kê, tối đa 100 ký tự.');
        }
        $note = trim($note);
        if (mb_strlen($note, 'UTF-8') > 255) {
            throw new DomainException('Ghi chú phiếu thu tối đa 255 ký tự.');
        }

        $db->beginTransaction();
        try {
            $location = $db->prepare('SELECT r.building_id FROM invoices i JOIN rooms r ON r.id = i.room_id WHERE i.id = ?');
            $location->execute([$invoiceId]);
            $buildingId = (int) $location->fetchColumn();
            if ($buildingId <= 0 || !Building::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Không tìm thấy hóa đơn trong phạm vi quản lý.');
            }

            $invoice = self::lockInvoice($db, $invoiceId, $buildingId, $amount);

            $status = strtoupper($invoice['status'] ?? '');
            if (in_array($status, ['PAID', 'ROLLED_OVER', 'CANCELLED'], true)) {
                throw new DomainException('Hóa đơn không ở trạng thái có thể ghi nhận thu tiền.');
            }

            if ($invoice['new_remaining'] < 0) {
                throw new DomainException('Số tiền thu vượt quá dư nợ còn lại (' . Invoice::formatVnd($invoice['remaining']) . ').');
            }

            $role = strtolower($user->getRole());
            $ownerTransfer = $method === 'BANK_TRANSFER' && Invoice::usesOwnerBankAccount($invoice);
            if ($ownerTransfer) {
                if ($role !== 'admin' || empty($invoice['owner_bank_id']) || $bankDestination !== '') {
                    throw new DomainException('Admin xác nhận chuyển khoản vào tài khoản chủ trọ đã công bố trên hóa đơn.');
                }
                $managerId = null;
            } elseif ($method === 'BANK_TRANSFER') {
                $hasPreviousAccount = Invoice::hasDifferentPreviousBankAccount($invoice);
                $destinations = $hasPreviousAccount ? ['MANAGER', 'PREVIOUS'] : ['', 'MANAGER'];
                if (!in_array($bankDestination, $destinations, true)) {
                    throw new DomainException('Chọn tài khoản thực nhận theo sao kê cho khoản chuyển này.');
                }
                $managerId = $bankDestination === 'PREVIOUS' ? null : $invoice['bank_manager_id'];
            } else {
                $managerId = $role === 'manager' ? $user->getId() : null;
            }
            $recipientRole = $managerId !== null ? 'MANAGER' : ($method === 'CASH' || $ownerTransfer ? 'OWNER' : null);
            $receipt = self::saveReceipt($db, $invoice, [
                'amount_paid' => $amount,
                'payment_method' => $method,
                'transaction_ref' => $txRef === '' ? null : $txRef,
                'confirmed_by' => $user->getId(),
                'paid_at' => null,
                'note' => $note === '' ? null : $note,
                'collection_building_id' => $buildingId,
                'recipient_role' => $recipientRole,
                'recipient_manager_id' => $managerId,
            ]);
            $db->commit();
            return $receipt;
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

    /** Gọi trong cùng giao dịch lưu báo có SePay. */
    public static function recordSePay(PDO $db, array $match, array $transfer, string $bankId, array $accounts): int
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('SePay receipts require a transaction.');
        }
        $amount = (string) $transfer['amount'];
        $invoice = self::lockInvoice($db, (int) $match['id'], (int) $match['building_id'], $amount);
        if (!Invoice::usesOwnerBankAccount($invoice) || $invoice['owner_bank_id'] !== $bankId
            || !in_array($invoice['owner_bank_account_no'], $accounts, true)) {
            throw new DomainException('Tài khoản nhận không khớp với tài khoản chủ trọ trên hóa đơn.');
        }
        if ($transfer['bank_reference'] === '') {
            throw new DomainException('Báo có thiếu mã giao dịch ngân hàng.');
        }

        $existing = $db->prepare('SELECT id, invoice_id, amount_paid, payment_method, recipient_role
            FROM payments WHERE transaction_ref = ? FOR UPDATE');
        $existing->execute([$transfer['bank_reference']]);
        $payment = $existing->fetch();
        if ($payment) {
            if ((int) $payment['invoice_id'] === (int) $invoice['id'] && $payment['recipient_role'] === 'OWNER'
                && in_array($payment['payment_method'], ['BANK_TRANSFER', 'SEPAY'], true)
                && $payment['amount_paid'] === $amount . '.00') {
                return (int) $payment['id'];
            }
            throw new DomainException('Mã giao dịch ngân hàng đã dùng cho phiếu thu khác.');
        }
        if (!in_array($invoice['status'], ['UNPAID', 'PARTIAL', 'OVERDUE'], true)) {
            throw new DomainException('Hóa đơn đã đóng hoặc đã chuyển nợ sang kỳ khác.');
        }
        if ($invoice['new_remaining'] !== '0.00') {
            throw new DomainException('Số tiền nhận khác số còn phải thu ' . Invoice::formatVnd($invoice['remaining']) . '.');
        }

        return self::saveReceipt($db, $invoice, [
            'amount_paid' => $amount,
            'payment_method' => 'SEPAY',
            'transaction_ref' => $transfer['bank_reference'],
            'confirmed_by' => null,
            'paid_at' => $transfer['transaction_at'],
            'note' => 'Tự động đối soát từ báo có SePay.',
            'collection_building_id' => (int) $match['building_id'],
            'recipient_role' => 'OWNER',
            'recipient_manager_id' => null,
        ])['payment_id'];
    }

    private static function lockInvoice(PDO $db, int $invoiceId, int $buildingId, string $amount): array
    {
        $stmt = $db->prepare('SELECT i.id, i.status, i.uses_owner_bank, i.owner_bank_id, i.owner_bank_account_no,
                i.manager_bank_account_id, i.legacy_bank_id, i.legacy_bank_account_no,
                receiving.manager_id AS bank_manager_id, receiving.bank_id, receiving.bank_account_no,
                GREATEST(0, COALESCE(i.total_amount, 0) - COALESCE(i.paid_amount, 0)) AS remaining,
                COALESCE(i.paid_amount, 0) + CAST(? AS DECIMAL(18,2)) AS new_paid,
                COALESCE(i.total_amount, 0) - COALESCE(i.paid_amount, 0) - CAST(? AS DECIMAL(18,2)) AS new_remaining
            FROM invoices i
            JOIN rooms r ON r.id = i.room_id
            LEFT JOIN manager_bank_accounts receiving ON receiving.id = i.manager_bank_account_id
            WHERE i.id = ? AND r.building_id = ?
            FOR UPDATE OF i');
        $stmt->execute([$amount, $amount, $invoiceId, $buildingId]);
        $invoice = $stmt->fetch();
        if (!$invoice) {
            throw new DomainException('Không tìm thấy hóa đơn trong phạm vi quản lý.');
        }
        return $invoice;
    }

    private static function saveReceipt(PDO $db, array $invoice, array $receipt): array
    {
        $receiptCode = 'PT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
        $insert = $db->prepare('INSERT INTO payments (
                receipt_code, invoice_id, amount_paid, payment_method, transaction_ref, confirmed_by, paid_at, note,
                collection_building_id, recipient_role, recipient_manager_id
            ) VALUES (
                :receipt_code, :invoice_id, :amount_paid, :payment_method, :transaction_ref, :confirmed_by,
                COALESCE(:paid_at, NOW()), :note, :collection_building_id, :recipient_role, :recipient_manager_id
            )');
        $insert->execute($receipt + ['receipt_code' => $receiptCode, 'invoice_id' => $invoice['id']]);
        $paymentId = (int) $db->lastInsertId();
        $newStatus = $invoice['new_remaining'] == 0 ? 'PAID' : 'PARTIAL';
        $update = $db->prepare('UPDATE invoices SET paid_amount = :paid_amount, status = :status WHERE id = :id');
        $update->execute(['paid_amount' => $invoice['new_paid'], 'status' => $newStatus, 'id' => $invoice['id']]);

        return [
            'payment_id' => $paymentId,
            'receipt_code' => $receiptCode,
            'paid_amount' => $invoice['new_paid'],
            'remaining' => $invoice['new_remaining'],
            'status' => $newStatus,
        ];
    }
}
