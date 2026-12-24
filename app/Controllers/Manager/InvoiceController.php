<?php

// Lập, xem và gửi hóa đơn theo tòa nhà. Tính tiền nằm ở DomainInvoiceController, MailService gửi email.
// riêng.

namespace App\Controllers\Manager;

use App\Core\Config;
use App\Core\Database;
use App\Core\Form;
use App\Middlewares\AuthMiddleware;
use App\Controllers\Domain\BuildingController;
use App\Controllers\Domain\ContractController;
use App\Controllers\Domain\InvoiceController as DomainInvoiceController;
use App\Model\User;
use App\Services\InvoiceVietQr;
use App\Services\MailService;
use DomainException;
use PDO;
use PDOException;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../../Core/Form.php';
require_once __DIR__ . '/../Domain/InvoiceController.php';
require_once __DIR__ . '/../../Services/InvoiceVietQr.php';
require_once __DIR__ . '/../../Services/MailService.php';

final class InvoiceController
{
    // Xử lý lọc kỳ, xem trước hoặc phát hành theo thao tác biểu mẫu rồi dựng danh sách hóa đơn.
    public static function index(): ?array
    {
        // Đọc tòa nhà trong phạm vi được giao trước khi dùng ID từ đường dẫn.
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

        $showAllPeriods = ($_GET['period'] ?? '') === 'all';
        $month = Form::id($_GET['month'] ?? date('n')) ?? (int) date('n');
        $year = Form::id($_GET['year'] ?? date('Y')) ?? (int) date('Y');
        if ($month < 1 || $month > 12) {
            $month = (int) date('n');
        }
        $status = strtoupper(Form::text($_GET, 'status'));
        $status = isset(DomainInvoiceController::STATUSES[$status]) ? $status : '';

        $preview = null;
        $buildingPreview = null;
        $errors = [];

        if ($building !== null && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            // Kiểm tra mã gắn với phiên để yêu cầu phát hành phải đến từ biểu mẫu này.
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực.';
                return null;
            }
            $action = Form::text($_POST, 'action');
            $submittedMonth = Form::id($_POST['billing_month'] ?? $month) ?? $month;
            $submittedYear = Form::id($_POST['billing_year'] ?? $year) ?? $year;
            $sendEmail = !empty($_POST['send_email']);

            try {
                if ($action === 'preview_building') {
                    $buildingPreview = DomainInvoiceController::previewBuilding($db, $user, $buildingId, $submittedYear, $submittedMonth);
                    $month = $submittedMonth;
                    $year = $submittedYear;
                } elseif ($action === 'issue_building') {
                    $batchResult = DomainInvoiceController::issueForBuilding($db, $user, $buildingId, $submittedYear, $submittedMonth);
                    $_SESSION['invoice_notice'] = "Phát hành xong {$batchResult['issued']} hóa đơn mới. Đã có {$batchResult['existing']} hóa đơn của kỳ này.";
                    self::notifyBuilding($db, $user, $batchResult['issued_ids'], $sendEmail);
                    header('Location: ' . Config::url("/manager/invoices/index.php?building_id={$buildingId}&month={$submittedMonth}&year={$submittedYear}"), true, 303);
                    return null;
                } else {
                    $contractId = Form::id($_POST['contract_id'] ?? null);
                    $discount = Form::text($_POST, 'discount_or_deduction') ?: '0';
                    $submittedStayDays = Form::text($_POST, 'actual_stay_days');
                    $stayDays = $submittedStayDays === '' ? null : Form::id($submittedStayDays);
                    if ($contractId === null) {
                        throw new DomainException('Chọn hợp đồng cần tính/phát hành.');
                    }
                    if (!preg_match('/^[0-9]{1,16}(?:\.[0-9]{1,2})?$/D', $discount)) {
                        throw new DomainException('Số tiền giảm trừ không hợp lệ.');
                    }

                    if ($action === 'preview') {
                        // Tính nháp để hiển thị trước. Lần phát hành sẽ tính lại từ dữ liệu hiện tại.
                        $preview = DomainInvoiceController::calculate($db, $user, $buildingId, $contractId, $submittedYear, $submittedMonth, $discount, $stayDays);
                    } elseif ($action === 'issue_one') {
                        $dueDate = Form::text($_POST, 'due_date');
                        $issueResult = DomainInvoiceController::issue(
                            $db,
                            $user,
                            $buildingId,
                            $contractId,
                            $submittedYear,
                            $submittedMonth,
                            $discount,
                            $stayDays,
                            $dueDate === '' ? null : $dueDate
                        );
                        $_SESSION['invoice_notice'] = $issueResult['already_issued']
                            ? 'Hóa đơn kỳ này đã được phát hành trước đó (đối chiếu về hóa đơn hiện có).'
                            : 'Đã phát hành hóa đơn mới thành công.';
                        // Chỉ gửi thông báo tự động khi vừa tạo hóa đơn mới.
                        if ($sendEmail && !$issueResult['already_issued']) {
                            $issued = DomainInvoiceController::findVisible($db, $user, (int) $issueResult['invoice']['id']);
                            if ($issued !== null) {
                                self::notifyOne($issued);
                            }
                        }
                        header('Location: ' . Config::url('/manager/invoices/show.php?id=' . $issueResult['invoice']['id']), true, 303);
                        return null;
                    } else {
                        throw new DomainException('Thao tác không hợp lệ.');
                    }
                }
            } catch (DomainException $e) {
                $errors[] = $e->getMessage();
                http_response_code(422);
            }
        }

