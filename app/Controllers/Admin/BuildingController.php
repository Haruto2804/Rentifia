<?php

// Admin cấu hình tòa nhà, tầng, người quản lý và tài khoản chủ trọ nhận tiền cho từng tòa.

namespace App\Controllers\Admin;

use App\Core\Config;
use App\Core\Database;
use App\Core\Form;
use App\Middlewares\AuthMiddleware;
use App\Controllers\Domain\BuildingController as DomainBuildingController;
use App\Controllers\Domain\ManagerBankAccountController;
use App\Controllers\Domain\ServiceController;
use DomainException;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../../Core/Form.php';
require_once __DIR__ . '/../Domain/BuildingController.php';
require_once __DIR__ . '/../Domain/ServiceController.php';

final class BuildingController
{
    // Lấy dữ liệu phòng thực tế theo tòa rồi đưa danh sách vào giao diện quản trị.
    public static function index(): ?array
    {
        $admin = AuthMiddleware::requireRole('admin');
        $buildings = DomainBuildingController::inventory(Database::getConnection(), $admin);
        $notice = $_SESSION['building_list_notice'] ?? '';
        unset($_SESSION['building_list_notice']);
        $title = 'Tòa nhà và tầng';
        $dashboardUrl = AuthMiddleware::dashboardUrl('admin');
        return compact(
            'buildings', 'notice', 'title', 'dashboardUrl',
        );
    }

    // GET mở biểu mẫu. POST kiểm tra mã chống giả mạo và lưu cả thông tin tòa nhà lẫn thay đổi tầng.
    public static function edit(): ?array
    {
        $admin = AuthMiddleware::requireRole('admin');
        $db = Database::getConnection();
        $id = Form::id($_GET['id'] ?? null);
        $building = $id === null ? null : (DomainBuildingController::visible($db, $admin, $id)[0] ?? null);
        if (isset($_GET['id']) && $building === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà.';
            return null;
        }

        $floors = $id === null ? [] : DomainBuildingController::floors($db, $id);
        $managers = DomainBuildingController::activeManagers($db);
        $managerBankAccount = empty($building['manager_id']) ? null : ManagerBankAccountController::current($db, (int) $building['manager_id']);
        $values = [
            'name' => $building['name'] ?? '',
            'address' => $building['address'] ?? '',
            'manager_id' => (string) ($building['manager_id'] ?? ''),
            'bank_id' => $building['bank_id'] ?? '',
            'bank_account_no' => $building['bank_account_no'] ?? '',
            'bank_account_name' => $building['bank_account_name'] ?? '',
        ];
        $floorNames = array_column($floors, 'name', 'id');
        $newFloors = [''];
        $removed = [];
        $errors = [];

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực. Mở lại trang để tiếp tục.';
                return null;
            }
            $values = [
                'name' => Form::text($_POST, 'name'),
                'address' => Form::text($_POST, 'address'),
                'manager_id' => Form::text($_POST, 'manager_id'),
                'bank_id' => Form::text($_POST, 'bank_id'),
                'bank_account_no' => Form::text($_POST, 'bank_account_no'),
                'bank_account_name' => mb_strtoupper(Form::text($_POST, 'bank_account_name'), 'UTF-8'),
            ];
            $submitted = $_POST['floors'] ?? [];
            $submittedNew = $_POST['new_floors'] ?? [];
            $submittedRemoved = $_POST['remove_floors'] ?? [];
            if (!is_array($submitted) || !is_array($submittedNew) || !is_array($submittedRemoved)) {
                http_response_code(422);
                echo 'Dữ liệu tầng không hợp lệ.';
                return null;
            }
            foreach ($floorNames as $floorId => $name) {
                if (array_key_exists($floorId, $submitted)) {
                    $floorNames[$floorId] = Form::text($submitted, (string) $floorId);
                }
            }
            $newFloors = array_values(array_map(
                static fn($name) => is_string($name) ? trim($name) : '',
                $submittedNew
            ));
            $removed = array_values(array_filter(array_map([Form::class, 'id'], $submittedRemoved), static fn($id) => $id !== null));

