<?php

namespace App\Controllers\Manager;

use App\Core\Config;
use App\Core\Database;
use App\Core\Form;
use App\Middlewares\AuthMiddleware;
use App\Model\Building;
use App\Model\Contract;
use App\Model\Invoice;
use DomainException;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../../Core/Form.php';
require_once __DIR__ . '/../../Models/Invoice.php';

final class InvoiceController
{
    public static function index(): void
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $db = Database::getConnection();
        $buildings = Building::visible($db, $user);
        $buildingId = isset($_GET['building_id'])
            ? Form::id($_GET['building_id'])
            : (isset($buildings[0]) ? (int) $buildings[0]['id'] : null);
        $building = $buildingId === null ? null : (Building::visible($db, $user, $buildingId)[0] ?? null);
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
            try {
                if ($action === 'issue_building') {
                    $res = Invoice::issueForBuilding($db, $user, $buildingId, $pYear, $pMonth);
                    $_SESSION['invoice_notice'] = "Phát hành xong: {$res['issued']} hóa đơn mới, {$res['existing']} hóa đơn đã tồn tại từ trước.";
                    header('Location: ' . Config::url("/manager/invoices?building_id={$buildingId}&month={$pMonth}&year={$pYear}"), true, 303);
                    return;
                }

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
                    $_SESSION['invoice_notice'] = $res['already_issued']
                        ? 'Hóa đơn kỳ này đã được phát hành trước đó (đối chiếu về hóa đơn hiện có).'
                        : 'Đã phát hành hóa đơn mới thành công.';
                    header('Location: ' . Config::url("/manager/invoices/show?id=" . $res['invoice']['id']), true, 303);
                    return;
                } else {
                    throw new DomainException('Thao tác không hợp lệ.');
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

        $details = Invoice::details($db, $id);
        $payments = Invoice::payments($db, $id);
        $notice = $_SESSION['invoice_notice'] ?? '';
        unset($_SESSION['invoice_notice']);
        $error = $_SESSION['invoice_error'] ?? '';
        unset($_SESSION['invoice_error']);

        $listUrl = Config::url('/manager/invoices?building_id=' . $invoice['building_id'] . '&month=' . $invoice['billing_month'] . '&year=' . $invoice['billing_year']);
        $publicUrl = Config::url('/invoice?token=' . urlencode((string) $invoice['public_token']));
        $title = 'Hóa đơn ' . $invoice['invoice_code'];
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        $pageView = __DIR__ . '/../../Views/manager/invoices/show.php';
        require __DIR__ . '/../../Views/layouts/workspace.php';
    }
}
