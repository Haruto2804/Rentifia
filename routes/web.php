<?php

// Bảng định tuyến liên kết đường dẫn và phương thức HTTP với controller hoặc view.

use App\Controllers\Admin\BuildingController;
use App\Controllers\Admin\StaffAccountController;
use App\Controllers\Admin\TenantLinkController;
use App\Controllers\DashboardController;
use App\Controllers\Guest\PublicInvoiceController;
use App\Controllers\Manager\BankAccountController;
use App\Controllers\Manager\BuildingAccessController;
use App\Controllers\Manager\ContractController;
use App\Controllers\Manager\InvoiceController;
use App\Controllers\Manager\MeterController;
use App\Controllers\Manager\OperationsController;
use App\Controllers\Manager\RoomController;
use App\Controllers\Manager\ServiceResidenceController;
use App\Controllers\Manager\TenantController;
use App\Controllers\RemittanceController;
use App\Controllers\SePayController;
use App\Controllers\Tenant\PortalController;
use App\Controllers\Tenant\ProfileController;

require_once __DIR__ . '/../app/Controllers/Admin/BuildingController.php';
require_once __DIR__ . '/../app/Controllers/Admin/StaffAccountController.php';
require_once __DIR__ . '/../app/Controllers/Admin/TenantLinkController.php';
require_once __DIR__ . '/../app/Controllers/DashboardController.php';
require_once __DIR__ . '/../app/Controllers/Guest/PublicInvoiceController.php';
require_once __DIR__ . '/../app/Controllers/Manager/BankAccountController.php';
require_once __DIR__ . '/../app/Controllers/Manager/BuildingAccessController.php';
require_once __DIR__ . '/../app/Controllers/Manager/ContractController.php';
require_once __DIR__ . '/../app/Controllers/Manager/InvoiceController.php';
require_once __DIR__ . '/../app/Controllers/Manager/MeterController.php';
require_once __DIR__ . '/../app/Controllers/Manager/OperationsController.php';
require_once __DIR__ . '/../app/Controllers/Manager/RoomController.php';
require_once __DIR__ . '/../app/Controllers/Manager/ServiceResidenceController.php';
require_once __DIR__ . '/../app/Controllers/Manager/TenantController.php';
require_once __DIR__ . '/../app/Controllers/RemittanceController.php';
require_once __DIR__ . '/../app/Controllers/SePayController.php';
require_once __DIR__ . '/../app/Controllers/Tenant/PortalController.php';
require_once __DIR__ . '/../app/Controllers/Tenant/ProfileController.php';

// Các trang có tệp PHP làm điểm vào. Mảng của từng trang ghi phương thức HTTP cho phép.
$home = '/app/Views/index.php';
$views = [
    $home => ['GET', 'HEAD'],
    '/app/Views/auth/login.php' => ['GET', 'HEAD', 'POST'],
    '/app/Views/auth/register.php' => ['GET', 'HEAD', 'POST'],
    '/app/Views/auth/verify_otp.php' => ['GET', 'HEAD', 'POST'],
    '/app/Views/auth/register_sucessful.php' => ['GET', 'HEAD'],
    '/app/Views/auth/logout.php' => ['GET', 'POST'],
    '/app/Views/unauthorized.php' => ['GET', 'HEAD'],
];

$routes = [
    '/' => [$views[$home], $home],
    '/index.php' => [$views[$home], $home],
    '/app/Views/index.html' => [$views[$home], $home],
];
foreach ($views as $uri => $methods) {
    $routes[$uri] = [$methods, $uri];
}

// Các route sau chuyển yêu cầu đến controller để kiểm tra quyền và đọc dữ liệu.
$routes['/app/Views/admin/dashboard/index.php'] = [['GET', 'HEAD'], [DashboardController::class, 'admin']];
$routes['/app/Views/manager/dashboard/index.php'] = [['GET', 'HEAD'], [DashboardController::class, 'manager']];
$routes['/app/Views/tenant/dashboard/index.php'] = [['GET', 'HEAD'], [DashboardController::class, 'tenant']];
$routes['/manager/buildings'] = [['GET', 'HEAD'], [BuildingAccessController::class, 'index']];
$routes['/manager/bank-account'] = [['GET', 'HEAD', 'POST'], [BankAccountController::class, 'show']];
$routes['/tenant/profile'] = [['GET', 'HEAD', 'POST'], [ProfileController::class, 'show']];

$routes['/admin/users'] = [['GET', 'HEAD', 'POST'], [StaffAccountController::class, 'index']];

$routes['/admin/buildings'] = [['GET', 'HEAD'], [BuildingController::class, 'index']];
$routes['/admin/buildings/edit'] = [['GET', 'HEAD', 'POST'], [BuildingController::class, 'edit']];
$routes['/admin/buildings/delete'] = [['GET', 'HEAD', 'POST'], [BuildingController::class, 'delete']];

