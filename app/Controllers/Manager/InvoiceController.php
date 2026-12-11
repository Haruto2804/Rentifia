<?php

// Lập, xem và gửi hóa đơn theo tòa nhà. Tính tiền nằm ở model Invoice, còn email và Zalo dùng service
// riêng.

namespace App\Controllers\Manager;

use App\Core\Config;
use App\Core\Database;
use App\Core\Form;
use App\Middlewares\AuthMiddleware;
use App\Model\Building;
use App\Model\Contract;
use App\Model\Invoice;
use App\Model\User;
use App\Services\InvoiceVietQr;
use App\Services\MailService;
use App\Services\ZaloInvoiceService;
use DomainException;
use PDO;
use PDOException;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../../Core/Form.php';
require_once __DIR__ . '/../../Models/Invoice.php';
require_once __DIR__ . '/../../Services/InvoiceVietQr.php';
require_once __DIR__ . '/../../Services/MailService.php';
require_once __DIR__ . '/../../Services/ZaloInvoiceService.php';

final class InvoiceController
{
    // Xử lý lọc kỳ, xem trước hoặc phát hành theo thao tác biểu mẫu rồi dựng danh sách hóa đơn.
    public static function index(): void
    {
        // Đọc tòa nhà trong phạm vi được giao trước khi dùng ID từ đường dẫn.
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $db = Database::getConnection();
        $buildingContext = Building::resolveContext($db, $user, Form::id($_GET['building_id'] ?? null), isset($_GET['building_id']));
        $buildings = $buildingContext['buildings'];
        $buildingId = $buildingContext['building_id'];
        $building = $buildingContext['building'];
        if (isset($_GET['building_id']) && $building === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return;
        }

        $showAllPeriods = ($_GET['period'] ?? '') === 'all';
        $month = Form::id($_GET['month'] ?? date('n')) ?? (int) date('n');
        $year = Form::id($_GET['year'] ?? date('Y')) ?? (int) date('Y');
        if ($month < 1 || $month > 12) {
            $month = (int) date('n');
        }
        $status = strtoupper(Form::text($_GET, 'status'));
        $status = isset(Invoice::STATUSES[$status]) ? $status : '';

        $preview = null;
        $buildingPreview = null;
        $errors = [];

        if ($building !== null && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            // Kiểm tra mã gắn với phiên để yêu cầu phát hành phải đến từ biểu mẫu này.
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực.';
                return;
            }
            $action = Form::text($_POST, 'action');
            $submittedMonth = Form::id($_POST['billing_month'] ?? $month) ?? $month;
            $submittedYear = Form::id($_POST['billing_year'] ?? $year) ?? $year;
            $channels = [];
            if (!empty($_POST['send_email'])) {
                $channels[] = 'email';
            }
            if (Form::text($_POST, 'send_zalo') === '1') {
                $channels[] = 'zalo';
            }

            try {
                if ($action === 'preview_building') {
                    $buildingPreview = Invoice::previewBuilding($db, $user, $buildingId, $submittedYear, $submittedMonth);
                    $month = $submittedMonth;
                    $year = $submittedYear;
                } elseif ($action === 'issue_building') {
                    $batchResult = Invoice::issueForBuilding($db, $user, $buildingId, $submittedYear, $submittedMonth);
                    $_SESSION['invoice_notice'] = "Phát hành xong {$batchResult['issued']} hóa đơn mới. Đã có {$batchResult['existing']} hóa đơn của kỳ này.";
                    self::notifyBuilding($db, $user, $batchResult['issued_ids'], $channels);
                    header('Location: ' . Config::url("/manager/invoices?building_id={$buildingId}&month={$submittedMonth}&year={$submittedYear}"), true, 303);
                    return;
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
                        $preview = Invoice::calculate($db, $user, $buildingId, $contractId, $submittedYear, $submittedMonth, $discount, $stayDays);
                    } elseif ($action === 'issue_one') {
                        $dueDate = Form::text($_POST, 'due_date');
                        $issueResult = Invoice::issue(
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
                        if ($channels && !$issueResult['already_issued']) {
                            $issued = Invoice::findVisible($db, $user, (int) $issueResult['invoice']['id']);
                            if ($issued !== null) {
                                self::notifyOne($db, $issued, $channels);
                            }
                        }
                        header('Location: ' . Config::url('/manager/invoices/show?id=' . $issueResult['invoice']['id']), true, 303);
                        return;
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
        $contracts = $buildingId === null ? [] : Contract::inBuilding($db, $user, $buildingId, 'ACTIVE');
        $invoices = $buildingId === null ? [] : Invoice::inBuilding(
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
        $zaloSetupError = ZaloInvoiceService::setupError();
        $zaloMode = ZaloInvoiceService::mode();

        $title = 'Tính & phát hành hóa đơn';
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        $pageView = __DIR__ . '/../../Views/manager/invoices/index.php';
        require __DIR__ . '/../../Views/layouts/workspace.php';
    }

    // Kiểm tra phạm vi hóa đơn trước khi lấy chi tiết tiền, phiếu thu và lựa chọn gửi thông báo.
    public static function show(): void
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $db = Database::getConnection();
        $id = Form::id($_GET['id'] ?? null);
        $invoice = $id === null ? null : Invoice::findVisible($db, $user, $id);
        if ($invoice === null) {
            http_response_code(404);
            echo 'Không tìm thấy hóa đơn trong phạm vi của bạn.';
            return;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực.';
                return;
            }
            $channel = match (Form::text($_POST, 'action')) {
                'notify' => 'email',
                'notify_zalo' => 'zalo',
                default => null,
            };
            if ($channel !== null) {
                self::notifyOne($db, $invoice, [$channel]);
                header('Location: ' . Config::url('/manager/invoices/show?id=' . $id), true, 303);
                return;
            }
        }

        $details = Invoice::details($db, $id);
        $payments = Invoice::payments($db, $id);
        $notice = $_SESSION['invoice_notice'] ?? '';
        unset($_SESSION['invoice_notice']);
        $error = $_SESSION['invoice_error'] ?? '';
        unset($_SESSION['invoice_error']);
        $zaloSetupError = ZaloInvoiceService::setupError();
        $zaloMode = ZaloInvoiceService::mode();
        $zaloPhone = ZaloInvoiceService::phone($invoice);
        $zaloNotification = $zaloSetupError === null ? ZaloInvoiceService::notification($db, $id) : null;

        $listUrl = Config::url('/manager/invoices?building_id=' . $invoice['building_id'] . '&month=' . $invoice['billing_month'] . '&year=' . $invoice['billing_year']);
        $publicUrl = Config::url('/invoice?token=' . urlencode((string) $invoice['public_token']));
        $fullPublicUrl = self::absolutePublicUrl((string) $invoice['public_token']);
        $title = 'Hóa đơn ' . $invoice['invoice_code'];
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        $pageView = __DIR__ . '/../../Views/manager/invoices/show.php';
        require __DIR__ . '/../../Views/layouts/workspace.php';
    }

    // Gửi các kênh đã chọn cho một hóa đơn và phản hồi kết quả để quản lý biết kênh nào đã xử lý.
    private static function notifyOne(PDO $db, array $invoice, array $channels): void
    {
        $notices = [$_SESSION['invoice_notice'] ?? ''];
        $errors = [];
        foreach ($channels as $channel) {
            try {
                $qrMissing = self::sendNotification($db, $invoice, $channel);
                $notices[] = $channel === 'zalo'
                    ? 'Zalo đã tiếp nhận yêu cầu gửi.'
                    : 'Đã gửi email thông báo tới ' . $invoice['representative_email'] . '.';
                if ($qrMissing) {
                    $errors[] = Invoice::hasReceivingBankAccount($invoice)
                        ? 'Email có liên kết phiếu báo tiền. Kiểm tra số tiền và cấu hình tạo mã VietQR.'
                        : 'Email có liên kết phiếu báo tiền. Bổ sung thông tin tài khoản nhận tiền để khách chuyển khoản.';
                }
            } catch (DomainException $error) {
                $errors[] = $error->getMessage();
            }
        }
        $_SESSION['invoice_notice'] = trim(implode(' ', $notices));
        $_SESSION['invoice_error'] = implode(' ', $errors);
    }

    // Đối chiếu từng ID hóa đơn theo quyền trước khi gửi thông báo hàng loạt.
    private static function notifyBuilding(PDO $db, User $user, array $ids, array $channels): void
    {
        if (!$ids || !$channels) {
            return;
        }
        $counts = array_fill_keys($channels, ['accepted' => 0, 'missing_qr' => 0, 'error' => null]);
        foreach ($ids as $id) {
            $invoice = Invoice::findVisible($db, $user, $id);
            if ($invoice === null) {
                continue;
            }
            foreach ($channels as $channel) {
                try {
                    $qrMissing = self::sendNotification($db, $invoice, $channel);
                    $counts[$channel]['accepted']++;
                    $counts[$channel]['missing_qr'] += (int) $qrMissing;
                } catch (DomainException $error) {
                    $counts[$channel]['error'] ??= $error->getMessage();
                }
            }
        }
        $total = count($ids);
        $errors = [];
        foreach ($counts as $channel => $count) {
            $label = $channel === 'zalo' ? 'Zalo' : 'Email';
            $_SESSION['invoice_notice'] .= $channel === 'zalo'
                ? " Zalo đã tiếp nhận {$count['accepted']}/{$total} yêu cầu."
                : " Đã gửi {$count['accepted']}/{$total} email.";
            if ($count['missing_qr'] > 0) {
                $errors[] = "Có {$count['missing_qr']} email gửi kèm liên kết phiếu báo tiền và đang thiếu VietQR. Kiểm tra tài khoản nhận tiền và số tiền hóa đơn.";
            }
            if ($count['accepted'] < $total) {
                $failed = $total - $count['accepted'];
                $errors[] = "{$label} có {$failed} hóa đơn chưa gửi thành công. " . ($count['error'] ?? 'Kiểm tra chi tiết hóa đơn.');
            }
        }
        $_SESSION['invoice_error'] = implode(' ', $errors);
    }

    /** Trả về true khi email đã gửi và hóa đơn còn phải thu chưa có ảnh QR. */
    private static function sendNotification(PDO $db, array $invoice, string $channel): bool
    {
        if ($channel === 'zalo') {
            try {
                ZaloInvoiceService::send($db, $invoice);
            } catch (PDOException $error) {
                error_log('Rentifia: lỗi ghi nhận yêu cầu gửi Zalo, hóa đơn ' . $invoice['id']);
                throw new DomainException('Chưa ghi nhận được trạng thái gửi Zalo. Kiểm tra cấu hình CSDL của kênh Zalo.');
            }
            return false;
        }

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
        return $qr === null && Invoice::amountToCollect($invoice) !== null;
    }

    // Dựng địa chỉ đầy đủ để người nhận mở đúng phiếu báo tiền từ email hoặc Zalo.
    private static function absolutePublicUrl(string $token): string
    {
        $appUrl = Config::get('APP_URL', 'http://localhost/Rentifia');
        $origin = preg_match('~^https?://[^/]+~i', $appUrl, $m) ? $m[0] : 'http://localhost';
        return $origin . Config::url('/invoice?token=' . urlencode($token));
    }
}
