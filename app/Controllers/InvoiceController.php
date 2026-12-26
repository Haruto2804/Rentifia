<?php

require_once __DIR__ . '/../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Core/Config.php';
require_once __DIR__ . '/../Core/Form.php';
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/../Services/InvoiceVietQr.php';
require_once __DIR__ . '/../Services/MailService.php';
require_once __DIR__ . '/BuildingController.php';
require_once __DIR__ . '/PaymentController.php';
require_once __DIR__ . '/ContractController.php';
require_once __DIR__ . '/ServiceController.php';

final class InvoiceController
{
    // Tra token hợp lệ trước khi đọc các dòng tính tiền và dựng mã VietQR.
    public static function publicInvoice(array $get): ?array
    {
        header('Cache-Control: private, no-store');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');
        $token = Form::text($get, 'token');
        $db = Database::getConnection();
        $invoice = self::findByPublicToken($db, $token);
        if ($invoice === null) {
            http_response_code(404);
            echo 'Không tìm thấy hóa đơn hoặc liên kết không hợp lệ.';
            return null;
        }

        $details = self::details($db, (int) $invoice['id']);
        $paymentQr = InvoiceVietQr::png($invoice);
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        return compact(
            'invoice', 'details', 'paymentQr', 'escape',
        );
    }

    // Xử lý lọc kỳ, xem trước hoặc phát hành theo thao tác biểu mẫu rồi dựng danh sách hóa đơn.
    public static function index(array $get): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $data = self::loadPage($user, $get);
        return $data === null ? null : self::listData($user, $data);
    }

    public static function processInvoices(array $get, array $post): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        // Kiểm tra mã gắn với phiên để yêu cầu phát hành phải đến từ biểu mẫu này.
        if (!Form::hasValidToken($post)) {
            http_response_code(403);
            echo 'Phiên biểu mẫu đã hết hiệu lực.';
            return null;
        }

        $data = self::loadPage($user, $get);
        if ($data === null) {
            return null;
        }
        if ($data['building'] === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return null;
        }
        $db = Database::getConnection();
        $buildingId = $data['buildingId'];
        $month = $data['month'];
        $year = $data['year'];
        $preview = $data['preview'];
        $buildingPreview = $data['buildingPreview'];
        $errors = $data['errors'];

        $action = Form::text($post, 'action');
        $submittedMonth = Form::id($post['billing_month'] ?? $month) ?? $month;
        $submittedYear = Form::id($post['billing_year'] ?? $year) ?? $year;
        $sendEmail = !empty($post['send_email']);

        try {
            if ($action === 'preview_building') {
                $buildingPreview = self::previewBuilding($db, $user, $buildingId, $submittedYear, $submittedMonth);
                $month = $submittedMonth;
                $year = $submittedYear;
            } elseif ($action === 'issue_building') {
                $batchResult = self::issueForBuilding($db, $user, $buildingId, $submittedYear, $submittedMonth);
                $_SESSION['invoice_notice'] = "Phát hành xong {$batchResult['issued']} hóa đơn mới. Đã có {$batchResult['existing']} hóa đơn của kỳ này.";
                self::notifyBuilding($db, $user, $batchResult['issued_ids'], $sendEmail);
                header('Location: ' . Config::url("/manager/invoices/index.php?building_id={$buildingId}&month={$submittedMonth}&year={$submittedYear}"), true, 303);
                return null;
            } else {
                $contractId = Form::id($post['contract_id'] ?? null);
                $discount = Form::text($post, 'discount_or_deduction') ?: '0';
                $submittedStayDays = Form::text($post, 'actual_stay_days');
                $stayDays = $submittedStayDays === '' ? null : Form::id($submittedStayDays);
                if ($contractId === null) {
                    throw new DomainException('Chọn hợp đồng cần tính/phát hành.');
                }
                if (!preg_match('/^[0-9]{1,16}(?:\.[0-9]{1,2})?$/D', $discount)) {
                    throw new DomainException('Số tiền giảm trừ không hợp lệ.');
                }

                if ($action === 'preview') {
                    // Tính nháp để hiển thị trước. Lần phát hành sẽ tính lại từ dữ liệu hiện tại.
                    $preview = self::calculate($db, $user, $buildingId, $contractId, $submittedYear, $submittedMonth, $discount, $stayDays);
                } elseif ($action === 'issue_one') {
                    $dueDate = Form::text($post, 'due_date');
                    $issueResult = self::issue(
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
                        $issued = self::findVisible($db, $user, (int) $issueResult['invoice']['id']);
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
        $data['month'] = $month;
        $data['year'] = $year;
        $data['preview'] = $preview;
        $data['buildingPreview'] = $buildingPreview;
        $data['errors'] = $errors;
        return self::listData($user, $data);
    }

    private static function loadPage(User $user, array $get): ?array
    {
        // Đọc tòa nhà trong phạm vi được giao trước khi dùng ID từ đường dẫn.
        $db = Database::getConnection();
        $buildingContext = BuildingController::resolveContext($db, $user, Form::id($get['building_id'] ?? null), isset($get['building_id']));
        $buildings = $buildingContext['buildings'];
        $buildingId = $buildingContext['building_id'];
        $building = $buildingContext['building'];
        if (isset($get['building_id']) && $building === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return null;
        }

        $showAllPeriods = ($get['period'] ?? '') === 'all';
        $month = Form::id($get['month'] ?? date('n')) ?? (int) date('n');
        $year = Form::id($get['year'] ?? date('Y')) ?? (int) date('Y');
        if ($month < 1 || $month > 12) {
            $month = (int) date('n');
        }
        $status = strtoupper(Form::text($get, 'status'));
        $status = isset(self::STATUSES[$status]) ? $status : '';

        $preview = null;
        $buildingPreview = null;
        $errors = [];

        return compact(
            'buildings', 'buildingId', 'building', 'showAllPeriods', 'month',
            'year', 'status', 'preview', 'buildingPreview', 'errors',
        );
    }

    private static function listData(User $user, array $data): array
    {
        $db = Database::getConnection();
        $buildings = $data['buildings'];
        $buildingId = $data['buildingId'];
        $building = $data['building'];
        $showAllPeriods = $data['showAllPeriods'];
        $month = $data['month'];
        $year = $data['year'];
        $status = $data['status'];
        $preview = $data['preview'];
        $buildingPreview = $data['buildingPreview'];
        $errors = $data['errors'];
        // Nạp hợp đồng và hóa đơn để view hiển thị theo bộ lọc đang chọn.
        $contracts = $buildingId === null ? [] : ContractController::inBuilding($db, $user, $buildingId, 'ACTIVE');
        $invoices = $buildingId === null ? [] : self::inBuilding(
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
    public static function show(array $get): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        return self::loadDetails($user, $get);
    }

    public static function sendInvoice(array $get, array $post): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        if (!Form::hasValidToken($post)) {
            http_response_code(403);
            echo 'Phiên biểu mẫu đã hết hiệu lực.';
            return null;
        }

        $data = self::loadDetails($user, $get);
        if ($data === null) {
            return null;
        }
        $id = $data['id'];
        $invoice = $data['invoice'];

        if (Form::text($post, 'action') === 'notify') {
            self::notifyOne($invoice);
            header('Location: ' . Config::url('/manager/invoices/show.php?id=' . $id), true, 303);
            return null;
        }
        return $data;
    }

    private static function loadDetails(User $user, array $get): ?array
    {
        $db = Database::getConnection();
        $id = Form::id($get['id'] ?? null);
        $invoice = $id === null ? null : self::findVisible($db, $user, $id);
        if ($invoice === null) {
            http_response_code(404);
            echo 'Không tìm thấy hóa đơn trong phạm vi của bạn.';
            return null;
        }

        $details = self::details($db, $id);
        $payments = self::payments($db, $id);
        $paymentMethods = PaymentController::METHODS;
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
            'id',
            'invoice', 'details', 'payments', 'paymentMethods', 'notice', 'error',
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
            $invoice = self::findVisible($db, $user, $id);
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
        return $qr === null && self::amountToCollect($invoice) !== null;
    }

    // Dựng địa chỉ đầy đủ để người nhận mở đúng phiếu báo tiền từ email.
    private static function absolutePublicUrl(string $token): string
    {
        $appUrl = Config::get('APP_URL', 'http://localhost/Rentifia');
        $origin = preg_match('~^https?://[^/]+~i', $appUrl, $m) ? $m[0] : 'http://localhost';
        return $origin . Config::url('/invoice.php?token=' . urlencode($token));
    }

    // Lấy danh sách hóa đơn qua quan hệ từ tài khoản đến hồ sơ và hợp đồng.
    public static function tenantInvoices(): ?array
    {
        $user = AuthMiddleware::requireRole('tenant');
        $db = Database::getConnection();
        $invoices = self::forAccount($db, (int) $user->getId());
        $title = 'Hóa đơn của tôi';
        $dashboardUrl = AuthMiddleware::dashboardUrl('tenant');
        return compact(
            'invoices', 'title', 'dashboardUrl',
        );
    }

    // Xác nhận quyền đối với ID hóa đơn rồi mới lấy chi tiết, ảnh và mã thanh toán.
    public static function tenantInvoice(array $get): ?array
    {
        $user = AuthMiddleware::requireRole('tenant');
        $db = Database::getConnection();
        $id = Form::id($get['id'] ?? null);
        $invoice = $id === null ? null : self::findVisible($db, $user, $id);
        if ($invoice === null) {
            http_response_code(404);
            echo 'Không tìm thấy hóa đơn trong phạm vi của bạn.';
            return null;
        }
        $details = self::details($db, $id);
        $payments = self::payments($db, $id);
        $paymentMethods = PaymentController::METHODS;
        $paymentQr = InvoiceVietQr::png($invoice);
        $title = 'Hóa đơn ' . $invoice['invoice_code'];
        $dashboardUrl = AuthMiddleware::dashboardUrl('tenant');
        return compact(
            'invoice', 'details', 'payments', 'paymentMethods', 'paymentQr', 'title',
            'dashboardUrl',
        );
    }

    public const STATUSES = [
        'UNPAID' => 'Chưa thanh toán',
        'PARTIAL' => 'Thanh toán một phần',
        'OVERDUE' => 'Quá hạn',
        'PAID' => 'Đã thanh toán',
        'ROLLED_OVER' => 'Đã chuyển nợ kỳ sau',
        'CANCELLED' => 'Đã hủy',
    ];

    // Lọc theo tòa nhà và kỳ sau khi kiểm tra quyền của chủ trọ hoặc quản lý.
    public static function inBuilding(PDO $db, User $user, int $buildingId, ?int $year = null, ?int $month = null, string $status = ''): array
    {
        if (!BuildingController::visible($db, $user, $buildingId)) {
            return [];
        }

        $conditions = ['r.building_id = :building'];
        $params = ['building' => $buildingId];
        if ($year !== null) {
            $conditions[] = 'i.billing_year = :year';
            $params['year'] = $year;
        }
        if ($month !== null) {
            $conditions[] = 'i.billing_month = :month';
            $params['month'] = $month;
        }
        if ($status !== '') {
            $conditions[] = 'UPPER(i.status) = :status';
            $params['status'] = strtoupper($status);
        }

        $statement = $db->prepare('SELECT i.*, c.contract_code, r.room_code, f.name AS floor_name, t.full_name AS representative_name
            FROM invoices i
            JOIN contracts c ON c.id = i.contract_id
            JOIN rooms r ON r.id = i.room_id
            JOIN floors f ON f.id = r.floor_id
            JOIN tenants t ON t.id = c.representative_id
            WHERE ' . implode(' AND ', $conditions) . '
            ORDER BY i.billing_year DESC, i.billing_month DESC, r.room_code, i.id DESC');
        $statement->execute($params);
        return $statement->fetchAll();
    }

    // Dùng quan hệ cư trú để khách thuê chỉ xem hóa đơn thuộc phạm vi của mình.
    public static function forAccount(PDO $db, int $userId): array
    {
        $statement = $db->prepare("SELECT DISTINCT i.*, c.contract_code, r.room_code, f.name AS floor_name, b.name AS building_name,
                GREATEST(COALESCE(i.total_amount, 0) - COALESCE(i.paid_amount, 0), 0) AS remaining_amount
            FROM tenants self_t
            JOIN contracts c ON c.representative_id = self_t.id
                OR EXISTS (
                    SELECT 1 FROM contract_members cm
                    WHERE cm.contract_id = c.id AND cm.tenant_id = self_t.id AND COALESCE(cm.is_active, 1) = 1
                )
            JOIN invoices i ON i.contract_id = c.id
            JOIN rooms r ON r.id = i.room_id
            JOIN floors f ON f.id = r.floor_id
            JOIN buildings b ON b.id = f.building_id
            WHERE self_t.user_id = :user_id
            ORDER BY i.billing_year DESC, i.billing_month DESC, i.id DESC");
        $statement->execute(['user_id' => $userId]);
        return $statement->fetchAll();
    }

    // Lấy hóa đơn gần đây trong phạm vi tòa nhà hiện tại cho bảng điều hành.
    public static function recentVisible(PDO $db, User $user, ?int $buildingId = null): array
    {
        $buildings = BuildingController::visible($db, $user, $buildingId);
        if (!$buildings) {
            return [];
        }
        $ids = array_column($buildings, 'id');
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $statement = $db->prepare("SELECT i.id, i.invoice_code, i.billing_month, i.billing_year, i.total_amount, i.paid_amount, i.status,
                r.room_code, b.name AS building_name
            FROM invoices i JOIN rooms r ON r.id = i.room_id
            JOIN buildings b ON b.id = r.building_id
            WHERE r.building_id IN ($placeholders)
            ORDER BY i.issued_at DESC, i.id DESC LIMIT 8");
        $statement->execute($ids);
        return $statement->fetchAll();
    }

    // Kiểm tra quyền trên một ID hóa đơn rồi mới cung cấp chi tiết tài khoản nhận.
    public static function findVisible(PDO $db, User $user, int $invoiceId): ?array
    {
        $role = strtolower($user->getRole());
        $scope = match ($role) {
            'admin' => 'r.building_id = b.id',
            'manager' => 'r.building_id = b.id AND b.manager_id = :user_id',
            'tenant' => 'EXISTS (SELECT 1 FROM tenants resident WHERE resident.user_id = :user_id AND (
                resident.id = c.representative_id OR EXISTS (
                    SELECT 1 FROM contract_members cm WHERE cm.contract_id = c.id
                    AND cm.tenant_id = resident.id AND COALESCE(cm.is_active, 1) = 1
                )
            ))',
            default => null,
        };
        if ($scope === null) {
            return null;
        }
        $params = ['id' => $invoiceId];
        if ($role !== 'admin') {
            $params['user_id'] = $user->getId();
        }
        $contactFields = $role === 'tenant' ? '' : 't.email AS representative_email, t.phone AS representative_phone,';

        $statement = $db->prepare("SELECT i.*, c.contract_code, c.representative_id, r.room_code, r.building_id,
                f.name AS floor_name, b.name AS building_name, b.address AS building_address,
                CASE WHEN i.uses_owner_bank = 1 THEN i.owner_bank_id ELSE receiving.bank_id END AS bank_id,
                CASE WHEN i.uses_owner_bank = 1 THEN i.owner_bank_account_no ELSE receiving.bank_account_no END AS bank_account_no,
                CASE WHEN i.uses_owner_bank = 1 THEN i.owner_bank_account_name ELSE receiving.bank_account_name END AS bank_account_name,
                t.full_name AS representative_name, {$contactFields}
                GREATEST(COALESCE(i.total_amount, 0) - COALESCE(i.paid_amount, 0), 0) AS remaining_amount
            FROM invoices i
            JOIN contracts c ON c.id = i.contract_id
            JOIN rooms r ON r.id = i.room_id
            JOIN floors f ON f.id = r.floor_id
            JOIN buildings b ON b.id = f.building_id
            JOIN tenants t ON t.id = c.representative_id
            LEFT JOIN manager_bank_accounts receiving ON receiving.id = i.manager_bank_account_id
            WHERE i.id = :id AND ({$scope}) LIMIT 1");
        $statement->execute($params);
        return $statement->fetch() ?: null;
    }

    // Dùng token ngẫu nhiên của phiếu báo tiền thay cho ID để mở phiếu chỉ đọc.
    public static function findByPublicToken(PDO $db, string $token): ?array
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }
        $statement = $db->prepare('SELECT i.*, c.contract_code, r.room_code, f.name AS floor_name,
                b.name AS building_name, b.address AS building_address,
                CASE WHEN i.uses_owner_bank = 1 THEN i.owner_bank_id ELSE receiving.bank_id END AS bank_id,
                CASE WHEN i.uses_owner_bank = 1 THEN i.owner_bank_account_no ELSE receiving.bank_account_no END AS bank_account_no,
                CASE WHEN i.uses_owner_bank = 1 THEN i.owner_bank_account_name ELSE receiving.bank_account_name END AS bank_account_name,
                t.full_name AS representative_name,
                GREATEST(COALESCE(i.total_amount, 0) - COALESCE(i.paid_amount, 0), 0) AS remaining_amount
            FROM invoices i
            JOIN contracts c ON c.id = i.contract_id
            JOIN rooms r ON r.id = i.room_id
            JOIN floors f ON f.id = r.floor_id
            JOIN buildings b ON b.id = f.building_id
            JOIN tenants t ON t.id = c.representative_id
            LEFT JOIN manager_bank_accounts receiving ON receiving.id = i.manager_bank_account_id
            WHERE i.public_token = :token LIMIT 1');
        $statement->execute(['token' => $token]);
        return $statement->fetch() ?: null;
    }

    // Phân biệt hóa đơn nhận qua chủ trọ với dữ liệu lịch sử nhận qua quản lý.
    public static function usesOwnerBankAccount(array $invoice): bool
    {
        return (int) ($invoice['uses_owner_bank'] ?? 0) === 1;
    }

    // Chọn nhãn người nhận theo loại tài khoản đã gắn vào hóa đơn.
    public static function receivingBankLabel(array $invoice): string
    {
        return self::usesOwnerBankAccount($invoice) ? 'Tài khoản nhận tiền của chủ trọ' : 'Tài khoản nhận tiền của quản lý';
    }

    // Chỉ hiện hướng dẫn chuyển khoản khi hóa đơn có đủ thông tin người nhận.
    public static function hasReceivingBankAccount(array $invoice): bool
    {
        return (self::usesOwnerBankAccount($invoice) || !empty($invoice['manager_bank_account_id']))
            && !empty($invoice['bank_id']) && !empty($invoice['bank_account_no']);
    }

    // So tài khoản chuyển khoản cũ với tài khoản đang gắn để hỗ trợ đối chiếu chứng từ lịch sử.
    public static function hasDifferentPreviousBankAccount(array $invoice): bool
    {
        return !self::usesOwnerBankAccount($invoice) && self::hasReceivingBankAccount($invoice)
            && !empty($invoice['legacy_bank_id']) && !empty($invoice['legacy_bank_account_no'])
            && ($invoice['legacy_bank_id'] !== $invoice['bank_id'] || $invoice['legacy_bank_account_no'] !== $invoice['bank_account_no']);
    }

    // Tính tiền cần chuyển theo số tiền đã thu và trạng thái hiện tại của hóa đơn.
    public static function amountToCollect(array $invoice): ?string
    {
        $remaining = (string) ($invoice['remaining_amount'] ?? '0');
        // Hóa đơn đã chuyển nợ sang kỳ sau không hiển thị QR cho khoản nợ cũ.
        $collectible = in_array(strtoupper((string) ($invoice['status'] ?? '')), ['UNPAID', 'PARTIAL', 'OVERDUE'], true);

        return $collectible && (float) $remaining > 0 ? $remaining : null;
    }

    // Đọc các khoản tiền và đơn giá đã lưu lúc phát hành.
    public static function details(PDO $db, int $invoiceId): array
    {
        $statement = $db->prepare('SELECT * FROM invoice_details WHERE invoice_id = :id ORDER BY id');
        $statement->execute(['id' => $invoiceId]);
        return $statement->fetchAll();
    }

    // Lấy phiếu thu của hóa đơn để người xem đối chiếu từng lần đóng.
    public static function payments(PDO $db, int $invoiceId): array
    {
        $statement = $db->prepare('SELECT p.*, u.username AS confirmer_name, holder.username AS recipient_manager_name
            FROM payments p
            LEFT JOIN users u ON u.id = p.confirmed_by
            LEFT JOIN users holder ON holder.id = p.recipient_manager_id
            WHERE p.invoice_id = :id
            ORDER BY p.paid_at DESC, p.id DESC');
        $statement->execute(['id' => $invoiceId]);
        return $statement->fetchAll();
    }

    /**
     * Tính toán hóa đơn tách biệt hoàn toàn với bước phát hành.
     */
    public static function calculate(
        PDO $db,
        User $user,
        int $buildingId,
        int $contractId,
        int $year,
        int $month,
        string $discount = '0.00',
        ?int $actualStayDays = null,
        bool $lockPriorDebt = false
    ): array {
        if ($month < 1 || $month > 12 || $year < 2000 || $year > 2100) {
            throw new DomainException('Kỳ hóa đơn tháng/năm không hợp lệ.');
        }
        $contract = ContractController::inBuilding($db, $user, $buildingId, '', $contractId)[0] ?? null;
        if ($contract === null || strtoupper($contract['status'] ?? '') !== 'ACTIVE') {
            throw new DomainException('Chỉ tính hóa đơn cho hợp đồng đang hiệu lực trong tòa nhà.');
        }

        // date('t') cho số ngày của tháng, kể cả tháng 2 năm nhuận. Bỏ trống nghĩa là ở đủ tháng.
        $daysInMonth = (int) date('t', mktime(0, 0, 0, $month, 1, $year));
        $stayDays = $actualStayDays ?? $daysInMonth;
        if ($stayDays < 1 || $stayDays > $daysInMonth) {
            throw new DomainException("Số ngày ở thực tế cần từ 1 đến {$daysInMonth}.");
        }

        // Lấy giá thuê đã thỏa thuận trong hợp đồng. Nếu ở không đủ tháng, tính theo số ngày.
        $agreedRent = (float) $contract['agreed_rent_price'];
        if ($stayDays === $daysInMonth) {
            $roomAmount = round($agreedRent, 2);
        } else {
            $roomAmount = round($agreedRent * $stayDays / $daysInMonth, 0);
        }

        $details = [[
            'item_name' => sprintf('Tiền thuê phòng %s (T%02d/%d%s)', $contract['room_code'], $month, $year, $stayDays < $daysInMonth ? " - {$stayDays}/{$daysInMonth} ngày" : ''),
            'old_index' => null,
            'new_index' => null,
            'quantity' => $stayDays === $daysInMonth ? '1.00' : number_format($stayDays / $daysInMonth, 2, '.', ''),
            'unit_price_snapshot' => number_format($agreedRent, 2, '.', ''),
            'subtotal' => number_format($roomAmount, 2, '.', ''),
        ]];

        // Điện nước từ bản chốt trong kỳ
        $findMeterReading = $db->prepare('SELECT * FROM utility_readings
            WHERE contract_id = :cid AND billing_year = :y AND billing_month = :m LIMIT 1');
        $findMeterReading->execute(['cid' => $contractId, 'y' => $year, 'm' => $month]);
        $reading = $findMeterReading->fetch();

        // Giá điện, nước lấy từ bảng giá hiện hành. Mỗi dòng lưu riêng lượng dùng và đơn giá.
        $services = ServiceController::inBuilding($db, $user, $buildingId, true);
        $meterPrices = self::resolveMeterPrices($services);
        $utilityAmount = 0.0;
        if ($reading) {
            $meters = [
                'electric' => ['item_name' => 'Tiền điện', 'price_name' => 'Điện (kWh)'],
                'water' => ['item_name' => 'Tiền nước', 'price_name' => 'Nước (m3)'],
            ];
            foreach ($meters as $meterType => $meter) {
                // Ghép loại công tơ với tên cột, ví dụ electric_old và electric_new của bản chốt.
                $oldIndex = (int) $reading[$meterType . '_old'];
                $newIndex = (int) $reading[$meterType . '_new'];
                $usage = max(0, $newIndex - $oldIndex);
                $unitPrice = $meterPrices[$meterType];
                // Có tiêu thụ thì phải có đơn giá. Không tiêu thụ vẫn có thể in dòng tiền 0.
                if ($usage > 0 && $unitPrice === null) {
                    throw new DomainException('Chưa cấu hình dịch vụ đơn giá ' . $meter['price_name'] . ' cho tòa nhà.');
                }

                $unitPrice = $unitPrice ?? 0.0;
                $subtotal = round($usage * $unitPrice, 2);
                $utilityAmount += $subtotal;
                // Lưu chỉ số, lượng dùng và đơn giá thành các cột riêng để tra lại cách tính.
                $details[] = [
                    'item_name' => $meter['item_name'],
                    'old_index' => number_format($oldIndex, 2, '.', ''),
                    'new_index' => number_format($newIndex, 2, '.', ''),
                    'quantity' => number_format($usage, 2, '.', ''),
                    'unit_price_snapshot' => number_format($unitPrice, 2, '.', ''),
                    'subtotal' => number_format($subtotal, 2, '.', ''),
                ];
            }
        }

        // Số lượng dịch vụ cố định lấy từ đăng ký. Dịch vụ theo người nhân thêm số cư dân.
        $contractServices = ServiceController::forContract($db, $contractId);
        $occupants = count(ContractController::activeOccupantIds($db, $contractId));
        $serviceAmount = 0.0;
        foreach ($contractServices as $registeredService) {
            $calculationType = strtoupper($registeredService['calc_type'] ?? 'FIXED_ROOM');
            $qty = (int) ($registeredService['quantity'] ?? 1);
            if ($calculationType === 'PER_PERSON') {
                $qty *= max(1, $occupants);
            }
            $price = (float) $registeredService['current_price'];
            $sub = round($qty * $price, 2);
            $serviceAmount += $sub;
            $details[] = [
                'item_name' => $registeredService['name'],
                'old_index' => null,
                'new_index' => null,
                'quantity' => number_format($qty, 2, '.', ''),
                'unit_price_snapshot' => number_format($price, 2, '.', ''),
                'subtotal' => number_format($sub, 2, '.', ''),
            ];
        }

        // Nợ chuyển kỳ từ các hóa đơn chưa tất toán và chưa chuyển nợ
        $previousDebtSql = "SELECT id, total_amount, COALESCE(paid_amount, 0) AS paid_amount
            FROM invoices
            WHERE contract_id = :cid
              AND carried_to_invoice_id IS NULL
              AND UPPER(status) IN ('UNPAID', 'PARTIAL', 'OVERDUE')
              AND (billing_year < :y1 OR (billing_year = :y2 AND billing_month < :m))
              AND (total_amount - COALESCE(paid_amount, 0)) > 0"
            . ($lockPriorDebt ? ' FOR UPDATE' : '');
        $findPreviousDebt = $db->prepare($previousDebtSql);
        $findPreviousDebt->execute(['cid' => $contractId, 'y1' => $year, 'y2' => $year, 'm' => $month]);
        $previousDebt = 0.0;
        $rolloverIds = [];
        foreach ($findPreviousDebt->fetchAll() as $prior) {
            // Chuyển phần còn thiếu. Danh sách ID dùng để đánh dấu hóa đơn cũ sau khi phát hành.
            $rem = round((float) $prior['total_amount'] - (float) $prior['paid_amount'], 2);
            if ($rem > 0) {
                $previousDebt += $rem;
                $rolloverIds[] = (int) $prior['id'];
            }
        }

        // Giảm trừ và tổng tiền phải thu đều được giới hạn tối thiểu bằng 0.
        $discountAmount = max(0.0, round((float) $discount, 2));
        $totalAmount = max(0.0, round($roomAmount + $utilityAmount + $serviceAmount + $previousDebt - $discountAmount, 2));

        return [
            'contract' => $contract,
            'utility_reading_id' => $reading ? (int) $reading['id'] : null,
            'billing_month' => $month,
            'billing_year' => $year,
            'actual_stay_days' => $stayDays,
            'room_amount' => number_format($roomAmount, 2, '.', ''),
            'utility_amount' => number_format($utilityAmount, 2, '.', ''),
            'service_amount' => number_format($serviceAmount, 2, '.', ''),
            'previous_debt' => number_format($previousDebt, 2, '.', ''),
            'discount_or_deduction' => number_format($discountAmount, 2, '.', ''),
            'total_amount' => number_format($totalAmount, 2, '.', ''),
            'rollover_invoice_ids' => $rolloverIds,
            'details' => $details,
        ];
    }

    // Khóa hợp đồng, giữ một hóa đơn cho mỗi kỳ rồi lưu chi tiết và nợ chuyển cùng lúc.
    public static function issue(
        PDO $db,
        User $user,
        int $buildingId,
        int $contractId,
        int $year,
        int $month,
        string $discount = '0.00',
        ?int $actualStayDays = null,
        ?string $dueDate = null
    ): array {
        $db->beginTransaction();
        try {
            $building = BuildingController::visible($db, $user, $buildingId, true)[0] ?? null;
            if ($building === null) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $contract = ContractController::inBuilding($db, $user, $buildingId, '', $contractId, true)[0] ?? null;
            if ($contract === null || strtoupper($contract['status'] ?? '') !== 'ACTIVE') {
                throw new DomainException('Chỉ phát hành hóa đơn cho hợp đồng đang hiệu lực.');
            }

            // Kiểm tra đã phát hành kỳ này chưa (idempotent theo hợp đồng + kỳ)
            $findExistingInvoice = $db->prepare('SELECT * FROM invoices
                WHERE contract_id = :cid AND billing_year = :y AND billing_month = :m
                LIMIT 1 FOR UPDATE');
            $findExistingInvoice->execute(['cid' => $contractId, 'y' => $year, 'm' => $month]);
            $existing = $findExistingInvoice->fetch();
            if ($existing) {
                // Gửi lại cùng hợp đồng và kỳ thì nhận hóa đơn cũ. commit() giải phóng khóa đọc.
                $db->commit();
                return ['invoice' => $existing, 'already_issued' => true];
            }

            // Tính lại khi phát hành, đồng thời khóa các hóa đơn cũ đang được chuyển nợ.
            $calculation = self::calculate($db, $user, $buildingId, $contractId, $year, $month, $discount, $actualStayDays, true);
            $roomSlug = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $contract['room_code'])) ?: 'R' . $contract['room_id'];
            $invoiceCode = sprintf('INV-%04d%02d-%s-%d', $year, $month, $roomSlug, $contractId);
            // Mã hóa đơn để tra cứu. Token riêng để mở liên kết công khai của đúng hóa đơn này.
            $token = bin2hex(random_bytes(24));

            if ($dueDate === null || $dueDate === '') {
                // Mặc định hạn ngày 5 tháng sau. Tháng 12 cần tăng cả năm.
                $nextM = $month === 12 ? 1 : $month + 1;
                $nextY = $month === 12 ? $year + 1 : $year;
                $dueDate = sprintf('%04d-%02d-05', $nextY, $nextM);
            }

            $status = (float) $calculation['total_amount'] <= 0 ? 'PAID' : 'UNPAID';
            // Lưu tài khoản chủ trọ tại thời điểm phát hành để QR, thông báo và đối soát cùng trỏ một nơi.
            $ownerBank = BuildingController::hasOwnerVietQrAccount($building) ? $building : [];
            $insert = $db->prepare('INSERT INTO invoices (
                    invoice_code, public_token, contract_id, room_id, utility_reading_id,
                    uses_owner_bank, owner_bank_id, owner_bank_account_no, owner_bank_account_name,
                    billing_month, billing_year, actual_stay_days,
                    room_amount, utility_amount, service_amount, previous_debt, discount_or_deduction,
                    total_amount, paid_amount, status, due_date, issued_by, issued_at
                ) VALUES (
                    :invoice_code, :public_token, :contract_id, :room_id, :utility_reading_id,
                    1, :owner_bank_id, :owner_bank_account_no, :owner_bank_account_name,
                    :billing_month, :billing_year, :actual_stay_days,
                    :room_amount, :utility_amount, :service_amount, :previous_debt, :discount_or_deduction,
                    :total_amount, 0.00, :status, :due_date, :issued_by, NOW()
                )');
            $insert->execute([
                'invoice_code' => $invoiceCode,
                'public_token' => $token,
                'contract_id' => $contractId,
                'room_id' => (int) $contract['room_id'],
                'utility_reading_id' => $calculation['utility_reading_id'],
                'owner_bank_id' => $ownerBank['bank_id'] ?? null,
                'owner_bank_account_no' => $ownerBank['bank_account_no'] ?? null,
                'owner_bank_account_name' => $ownerBank['bank_account_name'] ?? null,
                'billing_month' => $month,
                'billing_year' => $year,
                'actual_stay_days' => $calculation['actual_stay_days'],
                'room_amount' => $calculation['room_amount'],
                'utility_amount' => $calculation['utility_amount'],
                'service_amount' => $calculation['service_amount'],
                'previous_debt' => $calculation['previous_debt'],
                'discount_or_deduction' => $calculation['discount_or_deduction'],
                'total_amount' => $calculation['total_amount'],
                'status' => $status,
                'due_date' => $dueDate,
                'issued_by' => $user->getId(),
            ]);
            $invoiceId = (int) $db->lastInsertId();

            // Tạo một câu lệnh dành cho chi tiết, sau đó truyền lần lượt từng khoản đã tính vào.
            $insertDetail = $db->prepare('INSERT INTO invoice_details (
                    invoice_id, item_name, old_index, new_index, quantity, unit_price_snapshot, subtotal
                ) VALUES (
                    :invoice_id, :item_name, :old_index, :new_index, :quantity, :unit_price_snapshot, :subtotal
                )');
            foreach ($calculation['details'] as $line) {
                $insertDetail->execute(['invoice_id' => $invoiceId] + $line);
            }

            // Đánh dấu hóa đơn cũ đã dồn nợ vào hóa đơn này để tránh thu hai lần.
            if ($calculation['rollover_invoice_ids']) {
                $placeholders = implode(', ', array_fill(0, count($calculation['rollover_invoice_ids']), '?'));
                $markPreviousDebt = $db->prepare("UPDATE invoices SET carried_to_invoice_id = ?, status = 'ROLLED_OVER' WHERE id IN ($placeholders)");
                $markPreviousDebt->execute(array_merge([$invoiceId], $calculation['rollover_invoice_ids']));
            }

            $findNewInvoice = $db->prepare('SELECT * FROM invoices WHERE id = :id LIMIT 1');
            $findNewInvoice->execute(['id' => $invoiceId]);
            $created = $findNewInvoice->fetch();

            $db->commit();
            return ['invoice' => $created, 'already_issued' => false];
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Phát hành theo từng hợp đồng trong tòa để các lỗi nghiệp vụ hiện theo từng mục.
    public static function issueForBuilding(PDO $db, User $user, int $buildingId, int $year, int $month): array
    {
        $contracts = ContractController::inBuilding($db, $user, $buildingId, 'ACTIVE');
        $issuedCount = 0;
        $skippedCount = 0;
        $issuedIds = [];
        foreach ($contracts as $c) {
            $res = self::issue($db, $user, $buildingId, (int) $c['id'], $year, $month);
            if ($res['already_issued']) {
                $skippedCount++;
            } else {
                $issuedCount++;
                $issuedIds[] = (int) $res['invoice']['id'];
            }
        }
        return ['issued' => $issuedCount, 'existing' => $skippedCount, 'issued_ids' => $issuedIds];
    }

    // Tính nháp các hóa đơn của kỳ được chọn để kiểm tra trước khi phát hành.
    public static function previewBuilding(PDO $db, User $user, int $buildingId, int $year, int $month): array
    {
        $contracts = ContractController::inBuilding($db, $user, $buildingId, 'ACTIVE');
        $findExistingInvoice = $db->prepare('SELECT contract_id, id, invoice_code, total_amount, status
            FROM invoices WHERE room_id IN (SELECT id FROM rooms WHERE building_id = :b)
              AND billing_year = :y AND billing_month = :m');
        $findExistingInvoice->execute(['b' => $buildingId, 'y' => $year, 'm' => $month]);
        $existingByContract = [];
        foreach ($findExistingInvoice->fetchAll() as $inv) {
            $existingByContract[(int) $inv['contract_id']] = $inv;
        }

        $items = [];
        foreach ($contracts as $c) {
            $cid = (int) $c['id'];
            if (isset($existingByContract[$cid])) {
                $items[] = [
                    'contract' => $c,
                    'status' => 'ALREADY_ISSUED',
                    'existing' => $existingByContract[$cid],
                    'calc' => null,
                    'error' => null,
                ];
                continue;
            }
            try {
                $calculation = self::calculate($db, $user, $buildingId, $cid, $year, $month);
                $items[] = [
                    'contract' => $c,
                    'status' => $calculation['utility_reading_id'] === null ? 'MISSING_METER' : 'READY',
                    'existing' => null,
                    'calc' => $calculation,
                    'error' => null,
                ];
            } catch (DomainException $e) {
                $items[] = [
                    'contract' => $c,
                    'status' => 'ERROR',
                    'existing' => null,
                    'calc' => null,
                    'error' => $e->getMessage(),
                ];
            }
        }
        return $items;
    }

    // Tìm giá điện và nước từ bảng dịch vụ đang hoạt động của tòa nhà.
    private static function resolveMeterPrices(array $services): array
    {
        $electric = null;
        $water = null;
        foreach ($services as $svc) {
            if (strtoupper($svc['calc_type'] ?? '') !== 'METER') {
                continue;
            }
            $unit = mb_strtolower(trim((string) ($svc['unit'] ?? '')), 'UTF-8');
            $name = mb_strtolower(trim((string) ($svc['name'] ?? '')), 'UTF-8');
            if ($electric === null && ($unit === 'kwh' || str_contains($name, 'điện'))) {
                $electric = (float) $svc['current_price'];
            } elseif ($water === null && ($unit === 'm3' || str_contains($name, 'nước'))) {
                $water = (float) $svc['current_price'];
            }
        }
        return ['electric' => $electric, 'water' => $water];
    }
}
