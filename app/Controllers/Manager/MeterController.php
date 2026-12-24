<?php

// Quản lý nhập và hiệu chỉnh chỉ số điện nước. Controller kiểm tra hợp đồng, kỳ và điều kiện được sửa.

namespace App\Controllers\Manager;

use App\Core\Config;
use App\Core\Database;
use App\Core\Form;
use App\Middlewares\AuthMiddleware;
use App\Controllers\Domain\BuildingController;
use App\Controllers\Domain\ContractController;
use App\Controllers\Domain\UtilityReadingController;
use App\Services\MeterImages;
use DomainException;
use InvalidArgumentException;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../../Core/Form.php';
require_once __DIR__ . '/../Domain/UtilityReadingController.php';
require_once __DIR__ . '/../../Services/MeterImages.php';

final class MeterController
{
    // Lấy chỉ số kỳ trước để điền bảng nhập. POST xử lý các dòng đã chọn của cùng tòa nhà.
    public static function index(): ?array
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

        $month = Form::id($_GET['month'] ?? date('n')) ?? (int) date('n');
        $year = Form::id($_GET['year'] ?? date('Y')) ?? (int) date('Y');
        if ($month < 1 || $month > 12) {
            $month = (int) date('n');
        }
        $floorId = Form::id($_GET['floor_id'] ?? null);
        $unrecordedOnly = ($_GET['unrecorded_only'] ?? '') === '1';

        $errors = [];
        $submittedRows = [];
        if ($building !== null && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực.';
                return null;
            }
            $pMonth = Form::id($_POST['billing_month'] ?? $month) ?? $month;
            $pYear = Form::id($_POST['billing_year'] ?? $year) ?? $year;
            $action = Form::text($_POST, 'action');

