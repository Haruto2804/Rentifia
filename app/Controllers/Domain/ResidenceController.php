<?php

// Lấy dữ liệu cư trú R2 và phương tiện theo thành viên hợp đồng, tòa nhà và ngày tra cứu.

namespace App\Controllers\Domain;

use App\Model\User;
use DomainException;
use PDO;
use Throwable;

require_once __DIR__ . '/BuildingController.php';
require_once __DIR__ . '/ContractController.php';

final class ResidenceController
{
    public const VEHICLE_TYPES = [
        'MOTORBIKE' => 'Xe máy',
        'BICYCLE' => 'Xe đạp / Xe điện',
        'CAR' => 'Ô tô',
    ];

    // Ghép người đại diện và người ở ghép để đầu ra gồm tất cả người cư trú tại thời điểm tra.
    public static function r2List(PDO $db, User $user, int $buildingId, ?int $floorId = null, string $checkDate = ''): array
    {
        if (!BuildingController::visible($db, $user, $buildingId)) {
            return [];
        }

        $date = $checkDate !== '' ? $checkDate : date('Y-m-d');
        $params = [
            'd1' => $date,
            'd2' => $date,
            'd3' => $date,
            'd4' => $date,
            'd5' => $date,
            'd6' => $date,
            'building' => $buildingId,
            'building_b' => $buildingId,
        ];
        // PDO dùng câu lệnh chuẩn bị sẵn của MySQL, mỗi vế UNION có placeholder riêng.
        $representativeFloorFilter = '';
        $memberFloorFilter = '';
        if ($floorId !== null) {
            $representativeFloorFilter = ' AND r.floor_id = :floor_id';
            $memberFloorFilter = ' AND r.floor_id = :floor_id_b';
            $params['floor_id'] = $floorId;
            $params['floor_id_b'] = $floorId;
        }

        $sql = "SELECT occ.contract_id, occ.contract_code, occ.room_id, occ.room_code, occ.floor_id, occ.floor_name,
                occ.tenant_id, occ.is_representative, occ.joined_at,
                t.full_name, t.cccd, t.phone, t.hometown,
                (
                    SELECT GROUP_CONCAT(CONCAT(v.vehicle_type, ': ', v.license_plate) SEPARATOR ', ')
                    FROM vehicles v
                    WHERE v.contract_id = occ.contract_id AND v.tenant_id = occ.tenant_id AND COALESCE(v.is_active, 1) = 1
                ) AS vehicle_summary
            FROM (
                SELECT c.id AS contract_id, c.contract_code, r.id AS room_id, r.room_code, f.id AS floor_id, f.name AS floor_name,
                    c.representative_id AS tenant_id, 1 AS is_representative, c.start_date AS joined_at
                FROM contracts c
                JOIN rooms r ON r.id = c.room_id
                JOIN floors f ON f.id = r.floor_id
                WHERE r.building_id = :building AND c.status = 'ACTIVE'
                  AND (c.start_date IS NULL OR c.start_date <= :d1)
                  AND (c.end_date IS NULL OR c.end_date >= :d2)
                  $representativeFloorFilter

                UNION ALL

                SELECT c.id AS contract_id, c.contract_code, r.id AS room_id, r.room_code, f.id AS floor_id, f.name AS floor_name,
                    cm.tenant_id, 0 AS is_representative, COALESCE(cm.joined_at, c.start_date) AS joined_at
                FROM contract_members cm
                JOIN contracts c ON c.id = cm.contract_id
                JOIN rooms r ON r.id = c.room_id
                JOIN floors f ON f.id = r.floor_id
                WHERE r.building_id = :building_b AND c.status = 'ACTIVE'
                  AND cm.tenant_id <> c.representative_id
                  AND COALESCE(cm.is_active, 1) = 1
                  AND (c.start_date IS NULL OR c.start_date <= :d3)
                  AND (c.end_date IS NULL OR c.end_date >= :d4)
                  AND (cm.joined_at IS NULL OR cm.joined_at <= :d5)
                  AND (cm.left_at IS NULL OR cm.left_at >= :d6)
                  $memberFloorFilter
            ) occ
            JOIN tenants t ON t.id = occ.tenant_id
            ORDER BY occ.floor_id, occ.room_code, occ.is_representative DESC, t.full_name";

        $statement = $db->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll();
    }

