<?php

// Lưu các phiên bản tài khoản nhận của quản lý để các hóa đơn cũ vẫn đối chiếu được.

namespace App\Controllers\Domain;

use App\Model\User;
use DomainException;
use PDO;
use Throwable;

require_once __DIR__ . '/BuildingController.php';

final class ManagerBankAccountController
{
    // Lấy thông tin tài khoản đang dùng của đúng quản lý.
    public static function current(PDO $db, int $managerId): ?array
    {
        $select = $db->prepare('SELECT id, bank_id, bank_account_no, bank_account_name, created_at
            FROM manager_bank_accounts WHERE manager_id = ? ORDER BY id DESC LIMIT 1');
        $select->execute([$managerId]);
        return $select->fetch() ?: null;
    }

    // Kiểm tra vai trò trước khi lưu và bổ sung tài khoản cho các hóa đơn còn thiếu thông tin.
    public static function save(PDO $db, User $manager, array $account): void
    {
        if (strtolower($manager->getRole()) !== 'manager') {
            throw new DomainException('Mở phần tài khoản ngân hàng bằng tài khoản quản lý.');
        }
        if (!preg_match('/^[0-9]{6}$/D', $account['bank_id'])) {
            throw new DomainException('Nhập mã BIN ngân hàng gồm 6 chữ số.');
        }
        if (!preg_match('/^[a-zA-Z0-9]{4,19}$/D', $account['bank_account_no'])) {
            throw new DomainException('Nhập số tài khoản từ 4 đến 19 ký tự chữ hoặc số.');
        }
        if ($account['bank_account_name'] === '' || mb_strlen($account['bank_account_name'], 'UTF-8') > 100) {
            throw new DomainException('Nhập tên chủ tài khoản, tối đa 100 ký tự.');
        }

        $managerId = (int) $manager->getId();
        $db->beginTransaction();
        try {
            BuildingController::visible($db, $manager, null, true);
            $actor = $db->prepare("SELECT id FROM users WHERE id = ? AND LOWER(role) = 'manager' AND is_active = 1 FOR UPDATE");
            $actor->execute([$managerId]);
            if (!$actor->fetchColumn()) {
                throw new DomainException('Tài khoản quản lý không còn hiệu lực.');
            }

            $current = self::current($db, $managerId);
            if ($current !== null && $current['bank_id'] === $account['bank_id']
                && $current['bank_account_no'] === $account['bank_account_no']
                && $current['bank_account_name'] === $account['bank_account_name']) {
                $accountId = (int) $current['id'];
            } else {
                $insert = $db->prepare('INSERT INTO manager_bank_accounts (manager_id, bank_id, bank_account_no, bank_account_name)
                    VALUES (:manager_id, :bank_id, :bank_account_no, :bank_account_name)');
                $insert->execute($account + ['manager_id' => $managerId]);
                $accountId = (int) $db->lastInsertId();
            }
            self::assignMissingDestinations($db, $managerId, $accountId);
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    // Chỉ gắn tài khoản cho các hóa đơn thuộc phạm vi và chưa từng gắn tài khoản quản lý.
    public static function assignMissingDestinations(PDO $db, int $managerId, int $accountId, ?int $buildingId = null): void
    {
        $buildingFilter = $buildingId === null ? '' : ' AND b.id = :building_id';
        $params = ['account_id' => $accountId, 'manager_id' => $managerId];
        if ($buildingId !== null) {
            $params['building_id'] = $buildingId;
        }
        $update = $db->prepare("UPDATE invoices i JOIN rooms r ON r.id = i.room_id JOIN buildings b ON b.id = r.building_id
            SET i.manager_bank_account_id = :account_id
            WHERE b.manager_id = :manager_id AND i.manager_bank_account_id IS NULL AND i.uses_owner_bank = 0
                AND i.carried_to_invoice_id IS NULL AND i.status IN ('UNPAID', 'PARTIAL', 'OVERDUE')
                AND i.total_amount > COALESCE(i.paid_amount, 0)$buildingFilter");
        $update->execute($params);
    }
}
