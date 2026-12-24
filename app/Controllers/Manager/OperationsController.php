<?php

// Tiếp nhận thao tác ghi phiếu thu, phản hồi cư dân và xem báo cáo của chủ trọ hoặc quản lý.

namespace App\Controllers\Manager;

use App\Core\Config;
use App\Core\Database;
use App\Core\Form;
use App\Middlewares\AuthMiddleware;
use App\Controllers\Domain\BuildingController;
use App\Controllers\Domain\FeedbackController;
use App\Controllers\Domain\PaymentController;
use App\Controllers\Domain\ReportController;
use DomainException;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../../Core/Form.php';
require_once __DIR__ . '/../Domain/PaymentController.php';
require_once __DIR__ . '/../Domain/FeedbackController.php';
require_once __DIR__ . '/../Domain/ReportController.php';

final class OperationsController
{
    // Đọc số tiền và phương thức từ POST, sau đó để Payment kiểm tra công nợ và lập phiếu.
    public static function recordPayment(): void
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !Form::hasValidToken()) {
            http_response_code(403);
            echo 'Phiên biểu mẫu đã hết hiệu lực.';
            return;
        }

        $invoiceId = Form::id($_POST['invoice_id'] ?? null);
        $amount = Form::text($_POST, 'amount_paid');
        $method = Form::text($_POST, 'payment_method') ?: 'CASH';
        $txRef = Form::text($_POST, 'transaction_ref');
        $note = Form::text($_POST, 'note');
        $bankDestination = Form::text($_POST, 'bank_destination');
        if ($invoiceId === null || !preg_match('/^[0-9]{1,16}(?:\.[0-9]{1,2})?$/D', $amount)) {
            $_SESSION['invoice_error'] = 'Số tiền thu hoặc mã hóa đơn không hợp lệ.';
            header('Location: ' . Config::url('/manager/invoices/show.php?id=' . ($invoiceId ?? 0)), true, 303);
            return;
        }

        try {
            $res = PaymentController::recordInternal(Database::getConnection(), $user, $invoiceId, $amount, $method, $txRef, $note, $bankDestination);
            $_SESSION['invoice_notice'] = "Đã lập phiếu thu {$res['receipt_code']}. Trạng thái hóa đơn: {$res['status']}.";
        } catch (DomainException $e) {
            $_SESSION['invoice_error'] = $e->getMessage();
        }
        header('Location: ' . Config::url('/manager/invoices/show.php?id=' . $invoiceId), true, 303);
    }

    // Quản lý trả lời và chuyển trạng thái phản ánh theo đúng tòa nhà được giao.
    public static function feedbacks(): ?array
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

        $errors = [];
        if ($building !== null && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực.';
                return null;
            }
            $feedbackId = Form::id($_POST['feedback_id'] ?? null);
            $status = Form::text($_POST, 'status');
            $reply = Form::text($_POST, 'manager_reply');
            if ($feedbackId === null) {
                $errors[] = 'Thiếu mã phản ánh.';
            } else {
                try {
                    FeedbackController::reply($db, $user, $buildingId, $feedbackId, $status, $reply);
                    $_SESSION['feedback_notice'] = 'Đã cập nhật phản hồi cho cư dân.';
                    header('Location: ' . Config::url('/manager/feedbacks.php?building_id=' . $buildingId), true, 303);
                    return null;
                } catch (DomainException $e) {
                    $errors[] = $e->getMessage();
                }
            }
            http_response_code(422);
        }

        $status = strtoupper(Form::text($_GET, 'status'));
        $status = isset(FeedbackController::STATUSES[$status]) ? $status : '';
        $feedbacks = $buildingId === null ? [] : FeedbackController::inBuilding($db, $user, $buildingId, $status);
        $notice = $_SESSION['feedback_notice'] ?? '';
        unset($_SESSION['feedback_notice']);

        $title = 'Phản ánh & sự cố theo phòng';
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        return compact(
            'buildings', 'buildingId', 'building', 'errors', 'status',
            'feedbacks', 'notice', 'title', 'dashboardUrl',
        );
    }

    // Dùng bộ lọc kỳ và tòa nhà để lấy số liệu vận hành từ ReportController.
    public static function reports(): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $db = Database::getConnection();
        $buildings = BuildingController::visible($db, $user);
        $buildingId = isset($_GET['building_id']) && $_GET['building_id'] !== ''
            ? Form::id($_GET['building_id'])
            : null;
        if (isset($_GET['building_id']) && $_GET['building_id'] !== '' && ($buildingId === null || !BuildingController::visible($db, $user, $buildingId))) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return null;
        }

        $year = isset($_GET['year']) && $_GET['year'] !== '' ? Form::id($_GET['year']) : null;
        $month = isset($_GET['month']) && $_GET['month'] !== '' ? Form::id($_GET['month']) : null;
        if ($month !== null && ($month < 1 || $month > 12)) {
            $month = null;
        }

        $report = ReportController::summary($db, $user, $buildingId, $year, $month);
        $title = 'Báo cáo vận hành & công nợ';
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        return compact(
            'buildings', 'buildingId', 'year', 'month', 'report',
            'title', 'dashboardUrl',
        );
    }
}