            if ($action === 'record_batch') {
                $rows = $_POST['rows'] ?? [];
                if (!is_array($rows)) {
                    $errors[] = 'Dữ liệu bảng chốt không hợp lệ.';
                } else {
                    $savedCount = 0;
                    foreach ($rows as $cidRaw => $vals) {
                        $cid = Form::id($cidRaw);
                        if ($cid === null || !is_array($vals)) {
                            continue;
                        }
                        $eRaw = trim((string) ($vals['electric_new'] ?? ''));
                        $wRaw = trim((string) ($vals['water_new'] ?? ''));
                        if ($eRaw === '' && $wRaw === '') {
                            continue;
                        }
                        $submittedRows[$cid] = ['electric_new' => $eRaw, 'water_new' => $wRaw];
                        if (!ctype_digit($eRaw) || !ctype_digit($wRaw)) {
                            $errors[] = "Hợp đồng #{$cid}: Cần nhập đủ chỉ số điện và nước mới (số nguyên không âm).";
                            continue;
                        }
                        $images = [];
                        $stored = false;
                        try {
                            foreach (['electric', 'water'] as $kind) {
                                $file = self::extractBatchFile($_FILES[$kind . '_images'] ?? null, (string) $cid);
                                $key = MeterImages::upload($file);
                                if ($key !== null) {
                                    $images[$kind] = $key;
                                }
                            }
                            // Controller tra chỉ số cũ và kiểm tra hợp đồng trước khi ghi dòng trong bảng chốt.
                            UtilityReadingController::record($db, $user, $buildingId, $cid, $pYear, $pMonth, (int) $eRaw, (int) $wRaw, $images);
                            $stored = true;
                            $savedCount++;
                        } catch (InvalidArgumentException | DomainException $e) {
                            $errors[] = "Hợp đồng #{$cid}: " . $e->getMessage();
                        } finally {
                            if (!$stored) {
                                foreach ($images as $k) {
                                    MeterImages::remove($k);
                                }
                            }
                        }
                    }
                    if (!$errors && $savedCount > 0) {
                        $_SESSION['meter_notice'] = "Đã chốt thành công {$savedCount} phòng cho kỳ {$pMonth}/{$pYear}.";
                        header('Location: ' . Config::url("/manager/meters/index.php?building_id={$buildingId}&month={$pMonth}&year={$pYear}" . ($floorId ? "&floor_id={$floorId}" : '')), true, 303);
                        return null;
                    }
                    if ($savedCount === 0 && !$errors) {
                        $errors[] = 'Chưa nhập chỉ số mới cho phòng nào.';
                    } elseif ($savedCount > 0) {
                        array_unshift($errors, "Đã lưu {$savedCount} phòng hợp lệ; vui lòng kiểm tra các dòng lỗi bên dưới:");
                    }
                }
            } else {
                // Giữ tương thích form chốt đơn lẻ nếu gửi trực tiếp contract_id
                $contractId = Form::id($_POST['contract_id'] ?? null);
                $eNew = Form::text($_POST, 'electric_new');
                $wNew = Form::text($_POST, 'water_new');
                if ($contractId === null || !ctype_digit($eNew) || !ctype_digit($wNew)) {
                    $errors[] = 'Chọn hợp đồng và nhập chỉ số điện/nước mới là số nguyên không âm.';
                } else {
                    $images = [];
                    $stored = false;
                    try {
                        foreach (['electric', 'water'] as $kind) {
                            $key = MeterImages::upload($_FILES[$kind . '_image'] ?? null);
                            if ($key !== null) {
                                $images[$kind] = $key;
                            }
                        }
                        // Luồng chốt một phòng dùng cùng điều kiện nghiệp vụ với chốt hàng loạt.
                        UtilityReadingController::record($db, $user, $buildingId, $contractId, $pYear, $pMonth, (int) $eNew, (int) $wNew, $images);
                        $stored = true;
                        $_SESSION['meter_notice'] = "Đã chốt chỉ số điện/nước kỳ {$pMonth}/{$pYear}.";
                        header('Location: ' . Config::url("/manager/meters/index.php?building_id={$buildingId}&month={$pMonth}&year={$pYear}"), true, 303);
                        return null;
                    } catch (InvalidArgumentException | DomainException $e) {
                        $errors[] = $e->getMessage();
                    } finally {
                        if (!$stored) {
                            foreach ($images as $k) {
                                MeterImages::remove($k);
                            }
                        }
                    }
                }
            }
            http_response_code(422);
        }

        $floors = $buildingId === null ? [] : BuildingController::floors($db, $buildingId);
        $contracts = $buildingId === null ? [] : ContractController::inBuilding($db, $user, $buildingId, 'ACTIVE');
        $readings = $buildingId === null ? [] : UtilityReadingController::inBuilding($db, $user, $buildingId, $year, $month);
        $readingByContract = [];
        foreach ($readings as $r) {
            $readingByContract[(int) $r['contract_id']] = $r;
        }

        $batchRows = [];
        foreach ($contracts as $c) {
            if ($floorId !== null) {
                $roomFloor = $db->prepare('SELECT floor_id FROM rooms WHERE id = :id LIMIT 1');
                $roomFloor->execute(['id' => (int) $c['room_id']]);
                if ((int) $roomFloor->fetchColumn() !== $floorId) {
                    continue;
                }
            }
            $cid = (int) $c['id'];
            $recorded = $readingByContract[$cid] ?? null;
            if ($unrecordedOnly && $recorded !== null) {
                continue;
            }
            $batchRows[] = [
                'contract' => $c,
                'recorded' => $recorded,
                'prev' => UtilityReadingController::previousIndices($db, $cid, $year, $month),
            ];
        }

        $notice = $_SESSION['meter_notice'] ?? '';
        unset($_SESSION['meter_notice']);

        $title = 'Chốt & hiệu chỉnh điện nước';
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        return compact(
            'buildings', 'buildingId', 'building', 'month', 'year',
            'floorId', 'unrecordedOnly', 'errors', 'submittedRows', 'floors',
            'batchRows', 'notice', 'title', 'dashboardUrl',
        );
    }

    // Ghép chỉ số sửa, lý do và ảnh mới với bản chốt mà người dùng được phép mở.
    public static function adjust(): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $db = Database::getConnection();
        $buildingId = Form::id($_GET['building_id'] ?? null);
        $id = Form::id($_GET['id'] ?? null);
        $reading = $buildingId === null || $id === null
            ? null
            : (UtilityReadingController::inBuilding($db, $user, $buildingId, null, null, $id)[0] ?? null);
        if ($reading === null) {
            http_response_code(404);
            echo 'Không tìm thấy bản chốt điện nước trong phạm vi của bạn.';
            return null;
        }

        $errors = [];
        $values = [
            'electric_new' => (string) $reading['electric_new'],
            'water_new' => (string) $reading['water_new'],
            'adjustment_reason' => (string) ($reading['adjustment_reason'] ?? ''),
        ];

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực.';
                return null;
            }
            foreach (array_keys($values) as $k) {
                $values[$k] = Form::text($_POST, $k);
            }
            if (!ctype_digit($values['electric_new']) || !ctype_digit($values['water_new'])) {
                $errors[] = 'Chỉ số điện/nước mới phải là số nguyên không âm.';
            } else {
                $images = [];
                $stored = false;
                try {
                    foreach (['electric', 'water'] as $kind) {
                        $key = MeterImages::upload($_FILES[$kind . '_image'] ?? null);
                        if ($key !== null) {
                            $images[$kind] = $key;
                        }
                    }
                    $res = UtilityReadingController::adjust(
                        $db,
                        $user,
                        $buildingId,
                        $id,
                        (int) $values['electric_new'],
                        (int) $values['water_new'],
                        $values['adjustment_reason'],
                        $images
                    );
                    $stored = true;
                    foreach ($res['replaced'] as $oldKey) {
                        MeterImages::remove($oldKey);
                    }
                    $_SESSION['meter_notice'] = 'Đã hiệu chỉnh chỉ số điện nước.';
                    header('Location: ' . Config::url("/manager/meters/index.php?building_id={$buildingId}&month={$reading['billing_month']}&year={$reading['billing_year']}"), true, 303);
                    return null;
                } catch (InvalidArgumentException | DomainException $e) {
                    $errors[] = $e->getMessage();
                } finally {
                    if (!$stored) {
                        foreach ($images as $k) {
                            MeterImages::remove($k);
                        }
                    }
                }
            }
            http_response_code(422);
        }

        $listUrl = Config::url("/manager/meters/index.php?building_id={$buildingId}&month={$reading['billing_month']}&year={$reading['billing_year']}");
        $title = 'Hiệu chỉnh chỉ số phòng ' . $reading['room_code'];
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        return compact(
            'buildingId', 'reading', 'errors', 'values', 'listUrl',
            'title', 'dashboardUrl',
        );
    }

    // Kiểm tra quyền xem bản chốt trước khi trả ảnh công tơ cho trình duyệt.
    public static function image(): void
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin', 'tenant']);
        $id = Form::id($_GET['id'] ?? null);
        $type = Form::text($_GET, 'type');
        if ($id !== null && in_array($type, ['electric', 'water'], true)) {
            $reading = UtilityReadingController::findVisibleForViewer(Database::getConnection(), $user, $id);
            if ($reading !== null && MeterImages::send($reading[$type . '_image_url'] ?? null)) {
                return;
            }
        }
        http_response_code(404);
        echo 'Không tìm thấy ảnh công tơ trong phạm vi của bạn.';
    }

    // Đổi dữ liệu nhiều tệp của PHP thành một phần tử upload theo dòng nhập.
    private static function extractBatchFile(?array $bucket, string $key): ?array
    {
        if ($bucket === null || !isset($bucket['name'][$key])) {
            return null;
        }
        return [
            'name' => $bucket['name'][$key] ?? '',
            'type' => $bucket['type'][$key] ?? '',
            'tmp_name' => $bucket['tmp_name'][$key] ?? '',
            'error' => $bucket['error'][$key] ?? UPLOAD_ERR_NO_FILE,
            'size' => $bucket['size'][$key] ?? 0,
        ];
    }
}
