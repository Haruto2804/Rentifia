<?php

// Chuẩn bị số liệu và đường dẫn theo vai trò cho bảng điều hành Rentifia.

namespace App\Controllers;

use App\Core\Database;
use App\Core\Form;
use App\Middlewares\AuthMiddleware;
use App\Model\Building;
use App\Model\Contract;
use App\Model\Invoice;
use App\Model\Remittance;
use App\Model\Report;
use App\Model\Tenant;

require_once __DIR__ . '/../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../Core/Form.php';
require_once __DIR__ . '/../Models/Contract.php';
require_once __DIR__ . '/../Models/Invoice.php';
require_once __DIR__ . '/../Models/Remittance.php';
require_once __DIR__ . '/../Models/Report.php';
require_once __DIR__ . '/../Models/Tenant.php';

final class DashboardController
{
    // Gọi bảng điều hành nhân sự với quyền xem dữ liệu của chủ trọ.
    public static function admin(): void
    {
        self::staff('admin', 'Bảng điều khiển chủ trọ');
    }

    // Dùng cùng giao diện với số liệu giới hạn theo tòa nhà được phân công.
    public static function manager(): void
    {
        self::staff(['manager', 'admin'], 'Bảng điều khiển quản lý');
    }

    // Dùng đúng bộ lọc tòa nhà của phiên hiện tại khi tổng hợp phòng, hóa đơn và công nợ.
    private static function staff(string|array $roles, string $title): void
    {
        $user = AuthMiddleware::requireRole($roles);
        $db = Database::getConnection();
        $buildings = Building::visible($db, $user);
        $filter = Form::text($_GET, 'building_id');
        $buildingId = Form::id($filter);
        if (isset($_GET['building_id']) && $_GET['building_id'] !== ''
            && ($buildingId === null || !in_array($buildingId, array_map('intval', array_column($buildings, 'id')), true))) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return;
        }
        if ($buildingId !== null) {
            $_SESSION['active_building_id'] = $buildingId;
        }

        $report = Report::summary($db, $user, $buildingId);
        $recentInvoices = Invoice::recentVisible($db, $user, $buildingId);
        $remittanceTotals = Remittance::balances($db, $user, $buildingId)[0] ?? [];
        $ownerReceipts = strtolower($user->getRole()) === 'admin' ? Remittance::ownerReceipts($db, $user, $buildingId) : null;
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        $pageView = __DIR__ . '/../Views/dashboard/staff.php';
        require __DIR__ . '/../Views/layouts/workspace.php';
    }

    // Chỉ đưa vào bảng điều hành các dữ liệu liên kết với tài khoản khách thuê đang đăng nhập.
    public static function tenant(): void
    {
        $user = AuthMiddleware::requireRole('tenant');
        $db = Database::getConnection();
        $userId = (int) $user->getId();
        $profile = Tenant::forAccount($db, $userId);
        $invoices = Invoice::forAccount($db, $userId);
        $contracts = Contract::forAccount($db, $userId);
        $openInvoices = array_values(array_filter($invoices, static fn (array $invoice): bool => Invoice::amountToCollect($invoice) !== null));
        $activeContracts = array_filter($contracts, static fn (array $contract): bool => strtoupper((string) $contract['status']) === 'ACTIVE');

        $title = 'Bảng điều khiển khách thuê';
        $dashboardUrl = AuthMiddleware::dashboardUrl('tenant');
        $pageView = __DIR__ . '/../Views/tenant/dashboard/index.php';
        require __DIR__ . '/../Views/layouts/workspace.php';
    }
}
