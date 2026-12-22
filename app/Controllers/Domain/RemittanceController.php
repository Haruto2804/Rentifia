<?php

// Theo dõi khoản đã thu, đã nộp và còn phải chuyển giữa quản lý và chủ trọ.

namespace App\Controllers\Domain;

use App\Model\User;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDO;
use PDOException;
use Throwable;

require_once __DIR__ . '/BuildingController.php';

final class RemittanceController
{
    public const STATUSES = [
        'PENDING' => 'Chờ xác nhận',
        'CONFIRMED' => 'Đã xác nhận',
        'REJECTED' => 'Từ chối',
    ];
    public const PAGE_SIZE = 30;

    // Tổng hợp số dư theo quyền và tòa nhà từ phiếu thu cùng các khoản nộp.
    public static function balances(PDO $db, User $user, ?int $buildingId = null): array
    {
        $managerId = self::managerScope($user);
        [$receiptsScope, $receiptsParams] = self::scope('collection_building_id', 'recipient_manager_id', $buildingId, $managerId);
        [$remittancesScope, $remittancesParams] = self::scope('building_id', 'manager_id', $buildingId, $managerId);
        $query = $db->prepare("WITH receipts AS (
            SELECT collection_building_id AS building_id, recipient_manager_id AS manager_id, SUM(amount_paid) AS collected
            FROM payments WHERE recipient_role = 'MANAGER'$receiptsScope
            GROUP BY collection_building_id, recipient_manager_id
        ), transfers AS (
            SELECT building_id, manager_id,
                SUM(CASE WHEN status = 'PENDING' THEN amount ELSE 0 END) AS pending,
                SUM(CASE WHEN status = 'CONFIRMED' THEN amount ELSE 0 END) AS confirmed
            FROM manager_remittances WHERE status <> 'REJECTED'$remittancesScope
            GROUP BY building_id, manager_id
        ), balances AS (
            SELECT receipts.building_id, receipts.manager_id, receipts.collected,
                COALESCE(transfers.pending, 0) AS pending,
                COALESCE(transfers.confirmed, 0) AS confirmed,
                receipts.collected - COALESCE(transfers.pending, 0) - COALESCE(transfers.confirmed, 0) AS available
            FROM receipts LEFT JOIN transfers ON transfers.building_id = receipts.building_id AND transfers.manager_id = receipts.manager_id
        ) SELECT balances.*, b.name AS building_name, b.bank_id, b.bank_account_no, b.bank_account_name,
                u.username AS manager_name, SUM(balances.collected) OVER () AS total_collected,
                SUM(balances.pending) OVER () AS total_pending, SUM(balances.confirmed) OVER () AS total_confirmed,
                SUM(balances.available) OVER () AS total_available
            FROM balances JOIN buildings b ON b.id = balances.building_id JOIN users u ON u.id = balances.manager_id
            ORDER BY b.name, u.username, b.id");
        $query->execute(array_merge($receiptsParams, $remittancesParams));
        return $query->fetchAll();
    }

