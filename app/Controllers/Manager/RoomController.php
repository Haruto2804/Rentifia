<?php

// Dựng sơ đồ phòng theo tầng và xử lý tạo, sửa hoặc xóa phòng theo quyền tương ứng.

namespace App\Controllers\Manager;

use App\Core\Config;
use App\Core\Database;
use App\Core\Form;
use App\Middlewares\AuthMiddleware;
use App\Controllers\Domain\BuildingController;
use App\Controllers\Domain\RoomController as DomainRoomController;
use DomainException;
use PDOException;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../../Core/Form.php';
require_once __DIR__ . '/../Domain/RoomController.php';

final class RoomController
{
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
        if ($floorFilter !== '' && !DomainRoomController::hasFloor($floors, $floorId)) {
            http_response_code(404);
            echo 'Không tìm thấy tầng thuộc tòa nhà.';
            return null;
        }

        $status = Form::text($_GET, 'status');
        if (!isset(DomainRoomController::STATUSES[$status])) {
            $status = '';
        }

        $rooms = [];
        $activeContractsByRoom = [];
        if ($buildingId !== null) {
            $rooms = DomainRoomController::inBuilding($db, $buildingId, $floorId, $status);
            $activeContractsByRoom = DomainRoomController::latestContractIdsByRoom($db, $buildingId);
        }

        // Đếm phòng theo trạng thái và gom phòng theo tầng để hiển thị.
        $counts = [];
        foreach (DomainRoomController::STATUSES as $key => $label) {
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

    // Giữ giá trị biểu mẫu khi có lỗi và gửi dữ liệu đã kiểm tra sang DomainRoomController.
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
            $room = DomainRoomController::findInBuilding($db, $buildingId, $roomId);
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
        if (DomainRoomController::hasFloor($floors, $requestedFloor)) {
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
                    DomainRoomController::save($db, $user, $buildingId, $roomId, [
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
    public static function delete(): ?array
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
            $room = DomainRoomController::findInBuilding($db, $buildingId, $id);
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
                DomainRoomController::delete($db, $admin, $buildingId, $id);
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
        if (!DomainRoomController::hasFloor($floors, $floorId)) {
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
}
