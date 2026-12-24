<?php

// Quản lý tiếp nhận hồ sơ cư dân và xem ảnh giấy tờ qua controller có kiểm tra phạm vi.

namespace App\Controllers\Manager;

use App\Core\Config;
use App\Core\Database;
use App\Core\Form;
use App\Middlewares\AuthMiddleware;
use App\Controllers\Domain\BuildingController;
use App\Controllers\Domain\TenantController as DomainTenantController;
use App\Services\TenantDocuments;
use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;
use Throwable;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../../Core/Form.php';
require_once __DIR__ . '/../Domain/TenantController.php';
require_once __DIR__ . '/../../Services/TenantDocuments.php';

final class TenantController
{
    // Chọn tòa nhà và đọc danh sách hồ sơ mà tài khoản hiện tại có quyền xem.
    public static function index(): ?array
    {
        $manager = AuthMiddleware::requireRole('manager');
        $db = Database::getConnection();
        $buildingContext = BuildingController::resolveContext($db, $manager, Form::id($_GET['building_id'] ?? null), isset($_GET['building_id']));
        $buildings = $buildingContext['buildings'];
        $buildingId = $buildingContext['building_id'];
        $building = $buildingContext['building'];
        if (isset($_GET['building_id']) && $building === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return null;
        }

        $residents = $buildingId === null ? [] : DomainTenantController::inBuilding($db, $manager, $buildingId);
        $activeTenantIds = [];
        if ($buildingId !== null && $residents) {
            $activeRows = $db->query("SELECT c.representative_id FROM contracts c WHERE c.status IN ('ACTIVE', 'DRAFT')
                UNION
                SELECT cm.tenant_id FROM contract_members cm JOIN contracts c ON c.id = cm.contract_id
                WHERE COALESCE(cm.is_active, 1) = 1 AND c.status IN ('ACTIVE', 'DRAFT')")->fetchAll(PDO::FETCH_COLUMN);
            $activeTenantIds = array_flip(array_map('intval', $activeRows));
        }
        $notice = $_SESSION['resident_notice'] ?? '';
        unset($_SESSION['resident_notice']);
        $title = 'Hồ sơ cư dân';
        $dashboardUrl = AuthMiddleware::dashboardUrl('manager');
        return compact(
            'buildings', 'buildingId', 'building', 'residents', 'activeTenantIds',
            'notice', 'title', 'dashboardUrl',
        );
    }

    // Kiểm tra dữ liệu liên hệ và xử lý tệp tải lên trước khi lưu thông tin hồ sơ.
    public static function edit(): ?array
    {
        $manager = AuthMiddleware::requireRole('manager');
        $db = Database::getConnection();
        $buildingId = Form::id($_GET['building_id'] ?? null);
        $building = $buildingId === null ? null : (BuildingController::visible($db, $manager, $buildingId)[0] ?? null);
        if ($building === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return null;
        }

        $id = Form::id($_GET['id'] ?? null);
        $resident = $id === null ? null : (DomainTenantController::inBuilding($db, $manager, $buildingId, $id)[0] ?? null);
        if (isset($_GET['id']) && $resident === null) {
            http_response_code(404);
            echo 'Không tìm thấy hồ sơ trong phạm vi của bạn.';
            return null;
        }

        $values = [];
        foreach (['full_name', 'cccd', 'phone', 'email', 'hometown'] as $field) {
            $values[$field] = $resident[$field] ?? '';
        }
        $listUrl = Config::url('/manager/tenants/index.php?building_id=' . $buildingId);
        $errors = [];
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực. Mở lại trang để tiếp tục.';
                return null;
            }

            foreach (array_keys($values) as $field) {
                $values[$field] = Form::text($_POST, $field);
            }

            $phone = DomainTenantController::normalizePhone($values['phone']);
            $errors = self::validate($values, $phone);
            if (!$errors) {
                // Lưu ảnh mới trước. controller trả khóa ảnh nào cần dọn sau khi cập nhật thành công.
                $documents = [];
                $stored = false;
                try {
                    foreach (['front', 'back'] as $side) {
                        $key = TenantDocuments::upload($_FILES['cccd_' . $side] ?? null);
                        if ($key !== null) {
                            $documents[$side] = $key;
                        }
                    }

                    // Chuyển dữ liệu đã kiểm tra sang controller để lưu đúng hồ sơ trong tòa hiện tại.
                    $result = DomainTenantController::saveForManager($db, $manager, $buildingId, $id, [
                        'full_name' => $values['full_name'],
                        'cccd' => $values['cccd'],
                        'phone' => $phone === '' ? null : $phone,
                        'email' => $values['email'] === '' ? null : $values['email'],
                        'hometown' => $values['hometown'] === '' ? null : $values['hometown'],
                    ], $documents);
                    $stored = true;
                    foreach ($result['replaced'] as $old) {
                        TenantDocuments::remove($old);
                    }
                    $_SESSION['resident_notice'] = 'Đã lưu hồ sơ cư dân.';
                    header('Location: ' . $listUrl, true, 303);
                    return null;
                } catch (InvalidArgumentException $failure) {
                    $errors['cccd_' . $side] = $failure->getMessage();
                } catch (DomainException $failure) {
                    $errors['details'] = $failure->getMessage();
                } catch (PDOException $failure) {
                    if ((int) ($failure->errorInfo[1] ?? 0) !== 1062) {
                        throw $failure;
                    }
                    $field = str_contains($failure->getMessage(), 'cccd') ? 'cccd' : 'phone';
                    $errors[$field] = $field === 'cccd'
                        ? 'CCCD đã có trong một hồ sơ khác.'
                        : 'Số điện thoại đã có trong một hồ sơ khác.';
                } finally {
                    if (!$stored) {
                        foreach ($documents as $key) {
                            TenantDocuments::remove($key);
                        }
                    }
                }
            }
            http_response_code(422);
        }

