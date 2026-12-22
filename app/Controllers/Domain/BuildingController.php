<?php

// Quản lý tòa nhà, tầng và tài khoản thụ hưởng. Phạm vi xem tòa nhà bám theo phân công.

namespace App\Controllers\Domain;

use App\Model\User;
use DomainException;
use PDO;
use PDOException;
use Throwable;

require_once __DIR__ . '/ManagerBankAccountController.php';

final class BuildingController
{
    // Tài khoản nhận cần đủ ngân hàng, số tài khoản và tên chủ tài khoản.
    public static function hasOwnerBankAccount(array $building): bool
    {
        return !empty($building['bank_id']) && !empty($building['bank_account_no']) && !empty($building['bank_account_name']);
    }

    // Kiểm tra mã BIN và định dạng số tài khoản để hóa đơn có thể tạo VietQR.
    public static function hasOwnerVietQrAccount(array $building): bool
    {
        return self::hasOwnerBankAccount($building)
            && preg_match('/^[0-9]{6}$/D', $building['bank_id']) === 1
            && preg_match('/^[A-Za-z0-9]{4,19}$/D', $building['bank_account_no']) === 1;
    }

    // Admin xem được tất cả tòa. Manager chỉ đọc tòa có manager_id trùng tài khoản hiện tại.
    public static function visible(PDO $db, User $user, ?int $id = null, bool $lock = false): array
    {
        $role = strtolower($user->getRole());
        if (!in_array($role, ['admin', 'manager'], true)) {
            return [];
        }

        $filters = [];
        $params = [];
        if ($role === 'manager') {
            $filters[] = 'b.manager_id = :manager_id';
            $params['manager_id'] = $user->getId();
        }
        if ($id !== null) {
            $filters[] = 'b.id = :id';
            $params['id'] = $id;
        }

        $sql = 'SELECT b.id, b.name, b.address, b.manager_id, b.bank_id, b.bank_account_no, b.bank_account_name,
                u.username AS manager_name
            FROM buildings b LEFT JOIN users u ON u.id = b.manager_id';
        if ($filters) {
            $sql .= ' WHERE ' . implode(' AND ', $filters);
        }
        $statement = $db->prepare($sql . ' ORDER BY b.name, b.id' . ($lock ? ' FOR UPDATE OF b' : ''));
        $statement->execute($params);

        return $statement->fetchAll();
    }

