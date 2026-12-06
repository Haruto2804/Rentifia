<?php

namespace App\Controllers\Manager;

use App\Core\Config;
use App\Core\Database;
use App\Core\Form;
use App\Middlewares\AuthMiddleware;
use App\Model\Building;
use App\Model\Contract;
use App\Model\UtilityReading;
use App\Services\MeterImages;
use DomainException;
use InvalidArgumentException;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../../Core/Form.php';
require_once __DIR__ . '/../../Models/UtilityReading.php';
require_once __DIR__ . '/../../Services/MeterImages.php';

final class MeterController
{
    public static function index(): void
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $db = Database::getConnection();
        $buildings = Building::visible($db, $user);
        $buildingId = isset($_GET['building_id'])
            ? Form::id($_GET['building_id'])
            : (isset($buildings[0]) ? (int) $buildings[0]['id'] : null);
        $building = $buildingId === null ? null : (Building::visible($db, $user, $buildingId)[0] ?? null);
        if (isset($_GET['building_id']) && $building === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return;
        }

        $month = Form::id($_GET['month'] ?? date('n')) ?? (int) date('n');
        $year = Form::id($_GET['year'] ?? date('Y')) ?? (int) date('Y');
        if ($month < 1 || $month > 12) {
            $month = (int) date('n');
        }

        $errors = [];
        if ($building !== null && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực.';
                return;
            }
            $contractId = Form::id($_POST['contract_id'] ?? null);
            $pMonth = Form::id($_POST['billing_month'] ?? $month) ?? $month;
            $pYear = Form::id($_POST['billing_year'] ?? $year) ?? $year;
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
                    UtilityReading::record($db, $user, $buildingId, $contractId, $pYear, $pMonth, (int) $eNew, (int) $wNew, $images);
                    $stored = true;
                    $_SESSION['meter_notice'] = "Đã chốt chỉ số điện/nước kỳ {$pMonth}/{$pYear}.";
                    header('Location: ' . Config::url("/manager/meters?building_id={$buildingId}&month={$pMonth}&year={$pYear}"), true, 303);
                    return;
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

        $contracts = $buildingId === null ? [] : Contract::inBuilding($db, $user, $buildingId, 'ACTIVE');
        $prevByContract = [];
        foreach ($contracts as $c) {
            $prevByContract[(int) $c['id']] = UtilityReading::previousIndices($db, (int) $c['id'], $year, $month);
        }
        $readings = $buildingId === null ? [] : UtilityReading::inBuilding($db, $user, $buildingId, $year, $month);
        $notice = $_SESSION['meter_notice'] ?? '';
        unset($_SESSION['meter_notice']);

        $title = 'Chốt & hiệu chỉnh điện nước';
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        $pageView = __DIR__ . '/../../Views/manager/meters/index.php';
        require __DIR__ . '/../../Views/layouts/workspace.php';
    }

    public static function adjust(): void
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $db = Database::getConnection();
        $buildingId = Form::id($_GET['building_id'] ?? null);
        $id = Form::id($_GET['id'] ?? null);
        $reading = $buildingId === null || $id === null
            ? null
            : (UtilityReading::inBuilding($db, $user, $buildingId, null, null, $id)[0] ?? null);
        if ($reading === null) {
            http_response_code(404);
            echo 'Không tìm thấy bản chốt điện nước trong phạm vi của bạn.';
            return;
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
                return;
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
                    $res = UtilityReading::adjust(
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
                    header('Location: ' . Config::url("/manager/meters?building_id={$buildingId}&month={$reading['billing_month']}&year={$reading['billing_year']}"), true, 303);
                    return;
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

        $listUrl = Config::url("/manager/meters?building_id={$buildingId}&month={$reading['billing_month']}&year={$reading['billing_year']}");
        $title = 'Hiệu chỉnh chỉ số phòng ' . $reading['room_code'];
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        $pageView = __DIR__ . '/../../Views/manager/meters/adjust.php';
        require __DIR__ . '/../../Views/layouts/workspace.php';
    }

    public static function image(): void
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin', 'tenant']);
        $id = Form::id($_GET['id'] ?? null);
        $type = Form::text($_GET, 'type');
        if ($id !== null && in_array($type, ['electric', 'water'], true)) {
            $reading = UtilityReading::findVisibleForViewer(Database::getConnection(), $user, $id);
            if ($reading !== null && MeterImages::send($reading[$type . '_image_url'] ?? null)) {
                return;
            }
        }
        http_response_code(404);
        echo 'Không tìm thấy ảnh công tơ trong phạm vi của bạn.';
    }
}
