<?php

// Dựng sơ đồ phòng theo tầng và xử lý tạo, sửa hoặc xóa phòng theo quyền tương ứng.

namespace App\Controllers\Manager;

use App\Core\Config;
use App\Core\Database;
use App\Core\Form;
use App\Middlewares\AuthMiddleware;
use App\Model\Building;
use App\Model\Room;
use DomainException;
use PDOException;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../../Core/Form.php';
require_once __DIR__ . '/../../Models/Room.php';

final class RoomController
{
    // Kết hợp tòa nhà đang chọn với bộ lọc tầng và trạng thái để dựng sơ đồ.
    public static function index(): void
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $db = Database::getConnection();
        $buildingContext = Building::resolveContext($db, $user, Form::id($_GET['building_id'] ?? null), isset($_GET['building_id']));
        $buildings = $buildingContext['buildings'];
        $buildingId = $buildingContext['building_id'];
        $building = $buildingContext['building'];
        if (isset($_GET['building_id']) && $building === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return;
        }

        $floors = $buildingId === null ? [] : Building::floors($db, $buildingId);
        $floorId = Form::id($_GET['floor_id'] ?? null);
        $floorFilter = Form::text($_GET, 'floor_id');
        if ($floorFilter !== '' && ($floorId === null || !in_array($floorId, array_map('intval', array_column($floors, 'id')), true))) {
            http_response_code(404);
            echo 'Không tìm thấy tầng thuộc tòa nhà.';
            return;
        }

        $status = Form::text($_GET, 'status');
        $status = isset(Room::STATUSES[$status]) ? $status : '';
        $rooms = $buildingId === null ? [] : Room::inBuilding($db, $buildingId, $floorId, $status);
        $activeContractsByRoom = [];
        if ($buildingId !== null) {
            $cStmt = $db->prepare("SELECT c.room_id, c.id FROM contracts c
                JOIN rooms r ON r.id = c.room_id
                WHERE r.building_id = :b AND c.status IN ('ACTIVE', 'DRAFT')
                ORDER BY c.id DESC");
            $cStmt->execute(['b' => $buildingId]);
            foreach ($cStmt->fetchAll() as $row) {
                $activeContractsByRoom[(int) $row['room_id']] ??= (int) $row['id'];
            }
        }
        $counts = array_fill_keys(array_keys(Room::STATUSES), 0);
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
        $pageView = __DIR__ . '/../../Views/manager/rooms/index.php';
        require __DIR__ . '/../../Views/layouts/workspace.php';
    }

    // Giữ giá trị biểu mẫu khi có lỗi và gửi dữ liệu đã kiểm tra sang model Room.
    public static function edit(): void
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $db = Database::getConnection();
        $buildingId = Form::id($_GET['building_id'] ?? null);
        $building = $buildingId === null ? null : (Building::visible($db, $user, $buildingId)[0] ?? null);
        if ($building === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return;
        }

        $roomId = Form::id($_GET['id'] ?? null);
        $room = $roomId === null ? null : (Room::inBuilding($db, $buildingId, null, '', $roomId)[0] ?? null);
        if (isset($_GET['id']) && $room === null) {
            http_response_code(404);
            echo 'Không tìm thấy phòng trong phạm vi của bạn.';
            return;
        }

