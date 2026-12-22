<?php

// Lưu hợp đồng và thành viên, giữ trạng thái phòng khớp với hợp đồng trong cùng giao dịch.

namespace App\Controllers\Domain;

use App\Model\User;
use DomainException;
use PDO;
use Throwable;

require_once __DIR__ . '/BuildingController.php';
require_once __DIR__ . '/RoomController.php';
require_once __DIR__ . '/TenantController.php';

final class ContractController
{
    public const STATUSES = [
        'ACTIVE' => 'Đang hiệu lực',
        'DRAFT' => 'Nháp / Đặt cọc',
        'TERMINATED' => 'Đã thanh lý',
        'EXPIRED' => 'Hết hạn',
        'CANCELLED' => 'Đã hủy',
    ];

    // Kiểm tra quyền tòa nhà trước khi ghép thông tin hợp đồng với phòng và người đại diện.
    public static function inBuilding(PDO $db, User $user, int $buildingId, string $status = '', ?int $id = null, bool $lock = false): array
    {
        if (!BuildingController::visible($db, $user, $buildingId)) {
            return [];
        }

        $conditions = ['r.building_id = :building'];
        $params = ['building' => $buildingId];
        if ($status !== '') {
            $conditions[] = 'UPPER(c.status) = :status';
            $params['status'] = strtoupper($status);
        }
        if ($id !== null) {
            $conditions[] = 'c.id = :id';
            $params['id'] = $id;
        }

        $sql = 'SELECT c.*, r.room_code, r.status AS room_status, r.max_occupants, r.building_id,
                f.name AS floor_name, t.full_name AS representative_name, t.cccd AS representative_cccd
            FROM contracts c
            JOIN rooms r ON r.id = c.room_id
            JOIN floors f ON f.id = r.floor_id
            JOIN tenants t ON t.id = c.representative_id
            WHERE ' . implode(' AND ', $conditions) . '
            ORDER BY c.id DESC' . ($lock ? ' FOR UPDATE OF c' : '');

        $statement = $db->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll();
    }

