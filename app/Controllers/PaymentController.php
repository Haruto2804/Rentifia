<?php

require_once __DIR__ . '/../Core/format.php';
require_once __DIR__ . '/../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Core/Config.php';
require_once __DIR__ . '/../Core/Form.php';
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/BuildingController.php';
require_once __DIR__ . '/InvoiceController.php';

final class PaymentController
{
    // Đọc số tiền và phương thức từ POST, sau đó để Payment kiểm tra công nợ và lập phiếu.
    public static function recordPayment(array $post): void
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        if (!Form::hasValidToken($post)) {
            http_response_code(403);
            echo 'Phiên biểu mẫu đã hết hiệu lực.';
            return;
        }

        $invoiceId = Form::id($post['invoice_id'] ?? null);
        $amount = Form::text($post, 'amount_paid');
        $method = Form::text($post, 'payment_method') ?: 'CASH';
        $txRef = Form::text($post, 'transaction_ref');
        $note = Form::text($post, 'note');
        $bankDestination = Form::text($post, 'bank_destination');
        if ($invoiceId === null || !preg_match('/^[0-9]{1,16}(?:\.[0-9]{1,2})?$/D', $amount)) {
            $_SESSION['invoice_error'] = 'Số tiền thu hoặc mã hóa đơn không hợp lệ.';
            header('Location: ' . Config::url('/manager/invoices/show.php?id=' . ($invoiceId ?? 0)), true, 303);
            return;
        }

