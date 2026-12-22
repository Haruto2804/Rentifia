<?php

// Đọc và lưu phòng theo tòa nhà, tầng, trạng thái và sức chứa.

namespace App\Controllers\Domain;

use App\Model\User;
use DomainException;
use PDO;
use PDOException;
use Throwable;

require_once __DIR__ . '/BuildingController.php';

final class RoomController
{
    public const STATUSES = [
        'AVAILABLE' => 'Trống',
        'RESERVED' => 'Đã đặt cọc',
        'OCCUPIED' => 'Đang thuê',
        'MAINTENANCE' => 'Bảo trì',
    ];

    // Các nơi gọi xác định quyền tòa nhà trước. Hàm này chỉ trả phòng trong tòa được truyền vào.
    public static function inBuilding(PDO $db, int $buildingId, ?int $floorId = null, string $status = '', ?int $id = null, bool $lock = false): array
    {
        $conditions = ['f.building_id = :building'];
        $params = ['building' => $buildingId];
        if ($floorId !== null) {
            $conditions[] = 'r.floor_id = :floor';
            $params['floor'] = $floorId;
        }
        if ($status !== '') {
            $conditions[] = 'UPPER(r.status) = :status';
            $params['status'] = $status;
        }
        if ($id !== null) {
            $conditions[] = 'r.id = :id';
            $params['id'] = $id;
        }
        $sql = 'SELECT r.id, r.floor_id, r.room_code, r.base_price,
                       r.max_occupants, r.status, f.name AS floor_name
                FROM rooms r
                JOIN floors f ON f.id = r.floor_id
                WHERE ' . implode(' AND ', $conditions) . '
                ORDER BY f.id, r.room_code, r.id';

        // Khóa phòng trong lúc cập nhật để tránh hai thao tác cùng sửa một phòng.
        if ($lock) {
            $sql .= ' FOR UPDATE OF r';
        }

        $statement = $db->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll();
    }

    // Danh sách tầng được lấy từ tòa nhà đã kiểm tra quyền.
    public static function hasFloor(array $floors, ?int $floorId): bool
    {
        foreach ($floors as $floor) {
            if ((int) $floor['id'] === $floorId) {
                return true;
            }
        }
        return false;
    }

    // Tìm một phòng theo cả mã tòa nhà và ID phòng.
    public static function findInBuilding(PDO $db, int $buildingId, int $roomId, bool $lock = false): ?array
    {
        $rooms = self::inBuilding($db, $buildingId, null, '', $roomId, $lock);
        return $rooms[0] ?? null;
    }

    // Nút Xem hợp đồng mở hợp đồng có ID lớn nhất trong các bản nháp và bản đang hiệu lực.
    public static function latestContractIdsByRoom(PDO $db, int $buildingId): array
    {
        $sql = "SELECT contracts.room_id, MAX(contracts.id) AS contract_id
                FROM contracts
                JOIN rooms ON rooms.id = contracts.room_id
                WHERE rooms.building_id = :building_id
                  AND contracts.status IN ('ACTIVE', 'DRAFT')
                GROUP BY contracts.room_id";

        $statement = $db->prepare($sql);
        $statement->execute(['building_id' => $buildingId]);

        $contractIds = [];
        foreach ($statement->fetchAll() as $row) {
            $roomId = (int) $row['room_id'];
            $contractIds[$roomId] = (int) $row['contract_id'];
        }
        return $contractIds;
    }

    // Kiểm tra quyền và tầng thuộc tòa, rồi lưu mã phòng, đơn giá và sức chứa.
    public static function save(PDO $db, User $user, int $buildingId, ?int $roomId, array $values): void
    {
        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi của bạn.');
            }

            // Kiểm tra lại vì danh sách tầng có thể thay đổi sau khi mở biểu mẫu.
            $floors = BuildingController::floors($db, $buildingId);
            if (!self::hasFloor($floors, $values['floor_id'])) {
                throw new DomainException('Chọn tầng thuộc tòa nhà đang quản lý.');
            }

            if ($roomId === null) {
                $statement = $db->prepare("INSERT INTO rooms (building_id, floor_id, room_code, base_price, max_occupants, status)
                    VALUES (:building, :floor_id, :room_code, :base_price, :max_occupants, 'AVAILABLE')");
                $statement->execute($values + ['building' => $buildingId]);
            } else {
                $original = self::findInBuilding($db, $buildingId, $roomId);
                if ($original === null) {
                    throw new DomainException('Không tìm thấy phòng trong tòa nhà.');
                }
                $newCapacity = $values['max_occupants'];
                $oldCapacity = (int) $original['max_occupants'];
                if ($newCapacity !== $oldCapacity && $newCapacity < self::activeOccupants($db, $roomId)) {
                    throw new DomainException('Sức chứa phải đủ cho số người đang cư trú trong phòng.');
                }
                $statement = $db->prepare('UPDATE rooms SET floor_id = :floor_id, room_code = :room_code,
                    base_price = :base_price, max_occupants = :max_occupants, building_id = :building
                    WHERE id = :id');
                $statement->execute($values + ['building' => $buildingId, 'id' => $roomId]);
            }

            $db->commit();
        } catch (Throwable $failure) {
            $db->rollBack();
            throw $failure;
        }
    }

    // Chỉ xóa phòng theo quyền Admin khi phòng và dữ liệu liên kết đáp ứng quy tắc xóa.
    public static function delete(PDO $db, User $admin, int $buildingId, int $id): void
    {
        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $admin, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn khả dụng.');
            }
            $room = self::findInBuilding($db, $buildingId, $id, true);
            if ($room === null) {
                throw new DomainException('Phòng không còn khả dụng trong tòa nhà.');
            }
            if (in_array(strtoupper($room['status'] ?? ''), ['OCCUPIED', 'RESERVED'], true)) {
                throw new DomainException('Phòng đang thuê hoặc đã đặt cọc.');
            }

            $statement = $db->prepare('DELETE FROM rooms WHERE id = :id');
            $statement->execute(['id' => $id]);
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ($failure instanceof PDOException && (int) ($failure->errorInfo[1] ?? 0) === 1451) {
                throw new DomainException('Phòng có hợp đồng, hóa đơn, chỉ số hoặc phản ánh liên quan.', 0, $failure);
            }
            throw $failure;
        }
    }

    // Đếm người đang ở để kiểm tra sức chứa khi sửa thông tin phòng.
    private static function activeOccupants(PDO $db, int $roomId): int
    {
        // UNION chỉ đếm một lần nếu người đại diện cũng có tên trong danh sách thành viên.
        $active = "c.room_id = ? AND c.status = 'ACTIVE' AND (c.start_date IS NULL OR c.start_date <= CURRENT_DATE)
            AND (c.end_date IS NULL OR c.end_date >= CURRENT_DATE)";
        $statement = $db->prepare("SELECT COUNT(occupants.tenant_id) FROM (
            SELECT c.representative_id AS tenant_id FROM contracts c WHERE $active
            UNION
            SELECT cm.tenant_id FROM contract_members cm JOIN contracts c ON c.id = cm.contract_id
            WHERE $active AND COALESCE(cm.is_active, 1) = 1
        ) occupants");
        $statement->execute([$roomId, $roomId]);
        return (int) $statement->fetchColumn();
    }
}