$routes['/manager/rooms'] = [['GET', 'HEAD'], [RoomController::class, 'index']];
$routes['/app/Views/manager/rooms/index.php'] = $routes['/manager/rooms'];
$routes['/manager/rooms/edit'] = [['GET', 'HEAD', 'POST'], [RoomController::class, 'edit']];
$routes['/manager/rooms/status'] = [['POST'], [ContractController::class, 'roomStatus']];
$routes['/admin/rooms/delete'] = [['GET', 'HEAD', 'POST'], [RoomController::class, 'delete']];

$routes['/manager/contracts'] = [['GET', 'HEAD'], [ContractController::class, 'index']];
$routes['/app/Views/manager/contracts/index.php'] = $routes['/manager/contracts'];
$routes['/manager/contracts/create'] = [['GET', 'HEAD', 'POST'], [ContractController::class, 'create']];
$routes['/manager/contracts/show'] = [['GET', 'HEAD', 'POST'], [ContractController::class, 'show']];

$routes['/manager/tenants'] = [['GET', 'HEAD'], [TenantController::class, 'index']];
$routes['/app/Views/manager/tenants/index.php'] = $routes['/manager/tenants'];
$routes['/manager/tenants/edit'] = [['GET', 'HEAD', 'POST'], [TenantController::class, 'edit']];
$routes['/manager/tenants/document'] = [['GET', 'HEAD'], [TenantController::class, 'document']];
$routes['/manager/tenants/archive'] = [['POST'], [ServiceResidenceController::class, 'archiveTenant']];
$routes['/manager/services'] = [['GET', 'HEAD', 'POST'], [ServiceResidenceController::class, 'services']];
$routes['/manager/contracts/services'] = [['POST'], [ServiceResidenceController::class, 'contractServices']];
$routes['/manager/residence'] = [['GET', 'HEAD'], [ServiceResidenceController::class, 'residence']];
$routes['/manager/residence/export'] = [['GET', 'HEAD'], [ServiceResidenceController::class, 'exportR2']];
$routes['/manager/vehicles'] = [['POST'], [ServiceResidenceController::class, 'vehicles']];
$routes['/manager/meters'] = [['GET', 'HEAD', 'POST'], [MeterController::class, 'index']];
$routes['/app/Views/manager/meters/index.php'] = $routes['/manager/meters'];
$routes['/manager/meters/adjust'] = [['GET', 'HEAD', 'POST'], [MeterController::class, 'adjust']];
$routes['/manager/meters/image'] = [['GET', 'HEAD'], [MeterController::class, 'image']];
// Lập hóa đơn, ghi phiếu thu và tiếp nhận báo có. POST đi vào hàm xử lý tương ứng.
$routes['/manager/invoices'] = [['GET', 'HEAD', 'POST'], [InvoiceController::class, 'index']];
$routes['/app/Views/manager/invoices/index.php'] = $routes['/manager/invoices'];
$routes['/manager/invoices/show'] = [['GET', 'HEAD', 'POST'], [InvoiceController::class, 'show']];
$routes['/app/Views/manager/invoices/show.php'] = $routes['/manager/invoices/show'];
$routes['/manager/payments/record'] = [['POST'], [OperationsController::class, 'recordPayment']];
$routes['/manager/remittances'] = [['GET', 'HEAD', 'POST'], [RemittanceController::class, 'manager']];
$routes['/admin/remittances'] = [['GET', 'HEAD', 'POST'], [RemittanceController::class, 'admin']];
$routes['/admin/sepay'] = [['GET', 'HEAD'], [SePayController::class, 'index']];
$routes['/webhooks/sepay'] = [['POST'], [SePayController::class, 'webhook']];
$routes['/manager/feedbacks'] = [['GET', 'HEAD', 'POST'], [OperationsController::class, 'feedbacks']];
$routes['/manager/reports'] = [['GET', 'HEAD'], [OperationsController::class, 'reports']];
$routes['/app/Views/manager/reports/index.php'] = $routes['/manager/reports'];
// Phiếu báo tiền công khai chỉ đọc bằng token. Các trang Tenant dùng tài khoản đã đăng nhập.
$routes['/invoice'] = [['GET', 'HEAD'], [PublicInvoiceController::class, 'show']];
$routes['/tenant/contracts'] = [['GET', 'HEAD'], [PortalController::class, 'contracts']];
$routes['/tenant/invoices'] = [['GET', 'HEAD'], [PortalController::class, 'invoices']];
$routes['/tenant/invoices/show'] = [['GET', 'HEAD'], [PortalController::class, 'invoiceShow']];
$routes['/tenant/feedbacks'] = [['GET', 'HEAD', 'POST'], [PortalController::class, 'feedbacks']];
$routes['/admin/tenant-links'] = [['GET', 'HEAD', 'POST'], [TenantLinkController::class, 'index']];

return $routes;