        try {
            $res = self::recordInternal(Database::getConnection(), $user, $invoiceId, $amount, $method, $txRef, $note, $bankDestination);
            $_SESSION['invoice_notice'] = "Đã lập phiếu thu {$res['receipt_code']}. Trạng thái hóa đơn: {$res['status']}.";
        } catch (DomainException $e) {
            $_SESSION['invoice_error'] = $e->getMessage();
        }
        header('Location: ' . Config::url('/manager/invoices/show.php?id=' . $invoiceId), true, 303);
    }

    public const METHODS = [
        'CASH' => 'Tiền mặt',
        'BANK_TRANSFER' => 'Chuyển khoản xác nhận thủ công',
        // Giữ nhãn để đọc lại phiếu thu cũ, không cho tạo mới bằng phương thức này.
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
        // Phiếu do nhân viên lập chỉ có tiền mặt hoặc chuyển khoản đối chiếu thủ công.
        $method = strtoupper(trim($method));
        if (!isset(self::METHODS[$method]) || $method === 'SEPAY') {
            throw new DomainException('Hình thức thu tiền không hợp lệ.');
        }
        $amount = trim($amountPaid);
        if (!preg_match('/^[0-9]{1,16}(?:\.[0-9]{1,2})?$/D', $amount) || trim($amount, '0.') === '') {
            throw new DomainException('Số tiền thu phải lớn hơn 0.');
        }

        $bankReference = trim($transactionRef ?? '');
        if (($method === 'BANK_TRANSFER' && $bankReference === '') || mb_strlen($bankReference, 'UTF-8') > 100) {
            throw new DomainException('Phiếu thu chuyển khoản cần mã giao dịch trên sao kê, tối đa 100 ký tự.');
        }
        $note = trim($note);
        if (mb_strlen($note, 'UTF-8') > 255) {
            throw new DomainException('Ghi chú phiếu thu tối đa 255 ký tự.');
        }

        $db->beginTransaction();
        try {
            // Invoice có room_id. Đi qua phòng để tìm tòa rồi kiểm tra quyền trước khi ghi phiếu.
            $location = $db->prepare('SELECT r.building_id FROM invoices i JOIN rooms r ON r.id = i.room_id WHERE i.id = ?');
            $location->execute([$invoiceId]);
            $buildingId = (int) $location->fetchColumn();
            if ($buildingId <= 0 || !BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Không tìm thấy hóa đơn trong phạm vi quản lý.');
            }

            // Khóa hóa đơn trước khi tính dư nợ để hai lượt thu không dùng chung số dư cũ.
            $invoice = self::lockInvoice($db, $invoiceId, $buildingId, $amount);

            $status = strtoupper($invoice['status'] ?? '');
            // Đã thanh toán, hủy hoặc dồn nợ sang kỳ sau đều không thể thu tiếp trên hóa đơn này.
            if (in_array($status, ['PAID', 'ROLLED_OVER', 'CANCELLED'], true)) {
                throw new DomainException('Hóa đơn không ở trạng thái có thể ghi nhận thu tiền.');
            }

            if ($invoice['new_remaining'] < 0) {
                throw new DomainException('Số tiền thu vượt quá dư nợ còn lại (' . formatVnd($invoice['remaining']) . ').');
            }

            $role = strtolower($user->getRole());
            // Xác định tiền chuyển vào tài khoản chủ, tài khoản quản lý hay tài khoản cũ theo hóa đơn.
            $ownerTransfer = $method === 'BANK_TRANSFER' && InvoiceController::usesOwnerBankAccount($invoice);
            if ($ownerTransfer) {
                if (!in_array($role, ['admin', 'manager'], true) || empty($invoice['owner_bank_id']) || empty($invoice['owner_bank_account_no']) || $bankDestination !== '') {
                    throw new DomainException('Kiểm tra tài khoản chủ trọ đã công bố trên hóa đơn trước khi xác nhận.');
                }
                $managerId = null;
            } elseif ($method === 'BANK_TRANSFER') {
                $hasPreviousAccount = InvoiceController::hasDifferentPreviousBankAccount($invoice);
                $destinations = $hasPreviousAccount ? ['MANAGER', 'PREVIOUS'] : ['', 'MANAGER'];
                if (!in_array($bankDestination, $destinations, true)) {
                    throw new DomainException('Chọn tài khoản thực nhận theo sao kê cho khoản chuyển này.');
                }
                $managerId = $bankDestination === 'PREVIOUS' ? null : $invoice['bank_manager_id'];
            } else {
                $managerId = $role === 'manager' ? $user->getId() : null;
            }
            // Phiếu thu lưu bên thực nhận để báo cáo phân biệt tiền chủ trọ và tiền quản lý đang giữ.
            $recipientRole = null;
            if ($managerId !== null) {
                $recipientRole = 'MANAGER';
            } elseif ($method === 'CASH' || $ownerTransfer) {
                $recipientRole = 'OWNER';
            }
            $receipt = self::saveReceipt($db, $invoice, [
                'amount_paid' => $amount,
                'payment_method' => $method,
                'transaction_ref' => $bankReference === '' ? null : $bankReference,
                'confirmed_by' => $user->getId(),
                'paid_at' => null,
                'note' => $note === '' ? null : $note,
                'collection_building_id' => $buildingId,
                'recipient_role' => $recipientRole,
                'recipient_manager_id' => $managerId,
            ]);
            // Phiếu thu và số đã trả trên hóa đơn chỉ có hiệu lực khi cả hai ghi thành công.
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

    // Khóa hàng hóa đơn và để MySQL tính dư nợ theo kiểu DECIMAL.
    private static function lockInvoice(PDO $db, int $invoiceId, int $buildingId, string $amount): array
    {
        $statement = $db->prepare('SELECT i.id, i.status, i.uses_owner_bank, i.owner_bank_id, i.owner_bank_account_no,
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
        $statement->execute([$amount, $amount, $invoiceId, $buildingId]);
        $invoice = $statement->fetch();
        if (!$invoice) {
            throw new DomainException('Không tìm thấy hóa đơn trong phạm vi quản lý.');
        }
        return $invoice;
    }

    // Thêm phiếu thu trước rồi cập nhật tổng đã trả và trạng thái của hóa đơn đang khóa.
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
        // Thu đủ là PAID. Lần thu còn dư nợ giữ trạng thái PARTIAL.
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
