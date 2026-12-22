<?php

// Quản lý đơn giá dịch vụ và đăng ký theo hợp đồng. Invoice lấy dữ liệu này để tính tiền.

namespace App\Controllers\Domain;

use App\Model\User;
use DomainException;
use PDO;
use Throwable;

require_once __DIR__ . '/BuildingController.php';
require_once __DIR__ . '/ContractController.php';

final class ServiceController
{
    public const CALC_TYPES = [
        'FIXED_ROOM' => 'Cố định theo phòng/tháng',
        'PER_UNIT' => 'Theo số lượng đăng ký',
        'PER_PERSON' => 'Theo số người ở',
        'METER' => 'Theo chỉ số công tơ (Điện/Nước)',
    ];

    // Lấy dịch vụ trong phạm vi tòa và có thể giới hạn ở các dịch vụ đang hoạt động.
    public static function inBuilding(PDO $db, User $user, int $buildingId, bool $activeOnly = false): array
    {
        if (!BuildingController::visible($db, $user, $buildingId)) {
            return [];
        }
        $sql = 'SELECT id, building_id, name, calc_type, current_price, unit, COALESCE(is_active, 1) AS is_active
            FROM services
            WHERE building_id = :building' . ($activeOnly ? ' AND COALESCE(is_active, 1) = 1' : '') . '
            ORDER BY id';
        $statement = $db->prepare($sql);
        $statement->execute(['building' => $buildingId]);
        return $statement->fetchAll();
    }

    // Kiểm tra loại cách tính và quyền tòa nhà trước khi ghi đơn giá.
    public static function save(PDO $db, User $user, int $buildingId, ?int $serviceId, array $data): int
    {
        $calcType = strtoupper($data['calc_type'] ?? '');
        if (!isset(self::CALC_TYPES[$calcType])) {
            throw new DomainException('Cách tính giá dịch vụ không hợp lệ.');
        }

        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }

            if ($serviceId === null) {
                $statement = $db->prepare('INSERT INTO services (building_id, name, calc_type, current_price, unit, is_active)
                    VALUES (:building, :name, :calc_type, :current_price, :unit, :is_active)');
                $statement->execute([
                    'building' => $buildingId,
                    'name' => $data['name'],
                    'calc_type' => $calcType,
                    'current_price' => $data['current_price'],
                    'unit' => $data['unit'],
                    'is_active' => !empty($data['is_active']) ? 1 : 0,
                ]);
                $serviceId = (int) $db->lastInsertId();
            } else {
                $check = $db->prepare('SELECT id FROM services WHERE id = :id AND building_id = :building FOR UPDATE');
                $check->execute(['id' => $serviceId, 'building' => $buildingId]);
                if (!$check->fetchColumn()) {
                    throw new DomainException('Không tìm thấy dịch vụ trong tòa nhà.');
                }
                $statement = $db->prepare('UPDATE services
                    SET name = :name, calc_type = :calc_type, current_price = :current_price,
                        unit = :unit, is_active = :is_active
                    WHERE id = :id AND building_id = :building');
                $statement->execute([
                    'name' => $data['name'],
                    'calc_type' => $calcType,
                    'current_price' => $data['current_price'],
                    'unit' => $data['unit'],
                    'is_active' => !empty($data['is_active']) ? 1 : 0,
                    'id' => $serviceId,
                    'building' => $buildingId,
                ]);
            }

            $db->commit();
            return $serviceId;
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Trả dịch vụ đã đăng ký kèm số lượng, loại tính và giá để tính hóa đơn.
    public static function forContract(PDO $db, int $contractId): array
    {
        $statement = $db->prepare('SELECT cs.id, cs.contract_id, cs.service_id, cs.quantity,
                s.name, s.calc_type, s.current_price, s.unit
            FROM contract_services cs
            JOIN services s ON s.id = cs.service_id
            WHERE cs.contract_id = :contract_id
            ORDER BY s.id');
        $statement->execute(['contract_id' => $contractId]);
        return $statement->fetchAll();
    }

    // Chỉ gắn dịch vụ của cùng tòa vào hợp đồng đã kiểm tra phạm vi.
    public static function registerForContract(PDO $db, User $user, int $buildingId, int $contractId, int $serviceId, int $quantity): void
    {
        if ($quantity < 1 || $quantity > 100) {
            throw new DomainException('Số lượng đăng ký dịch vụ cần từ 1 đến 100.');
        }

        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $contract = ContractController::inBuilding($db, $user, $buildingId, '', $contractId, true)[0] ?? null;
            if ($contract === null || !in_array(strtoupper($contract['status'] ?? ''), ['ACTIVE', 'DRAFT'], true)) {
                throw new DomainException('Chỉ đăng ký dịch vụ cho hợp đồng đang hiệu lực hoặc đặt cọc.');
            }

            $svcStmt = $db->prepare('SELECT id, building_id, calc_type, COALESCE(is_active, 1) AS is_active
                FROM services WHERE id = :id FOR UPDATE');
            $svcStmt->execute(['id' => $serviceId]);
            $service = $svcStmt->fetch();
            if (!$service || (int) $service['building_id'] !== $buildingId) {
                throw new DomainException('Dịch vụ không thuộc cùng tòa nhà với hợp đồng.');
            }
            if (!(bool) $service['is_active']) {
                throw new DomainException('Dịch vụ này đang tạm ngưng áp dụng.');
            }
            if (strtoupper($service['calc_type'] ?? '') === 'METER') {
                throw new DomainException('Dịch vụ điện/nước theo công tơ được tính tự động từ bản chốt chỉ số.');
            }

            $upsert = $db->prepare('INSERT INTO contract_services (contract_id, service_id, quantity)
                VALUES (:contract_id, :service_id, :quantity)
                ON DUPLICATE KEY UPDATE quantity = VALUES(quantity)');
            $upsert->execute([
                'contract_id' => $contractId,
                'service_id' => $serviceId,
                'quantity' => $quantity,
            ]);
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Bỏ dịch vụ khỏi hợp đồng theo đúng tòa nhà được phép thao tác.
    public static function removeFromContract(PDO $db, User $user, int $buildingId, int $contractId, int $serviceId): void
    {
        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $contract = ContractController::inBuilding($db, $user, $buildingId, '', $contractId, true)[0] ?? null;
            if ($contract === null) {
                throw new DomainException('Không tìm thấy hợp đồng.');
            }
            $statement = $db->prepare('DELETE FROM contract_services WHERE contract_id = :contract_id AND service_id = :service_id');
            $statement->execute(['contract_id' => $contractId, 'service_id' => $serviceId]);
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }
}
