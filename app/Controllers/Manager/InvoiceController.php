<?php

namespace App\Controllers\Manager;

use App\Core\Config;
use App\Core\Database;
use App\Core\Form;
use App\Middlewares\AuthMiddleware;
use App\Model\Building;
use App\Model\Contract;
use App\Model\Invoice;
use App\Services\MailService;
use DomainException;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../../Core/Form.php';
require_once __DIR__ . '/../../Models/Invoice.php';
require_once __DIR__ . '/../../Services/MailService.php';

final class InvoiceController
{
    public static function index(): void
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $db = Database::getConnection();
        $ctx = Building::resolveContext($db, $user, Form::id($_GET['building_id'] ?? null), isset($_GET['building_id']));
        $buildings = $ctx['buildings'];
        $buildingId = $ctx['building_id'];
        $building = $ctx['building'];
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
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực.';
                return;
            }
            $action = Form::text($_POST, 'action');
            $pMonth = Form::id($_POST['billing_month'] ?? $month) ?? $month;
            $pYear = Form::id($_POST['billing_year'] ?? $year) ?? $year;
            $sendEmail = !empty($_POST['send_email']);

            try {
                if ($action === 'preview_building') {
                    $buildingPreview = Invoice::previewBuilding($db, $user, $buildingId, $pYear, $pMonth);
                    $month = $pMonth;
                    $year = $pYear;
                } elseif ($action === 'issue_building') {
                    $res = Invoice::issueForBuilding($db, $user, $buildingId, $pYear, $pMonth);
                    $sentCount = 0;
                    if ($sendEmail && !empty($res['issued_ids'])) {
                        foreach ($res['issued_ids'] as $newInvId) {
                            if (self::sendInvoiceEmailById($db, $user, (int) $newInvId)) {
                                $sentCount++;
                            }
                        }
                    }
                    $mailNote = $sendEmail ? " Đã gửi email thông báo cho {$sentCount} cư dân." : '';
                    $_SESSION['invoice_notice'] = "Phát hành xong: {$res['issued']} hóa đơn mới, {$res['existing']} hóa đơn đã tồn tại từ trước.{$mailNote}";
                    header('Location: ' . Config::url("/manager/invoices?building_id={$buildingId}&month={$pMonth}&year={$pYear}"), true, 303);
                    return;
                } else {
                    $contractId = Form::id($_POST['contract_id'] ?? null);
                    $discount = Form::text($_POST, 'discount_or_deduction') ?: '0';
                    $stayDaysRaw = Form::text($_POST, 'actual_stay_days');
                    $stayDays = $stayDaysRaw === '' ? null : Form::id($stayDaysRaw);
                    if ($contractId === null) {
                        throw new DomainException('Chọn hợp đồng cần tính/phát hành.');
                    }
                    if (!preg_match('/^[0-9]{1,16}(?:\.[0-9]{1,2})?$/D', $discount)) {
                        throw new DomainException('Số tiền giảm trừ không hợp lệ.');
                    }

                    if ($action === 'preview') {
                        $preview = Invoice::calculate($db, $user, $buildingId, $contractId, $pYear, $pMonth, $discount, $stayDays);
                    } elseif ($action === 'issue_one') {
                        $dueDate = Form::text($_POST, 'due_date');
                        $res = Invoice::issue($db, $user, $buildingId, $contractId, $pYear, $pMonth, $discount, $stayDays, $dueDate === '' ? null : $dueDate);
                        $mailNote = '';
                        if ($sendEmail && !$res['already_issued']) {
                            $mailNote = self::sendInvoiceEmailById($db, $user, (int) $res['invoice']['id'])
                                ? ' Đã gửi email thông báo tới cư dân.'
                                : ' (Chưa gửi được email — kiểm tra email cư dân hoặc cấu hình SMTP.)';
                        }
                        $_SESSION['invoice_notice'] = ($res['already_issued']
                            ? 'Hóa đơn kỳ này đã được phát hành trước đó (đối chiếu về hóa đơn hiện có).'
                            : 'Đã phát hành hóa đơn mới thành công.') . $mailNote;
                        header('Location: ' . Config::url('/manager/invoices/show?id=' . $res['invoice']['id']), true, 303);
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
        unset($_SESSION['invoice_notice']);

        $title = 'Tính & phát hành hóa đơn';
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        $pageView = __DIR__ . '/../../Views/manager/invoices/index.php';
        require __DIR__ . '/../../Views/layouts/workspace.php';
    }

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
            if (Form::text($_POST, 'action') === 'notify') {
                $email = trim((string) ($invoice['representative_email'] ?? ''));
                if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $_SESSION['invoice_error'] = 'Hồ sơ người đại diện chưa có địa chỉ email hợp lệ.';
                } elseif (MailService::sendInvoiceNotification($email, $invoice, self::absolutePublicUrl((string) $invoice['public_token']))) {
                    $_SESSION['invoice_notice'] = 'Đã gửi email thông báo hóa đơn tới ' . $email . '.';
                } else {
                    $_SESSION['invoice_error'] = 'Không gửi được email lúc này. Kiểm tra cấu hình SMTP trong .env.';
                }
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

        $listUrl = Config::url('/manager/invoices?building_id=' . $invoice['building_id'] . '&month=' . $invoice['billing_month'] . '&year=' . $invoice['billing_year']);
        $publicUrl = Config::url('/invoice?token=' . urlencode((string) $invoice['public_token']));
        $fullPublicUrl = self::absolutePublicUrl((string) $invoice['public_token']);
        $title = 'Hóa đơn ' . $invoice['invoice_code'];
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        $pageView = __DIR__ . '/../../Views/manager/invoices/show.php';
        require __DIR__ . '/../../Views/layouts/workspace.php';
    }

    private static function sendInvoiceEmailById(\PDO $db, \App\Model\User $user, int $invoiceId): bool
    {
        $full = Invoice::findVisible($db, $user, $invoiceId);
        if (!$full) {
            return false;
        }
        $email = trim((string) ($full['representative_email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        return MailService::sendInvoiceNotification($email, $full, self::absolutePublicUrl((string) $full['public_token']));
    }

    private static function absolutePublicUrl(string $token): string
    {
        $appUrl = Config::get('APP_URL', 'http://localhost/Rentifia');
        $origin = preg_match('~^https?://[^/]+~i', $appUrl, $m) ? $m[0] : 'http://localhost';
        return $origin . Config::url('/invoice?token=' . urlencode($token));
    }
}
