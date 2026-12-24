<?php

// Kết nối danh mục dịch vụ, danh sách cư trú và phương tiện với các controller theo tòa nhà.

namespace App\Controllers\Manager;

use App\Core\Config;
use App\Core\Database;
use App\Core\Form;
use App\Middlewares\AuthMiddleware;
use App\Controllers\Domain\BuildingController;
use App\Controllers\Domain\ContractController;
use App\Controllers\Domain\ResidenceController;
use App\Controllers\Domain\ServiceController;
use App\Controllers\Domain\TenantController;
use DomainException;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../../Core/Form.php';
require_once __DIR__ . '/../Domain/ServiceController.php';
require_once __DIR__ . '/../Domain/ResidenceController.php';

final class ServiceResidenceController
{
    // Mở danh mục dịch vụ và kiểm tra biểu mẫu trước khi tạo hoặc sửa đơn giá.
    public static function services(): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $db = Database::getConnection();
        $buildingContext = BuildingController::resolveContext($db, $user, Form::id($_GET['building_id'] ?? null), isset($_GET['building_id']));
        $buildings = $buildingContext['buildings'];
        $buildingId = $buildingContext['building_id'];
        $building = $buildingContext['building'];
        if (isset($_GET['building_id']) && $building === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return null;
        }

        $errors = [];
        if ($building !== null && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực.';
                return null;
            }
            $serviceId = Form::id($_POST['service_id'] ?? null);
            $name = Form::text($_POST, 'name');
            $calcType = strtoupper(Form::text($_POST, 'calc_type'));
            $price = Form::text($_POST, 'current_price');
            $unit = Form::text($_POST, 'unit');
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if ($name === '' || mb_strlen($name, 'UTF-8') > 100) {
                $errors[] = 'Nhập tên dịch vụ (tối đa 100 ký tự).';
            }
            if (!isset(ServiceController::CALC_TYPES[$calcType])) {
                $errors[] = 'Chọn cách tính giá hợp lệ.';
            }
            if (!preg_match('/^[0-9]{1,16}(?:\.[0-9]{1,2})?$/D', $price)) {
                $errors[] = 'Đơn giá dịch vụ không hợp lệ.';
            }
            if ($unit === '' || mb_strlen($unit, 'UTF-8') > 20) {
                $errors[] = 'Nhập đơn vị tính (tối đa 20 ký tự).';
            }