    // Khách thuê xem các hợp đồng mình đại diện hoặc còn tham gia với vai trò thành viên.
    public static function forAccount(PDO $db, int $userId): array
    {
        $statement = $db->prepare("SELECT DISTINCT c.*, r.room_code, b.name AS building_name, f.name AS floor_name,
                rep.full_name AS representative_name
            FROM tenants self_t
            JOIN contracts c ON c.representative_id = self_t.id
                OR EXISTS (
                    SELECT 1 FROM contract_members cm
                    WHERE cm.contract_id = c.id AND cm.tenant_id = self_t.id AND COALESCE(cm.is_active, 1) = 1
                )
            JOIN rooms r ON r.id = c.room_id
            JOIN floors f ON f.id = r.floor_id
            JOIN buildings b ON b.id = f.building_id
            JOIN tenants rep ON rep.id = c.representative_id
            WHERE self_t.user_id = :user_id
            ORDER BY c.id DESC");
        $statement->execute(['user_id' => $userId]);
        return $statement->fetchAll();
    }

    // Tra lịch sử người ở ghép từ contract_members để biết ngày vào và ngày rời.
    public static function members(PDO $db, int $contractId): array
    {
        $statement = $db->prepare('SELECT cm.id, cm.contract_id, cm.tenant_id, cm.is_active, cm.joined_at, cm.left_at,
                t.full_name, t.cccd, t.phone, t.email,
                (t.id = c.representative_id) AS is_representative
            FROM contract_members cm
            JOIN contracts c ON c.id = cm.contract_id
            JOIN tenants t ON t.id = cm.tenant_id
            WHERE cm.contract_id = :contract_id
            ORDER BY is_representative DESC, cm.is_active DESC, t.full_name, t.id');
        $statement->execute(['contract_id' => $contractId]);
        return $statement->fetchAll();
    }

    // Đọc phiếu cọc riêng với phiếu thu hóa đơn.
    public static function deposits(PDO $db, int $contractId): array
    {
        $statement = $db->prepare('SELECT d.*, u.username AS confirmer_name
            FROM contract_deposits d
            LEFT JOIN users u ON u.id = d.confirmed_by
            WHERE d.contract_id = :contract_id
            ORDER BY d.paid_at DESC, d.id DESC');
        $statement->execute(['contract_id' => $contractId]);
        return $statement->fetchAll();
    }

    // Lấy ID người ở hiện tại để kiểm tra sức chứa và tính dịch vụ theo đầu người.
    public static function activeOccupantIds(PDO $db, int $contractId): array
    {
        $statement = $db->prepare("SELECT c.representative_id AS tenant_id FROM contracts c WHERE c.id = ?
            UNION
            SELECT cm.tenant_id FROM contract_members cm WHERE cm.contract_id = ? AND COALESCE(cm.is_active, 1) = 1");
        $statement->execute([$contractId, $contractId]);
        return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    // Khóa phòng, kiểm tra chồng lấn, ghi hợp đồng và cập nhật trạng thái phòng.
    public static function create(PDO $db, User $user, int $buildingId, array $data, ?array $depositReceipt = null): int
    {
        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }

            $room = RoomController::inBuilding($db, $buildingId, null, '', (int) $data['room_id'], true)[0] ?? null;
            if ($room === null) {
                throw new DomainException('Không tìm thấy phòng trong tòa nhà.');
            }
            if (strtoupper($room['status'] ?? '') === 'MAINTENANCE') {
                throw new DomainException('Phòng đang bảo trì, không thể lập hợp đồng.');
            }

            self::assertTenantAllowed($db, $user, $buildingId, (int) $data['representative_id']);
            self::assertNoOverlap($db, (int) $data['room_id'], $data['start_date'], $data['end_date'], null);

            $status = strtoupper($data['status'] ?? 'ACTIVE');
            if (!in_array($status, ['ACTIVE', 'DRAFT'], true)) {
                throw new DomainException('Trạng thái khởi tạo hợp đồng chỉ hỗ trợ ACTIVE hoặc DRAFT.');
            }

            $code = trim((string) ($data['contract_code'] ?? ''));
            if ($code === '') {
                $code = 'HD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
            }

            $insert = $db->prepare('INSERT INTO contracts (
                    contract_code, room_id, representative_id, start_date, end_date,
                    agreed_rent_price, deposit_amount, initial_electric_index, initial_water_index, status
                ) VALUES (
                    :contract_code, :room_id, :representative_id, :start_date, :end_date,
                    :agreed_rent_price, :deposit_amount, :initial_electric_index, :initial_water_index, :status
                )');
            $insert->execute([
                'contract_code' => $code,
                'room_id' => (int) $data['room_id'],
                'representative_id' => (int) $data['representative_id'],
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'agreed_rent_price' => $data['agreed_rent_price'],
                'deposit_amount' => $data['deposit_amount'],
                'initial_electric_index' => (int) $data['initial_electric_index'],
                'initial_water_index' => (int) $data['initial_water_index'],
                'status' => $status,
            ]);
            $contractId = (int) $db->lastInsertId();

            $member = $db->prepare('INSERT INTO contract_members (contract_id, tenant_id, joined_at, is_active)
                VALUES (:contract_id, :tenant_id, :joined_at, 1)
                ON DUPLICATE KEY UPDATE is_active = 1, joined_at = VALUES(joined_at), left_at = NULL');
            $member->execute([
                'contract_id' => $contractId,
                'tenant_id' => (int) $data['representative_id'],
                'joined_at' => $data['start_date'],
            ]);

            if ($depositReceipt !== null && (float) ($depositReceipt['amount'] ?? 0) > 0) {
                self::insertDepositReceipt($db, $contractId, (int) $user->getId(), $depositReceipt);
            }

            self::syncRoomStatus($db, (int) $data['room_id']);
            $db->commit();
            return $contractId;
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Chỉ ghi cọc sau khi đã khóa hợp đồng trong phạm vi tòa nhà được phép.
    public static function recordDeposit(PDO $db, User $user, int $buildingId, int $contractId, array $receipt): void
    {
        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $contract = self::inBuilding($db, $user, $buildingId, '', $contractId, true)[0] ?? null;
            if ($contract === null || in_array(strtoupper($contract['status'] ?? ''), ['TERMINATED', 'CANCELLED'], true)) {
                throw new DomainException('Hợp đồng không hợp lệ để ghi biên nhận cọc.');
            }
            self::insertDepositReceipt($db, $contractId, (int) $user->getId(), $receipt);
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Chuyển hợp đồng sang hiệu lực và đồng bộ phòng khi các điều kiện đã thỏa.
    public static function activate(PDO $db, User $user, int $buildingId, int $contractId): void
    {
        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $contract = self::inBuilding($db, $user, $buildingId, '', $contractId, true)[0] ?? null;
            if ($contract === null) {
                throw new DomainException('Không tìm thấy hợp đồng.');
            }
            if (strtoupper($contract['status'] ?? '') !== 'DRAFT') {
                throw new DomainException('Chỉ hợp đồng nháp mới có thể kích hoạt.');
            }
            $roomId = (int) $contract['room_id'];
            RoomController::inBuilding($db, $buildingId, null, '', $roomId, true);
            self::assertNoOverlap($db, $roomId, $contract['start_date'], $contract['end_date'], $contractId);

            $statement = $db->prepare("UPDATE contracts SET status = 'ACTIVE' WHERE id = :id");
            $statement->execute(['id' => $contractId]);
            self::syncRoomStatus($db, $roomId);
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Khóa hợp đồng để hai yêu cầu thêm người không dùng cùng số chỗ trống.
    public static function addMember(PDO $db, User $user, int $buildingId, int $contractId, int $tenantId): void
    {
        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $contract = self::inBuilding($db, $user, $buildingId, '', $contractId, true)[0] ?? null;
            if ($contract === null || strtoupper($contract['status'] ?? '') !== 'ACTIVE') {
                throw new DomainException('Chỉ thêm người ở ghép vào hợp đồng đang hiệu lực.');
            }
            $room = RoomController::inBuilding($db, $buildingId, null, '', (int) $contract['room_id'], true)[0] ?? null;
            if ($room === null) {
                throw new DomainException('Không tìm thấy phòng của hợp đồng.');
            }

            self::assertTenantAllowed($db, $user, $buildingId, $tenantId);
            $occupants = self::activeOccupantIds($db, $contractId);
            if (in_array($tenantId, $occupants, true)) {
                throw new DomainException('Cư dân này đã là thành viên trong hợp đồng.');
            }
            if (count($occupants) >= (int) $room['max_occupants']) {
                throw new DomainException('Phòng đã đủ sức chứa tối đa (' . (int) $room['max_occupants'] . ' người).');
            }

            $statement = $db->prepare('INSERT INTO contract_members (contract_id, tenant_id, joined_at, is_active)
                VALUES (:contract_id, :tenant_id, CURRENT_DATE, 1)
                ON DUPLICATE KEY UPDATE is_active = 1, joined_at = COALESCE(joined_at, CURRENT_DATE), left_at = NULL');
            $statement->execute(['contract_id' => $contractId, 'tenant_id' => $tenantId]);
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Cập nhật thành viên đã rời để vẫn giữ lịch sử cư trú.
    public static function removeMember(PDO $db, User $user, int $buildingId, int $contractId, int $tenantId): void
    {
        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $contract = self::inBuilding($db, $user, $buildingId, '', $contractId, true)[0] ?? null;
            if ($contract === null) {
                throw new DomainException('Không tìm thấy hợp đồng.');
            }
            if ((int) $contract['representative_id'] === $tenantId) {
                throw new DomainException('Không thể xóa người đại diện khỏi hợp đồng.');
            }

            $statement = $db->prepare('UPDATE contract_members SET is_active = 0, left_at = CURRENT_DATE
                WHERE contract_id = :contract_id AND tenant_id = :tenant_id AND COALESCE(is_active, 1) = 1');
            $statement->execute(['contract_id' => $contractId, 'tenant_id' => $tenantId]);
            if ($statement->rowCount() === 0) {
                throw new DomainException('Thành viên không còn hoạt động trong hợp đồng.');
            }
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Kiểm tra ngày và trùng lịch phòng trước khi gia hạn hợp đồng.
    public static function renew(PDO $db, User $user, int $buildingId, int $contractId, string $newEndDate, ?string $newRentPrice = null): void
    {
        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $contract = self::inBuilding($db, $user, $buildingId, '', $contractId, true)[0] ?? null;
            if ($contract === null || strtoupper($contract['status'] ?? '') !== 'ACTIVE') {
                throw new DomainException('Chỉ có thể gia hạn hợp đồng đang hiệu lực.');
            }
            if ($contract['start_date'] !== null && $newEndDate <= $contract['start_date']) {
                throw new DomainException('Ngày kết thúc mới phải sau ngày bắt đầu.');
            }
            if ($contract['end_date'] !== null && $newEndDate <= $contract['end_date']) {
                throw new DomainException('Ngày kết thúc gia hạn phải sau ngày hết hạn hiện tại.');
            }

            $roomId = (int) $contract['room_id'];
            RoomController::inBuilding($db, $buildingId, null, '', $roomId, true);
            self::assertNoOverlap($db, $roomId, $contract['start_date'], $newEndDate, $contractId);

            $statement = $db->prepare('UPDATE contracts
                SET end_date = :end_date, agreed_rent_price = COALESCE(:rent_price, agreed_rent_price)
                WHERE id = :id');
            $statement->execute([
                'end_date' => $newEndDate,
                'rent_price' => $newRentPrice,
                'id' => $contractId,
            ]);
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Lưu kết quả thanh lý, hoàn hoặc khấu trừ cọc và đồng bộ trạng thái phòng.
    public static function terminate(
        PDO $db,
        User $user,
        int $buildingId,
        int $contractId,
        string $terminatedAt,
        string $deductionAmount = '0.00',
        string $note = ''
    ): void {
        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $contract = self::inBuilding($db, $user, $buildingId, '', $contractId, true)[0] ?? null;
            if ($contract === null || !in_array(strtoupper($contract['status'] ?? ''), ['ACTIVE', 'DRAFT'], true)) {
                throw new DomainException('Hợp đồng không ở trạng thái có thể thanh lý.');
            }

            $roomId = (int) $contract['room_id'];
            RoomController::inBuilding($db, $buildingId, null, '', $roomId, true);

            $deposit = (float) ($contract['deposit_amount'] ?? 0);
            $deduction = max(0.0, (float) $deductionAmount);
            if ($deduction > $deposit) {
                throw new DomainException('Số tiền khấu trừ cọc không được vượt quá tiền cọc (' . number_format($deposit, 0, ',', '.') . ' đ).');
            }
            $refund = number_format(max(0.0, $deposit - $deduction), 2, '.', '');
            $deductionFormatted = number_format($deduction, 2, '.', '');

            $update = $db->prepare("UPDATE contracts
                SET status = 'TERMINATED', terminated_at = :terminated_at, termination_note = :note,
                    deposit_deduction_amount = :deduction, deposit_refund_amount = :refund
                WHERE id = :id");
            $update->execute([
                'terminated_at' => $terminatedAt,
                'note' => $note === '' ? null : $note,
                'deduction' => $deductionFormatted,
                'refund' => $refund,
                'id' => $contractId,
            ]);

            $deactivate = $db->prepare('UPDATE contract_members SET is_active = 0, left_at = COALESCE(left_at, :left_at)
                WHERE contract_id = :contract_id AND COALESCE(is_active, 1) = 1');
            $deactivate->execute(['left_at' => $terminatedAt, 'contract_id' => $contractId]);

            self::syncRoomStatus($db, $roomId);
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Kiểm tra các trạng thái vận hành được đổi khi phòng có ràng buộc hợp đồng.
    public static function setRoomOperationalStatus(PDO $db, User $user, int $buildingId, int $roomId, string $targetStatus): void
    {
        $target = strtoupper($targetStatus);
        if (!in_array($target, ['AVAILABLE', 'MAINTENANCE'], true)) {
            throw new DomainException('Chỉ chuyển thủ công giữa Trống và Bảo trì.');
        }

        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $room = RoomController::inBuilding($db, $buildingId, null, '', $roomId, true)[0] ?? null;
            if ($room === null) {
                throw new DomainException('Không tìm thấy phòng trong tòa nhà.');
            }

            $check = $db->prepare("SELECT id FROM contracts WHERE room_id = :room_id AND status IN ('ACTIVE', 'DRAFT') LIMIT 1 FOR UPDATE");
            $check->execute(['room_id' => $roomId]);
            if ($check->fetchColumn() !== false) {
                throw new DomainException('Phòng đang có hợp đồng hiệu lực hoặc đặt cọc, không thể đổi trạng thái thủ công.');
            }

            $statement = $db->prepare('UPDATE rooms SET status = :status WHERE id = :id');
            $statement->execute(['status' => $target, 'id' => $roomId]);
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Suy ra trạng thái phòng từ hợp đồng còn hiệu lực hoặc đang đặt cọc.
    private static function syncRoomStatus(PDO $db, int $roomId): void
    {
        $statement = $db->prepare("SELECT status FROM contracts WHERE room_id = :room_id AND status IN ('ACTIVE', 'DRAFT') FOR UPDATE");
        $statement->execute(['room_id' => $roomId]);
        $statuses = array_map('strtoupper', $statement->fetchAll(PDO::FETCH_COLUMN));

        $nextRoomStatus = 'AVAILABLE';
        if (in_array('ACTIVE', $statuses, true)) {
            $nextRoomStatus = 'OCCUPIED';
        } elseif (in_array('DRAFT', $statuses, true)) {
            $nextRoomStatus = 'RESERVED';
        }

        $update = $db->prepare("UPDATE rooms SET status = :next WHERE id = :id AND (UPPER(status) <> 'MAINTENANCE' OR :next_check <> 'AVAILABLE')");
        $update->execute(['next' => $nextRoomStatus, 'id' => $roomId, 'next_check' => $nextRoomStatus]);
    }

    // Từ chối các khoảng thuê giao nhau với hợp đồng của cùng phòng.
    private static function assertNoOverlap(PDO $db, int $roomId, ?string $startDate, ?string $endDate, ?int $excludeContractId): void
    {
        $sql = "SELECT id FROM contracts
            WHERE room_id = :room_id
              AND status IN ('ACTIVE', 'DRAFT')
              AND id <> :exclude_id
              AND (:end_a IS NULL OR start_date IS NULL OR start_date <= :end_b)
              AND (end_date IS NULL OR :start_a IS NULL OR end_date >= :start_b)
            LIMIT 1 FOR UPDATE";
        $statement = $db->prepare($sql);
        $statement->execute([
            'room_id' => $roomId,
            'exclude_id' => $excludeContractId ?? 0,
            'end_a' => $endDate,
            'end_b' => $endDate,
            'start_a' => $startDate,
            'start_b' => $startDate,
        ]);
        if ($statement->fetchColumn() !== false) {
            throw new DomainException('Khoảng thời gian hợp đồng bị chồng lấn với hợp đồng khác của phòng này.');
        }
    }

    // Dùng phạm vi tài khoản để xác minh hồ sơ được chọn cho hợp đồng.
    private static function assertTenantAllowed(PDO $db, User $user, int $buildingId, int $tenantId): void
    {
        if (strtolower($user->getRole()) === 'admin') {
            $statement = $db->prepare('SELECT id FROM tenants WHERE id = :id FOR UPDATE');
            $statement->execute(['id' => $tenantId]);
            if (!$statement->fetchColumn()) {
                throw new DomainException('Không tìm thấy hồ sơ cư dân.');
            }
            return;
        }
        if (!TenantController::inBuilding($db, $user, $buildingId, $tenantId)) {
            throw new DomainException('Hồ sơ cư dân không thuộc tòa nhà đang quản lý hoặc đang cư trú nơi khác.');
        }
    }

    // Ghi số tiền, phương thức, ghi chú và người xác nhận tiền cọc.
    private static function insertDepositReceipt(PDO $db, int $contractId, int $confirmerId, array $receipt): void
    {
        $code = trim((string) ($receipt['receipt_code'] ?? ''));
        if ($code === '') {
            $code = 'COC-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
        }
        $statement = $db->prepare('INSERT INTO contract_deposits (
                contract_id, receipt_code, amount, payment_method, transaction_ref, confirmed_by, paid_at, note
            ) VALUES (
                :contract_id, :receipt_code, :amount, :payment_method, :transaction_ref, :confirmed_by, NOW(), :note
            )');
        $statement->execute([
            'contract_id' => $contractId,
            'receipt_code' => $code,
            'amount' => $receipt['amount'],
            'payment_method' => strtoupper($receipt['payment_method'] ?? 'CASH'),
            'transaction_ref' => ($receipt['transaction_ref'] ?? '') === '' ? null : $receipt['transaction_ref'],
            'confirmed_by' => $confirmerId,
            'note' => ($receipt['note'] ?? '') === '' ? null : $receipt['note'],
        ]);
    }
}
