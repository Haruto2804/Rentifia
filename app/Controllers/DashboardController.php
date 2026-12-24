<?php

// Chuẩn bị số liệu và đường dẫn theo vai trò cho bảng điều hành Rentifia.

namespace App\Controllers;

use App\Core\Database;
use App\Core\Form;
use App\Middlewares\AuthMiddleware;
use App\Controllers\Domain\BuildingController;
use App\Controllers\Domain\ContractController;
use App\Controllers\Domain\InvoiceController;
use App\Controllers\Domain\RemittanceController;
use App\Controllers\Domain\ReportController;
use App\Controllers\Domain\TenantController;

require_once __DIR__ . '/../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../Core/Form.php';
require_once __DIR__ . '/Domain/ContractController.php';
require_once __DIR__ . '/Domain/InvoiceController.php';
require_once __DIR__ . '/Domain/RemittanceController.php';
require_once __DIR__ . '/Domain/ReportController.php';
require_once __DIR__ . '/Domain/TenantController.php';

final class DashboardController
{
    // Gọi bảng điều hành nhân sự với quyền xem dữ liệu của chủ trọ.
    public static function admin(): ?array
    {
        return self::staff('admin', 'Bảng điều khiển chủ trọ');
    }

    // Dùng cùng giao diện với số liệu giới hạn theo tòa nhà được phân công.
    public static function manager(): ?array
    {
        return self::staff(['manager', 'admin'], 'Bảng điều khiển quản lý');
    }

    // Dùng đúng bộ lọc tòa nhà của phiên hiện tại khi tổng hợp phòng, hóa đơn và công nợ.
    private static function staff(string|array $roles, string $title): ?array
    {
        $user = AuthMiddleware::requireRole($roles);
        $db = Database::getConnection();
        $buildings = BuildingController::visible($db, $user);
        $filter = Form::text($_GET, 'building_id');
        $buildingId = Form::id($filter);
        if (isset($_GET['building_id']) && $_GET['building_id'] !== ''
            && ($buildingId === null || !in_array($buildingId, array_map('intval', array_column($buildings, 'id')), true))) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return null;
        }
        if ($buildingId !== null) {
            $_SESSION['active_building_id'] = $buildingId;
        }

        $report = ReportController::summary($db, $user, $buildingId);
        $recentInvoices = InvoiceController::recentVisible($db, $user, $buildingId);
        $remittanceTotals = RemittanceController::balances($db, $user, $buildingId)[0] ?? [];
        $ownerReceipts = strtolower($user->getRole()) === 'admin' ? RemittanceController::ownerReceipts($db, $user, $buildingId) : null;
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        return compact(
            'title', 'buildings', 'buildingId', 'report', 'recentInvoices',
            'remittanceTotals', 'ownerReceipts', 'dashboardUrl',
        );
    }

    // Chỉ đưa vào bảng điều hành các dữ liệu liên kết với tài khoản khách thuê đang đăng nhập.
    public static function tenant(): ?array
    {
        $user = AuthMiddleware::requireRole('tenant');
        $db = Database::getConnection();
        $userId = (int) $user->getId();
        $profile = TenantController::forAccount($db, $userId);
        $invoices = InvoiceController::forAccount($db, $userId);
        $contracts = ContractController::forAccount($db, $userId);
        $openInvoices = array_values(array_filter($invoices, static fn (array $invoice): bool => InvoiceController::amountToCollect($invoice) !== null));
        $activeContracts = array_filter($contracts, static fn (array $contract): bool => strtoupper((string) $contract['status']) === 'ACTIVE');

        $title = 'Bảng điều khiển khách thuê';
        $dashboardUrl = AuthMiddleware::dashboardUrl('tenant');
        return compact(
            'profile', 'invoices', 'openInvoices', 'activeContracts', 'title',
            'dashboardUrl',
        );
    }
}