        // Nạp hợp đồng và hóa đơn để view hiển thị theo bộ lọc đang chọn.
        $contracts = $buildingId === null ? [] : ContractController::inBuilding($db, $user, $buildingId, 'ACTIVE');
        $invoices = $buildingId === null ? [] : DomainInvoiceController::inBuilding(
            $db,
            $user,
            $buildingId,
            $showAllPeriods ? null : $year,
            $showAllPeriods ? null : $month,
            $status
        );
        $notice = $_SESSION['invoice_notice'] ?? '';
        if (!empty($_SESSION['invoice_error'])) {
            $errors[] = $_SESSION['invoice_error'];
        }
        unset($_SESSION['invoice_notice'], $_SESSION['invoice_error']);

        $title = 'Tính & phát hành hóa đơn';
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        return compact(
            'buildings', 'buildingId', 'building', 'showAllPeriods', 'month',
            'year', 'status', 'preview', 'buildingPreview', 'errors',
            'contracts', 'invoices', 'notice', 'title', 'dashboardUrl',
        );
    }

    // Kiểm tra phạm vi hóa đơn trước khi lấy chi tiết tiền, phiếu thu và lựa chọn gửi thông báo.
    public static function show(): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $db = Database::getConnection();
        $id = Form::id($_GET['id'] ?? null);
        $invoice = $id === null ? null : DomainInvoiceController::findVisible($db, $user, $id);
        if ($invoice === null) {
            http_response_code(404);
            echo 'Không tìm thấy hóa đơn trong phạm vi của bạn.';
            return null;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực.';
                return null;
            }
            if (Form::text($_POST, 'action') === 'notify') {
                self::notifyOne($invoice);
                header('Location: ' . Config::url('/manager/invoices/show.php?id=' . $id), true, 303);
                return null;
            }
        }

        $details = DomainInvoiceController::details($db, $id);
        $payments = DomainInvoiceController::payments($db, $id);
        $notice = $_SESSION['invoice_notice'] ?? '';
        unset($_SESSION['invoice_notice']);
        $error = $_SESSION['invoice_error'] ?? '';
        unset($_SESSION['invoice_error']);

        $listUrl = Config::url('/manager/invoices/index.php?building_id=' . $invoice['building_id'] . '&month=' . $invoice['billing_month'] . '&year=' . $invoice['billing_year']);
        $publicUrl = Config::url('/invoice.php?token=' . urlencode((string) $invoice['public_token']));
        $fullPublicUrl = self::absolutePublicUrl((string) $invoice['public_token']);
        $title = 'Hóa đơn ' . $invoice['invoice_code'];
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        return compact(
            'invoice', 'details', 'payments', 'notice', 'error',
            'listUrl', 'publicUrl', 'fullPublicUrl', 'title', 'dashboardUrl',
        );
    }

    // Gửi email riêng cho một hóa đơn đã kiểm tra quyền.
    private static function notifyOne(array $invoice): void
    {
        $_SESSION['invoice_error'] = '';
        try {
            $missingQr = self::sendNotification($invoice);
            $notice = $_SESSION['invoice_notice'] ?? '';
            $_SESSION['invoice_notice'] = trim($notice . ' Đã gửi email thông báo tới ' . $invoice['representative_email'] . '.');
            if ($missingQr) {
                $_SESSION['invoice_error'] = 'Email đã có liên kết nhưng thiếu VietQR. Kiểm tra tài khoản nhận tiền và số tiền hóa đơn.';
            }
        } catch (DomainException $error) {
            $_SESSION['invoice_error'] = $error->getMessage();
        }
    }

    // Chỉ gửi những hóa đơn vừa phát hành trong phạm vi quản lý.
    private static function notifyBuilding(PDO $db, User $user, array $ids, bool $sendEmail): void
    {
        if (!$sendEmail || !$ids) {
            return;
        }

        $sent = 0;
        $missingQr = 0;
        $errors = [];
        foreach ($ids as $id) {
            $invoice = DomainInvoiceController::findVisible($db, $user, $id);
            if ($invoice === null) {
                $errors[] = 'Không tìm thấy hóa đơn trong phạm vi quản lý.';
                continue;
            }
            try {
                if (self::sendNotification($invoice)) {
                    $missingQr++;
                }
                $sent++;
            } catch (DomainException $error) {
                $errors[] = $error->getMessage();
            }
        }

        $_SESSION['invoice_notice'] .= " Đã gửi $sent/" . count($ids) . ' email.';
        if ($missingQr > 0) {
            $errors[] = "Có $missingQr email thiếu VietQR. Kiểm tra tài khoản nhận tiền và số tiền hóa đơn.";
        }
        $_SESSION['invoice_error'] = implode(' ', array_unique($errors));
    }

    // Trả về true khi đã gửi email nhưng hóa đơn còn nợ chưa có ảnh QR.
    private static function sendNotification(array $invoice): bool
    {
        $email = trim((string) ($invoice['representative_email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('Hồ sơ người đại diện chưa có địa chỉ email hợp lệ.');
        }
        $token = (string) ($invoice['public_token'] ?? '');
        if ($token === '') {
            throw new DomainException('Hóa đơn thiếu liên kết phiếu báo tiền hợp lệ.');
        }
        $qr = InvoiceVietQr::png($invoice);
        if (!MailService::sendInvoiceNotification($email, $invoice, self::absolutePublicUrl($token), $qr)) {
            throw new DomainException('Chưa gửi được email. Kiểm tra kết nối và cấu hình SMTP.');
        }
        return $qr === null && DomainInvoiceController::amountToCollect($invoice) !== null;
    }

    // Dựng địa chỉ đầy đủ để người nhận mở đúng phiếu báo tiền từ email.
    private static function absolutePublicUrl(string $token): string
    {
        $appUrl = Config::get('APP_URL', 'http://localhost/Rentifia');
        $origin = preg_match('~^https?://[^/]+~i', $appUrl, $m) ? $m[0] : 'http://localhost';
        return $origin . Config::url('/invoice.php?token=' . urlencode($token));
    }
}