        $title = $id === null ? 'Thêm hồ sơ cư dân' : 'Sửa hồ sơ cư dân';
        $dashboardUrl = AuthMiddleware::dashboardUrl('manager');
        return compact(
            'buildingId', 'building', 'id', 'resident', 'values',
            'listUrl', 'errors', 'title', 'dashboardUrl',
        );
    }

    // Dùng ID hồ sơ và loại ảnh để chọn đúng tệp sau khi đã kiểm tra quyền.
    public static function document(): void
    {
        $manager = AuthMiddleware::requireRole('manager');
        $buildingId = Form::id($_GET['building_id'] ?? null);
        $id = Form::id($_GET['id'] ?? null);
        $side = Form::text($_GET, 'side');
        if ($buildingId !== null && $id !== null && in_array($side, ['front', 'back'], true)) {
            $resident = DomainTenantController::inBuilding(Database::getConnection(), $manager, $buildingId, $id)[0] ?? null;
            if (TenantDocuments::send($resident['cccd_' . $side . '_key'] ?? null)) {
                return;
            }
        }
        http_response_code(404);
        echo 'Không tìm thấy ảnh giấy tờ trong phạm vi của bạn.';
    }

    // Kiểm tra họ tên, CCCD và liên hệ để trả lỗi thân thiện ngay trong biểu mẫu.
    private static function validate(array $values, string $phone): array
    {
        $errors = DomainTenantController::contactErrors($phone, $values['email']);
        if ($values['full_name'] === '' || mb_strlen($values['full_name'], 'UTF-8') > 100) {
            $errors['full_name'] = 'Nhập họ và tên, tối đa 100 ký tự.';
        }
        if (!preg_match('/^[0-9]{12}$/D', $values['cccd'])) {
            $errors['cccd'] = 'CCCD phải gồm đúng 12 chữ số.';
        }
        if (mb_strlen($values['hometown'], 'UTF-8') > 100) {
            $errors['hometown'] = 'Quê quán tối đa 100 ký tự.';
        }
        return $errors;
    }
}
