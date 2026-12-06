<?php

namespace App\Model;

use DomainException;
use PDO;
use Throwable;

final class Building
{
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

        $sql = 'SELECT b.id, b.name, b.address, b.manager_id, u.username AS manager_name
            FROM buildings b LEFT JOIN users u ON u.id = b.manager_id';
        if ($filters) {
            $sql .= ' WHERE ' . implode(' AND ', $filters);
        }
        $statement = $db->prepare($sql . ' ORDER BY b.name, b.id' . ($lock ? ' FOR UPDATE OF b' : ''));
        $statement->execute($params);

        return $statement->fetchAll();
    }

    public static function floors(PDO $db, int $buildingId): array
    {
        $statement = $db->prepare('SELECT id, name FROM floors WHERE building_id = :building ORDER BY id');
        $statement->execute(['building' => $buildingId]);
        return $statement->fetchAll();
    }

    public static function activeManagers(PDO $db): array
    {
        return $db->query("SELECT id, username FROM users
            WHERE role = 'manager' AND COALESCE(is_active, 1) = 1 ORDER BY username, id")->fetchAll();
    }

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

            if ($id === null) {
                $insert = $db->prepare('INSERT INTO buildings (name, address, manager_id)
                    VALUES (:name, :address, :manager_id)');
                $insert->execute($building);
                $id = (int) $db->lastInsertId();
            } else {
                $update = $db->prepare('UPDATE buildings SET name = :name, address = :address, manager_id = :manager_id
                    WHERE id = :id');
                $update->execute($building + ['id' => $id]);
            }

            $knownFloors = array_column(self::floors($db, $id), 'name', 'id');
            if (array_diff(array_keys($floors), array_keys($knownFloors)) || array_diff($removed, array_keys($knownFloors))) {
                throw new DomainException('Danh sách tầng đã thay đổi. Mở lại tòa nhà để chỉnh sửa.');
            }

            self::saveFloors($db, $id, $floors, $newFloors, $removed);
            $db->commit();
            return $id;
        } catch (Throwable $failure) {
            $db->rollBack();
            throw $failure;
        }
    }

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
