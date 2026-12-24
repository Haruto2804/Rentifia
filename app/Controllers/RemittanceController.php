<?php

// Điều phối luồng ghi nhận tiền quản lý nộp chủ trọ và duyệt khoản nộp theo vai trò.

namespace App\Controllers;

use App\Core\Config;
use App\Core\Database;
use App\Core\Form;
use App\Middlewares\AuthMiddleware;
use App\Controllers\Domain\BuildingController;
use App\Controllers\Domain\RemittanceController as DomainRemittanceController;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

require_once __DIR__ . '/../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../Core/Form.php';
require_once __DIR__ . '/Domain/InvoiceController.php';
require_once __DIR__ . '/Domain/RemittanceController.php';

final class RemittanceController
{
    public static function manager(): ?array
    {
        return self::index('manager');
    }

    public static function admin(): ?array
    {
        return self::index('admin');
    }

    // Dùng vai trò để xác định thao tác nộp hay duyệt, rồi tải số dư và lịch sử tương ứng.
    private static function index(string $role): ?array
    {
        $user = AuthMiddleware::requireRole($role);
        $isOwner = $role === 'admin';
        $db = Database::getConnection();
        $url = Config::url('/' . $role . '/remittances.php');
        $buildingId = Form::id($_GET['building_id'] ?? null);
        $visibleBuildings = BuildingController::visible($db, $user);
        $byBuilding = array_column($visibleBuildings, 'name', 'id');
        if (!$isOwner) {
            // Quản lý có thể đối soát phần mình thu trong thời gian từng phụ trách tòa nhà.
            $byBuilding += array_column(DomainRemittanceController::balances($db, $user), 'building_name', 'building_id');
        }
        if (isset($_GET['building_id']) && $_GET['building_id'] !== '' && !isset($byBuilding[$buildingId])) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong sổ đối soát của bạn.';
            return null;
        }
        $query = $buildingId === null ? [] : ['building_id' => $buildingId];
        $page = min(100000, Form::id($_GET['page'] ?? null) ?? 1);
        $today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d');
        $values = ['amount' => '', 'transaction_ref' => '', 'transfer_date' => $today, 'note' => '', 'destination_key' => ''];
        $error = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực.';
                return null;
            }
            try {
                $action = Form::text($_POST, 'action');
                if ($isOwner) {
                    $id = Form::id($_POST['remittance_id'] ?? null);
                    if ($id === null || !in_array($action, ['CONFIRMED', 'REJECTED'], true)) {
                        throw new DomainException('Chọn khoản nộp và kết quả đối soát.');
                    }
                    DomainRemittanceController::review($db, $user, $id, $action, Form::text($_POST, 'review_note'));
                    $_SESSION['remittance_notice'] = $action === 'CONFIRMED' ? 'Đã xác nhận chủ trọ nhận tiền.' : 'Đã lưu kết quả từ chối khoản nộp.';
                } else {
                    if ($action !== 'submit' || $buildingId === null) {
                        throw new DomainException('Chọn tòa nhà để báo chuyển tiền.');
                    }
                    foreach (array_keys($values) as $field) {
                        $values[$field] = Form::text($_POST, $field);
                    }
                    DomainRemittanceController::submit($db, $user, $buildingId, $values);
                    $_SESSION['remittance_notice'] = 'Đã lưu báo chuyển tiền. Chủ trọ sẽ đối chiếu giao dịch trên sao kê.';
                }
                header('Location: ' . $url . ($query ? '?' . http_build_query($query) : ''), true, 303);
                return null;
            } catch (DomainException $failure) {
                http_response_code(422);
                $error = $failure->getMessage();
            }
        }

        $balances = DomainRemittanceController::balances($db, $user, $buildingId);
        $selected = $buildingId === null ? null : ($balances[0] ?? null);
        $ownerBankBuildings = [];
        if ($isOwner) {
            $ownerBankBuildings = $buildingId === null ? $visibleBuildings : array_filter(
                $visibleBuildings,
                static fn (array $building): bool => (int) $building['id'] === $buildingId
            );
        }
        $transfers = DomainRemittanceController::history($db, $user, $buildingId, $page);
        $receipts = DomainRemittanceController::receipts($db, $user, $buildingId, $page);
        $notice = $_SESSION['remittance_notice'] ?? '';
        unset($_SESSION['remittance_notice']);
        $title = 'Đối soát tiền nộp chủ trọ';
        $dashboardUrl = AuthMiddleware::dashboardUrl($role);
        return compact(
            'isOwner', 'url', 'buildingId', 'byBuilding', 'query',
            'page', 'today', 'values', 'error', 'balances',
            'selected', 'ownerBankBuildings', 'transfers', 'receipts', 'notice',
            'title', 'dashboardUrl',
        );
    }
}
