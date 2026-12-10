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
        if (!isset(self::METHODS[$method])) {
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

            $stmt = $db->prepare('SELECT i.status, i.uses_owner_bank, i.owner_bank_id,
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
            $receiptCode = 'PT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
            $insert = $db->prepare('INSERT INTO payments (
                    receipt_code, invoice_id, amount_paid, payment_method, transaction_ref, confirmed_by, paid_at, note,
                    collection_building_id, recipient_role, recipient_manager_id
                ) VALUES (
                    :receipt_code, :invoice_id, :amount_paid, :payment_method, :transaction_ref, :confirmed_by, NOW(), :note,
                    :collection_building_id, :recipient_role, :recipient_manager_id
                )');
            $insert->execute([
                'receipt_code' => $receiptCode,
                'invoice_id' => $invoiceId,
                'amount_paid' => $amount,
                'payment_method' => $method,
                'transaction_ref' => $txRef === '' ? null : $txRef,
                'confirmed_by' => $user->getId(),
                'note' => $note === '' ? null : $note,
                'collection_building_id' => $buildingId,
                'recipient_role' => $recipientRole,
                'recipient_manager_id' => $managerId,
            ]);
            $paymentId = (int) $db->lastInsertId();

            $newStatus = $invoice['new_remaining'] == 0 ? 'PAID' : 'PARTIAL';

            $upd = $db->prepare('UPDATE invoices SET paid_amount = :paid_amount, status = :status WHERE id = :id');
            $upd->execute([
                'paid_amount' => $invoice['new_paid'],
                'status' => $newStatus,
                'id' => $invoiceId,
            ]);

            $db->commit();
            return [
                'payment_id' => $paymentId,
                'receipt_code' => $receiptCode,
                'paid_amount' => $invoice['new_paid'],
                'remaining' => $invoice['new_remaining'],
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