            $managerId = Form::id($values['manager_id']);
            $errors = self::validate($values, $managerId, $floorNames, $newFloors, $removed);
            if (!$errors) {
                try {
                    $saved = DomainBuildingController::save($db, $admin, $id, [
                        'name' => $values['name'],
                        'address' => $values['address'],
                        'manager_id' => $managerId,
                        'bank_id' => $values['bank_id'] === '' ? null : $values['bank_id'],
                        'bank_account_no' => $values['bank_account_no'] === '' ? null : $values['bank_account_no'],
                        'bank_account_name' => $values['bank_account_name'] === '' ? null : $values['bank_account_name'],
                    ], $floorNames, array_values(array_filter($newFloors, static fn ($name) => $name !== '')), $removed);
                    if ($id === null && isset($_POST['seed_default_services'])) {
                        foreach ([
                            ['name' => 'Điện sinh hoạt', 'calc_type' => 'METER', 'current_price' => '3500.00', 'unit' => 'kWh', 'is_active' => 1],
                            ['name' => 'Nước máy', 'calc_type' => 'METER', 'current_price' => '18000.00', 'unit' => 'm3', 'is_active' => 1],
                            ['name' => 'Internet & Rác', 'calc_type' => 'FIXED_ROOM', 'current_price' => '150000.00', 'unit' => 'Phòng/Tháng', 'is_active' => 1],
                            ['name' => 'Giữ xe máy', 'calc_type' => 'PER_UNIT', 'current_price' => '120000.00', 'unit' => 'Xe/Tháng', 'is_active' => 1],
                        ] as $svc) {
                            ServiceController::save($db, $admin, $saved, null, $svc);
                        }
                    }
                    $_SESSION['building_notice'] = 'Đã lưu tòa nhà và các tầng.';
                    header('Location: ' . Config::url('/admin/buildings/edit.php?id=' . $saved), true, 303);
                    return null;
                } catch (DomainException $failure) {
                    $errors[] = $failure->getMessage();
                }
            }
            http_response_code(422);
        }

        $notice = $_SESSION['building_notice'] ?? '';
        unset($_SESSION['building_notice']);
        $title = $id === null ? 'Thêm tòa nhà' : 'Sửa tòa nhà';
        $dashboardUrl = AuthMiddleware::dashboardUrl('admin');
        return compact(
            'id', 'floors', 'managers', 'managerBankAccount', 'values',
            'floorNames', 'newFloors', 'removed', 'errors', 'notice',
            'title', 'dashboardUrl',
        );
    }

    // Hiện trang xác nhận trước khi gọi controller kiểm tra tòa nhà còn phụ thuộc dữ liệu hay không.
    public static function delete(): ?array
    {
        $admin = AuthMiddleware::requireRole('admin');
        $db = Database::getConnection();
        $id = Form::id($_GET['id'] ?? null);
        $building = $id === null ? null : (DomainBuildingController::visible($db, $admin, $id)[0] ?? null);
        if ($building === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà.';
            return null;
        }

        $error = '';
        $cancelUrl = Config::url('/admin/buildings/index.php');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực. Mở lại trang để tiếp tục.';
                return null;
            }

            try {
                DomainBuildingController::delete($db, $admin, $id);
                $_SESSION['building_list_notice'] = 'Đã xóa tòa nhà.';
                header('Location: ' . $cancelUrl, true, 303);
                return null;
            } catch (DomainException $failure) {
                $error = $failure->getMessage();
                http_response_code(409);
            }
        }

        $title = 'Xóa tòa nhà';
        $itemName = $building['name'] ?? 'Tòa nhà #' . $id;
        $description = 'Thao tác này xóa tòa nhà cùng các tầng trống. Tòa nhà cần hết dữ liệu phụ thuộc để xóa.';
        $dashboardUrl = AuthMiddleware::dashboardUrl('admin');
        return compact(
            'error', 'cancelUrl', 'title', 'itemName', 'description',
            'dashboardUrl',
        );
    }

    // Gom lỗi theo tên trường để người dùng sửa dữ liệu mà vẫn giữ các giá trị vừa nhập.
    private static function validate(array $building, ?int $managerId, array $floors, array $newFloors, array $removed): array
    {
        $errors = [];
        if ($building['name'] === '' || mb_strlen($building['name'], 'UTF-8') > 50) {
            $errors[] = 'Nhập tên tòa nhà, tối đa 50 ký tự.';
        }
        if ($building['address'] === '' || mb_strlen($building['address'], 'UTF-8') > 255) {
            $errors[] = 'Nhập địa chỉ, tối đa 255 ký tự.';
        }
        if ($building['manager_id'] !== '' && $managerId === null) {
            $errors[] = 'Mã Manager không hợp lệ.';
        }
        if ($building['bank_id'] !== '' && !preg_match('/^[0-9]{6}$/D', $building['bank_id'])) {
            $errors[] = 'Nhập mã BIN ngân hàng gồm 6 chữ số.';
        }
        $accountNo = $building['bank_account_no'] ?? '';
        if ($accountNo !== '' && !preg_match('/^[A-Za-z0-9]{4,19}$/D', $accountNo)) {
            $errors[] = 'Nhập số tài khoản từ 4 đến 19 ký tự chữ hoặc số.';
        }
        if (mb_strlen($building['bank_account_name'] ?? '', 'UTF-8') > 100) {
            $errors[] = 'Tên chủ tài khoản tối đa 100 ký tự.';
        }
        foreach ($floors as $id => $name) {
            if (!in_array((int) $id, $removed, true) && ($name === '' || mb_strlen($name, 'UTF-8') > 50)) {
                $errors[] = 'Tên tầng hiện có cần từ 1 đến 50 ký tự.';
                break;
            }
        }
        foreach ($newFloors as $name) {
            if (mb_strlen($name, 'UTF-8') > 50) {
                $errors[] = 'Tên tầng mới tối đa 50 ký tự.';
                break;
            }
        }
        return $errors;
    }
}