        $floors = Building::floors($db, $buildingId);
        $requestedFloor = Form::id($_GET['floor_id'] ?? null);
        $floorIds = array_map('intval', array_column($floors, 'id'));
        $preferredFloor = in_array($requestedFloor, $floorIds, true) ? $requestedFloor : ($floors[0]['id'] ?? '');
        $values = [
            'floor_id' => (string) ($room['floor_id'] ?? $preferredFloor),
            'room_code' => $room['room_code'] ?? Form::text($_GET, 'next_code'),
            'base_price' => $room['base_price'] ?? Form::text($_GET, 'base_price'),
            'max_occupants' => (string) ($room['max_occupants'] ?? Form::text($_GET, 'max_occupants')),
        ];
        $errors = [];
        $notice = $_SESSION['room_notice'] ?? '';
        unset($_SESSION['room_notice']);
        $boardUrl = Config::url('/manager/rooms?building_id=' . $buildingId);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực. Mở lại trang để tiếp tục.';
                return;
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
                    Room::save($db, $user, $buildingId, $roomId, [
                        'floor_id' => $floorId,
                        'room_code' => $values['room_code'],
                        'base_price' => $values['base_price'],
                        'max_occupants' => $capacity,
                    ]);
                    if ($roomId === null && isset($_POST['save_and_next'])) {
                        $nextCode = self::suggestNextRoomCode($values['room_code']);
                        $_SESSION['room_notice'] = "Đã thêm phòng {$values['room_code']}. Tiếp tục nhập phòng mới.";
                        header('Location: ' . Config::url(
                            '/manager/rooms/edit?building_id=' . $buildingId
                            . '&floor_id=' . $floorId
                            . '&next_code=' . urlencode($nextCode)
                            . '&base_price=' . urlencode($values['base_price'])
                            . '&max_occupants=' . $capacity
                        ), true, 303);
                        return;
                    }
                    $_SESSION['room_notice'] = $roomId === null ? 'Đã thêm phòng.' : 'Đã cập nhật phòng.';
                    header('Location: ' . $boardUrl, true, 303);
                    return;
                } catch (DomainException $failure) {
                    $errors['details'] = $failure->getMessage();
                } catch (PDOException $failure) {
                    if ((int) ($failure->errorInfo[1] ?? 0) !== 1062) {
                        throw $failure;
                    }
                    $errors['room_code'] = 'Mã phòng đã tồn tại trong tòa nhà này.';
                }
            }
            http_response_code(422);
        }

        $title = $roomId === null ? 'Thêm phòng' : 'Sửa phòng';
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        $pageView = __DIR__ . '/../../Views/manager/rooms/form.php';
        require __DIR__ . '/../../Views/layouts/workspace.php';
    }

    // Xác nhận phòng và quyền Admin trước khi gọi quy tắc xóa phòng trong model.
    public static function delete(): void
    {
        $admin = AuthMiddleware::requireRole('admin');
        $db = Database::getConnection();
        $buildingId = Form::id($_GET['building_id'] ?? null);
        $id = Form::id($_GET['id'] ?? null);
        $building = $buildingId === null ? null : (Building::visible($db, $admin, $buildingId)[0] ?? null);
        $room = $building === null || $id === null ? null : (Room::inBuilding($db, $buildingId, null, '', $id)[0] ?? null);
        if ($room === null) {
            http_response_code(404);
            echo 'Không tìm thấy phòng trong tòa nhà.';
            return;
        }

        $error = '';
        $cancelUrl = Config::url('/manager/rooms?building_id=' . $buildingId);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực. Mở lại trang để tiếp tục.';
                return;
            }

            try {
                Room::delete($db, $admin, $buildingId, $id);
                $_SESSION['room_notice'] = 'Đã xóa phòng.';
                header('Location: ' . $cancelUrl, true, 303);
                return;
            } catch (DomainException $failure) {
                $error = $failure->getMessage();
                http_response_code(409);
            }
        }

        $title = 'Xóa phòng';
        $itemName = ($room['room_code'] ?? 'Phòng #' . $id) . ' · ' . ($building['name'] ?? 'Tòa nhà #' . $buildingId);
        $description = 'Xác nhận xóa phòng này khỏi sơ đồ. Chỉ phòng đã giải phóng và chưa có dữ liệu nghiệp vụ mới xóa được.';
        $dashboardUrl = AuthMiddleware::dashboardUrl('admin');
        $pageView = __DIR__ . '/../../Views/layouts/confirm_delete.php';
        require __DIR__ . '/../../Views/layouts/workspace.php';
    }

    // Báo lỗi tầng, mã phòng, sức chứa và đơn giá ngay ở các trường nhập liệu.
    private static function validate(array $values, array $floors, ?int $floorId, ?int $capacity): array
    {
        $errors = [];
        if ($floorId === null || !in_array($floorId, array_map('intval', array_column($floors, 'id')), true)) {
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
        if (preg_match('/^(.*?)(\d+)$/', $code, $m)) {
            $num = (int) $m[2] + 1;
            return $m[1] . str_pad((string) $num, strlen($m[2]), '0', STR_PAD_LEFT);
        }
        return '';
    }
}