    // Liệt kê phương tiện trong phạm vi quản lý, có thể thu hẹp theo một hợp đồng.
    public static function vehicles(PDO $db, User $user, int $buildingId, ?int $contractId = null): array
    {
        if (!BuildingController::visible($db, $user, $buildingId)) {
            return [];
        }
        $conditions = ['r.building_id = :building', 'COALESCE(v.is_active, 1) = 1'];
        $params = ['building' => $buildingId];
        if ($contractId !== null) {
            $conditions[] = 'v.contract_id = :contract_id';
            $params['contract_id'] = $contractId;
        }
        $statement = $db->prepare('SELECT v.*, c.contract_code, r.room_code, t.full_name, t.cccd
            FROM vehicles v
            JOIN contracts c ON c.id = v.contract_id
            JOIN rooms r ON r.id = c.room_id
            JOIN tenants t ON t.id = v.tenant_id
            WHERE ' . implode(' AND ', $conditions) . '
            ORDER BY v.id DESC');
        $statement->execute($params);
        return $statement->fetchAll();
    }

    // Xác minh người sở hữu còn cư trú theo hợp đồng trước khi đăng ký xe.
    public static function addVehicle(PDO $db, User $user, int $buildingId, int $contractId, int $tenantId, array $data): int
    {
        $type = strtoupper($data['vehicle_type'] ?? 'MOTORBIKE');
        if (!isset(self::VEHICLE_TYPES[$type])) {
            throw new DomainException('Loại phương tiện không hợp lệ.');
        }
        $plate = mb_strtoupper(trim((string) ($data['license_plate'] ?? '')), 'UTF-8');
        if ($plate === '' || mb_strlen($plate, 'UTF-8') > 20) {
            throw new DomainException('Nhập biển số xe hợp lệ (tối đa 20 ký tự).');
        }

        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $contract = ContractController::inBuilding($db, $user, $buildingId, '', $contractId, true)[0] ?? null;
            if ($contract === null || strtoupper($contract['status'] ?? '') !== 'ACTIVE') {
                throw new DomainException('Chỉ đăng ký phương tiện cho hợp đồng đang hiệu lực.');
            }

            $occupants = ContractController::activeOccupantIds($db, $contractId);
            if (!in_array($tenantId, $occupants, true)) {
                throw new DomainException('Cư dân không thuộc hợp đồng này.');
            }

            $dup = $db->prepare('SELECT v.id FROM vehicles v
                JOIN contracts c ON c.id = v.contract_id
                JOIN rooms r ON r.id = c.room_id
                WHERE r.building_id = :building AND UPPER(v.license_plate) = :plate AND COALESCE(v.is_active, 1) = 1
                LIMIT 1 FOR UPDATE');
            $dup->execute(['building' => $buildingId, 'plate' => $plate]);
            if ($dup->fetchColumn() !== false) {
                throw new DomainException('Biển số xe này đang được đăng ký hoạt động trong tòa nhà.');
            }

            $statement = $db->prepare('INSERT INTO vehicles (contract_id, tenant_id, vehicle_type, license_plate, brand_color, is_active)
                VALUES (:contract_id, :tenant_id, :vehicle_type, :license_plate, :brand_color, 1)');
            $statement->execute([
                'contract_id' => $contractId,
                'tenant_id' => $tenantId,
                'vehicle_type' => $type,
                'license_plate' => $plate,
                'brand_color' => ($data['brand_color'] ?? '') === '' ? null : $data['brand_color'],
            ]);
            $id = (int) $db->lastInsertId();
            $db->commit();
            return $id;
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Ngừng hiệu lực phương tiện trong đúng phạm vi tòa nhà.
    public static function removeVehicle(PDO $db, User $user, int $buildingId, int $vehicleId): void
    {
        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $statement = $db->prepare('UPDATE vehicles v
                JOIN contracts c ON c.id = v.contract_id
                JOIN rooms r ON r.id = c.room_id
                SET v.is_active = 0
                WHERE v.id = :id AND r.building_id = :building AND COALESCE(v.is_active, 1) = 1');
            $statement->execute(['id' => $vehicleId, 'building' => $buildingId]);
            if ($statement->rowCount() === 0) {
                throw new DomainException('Không tìm thấy phương tiện đang hoạt động trong tòa nhà.');
            }
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }
}