    // Đọc lịch sử báo nộp theo trang và đúng phạm vi được phép xem.
    public static function history(PDO $db, User $user, ?int $buildingId, int $page): array
    {
        [$scope, $params] = self::scope('m.building_id', 'm.manager_id', $buildingId, self::managerScope($user));
        $query = $db->prepare("SELECT m.*, b.name AS building_name, sender.username AS manager_name, reviewer.username AS reviewer_name
            FROM manager_remittances m JOIN buildings b ON b.id = m.building_id
            JOIN users sender ON sender.id = m.manager_id LEFT JOIN users reviewer ON reviewer.id = m.reviewed_by
            WHERE 1 = 1$scope ORDER BY (m.status = 'PENDING') DESC, m.id DESC" . self::pageLimit($page));
        $query->execute($params);
        return $query->fetchAll();
    }

    // Đọc các phiếu thu liên quan đến khoản tiền quản lý đang giữ.
    public static function receipts(PDO $db, User $user, ?int $buildingId, int $page): array
    {
        [$scope, $params] = self::scope('b.id', 'p.recipient_manager_id', $buildingId, self::managerScope($user));
        $query = $db->prepare("SELECT p.receipt_code, p.amount_paid, p.payment_method, p.transaction_ref, p.paid_at,
                p.recipient_role, holder.username AS manager_name, i.invoice_code, b.name AS building_name
            FROM payments p JOIN invoices i ON i.id = p.invoice_id JOIN rooms r ON r.id = i.room_id
            JOIN buildings b ON b.id = COALESCE(p.collection_building_id, r.building_id)
            LEFT JOIN users holder ON holder.id = p.recipient_manager_id
            WHERE 1 = 1$scope ORDER BY p.paid_at DESC, p.id DESC" . self::pageLimit($page));
        $query->execute($params);
        return $query->fetchAll();
    }

    // Cho chủ trọ đối chiếu các khoản đã ghi nhận trực tiếp vào bên nhận chủ trọ.
    public static function ownerReceipts(PDO $db, User $owner, ?int $buildingId = null): array
    {
        if (self::managerScope($owner) !== null) {
            throw new DomainException('Mục tổng hợp này dành cho chủ trọ.');
        }
        $filter = $buildingId === null ? '' : ' AND COALESCE(p.collection_building_id, r.building_id) = ?';
        $query = $db->prepare("SELECT COALESCE(SUM(CASE WHEN p.recipient_role = 'OWNER' THEN p.amount_paid END), 0) AS direct,
                COALESCE(SUM(CASE WHEN p.recipient_role IS NULL THEN p.amount_paid END), 0) AS unclassified
            FROM payments p JOIN invoices i ON i.id = p.invoice_id JOIN rooms r ON r.id = i.room_id
            WHERE (p.recipient_role IS NULL OR p.recipient_role = 'OWNER')$filter");
        $query->execute($buildingId === null ? [] : [$buildingId]);
        return $query->fetch();
    }

    // Định danh tài khoản nhận dựa trên thông tin gửi trong biểu mẫu nộp tiền.
    public static function destinationKey(array $destination): string
    {
        return hash('sha256', implode("\n", [$destination['bank_id'], $destination['bank_account_no'], $destination['bank_account_name']]));
    }

    // Khóa dữ liệu liên quan trước khi kiểm tra tiền còn phải nộp và tạo báo nộp.
    public static function submit(PDO $db, User $manager, int $buildingId, array $input): void
    {
        $managerId = self::managerScope($manager);
        if ($managerId === null) {
            throw new DomainException('Quản lý lập báo chuyển tiền của chính mình.');
        }
        if (!preg_match('/^[0-9]{1,16}(?:\.[0-9]{1,2})?$/D', $input['amount']) || trim($input['amount'], '0.') === '') {
            throw new DomainException('Nhập số tiền chuyển lớn hơn 0, tối đa 2 chữ số thập phân.');
        }
        if ($input['transaction_ref'] === '' || mb_strlen($input['transaction_ref'], 'UTF-8') > 100) {
            throw new DomainException('Nhập mã giao dịch trên sao kê, tối đa 100 ký tự.');
        }
        $timezone = new DateTimeZone('Asia/Ho_Chi_Minh');
        $date = preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $input['transfer_date'])
            ? DateTimeImmutable::createFromFormat('!Y-m-d', $input['transfer_date'], $timezone) : false;
        if (!$date || $date->format('Y-m-d') !== $input['transfer_date'] || $date > new DateTimeImmutable('today', $timezone)) {
            throw new DomainException('Chọn ngày giao dịch thực tế, chậm nhất là hôm nay.');
        }
        if (mb_strlen($input['note'], 'UTF-8') > 255) {
            throw new DomainException('Ghi chú tối đa 255 ký tự.');
        }

        $db->beginTransaction();
        try {
            // Khóa cùng tòa nhà với luồng ghi phiếu thu để đồng bộ số tiền còn được lập báo chuyển.
            $lock = $db->prepare('SELECT b.bank_id, b.bank_account_no, b.bank_account_name FROM buildings b
                WHERE b.id = ? AND EXISTS (SELECT 1 FROM payments p WHERE p.collection_building_id = b.id
                    AND p.recipient_manager_id = ?) FOR UPDATE OF b');
            $lock->execute([$buildingId, $managerId]);
            $ownerAccount = $lock->fetch();
            if (!$ownerAccount) {
                throw new DomainException('Bạn chưa có khoản thu được ghi nhận cho tòa nhà này.');
            }
            if (!BuildingController::hasOwnerBankAccount($ownerAccount)) {
                throw new DomainException('Chủ trọ cần điền đủ tài khoản nhận tiền trong cấu hình tòa nhà.');
            }
            if (!hash_equals(self::destinationKey($ownerAccount), $input['destination_key'])) {
                throw new DomainException('Tài khoản nhận của chủ trọ đã đổi. Đối chiếu sao kê và tài khoản hiện tại trước khi lưu.');
            }
            $balance = self::balances($db, $manager, $buildingId)[0];
            $check = $db->prepare('SELECT CAST(? AS DECIMAL(18,2)) <= CAST(? AS DECIMAL(32,2))');
            $check->execute([$input['amount'], $balance['available']]);
            if (!$check->fetchColumn()) {
                throw new DomainException('Số tiền vượt quá khoản còn phải chuyển của tòa nhà.');
            }
            $insert = $db->prepare('INSERT INTO manager_remittances
                (building_id, manager_id, amount, transaction_ref, transfer_date, owner_bank_id, owner_bank_account_no,
                    owner_bank_account_name, manager_note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $insert->execute([$buildingId, $managerId, $input['amount'], $input['transaction_ref'], $input['transfer_date'],
                $ownerAccount['bank_id'], $ownerAccount['bank_account_no'], $ownerAccount['bank_account_name'], $input['note'] ?: null]);
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ($error instanceof PDOException && (int) ($error->errorInfo[1] ?? 0) === 1062) {
                throw new DomainException('Mã giao dịch này đã có khoản nộp đang chờ hoặc đã được xác nhận.');
            }
            throw $error;
        }
    }

    // Kiểm tra vai trò chủ trọ và trạng thái chờ trước khi duyệt hoặc từ chối.
    public static function review(PDO $db, User $owner, int $remittanceId, string $decision, string $note): void
    {
        if (self::managerScope($owner) !== null || !in_array($decision, ['CONFIRMED', 'REJECTED'], true)) {
            throw new DomainException('Thao tác đối soát dành cho chủ trọ.');
        }
        if (($decision === 'REJECTED' && $note === '') || mb_strlen($note, 'UTF-8') > 255) {
            throw new DomainException('Nhập lý do khi từ chối, tối đa 255 ký tự.');
        }
        $update = $db->prepare("UPDATE manager_remittances SET status = ?, review_note = ?, reviewed_by = ?, reviewed_at = NOW()
            WHERE id = ? AND status = 'PENDING' AND manager_id <> ?");
        $update->execute([$decision, $note === '' ? null : $note, $owner->getId(), $remittanceId, $owner->getId()]);
        if ($update->rowCount() !== 1) {
            throw new DomainException('Khoản nộp đã được xử lý hoặc nằm ngoài quyền xác nhận của bạn.');
        }
    }

    // Manager chỉ thấy dữ liệu của mình. Admin có thể đọc theo tòa hoặc toàn bộ.
    private static function managerScope(User $user): ?int
    {
        return match (strtolower($user->getRole())) {
            'admin' => null,
            'manager' => (int) $user->getId(),
            default => throw new DomainException('Bạn không có quyền truy cập sổ đối soát.'),
        };
    }

    // Dựng điều kiện SQL cho bộ lọc tòa nhà và quản lý đã xác định.
    private static function scope(string $buildingColumn, string $managerColumn, ?int $buildingId, ?int $managerId): array
    {
        $sql = '';
        $params = [];
        if ($buildingId !== null) {
            $sql .= " AND $buildingColumn = ?";
            $params[] = $buildingId;
        }
        if ($managerId !== null) {
            $sql .= " AND $managerColumn = ?";
            $params[] = $managerId;
        }
        return [$sql, $params];
    }

    // Tính giới hạn và độ dời từ số trang để danh sách tải theo từng phần.
    private static function pageLimit(int $page): string
    {
        $limit = self::PAGE_SIZE + 1;
        $offset = ($page - 1) * self::PAGE_SIZE;
        return " LIMIT $limit OFFSET $offset";
    }
}