    // Đếm tầng, phòng và trạng thái theo từng tòa từ dữ liệu MySQL.
    public static function inventory(PDO $db, User $user, ?int $id = null): array
    {
        $buildings = self::visible($db, $user, $id);
        if (!$buildings) {
            return [];
        }

        $ids = array_column($buildings, 'id');
        $bindings = implode(', ', array_fill(0, count($ids), '?'));
        $statement = $db->prepare("SELECT f.building_id,
                COUNT(DISTINCT f.id) AS floor_count, COUNT(r.id) AS room_count,
                COUNT(CASE WHEN r.status = 'AVAILABLE' THEN 1 END) AS available_count,
                COUNT(CASE WHEN r.status = 'OCCUPIED' THEN 1 END) AS occupied_count
            FROM floors f LEFT JOIN rooms r ON r.floor_id = f.id
            WHERE f.building_id IN ($bindings)
            GROUP BY f.building_id");
        $statement->execute($ids);
        $counts = $statement->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
        $empty = ['floor_count' => 0, 'room_count' => 0, 'available_count' => 0, 'occupied_count' => 0];

        return array_map(static fn (array $building): array => $building + ($counts[$building['id']] ?? $empty), $buildings);
    }

    // Chọn tòa nhà đang thao tác từ yêu cầu hoặc phiên, trong danh sách tòa đã kiểm tra quyền.
    public static function resolveContext(PDO $db, User $user, ?int $requestedId, bool $hasParam): array
    {
        $buildings = self::visible($db, $user);
        if (!$buildings) {
            return ['buildings' => [], 'building_id' => null, 'building' => null];
        }

        $byId = [];
        foreach ($buildings as $b) {
            $byId[(int) $b['id']] = $b;
        }

        if ($hasParam) {
            if ($requestedId === null || !isset($byId[$requestedId])) {
                return ['buildings' => $buildings, 'building_id' => null, 'building' => null];
            }
            $_SESSION['active_building_id'] = $requestedId;
            return ['buildings' => $buildings, 'building_id' => $requestedId, 'building' => $byId[$requestedId]];
        }

        $sessionId = isset($_SESSION['active_building_id']) ? (int) $_SESSION['active_building_id'] : null;
        if ($sessionId !== null && isset($byId[$sessionId])) {
            return ['buildings' => $buildings, 'building_id' => $sessionId, 'building' => $byId[$sessionId]];
        }

        $first = $buildings[0];
        $firstId = (int) $first['id'];
        $_SESSION['active_building_id'] = $firstId;
        return ['buildings' => $buildings, 'building_id' => $firstId, 'building' => $first];
    }

    // Đọc danh sách tầng để các biểu mẫu và sơ đồ dùng cùng dữ liệu.
    public static function floors(PDO $db, int $buildingId): array
    {
        $statement = $db->prepare('SELECT id, name FROM floors WHERE building_id = :building ORDER BY id');
        $statement->execute(['building' => $buildingId]);
        return $statement->fetchAll();
    }

    // Chỉ đưa tài khoản quản lý còn hoạt động vào lựa chọn phân công.
    public static function activeManagers(PDO $db): array
    {
        return $db->query("SELECT id, username FROM users
            WHERE role = 'manager' AND COALESCE(is_active, 1) = 1 ORDER BY username, id")->fetchAll();
    }

    // Lưu tòa và thay đổi tầng trong cùng giao dịch, kể cả cấu hình nhận tiền.
    public static function save(PDO $db, User $admin, ?int $id, array $building, array $floors, array $newFloors, array $removed): int
    {
        $db->beginTransaction();
        try {
            if ($id !== null && !self::visible($db, $admin, $id, true)) {
                throw new DomainException('Tòa nhà không còn khả dụng.');
            }
            if ($building['manager_id'] !== null) {
                $manager = $db->prepare("SELECT id FROM users
                    WHERE id = :id AND role = 'manager' AND COALESCE(is_active, 1) = 1 FOR UPDATE");
                $manager->execute(['id' => $building['manager_id']]);
                if (!$manager->fetchColumn()) {
                    throw new DomainException('Chọn một Manager đang hoạt động.');
                }
            }

            $building += [
                'bank_id' => null,
                'bank_account_no' => null,
                'bank_account_name' => null,
            ];

            if ($id === null) {
                $insert = $db->prepare('INSERT INTO buildings (name, address, manager_id, bank_id, bank_account_no, bank_account_name)
                    VALUES (:name, :address, :manager_id, :bank_id, :bank_account_no, :bank_account_name)');
                $insert->execute($building);
                $id = (int) $db->lastInsertId();
            } else {
                $update = $db->prepare('UPDATE buildings
                    SET name = :name, address = :address, manager_id = :manager_id,
                        bank_id = :bank_id, bank_account_no = :bank_account_no, bank_account_name = :bank_account_name
                    WHERE id = :id');
                $update->execute($building + ['id' => $id]);

                if (self::hasOwnerVietQrAccount($building)) {
                    $assign = $db->prepare("UPDATE invoices i JOIN rooms r ON r.id = i.room_id
                        SET i.owner_bank_id = ?, i.owner_bank_account_no = ?, i.owner_bank_account_name = ?
                        WHERE r.building_id = ? AND i.uses_owner_bank = 1 AND i.owner_bank_id IS NULL
                            AND i.carried_to_invoice_id IS NULL AND i.status IN ('UNPAID', 'PARTIAL', 'OVERDUE')
                            AND i.total_amount > COALESCE(i.paid_amount, 0)");
                    $assign->execute([$building['bank_id'], $building['bank_account_no'], $building['bank_account_name'], $id]);
                }
            }

            $knownFloors = array_column(self::floors($db, $id), 'name', 'id');
            if (array_diff(array_keys($floors), array_keys($knownFloors)) || array_diff($removed, array_keys($knownFloors))) {
                throw new DomainException('Danh sách tầng đã thay đổi. Mở lại tòa nhà để chỉnh sửa.');
            }

            self::saveFloors($db, $id, $floors, $newFloors, $removed);
            if ($building['manager_id'] !== null) {
                $account = ManagerBankAccountController::current($db, (int) $building['manager_id']);
                if ($account !== null) {
                    ManagerBankAccountController::assignMissingDestinations($db, (int) $building['manager_id'], (int) $account['id'], $id);
                }
            }
            $db->commit();
            return $id;
        } catch (Throwable $failure) {
            $db->rollBack();
            throw $failure;
        }
    }

    // Kiểm tra dữ liệu phòng rồi xóa tòa cùng các tầng khi điều kiện nghiệp vụ cho phép.
    public static function delete(PDO $db, User $admin, int $id): void
    {
        $db->beginTransaction();
        try {
            if (!self::visible($db, $admin, $id, true)) {
                throw new DomainException('Tòa nhà không còn khả dụng.');
            }

            $deleteFloors = $db->prepare('DELETE FROM floors WHERE building_id = :id');
            $deleteFloors->execute(['id' => $id]);
            $deleteBuilding = $db->prepare('DELETE FROM buildings WHERE id = :id');
            $deleteBuilding->execute(['id' => $id]);
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ($failure instanceof PDOException && (int) ($failure->errorInfo[1] ?? 0) === 1451) {
                throw new DomainException('Tòa nhà còn phòng, dịch vụ hoặc hồ sơ cư dân liên quan.', 0, $failure);
            }
            throw $failure;
        }
    }

    // Việc sửa, thêm và xóa tầng bám theo đúng ID tòa nhà đang được chỉnh.
    private static function saveFloors(PDO $db, int $buildingId, array $floors, array $newFloors, array $removed): void
    {
        $hasRooms = $db->prepare('SELECT id FROM rooms WHERE floor_id = :id LIMIT 1 FOR UPDATE');
        $delete = $db->prepare('DELETE FROM floors WHERE id = :id AND building_id = :building');
        foreach ($removed as $id) {
            $hasRooms->execute(['id' => $id]);
            $roomId = $hasRooms->fetchColumn();
            $hasRooms->closeCursor();
            if ($roomId !== false) {
                throw new DomainException('Tầng đang có phòng. Hãy giữ tầng này khi lưu.');
            }
            $delete->execute(['id' => $id, 'building' => $buildingId]);
        }

        $rename = $db->prepare('UPDATE floors SET name = :name WHERE id = :id AND building_id = :building');
        foreach ($floors as $id => $name) {
            if (!in_array((int) $id, $removed, true)) {
                $rename->execute(['name' => $name, 'id' => $id, 'building' => $buildingId]);
            }
        }

        $add = $db->prepare('INSERT INTO floors (building_id, name) VALUES (:building, :name)');
        foreach ($newFloors as $name) {
            $add->execute(['building' => $buildingId, 'name' => $name]);
        }
    }
}
