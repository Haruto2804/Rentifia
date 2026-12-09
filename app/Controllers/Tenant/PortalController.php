<?php

namespace App\Controllers\Tenant;

use App\Core\Config;
use App\Core\Database;
use App\Core\Form;
use App\Middlewares\AuthMiddleware;
use App\Model\Contract;
use App\Model\Feedback;
use App\Model\Invoice;
use App\Services\InvoiceVietQr;
use DomainException;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../../Core/Form.php';
require_once __DIR__ . '/../../Models/Contract.php';
require_once __DIR__ . '/../../Models/Invoice.php';
require_once __DIR__ . '/../../Services/InvoiceVietQr.php';
require_once __DIR__ . '/../../Models/Feedback.php';

final class PortalController
{
    public static function contracts(): void
    {
        $user = AuthMiddleware::requireRole('tenant');
        $db = Database::getConnection();
        $contracts = Contract::forAccount($db, (int) $user->getId());
        $title = 'Hợp đồng lưu trú của tôi';
        $dashboardUrl = AuthMiddleware::dashboardUrl('tenant');
        $pageView = __DIR__ . '/../../Views/tenant/contracts.php';
        require __DIR__ . '/../../Views/layouts/workspace.php';
    }

    public static function invoices(): void
    {
        $user = AuthMiddleware::requireRole('tenant');
        $db = Database::getConnection();
        $invoices = Invoice::forAccount($db, (int) $user->getId());
        $title = 'Hóa đơn của tôi';
        $dashboardUrl = AuthMiddleware::dashboardUrl('tenant');
        $pageView = __DIR__ . '/../../Views/tenant/invoices.php';
        require __DIR__ . '/../../Views/layouts/workspace.php';
    }

    public static function invoiceShow(): void
    {
        $user = AuthMiddleware::requireRole('tenant');
        $db = Database::getConnection();
        $id = Form::id($_GET['id'] ?? null);
        $invoice = $id === null ? null : Invoice::findVisible($db, $user, $id);
        if ($invoice === null) {
            http_response_code(404);
            echo 'Không tìm thấy hóa đơn trong phạm vi của bạn.';
            return;
        }
        $details = Invoice::details($db, $id);
        $payments = Invoice::payments($db, $id);
        $paymentQr = InvoiceVietQr::png($invoice);
        $title = 'Hóa đơn ' . $invoice['invoice_code'];
        $dashboardUrl = AuthMiddleware::dashboardUrl('tenant');
        $pageView = __DIR__ . '/../../Views/tenant/invoice_show.php';
        require __DIR__ . '/../../Views/layouts/workspace.php';
    }

    public static function feedbacks(): void
    {
        $user = AuthMiddleware::requireRole('tenant');
        $db = Database::getConnection();
        $contracts = array_values(array_filter(
            Contract::forAccount($db, (int) $user->getId()),
            static fn (array $c): bool => strtoupper($c['status'] ?? '') === 'ACTIVE'
        ));
        $invoices = Invoice::forAccount($db, (int) $user->getId());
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
                    Feedback::createForTenant($db, $user, $roomId, $invoiceId, $type, $content);
                    $_SESSION['tenant_fb_notice'] = 'Đã gửi phản ánh tới ban quản lý.';
                    header('Location: ' . Config::url('/tenant/feedbacks'), true, 303);
                    return;
                } catch (DomainException $e) {
                    $errors[] = $e->getMessage();
                }
            }
            http_response_code(422);
        }

        $feedbacks = Feedback::forAccount($db, (int) $user->getId());
        $notice = $_SESSION['tenant_fb_notice'] ?? '';
        unset($_SESSION['tenant_fb_notice']);
        $title = 'Phản ánh & báo hỏng';
        $dashboardUrl = AuthMiddleware::dashboardUrl('tenant');
        $pageView = __DIR__ . '/../../Views/tenant/feedbacks.php';
        require __DIR__ . '/../../Views/layouts/workspace.php';
    }
}
