<?php

require_once __DIR__ . '/../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Core/Config.php';
require_once __DIR__ . '/../Core/Form.php';
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/BuildingController.php';
require_once __DIR__ . '/ContractController.php';

final class RoomController
{
    // Dùng quyền theo tòa và mã CSRF khi nhận thao tác thay đổi trạng thái vận hành của phòng.
    public static function changeStatus(): void
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !Form::hasValidToken()) {
            http_response_code(403);
            echo 'Phiên biểu mẫu đã hết hiệu lực.';
            return;
        }
        $db = Database::getConnection();
        $buildingId = Form::id($_POST['building_id'] ?? null);
        $roomId = Form::id($_POST['room_id'] ?? null);
        $target = Form::text($_POST, 'status');
        if ($buildingId === null || $roomId === null) {
            http_response_code(422);
            echo 'Thiếu thông tin phòng.';
            return;
        }
        try {
            ContractController::setRoomOperationalStatus($db, $user, $buildingId, $roomId, $target);
            $_SESSION['room_notice'] = 'Đã cập nhật trạng thái phòng.';
            header('Location: ' . Config::url('/manager/rooms/index.php?building_id=' . $buildingId), true, 303);
        } catch (DomainException $e) {
            $_SESSION['room_notice'] = $e->getMessage();
            header('Location: ' . Config::url('/manager/rooms/index.php?building_id=' . $buildingId), true, 303);
        }
    }

    // Kết hợp tòa nhà đang chọn với bộ lọc tầng và trạng thái để dựng sơ đồ.
    public static function index(): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $db = Database::getConnection();

        // Chọn tòa nhà trong phạm vi được quản lý.
        $requestedId = Form::id($_GET['building_id'] ?? null);
        $hasBuildingFilter = isset($_GET['building_id']);
        $buildingContext = BuildingController::resolveContext($db, $user, $requestedId, $hasBuildingFilter);
        $buildings = $buildingContext['buildings'];
        $buildingId = $buildingContext['building_id'];
        $building = $buildingContext['building'];
        if ($hasBuildingFilter && $building === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return null;
        }

        $floors = [];
        if ($buildingId !== null) {
            $floors = BuildingController::floors($db, $buildingId);
        }

        // Bỏ trống bộ lọc nghĩa là xem tất cả các tầng.
        $floorId = Form::id($_GET['floor_id'] ?? null);
        $floorFilter = Form::text($_GET, 'floor_id');
        if ($floorFilter !== '' && !self::hasFloor($floors, $floorId)) {
            http_response_code(404);
            echo 'Không tìm thấy tầng thuộc tòa nhà.';
            return null;
        }

        $status = Form::text($_GET, 'status');
        if (!isset(self::STATUSES[$status])) {
            $status = '';
        }

        $rooms = [];
        $activeContractsByRoom = [];
        if ($buildingId !== null) {
            $rooms = self::inBuilding($db, $buildingId, $floorId, $status);
            $activeContractsByRoom = self::latestContractIdsByRoom($db, $buildingId);
        }

        // Đếm phòng theo trạng thái và gom phòng theo tầng để hiển thị.
        $counts = [];
        foreach (self::STATUSES as $key => $label) {
            $counts[$key] = 0;
        }
        $groups = [];
        foreach ($rooms as $room) {
            $roomStatus = strtoupper($room['status'] ?? '');
            if (isset($counts[$roomStatus])) {
                $counts[$roomStatus]++;
            }
            $groups[$room['floor_id']][] = $room;
        }

        $notice = $_SESSION['room_notice'] ?? '';
        unset($_SESSION['room_notice']);
        $canDeleteRooms = strtolower($user->getRole()) === 'admin';
        $title = 'Sơ đồ phòng';
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        return compact(
            'buildings', 'buildingId', 'building', 'floors', 'floorId',
            'status', 'rooms', 'activeContractsByRoom', 'counts', 'groups',
            'notice', 'canDeleteRooms', 'title', 'dashboardUrl',
        );
    }

    // Giữ giá trị biểu mẫu khi có lỗi và gửi dữ liệu đã kiểm tra sang RoomController.
    public static function edit(): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $db = Database::getConnection();
        $buildingId = Form::id($_GET['building_id'] ?? null);
        $building = null;
        if ($buildingId !== null) {
            $buildings = BuildingController::visible($db, $user, $buildingId);
            $building = $buildings[0] ?? null;
        }
        if ($building === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return null;
        }

        $roomId = Form::id($_GET['id'] ?? null);
        // Chỉ lấy dữ liệu cũ khi sửa phòng.
        $room = null;
        if ($roomId !== null) {
            $room = self::findInBuilding($db, $buildingId, $roomId);
        }
        if (isset($_GET['id']) && $room === null) {
            http_response_code(404);
            echo 'Không tìm thấy phòng trong phạm vi của bạn.';
            return null;
        }

        $floors = BuildingController::floors($db, $buildingId);
        $requestedFloor = Form::id($_GET['floor_id'] ?? null);
        // Nếu chưa chọn tầng hợp lệ, gợi ý tầng đầu tiên cho phòng mới.
        $preferredFloor = $floors[0]['id'] ?? '';
        if (self::hasFloor($floors, $requestedFloor)) {
            $preferredFloor = $requestedFloor;
        }

        // Khi sửa, ưu tiên dữ liệu đang lưu của phòng.
        $values = [
            'floor_id' => (string) ($room['floor_id'] ?? $preferredFloor),
            'room_code' => $room['room_code'] ?? Form::text($_GET, 'next_code'),
            'base_price' => $room['base_price'] ?? Form::text($_GET, 'base_price'),
            'max_occupants' => (string) ($room['max_occupants'] ?? Form::text($_GET, 'max_occupants')),
        ];
        $errors = [];
        $notice = $_SESSION['room_notice'] ?? '';
        unset($_SESSION['room_notice']);
        $boardUrl = Config::url('/manager/rooms/index.php?building_id=' . $buildingId);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực. Mở lại trang để tiếp tục.';
                return null;
            }
            $values = [
                'floor_id' => Form::text($_POST, 'floor_id'),
                'room_code' => mb_strtoupper(Form::text($_POST, 'room_code'), 'UTF-8'),
                'base_price' => Form::text($_POST, 'base_price'),
                'max_occupants' => Form::text($_POST, 'max_occupants'),
            ];
            $floorId = Form::id($values['floor_id']);
            $capacity = Form::id($values['max_occupants']);
            $errors = self::validate($values, $floors, $floorId, $capacity);
            if (!$errors) {
                try {
                    self::save($db, $user, $buildingId, $roomId, [
                        'floor_id' => $floorId,
                        'room_code' => $values['room_code'],
                        'base_price' => $values['base_price'],
                        'max_occupants' => $capacity,
                    ]);
                    self::redirectAfterSave($roomId, $buildingId, $values, $boardUrl);
                    return null;
                } catch (DomainException $failure) {
                    $errors['details'] = $failure->getMessage();
                } catch (PDOException $failure) {
                    // MySQL trả mã 1062 khi trùng khóa duy nhất.
                    if ((int) ($failure->errorInfo[1] ?? 0) !== 1062) {
                        throw $failure;
                    }
                    $errors['room_code'] = 'Mã phòng đã tồn tại trong tòa nhà này.';
                }
            }
            http_response_code(422);
        }

        $title = 'Thêm phòng';
        if ($roomId !== null) {
            $title = 'Sửa phòng';
        }
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        return compact(
            'buildingId', 'building', 'roomId', 'floors', 'values',
            'errors', 'notice', 'boardUrl', 'title', 'dashboardUrl',
        );
    }

    // Bình thường quay về sơ đồ. Nếu thêm tiếp thì gợi ý mã và giữ giá, tầng, sức chứa.
    private static function redirectAfterSave(?int $roomId, int $buildingId, array $values, string $boardUrl): void
    {
        $destination = $boardUrl;
        if ($roomId !== null) {
            $_SESSION['room_notice'] = 'Đã cập nhật phòng.';
        } elseif (isset($_POST['save_and_next'])) {
            $nextCode = self::suggestNextRoomCode($values['room_code']);
            $_SESSION['room_notice'] = "Đã thêm phòng {$values['room_code']}. Tiếp tục nhập phòng mới.";
            $query = http_build_query([
                'building_id' => $buildingId,
                'floor_id' => (int) $values['floor_id'],
                'next_code' => $nextCode,
                'base_price' => $values['base_price'],
                'max_occupants' => (int) $values['max_occupants'],
            ]);
            $destination = Config::url('/manager/rooms/edit.php?' . $query);
        } else {
            $_SESSION['room_notice'] = 'Đã thêm phòng.';
        }

        header('Location: ' . $destination, true, 303);
    }

    // Xác nhận phòng và quyền Admin trước khi gọi quy tắc xóa phòng trong controller.
    public static function confirmDelete(): ?array
    {
        $admin = AuthMiddleware::requireRole('admin');
        $db = Database::getConnection();
        $buildingId = Form::id($_GET['building_id'] ?? null);
        $id = Form::id($_GET['id'] ?? null);
        $building = null;
        if ($buildingId !== null) {
            $buildings = BuildingController::visible($db, $admin, $buildingId);
            $building = $buildings[0] ?? null;
        }
        $room = null;
        if ($building !== null && $id !== null) {
            $room = self::findInBuilding($db, $buildingId, $id);
        }
        if ($room === null) {
            http_response_code(404);
            echo 'Không tìm thấy phòng trong tòa nhà.';
            return null;
        }

        $error = '';
        $cancelUrl = Config::url('/manager/rooms/index.php?building_id=' . $buildingId);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực. Mở lại trang để tiếp tục.';
                return null;
            }

            try {
                self::delete($db, $admin, $buildingId, $id);
                $_SESSION['room_notice'] = 'Đã xóa phòng.';
                header('Location: ' . $cancelUrl, true, 303);
                return null;
            } catch (DomainException $failure) {
                $error = $failure->getMessage();
                http_response_code(409);
            }
        }

        $title = 'Xóa phòng';
        $itemName = ($room['room_code'] ?? 'Phòng #' . $id) . ' · ' . ($building['name'] ?? 'Tòa nhà #' . $buildingId);
        $description = 'Xác nhận xóa phòng này khỏi sơ đồ. Chỉ phòng đã giải phóng và chưa có dữ liệu nghiệp vụ mới xóa được.';
        $dashboardUrl = AuthMiddleware::dashboardUrl('admin');
        return compact(
            'buildingId', 'error', 'cancelUrl', 'title', 'itemName',
            'description', 'dashboardUrl',
        );
    }

    // Báo lỗi tầng, mã phòng, sức chứa và đơn giá ngay ở các trường nhập liệu.
    private static function validate(array $values, array $floors, ?int $floorId, ?int $capacity): array
    {
        $errors = [];
        if (!self::hasFloor($floors, $floorId)) {
            $errors['floor_id'] = 'Chọn tầng thuộc tòa nhà đang quản lý.';
        }
        if ($values['room_code'] === '' || mb_strlen($values['room_code'], 'UTF-8') > 20) {
            $errors['room_code'] = 'Nhập mã phòng, tối đa 20 ký tự.';
        }
        if (!preg_match('/^[0-9]{1,16}(?:\.[0-9]{1,2})?$/D', $values['base_price'])) {
            $errors['base_price'] = 'Giá niêm yết cần là số không âm, tối đa 2 số thập phân.';
        }
        if ($capacity === null || $capacity > 127) {
            $errors['max_occupants'] = 'Sức chứa cần là số nguyên từ 1 đến 127.';
        }
        return $errors;
    }

    // Tăng phần số cuối khi nút lưu và thêm tiếp cần gợi ý mã phòng kế tiếp.
    private static function suggestNextRoomCode(string $code): string
    {
        // Ví dụ A009 gồm tiền tố A và phần số 009. Mã tiếp theo là A010.
        if (!preg_match('/^(.*?)(\d+)$/', $code, $parts)) {
            return '';
        }

        $prefix = $parts[1];
        $digits = $parts[2];
        $nextNumber = (int) $digits + 1;
        $nextDigits = str_pad((string) $nextNumber, strlen($digits), '0', STR_PAD_LEFT);
        return $prefix . $nextDigits;
    }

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