            if (!$errors) {
                try {
                    ServiceController::save($db, $user, $buildingId, $serviceId, [
                        'name' => $name,
                        'calc_type' => $calcType,
                        'current_price' => $price,
                        'unit' => $unit,
                        'is_active' => $isActive,
                    ]);
                    $_SESSION['service_notice'] = $serviceId === null ? 'Đã thêm dịch vụ tòa nhà.' : 'Đã cập nhật đơn giá dịch vụ.';
                    header('Location: ' . Config::url('/manager/services/index.php?building_id=' . $buildingId), true, 303);
                    return null;
                } catch (DomainException $e) {
                    $errors[] = $e->getMessage();
                }
            }
            http_response_code(422);
        }

        $services = $buildingId === null ? [] : ServiceController::inBuilding($db, $user, $buildingId);
        $notice = $_SESSION['service_notice'] ?? '';
        unset($_SESSION['service_notice']);
        $title = 'Bảng giá dịch vụ';
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        return compact(
            'buildings', 'buildingId', 'building', 'errors', 'services',
            'notice', 'title', 'dashboardUrl',
        );
    }

    // Tách đăng ký và xóa dịch vụ theo hợp đồng, sau khi xác nhận phạm vi thao tác.
    public static function contractServices(): void
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !Form::hasValidToken()) {
            http_response_code(403);
            echo 'Phiên biểu mẫu đã hết hiệu lực.';
            return;
        }
        $db = Database::getConnection();
        $buildingId = Form::id($_POST['building_id'] ?? null);
        $contractId = Form::id($_POST['contract_id'] ?? null);
        $serviceId = Form::id($_POST['service_id'] ?? null);
        $action = Form::text($_POST, 'action');
        if ($buildingId === null || $contractId === null || $serviceId === null) {
            http_response_code(422);
            echo 'Thiếu thông tin hợp đồng hoặc dịch vụ.';
            return;
        }
        try {
            if ($action === 'remove') {
                ServiceController::removeFromContract($db, $user, $buildingId, $contractId, $serviceId);
                $_SESSION['contract_notice'] = 'Đã hủy đăng ký dịch vụ khỏi hợp đồng.';
            } else {
                $qty = Form::id($_POST['quantity'] ?? 1) ?? 1;
                ServiceController::registerForContract($db, $user, $buildingId, $contractId, $serviceId, $qty);
                $_SESSION['contract_notice'] = 'Đã cập nhật dịch vụ cho hợp đồng.';
            }
        } catch (DomainException $e) {
            $_SESSION['contract_notice'] = $e->getMessage();
        }
        header('Location: ' . Config::url('/manager/contracts/show.php?building_id=' . $buildingId . '&id=' . $contractId), true, 303);
    }

    // Dùng ngày kiểm tra, tầng và tòa nhà để lấy danh sách cư trú R2.
    public static function residence(): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $db = Database::getConnection();
        $buildingContext = BuildingController::resolveContext($db, $user, Form::id($_GET['building_id'] ?? null), isset($_GET['building_id']));
        $buildings = $buildingContext['buildings'];
        $buildingId = $buildingContext['building_id'];
        $building = $buildingContext['building'];
        if (isset($_GET['building_id']) && $building === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return null;
        }

        $floors = $buildingId === null ? [] : BuildingController::floors($db, $buildingId);
        $floorId = Form::id($_GET['floor_id'] ?? null);
        $checkDate = Form::text($_GET, 'check_date');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $checkDate)) {
            $checkDate = date('Y-m-d');
        }

        $residents = $buildingId === null ? [] : ResidenceController::r2List($db, $user, $buildingId, $floorId, $checkDate);
        $vehicles = $buildingId === null ? [] : ResidenceController::vehicles($db, $user, $buildingId);
        $activeContracts = $buildingId === null ? [] : ContractController::inBuilding($db, $user, $buildingId, 'ACTIVE');

        $notice = $_SESSION['residence_notice'] ?? '';
        unset($_SESSION['residence_notice']);
        $title = 'Danh sách cư trú (R2) & Phương tiện';
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        return compact(
            'buildings', 'buildingId', 'building', 'floors', 'floorId',
            'checkDate', 'residents', 'vehicles', 'activeContracts', 'notice',
            'title', 'dashboardUrl',
        );
    }

    // Tạo dữ liệu xuất từ cùng phạm vi và bộ lọc với trang danh sách R2.
    public static function exportR2(): void
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $db = Database::getConnection();
        $buildingId = Form::id($_GET['building_id'] ?? null);
        $building = $buildingId === null ? null : (BuildingController::visible($db, $user, $buildingId)[0] ?? null);
        if ($building === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return;
        }
        $floorId = Form::id($_GET['floor_id'] ?? null);
        $checkDate = Form::text($_GET, 'check_date');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $checkDate)) {
            $checkDate = date('Y-m-d');
        }
        $rows = ResidenceController::r2List($db, $user, $buildingId, $floorId, $checkDate);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="cu-tru-r2-' . $buildingId . '-' . $checkDate . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Tầng', 'Phòng', 'Mã hợp đồng', 'Họ và tên', 'Vai trò', 'CCCD', 'Số điện thoại', 'Quê quán', 'Ngày vào', 'Phương tiện']);
        foreach ($rows as $r) {
            fputcsv($out, [
                $r['floor_name'],
                $r['room_code'],
                $r['contract_code'],
                $r['full_name'],
                !empty($r['is_representative']) ? 'Đại diện' : 'Ở ghép',
                $r['cccd'],
                $r['phone'] ?? '',
                $r['hometown'] ?? '',
                $r['joined_at'] ?? '',
                $r['vehicle_summary'] ?? '',
            ]);
        }
        fclose($out);
    }

    // Nhận thay đổi phương tiện qua POST và để controller so người ở với hợp đồng.
    public static function vehicles(): void
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !Form::hasValidToken()) {
            http_response_code(403);
            echo 'Phiên biểu mẫu đã hết hiệu lực.';
            return;
        }
        $db = Database::getConnection();
        $buildingId = Form::id($_POST['building_id'] ?? null);
        $action = Form::text($_POST, 'action');
        if ($buildingId === null) {
            http_response_code(422);
            echo 'Thiếu building_id.';
            return;
        }

        try {
            if ($action === 'remove') {
                $vehicleId = Form::id($_POST['vehicle_id'] ?? null);
                if ($vehicleId === null) {
                    throw new DomainException('Mã phương tiện không hợp lệ.');
                }
                ResidenceController::removeVehicle($db, $user, $buildingId, $vehicleId);
                $_SESSION['residence_notice'] = 'Đã ngừng đăng ký phương tiện.';
            } else {
                $contractId = Form::id($_POST['contract_id'] ?? null);
                $tenantId = Form::id($_POST['tenant_id'] ?? null);
                if ($contractId === null || $tenantId === null) {
                    throw new DomainException('Chọn hợp đồng và cư dân sở hữu xe.');
                }
                ResidenceController::addVehicle($db, $user, $buildingId, $contractId, $tenantId, [
                    'vehicle_type' => Form::text($_POST, 'vehicle_type'),
                    'license_plate' => Form::text($_POST, 'license_plate'),
                    'brand_color' => Form::text($_POST, 'brand_color'),
                ]);
                $_SESSION['residence_notice'] = 'Đã đăng ký phương tiện.';
            }
        } catch (DomainException $e) {
            $_SESSION['residence_notice'] = $e->getMessage();
        }
        $redirect = Form::text($_POST, 'redirect_to') === 'contract' && !empty($_POST['contract_id'])
            ? Config::url('/manager/contracts/show.php?building_id=' . $buildingId . '&id=' . (int) $_POST['contract_id'])
            : Config::url('/manager/residence/index.php?building_id=' . $buildingId);
        header('Location: ' . $redirect, true, 303);
    }

    // Chuyển hồ sơ sang lưu trữ qua controller sau khi kiểm tra yêu cầu từ biểu mẫu.
    public static function archiveTenant(): void
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !Form::hasValidToken()) {
            http_response_code(403);
            echo 'Phiên biểu mẫu đã hết hiệu lực.';
            return;
        }
        $db = Database::getConnection();
        $buildingId = Form::id($_POST['building_id'] ?? null);
        $tenantId = Form::id($_POST['tenant_id'] ?? null);
        if ($buildingId === null || $tenantId === null) {
            http_response_code(422);
            echo 'Thiếu thông tin cư dân.';
            return;
        }
        try {
            TenantController::archive($db, $user, $buildingId, $tenantId);
            $_SESSION['resident_notice'] = 'Đã lưu trữ hồ sơ cư dân và khóa tài khoản liên kết (nếu có).';
        } catch (DomainException $e) {
            $_SESSION['resident_notice'] = $e->getMessage();
        }
        header('Location: ' . Config::url('/manager/tenants/index.php?building_id=' . $buildingId), true, 303);
    }
}
