<?php

// Hiển thị hợp đồng, hóa đơn và phản ánh của chính tài khoản khách thuê đang đăng nhập.

namespace App\Controllers\Tenant;

use App\Core\Config;
use App\Core\Database;
use App\Core\Form;
use App\Middlewares\AuthMiddleware;
use App\Controllers\Domain\ContractController;
use App\Controllers\Domain\FeedbackController;
use App\Controllers\Domain\InvoiceController;
use App\Services\InvoiceVietQr;
use DomainException;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../../Core/Form.php';
require_once __DIR__ . '/../Domain/ContractController.php';
require_once __DIR__ . '/../Domain/InvoiceController.php';
require_once __DIR__ . '/../../Services/InvoiceVietQr.php';
require_once __DIR__ . '/../Domain/FeedbackController.php';

final class PortalController
{
    // Dùng ID tài khoản hiện tại để tra hợp đồng người thuê có quyền thấy.
    public static function contracts(): void
    {
        $user = AuthMiddleware::requireRole('tenant');
        $db = Database::getConnection();
        $contracts = ContractController::forAccount($db, (int) $user->getId());
        $title = 'Hợp đồng lưu trú của tôi';
        $dashboardUrl = AuthMiddleware::dashboardUrl('tenant');
        $pageView = __DIR__ . '/../../Views/tenant/contracts.php';
        require __DIR__ . '/../../Views/layouts/workspace.php';
    }

    // Lấy danh sách hóa đơn qua quan hệ từ tài khoản đến hồ sơ và hợp đồng.
    public static function invoices(): void
    {
        $user = AuthMiddleware::requireRole('tenant');
        $db = Database::getConnection();
        $invoices = InvoiceController::forAccount($db, (int) $user->getId());
        $title = 'Hóa đơn của tôi';
        $dashboardUrl = AuthMiddleware::dashboardUrl('tenant');
        $pageView = __DIR__ . '/../../Views/tenant/invoices.php';
        require __DIR__ . '/../../Views/layouts/workspace.php';
    }

    // Xác nhận quyền đối với ID hóa đơn rồi mới lấy chi tiết, ảnh và mã thanh toán.
    public static function invoiceShow(): void
    {
        $user = AuthMiddleware::requireRole('tenant');
        $db = Database::getConnection();
        $id = Form::id($_GET['id'] ?? null);
        $invoice = $id === null ? null : InvoiceController::findVisible($db, $user, $id);
        if ($invoice === null) {
            http_response_code(404);
            echo 'Không tìm thấy hóa đơn trong phạm vi của bạn.';
            return;
        }
        $details = InvoiceController::details($db, $id);
        $payments = InvoiceController::payments($db, $id);
        $paymentQr = InvoiceVietQr::png($invoice);
        $title = 'Hóa đơn ' . $invoice['invoice_code'];
        $dashboardUrl = AuthMiddleware::dashboardUrl('tenant');
        $pageView = __DIR__ . '/../../Views/tenant/invoice_show.php';
        require __DIR__ . '/../../Views/layouts/workspace.php';
    }

    // Tách gửi phản ánh từ POST khỏi xem lịch sử của người thuê trên GET.
    public static function feedbacks(): void
    {
        $user = AuthMiddleware::requireRole('tenant');
        $db = Database::getConnection();
        $contracts = array_values(array_filter(
            ContractController::forAccount($db, (int) $user->getId()),
            static fn (array $c): bool => strtoupper($c['status'] ?? '') === 'ACTIVE'
        ));
        $invoices = InvoiceController::forAccount($db, (int) $user->getId());
        $errors = [];

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực.';
                return;
            }
            $roomId = Form::id($_POST['room_id'] ?? null);
            $invoiceId = Form::id($_POST['invoice_id'] ?? null);
            $type = Form::text($_POST, 'type');
            $content = Form::text($_POST, 'content');
            if ($roomId === null) {
                $errors[] = 'Chọn phòng cần gửi phản ánh.';
            } else {
                try {
                    FeedbackController::createForTenant($db, $user, $roomId, $invoiceId, $type, $content);
                    $_SESSION['tenant_fb_notice'] = 'Đã gửi phản ánh tới ban quản lý.';
                    header('Location: ' . Config::url('/tenant/feedbacks.php'), true, 303);
                    return;
                } catch (DomainException $e) {
                    $errors[] = $e->getMessage();
                }
            }
            http_response_code(422);
        }

        $feedbacks = FeedbackController::forAccount($db, (int) $user->getId());
        $notice = $_SESSION['tenant_fb_notice'] ?? '';
        unset($_SESSION['tenant_fb_notice']);
        $title = 'Phản ánh & báo hỏng';
        $dashboardUrl = AuthMiddleware::dashboardUrl('tenant');
        $pageView = __DIR__ . '/../../Views/tenant/feedbacks.php';
        require __DIR__ . '/../../Views/layouts/workspace.php';
    }
}
