<?php

require_once __DIR__ . '/../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Core/Form.php';
require_once __DIR__ . '/BuildingController.php';
require_once __DIR__ . '/ContractController.php';
require_once __DIR__ . '/InvoiceController.php';
require_once __DIR__ . '/RemittanceController.php';
require_once __DIR__ . '/ReportController.php';
require_once __DIR__ . '/TenantController.php';

final class DashboardController
{
    // Gọi bảng điều hành nhân sự với quyền xem dữ liệu của chủ trọ.
    public static function admin(array $get): ?array
    {
        return self::staff('admin', 'Bảng điều khiển chủ trọ', $get);
    }

    // Dùng cùng giao diện với số liệu giới hạn theo tòa nhà được phân công.
    public static function manager(array $get): ?array
    {
        return self::staff(['manager', 'admin'], 'Bảng điều khiển quản lý', $get);
    }

    // Dùng đúng bộ lọc tòa nhà của phiên hiện tại khi tổng hợp phòng, hóa đơn và công nợ.
    private static function staff(string|array $roles, string $title, array $get): ?array
    {
        $user = AuthMiddleware::requireRole($roles);
        $db = Database::getConnection();
        $buildings = BuildingController::visible($db, $user);
        $filter = Form::text($get, 'building_id');
        $buildingId = Form::id($filter);
        if (isset($get['building_id']) && $get['building_id'] !== ''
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
        $invoiceStatuses = InvoiceController::STATUSES;
        return compact(
            'invoiceStatuses',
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
        foreach ($invoices as $i => $invoice) {
            $invoices[$i]['amount_due'] = InvoiceController::amountToCollect($invoice);
        }
        $openInvoices = array_values(array_filter($invoices, static fn (array $invoice): bool => $invoice['amount_due'] !== null));
        $activeContracts = array_filter($contracts, static fn (array $contract): bool => strtoupper((string) $contract['status']) === 'ACTIVE');

        $title = 'Bảng điều khiển khách thuê';
        $dashboardUrl = AuthMiddleware::dashboardUrl('tenant');
        $invoiceStatuses = InvoiceController::STATUSES;
        return compact(
            'invoiceStatuses',
            'profile', 'invoices', 'openInvoices', 'activeContracts', 'title',
            'dashboardUrl',
        );
    }
}
