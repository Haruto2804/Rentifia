<?php

require_once __DIR__ . '/../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Core/Config.php';
require_once __DIR__ . '/../Core/Form.php';
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/BuildingController.php';
require_once __DIR__ . '/ContractController.php';
require_once __DIR__ . '/InvoiceController.php';
require_once __DIR__ . '/TenantController.php';

final class FeedbackController
{
    // Quản lý trả lời và chuyển trạng thái phản ánh theo đúng tòa nhà được giao.
    public static function index(array $get): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        return self::loadPage($user, $get);
    }

    public static function replyToFeedback(array $get, array $post): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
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
        $errors = $data['errors'];

        $feedbackId = Form::id($post['feedback_id'] ?? null);
        // ID cho biết phản ánh cần trả lời. Trạng thái và nội dung trả lời là hai giá trị cần cập nhật.
        $status = Form::text($post, 'status');
        $reply = Form::text($post, 'manager_reply');
        if ($feedbackId === null) {
            $errors[] = 'Thiếu mã phản ánh.';
        } else {
            try {
                self::reply($db, $user, $buildingId, $feedbackId, $status, $reply);
                $_SESSION['feedback_notice'] = 'Đã cập nhật phản hồi cho cư dân.';
                header('Location: ' . Config::url('/manager/feedbacks.php?building_id=' . $buildingId), true, 303);
                return null;
            } catch (DomainException $e) {
                $errors[] = $e->getMessage();
            }
        }
        http_response_code(422);
        $data['errors'] = $errors;
        return $data;
    }

    private static function loadPage(User $user, array $get): ?array
    {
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

        $errors = [];

        $status = strtoupper(Form::text($get, 'status'));
        $status = isset(self::STATUSES[$status]) ? $status : '';
        $feedbacks = $buildingId === null ? [] : self::inBuilding($db, $user, $buildingId, $status);
        $notice = $_SESSION['feedback_notice'] ?? '';
        unset($_SESSION['feedback_notice']);

        $title = 'Phản ánh & sự cố theo phòng';
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        return compact(
            'buildings', 'buildingId', 'building', 'errors', 'status',
            'feedbacks', 'notice', 'title', 'dashboardUrl',
        );
    }

    // Tách gửi phản ánh từ POST khỏi xem lịch sử của người thuê trên GET.
    public static function tenantFeedbacks(): ?array
    {
        $user = AuthMiddleware::requireRole('tenant');
        return self::loadTenantFeedbacks($user);
    }

    public static function sendFeedback(array $post): ?array
    {
        $user = AuthMiddleware::requireRole('tenant');
        if (!Form::hasValidToken($post)) {
            http_response_code(403);
            echo 'Phiên biểu mẫu đã hết hiệu lực.';
            return null;
        }

        $data = self::loadTenantFeedbacks($user);
        $db = Database::getConnection();
        $errors = $data['errors'];

        $roomId = Form::id($post['room_id'] ?? null);
        // Người thuê có thể gửi phản ánh chung theo phòng hoặc kèm một hóa đơn cụ thể.
        $invoiceId = Form::id($post['invoice_id'] ?? null);
        $type = Form::text($post, 'type');
        $content = Form::text($post, 'content');
        if ($roomId === null) {
            $errors[] = 'Chọn phòng cần gửi phản ánh.';
        } else {
            try {
                self::createForTenant($db, $user, $roomId, $invoiceId, $type, $content);
                $_SESSION['tenant_fb_notice'] = 'Đã gửi phản ánh tới ban quản lý.';
                header('Location: ' . Config::url('/tenant/feedbacks.php'), true, 303);
                return null;
            } catch (DomainException $e) {
                $errors[] = $e->getMessage();
            }
        }
        http_response_code(422);
        $data['errors'] = $errors;
        return $data;
    }

    private static function loadTenantFeedbacks(User $user): array
    {
        $db = Database::getConnection();
        $userId = (int) $user->getId();
        $contracts = [];
        // Form chỉ hiện phòng từ hợp đồng hiệu lực của tài khoản đang đăng nhập.
        foreach (ContractController::forAccount($db, $userId) as $contract) {
            if (strtoupper($contract['status'] ?? '') === 'ACTIVE') {
                $contracts[] = $contract;
            }
        }
        $invoices = InvoiceController::forAccount($db, $userId);
        $errors = [];

        $feedbacks = self::forAccount($db, $userId);
        $notice = $_SESSION['tenant_fb_notice'] ?? '';
        unset($_SESSION['tenant_fb_notice']);
        $title = 'Phản ánh & báo hỏng';
        $dashboardUrl = AuthMiddleware::dashboardUrl('tenant');
        return compact(
            'contracts', 'invoices', 'errors', 'feedbacks', 'notice',
            'title', 'dashboardUrl',
        );
    }

    public const TYPES = [
        'MAINTENANCE' => 'Báo hỏng / Bảo trì',
        'BILLING' => 'Thắc mắc hóa đơn / Thu tiền',
        'GENERAL' => 'Góp ý chung',
    ];

    public const STATUSES = [
        'PENDING' => 'Chờ xử lý',
        'IN_PROGRESS' => 'Đang xử lý',
        'RESOLVED' => 'Đã giải quyết',
        'REJECTED' => 'Từ chối',
    ];

    // Ghép phản ánh với phòng và dùng đúng điều kiện về tòa nhà, trạng thái.
    public static function inBuilding(PDO $db, User $user, int $buildingId, string $status = ''): array
    {
        if (!BuildingController::visible($db, $user, $buildingId)) {
            return [];
        }
        $conditions = ['r.building_id = :building'];
        $params = ['building' => $buildingId];
        if ($status !== '') {
            $conditions[] = 'UPPER(fb.status) = :status';
            $params['status'] = strtoupper($status);
        }
        $statement = $db->prepare('SELECT fb.*, r.room_code, t.full_name AS tenant_name, i.invoice_code, u.username AS handler_name
            FROM feedbacks fb
            JOIN rooms r ON r.id = fb.room_id
            JOIN tenants t ON t.id = fb.tenant_id
            LEFT JOIN invoices i ON i.id = fb.invoice_id
            LEFT JOIN users u ON u.id = fb.handled_by
            WHERE ' . implode(' AND ', $conditions) . '
            ORDER BY fb.id DESC');
        $statement->execute($params);
        return $statement->fetchAll();
    }

    // Chỉ lấy phản ánh được tạo từ hồ sơ gắn với tài khoản hiện tại.
    public static function forAccount(PDO $db, int $userId): array
    {
        $statement = $db->prepare('SELECT fb.*, r.room_code, b.name AS building_name, i.invoice_code
            FROM feedbacks fb
            JOIN tenants t ON t.id = fb.tenant_id
            JOIN rooms r ON r.id = fb.room_id
            JOIN floors f ON f.id = r.floor_id
            JOIN buildings b ON b.id = f.building_id
            LEFT JOIN invoices i ON i.id = fb.invoice_id
            WHERE t.user_id = :user_id
            ORDER BY fb.id DESC');
        $statement->execute(['user_id' => $userId]);
        return $statement->fetchAll();
    }

    // Kiểm tra quan hệ cư trú và hóa đơn liên quan trước khi ghi phản ánh.
    public static function createForTenant(PDO $db, User $tenantUser, int $roomId, ?int $invoiceId, string $type, string $content): int
    {
        $type = strtoupper(trim($type));
        $content = trim($content);
        if (!isset(self::TYPES[$type])) {
            throw new DomainException('Loại phản ánh không hợp lệ.');
        }
        if ($content === '') {
            throw new DomainException('Vui lòng nhập nội dung phản ánh.');
        }

        $profile = TenantController::forAccount($db, (int) $tenantUser->getId());
        if ($profile === null) {
            throw new DomainException('Tài khoản chưa liên kết hồ sơ cư dân.');
        }
        $tenantId = (int) $profile['id'];

        $access = $db->prepare("SELECT c.id FROM contracts c
            WHERE c.room_id = :room_id AND c.status = 'ACTIVE'
              AND (c.representative_id = :t1 OR EXISTS (
                  SELECT 1 FROM contract_members cm WHERE cm.contract_id = c.id AND cm.tenant_id = :t2 AND COALESCE(cm.is_active, 1) = 1
              ))
            LIMIT 1");
        $access->execute(['room_id' => $roomId, 't1' => $tenantId, 't2' => $tenantId]);
        $contractId = $access->fetchColumn();
        if ($contractId === false) {
            throw new DomainException('Bạn chỉ có thể gửi phản ánh cho phòng mình đang cư trú.');
        }

        if ($invoiceId !== null) {
            $invCheck = $db->prepare('SELECT id FROM invoices WHERE id = :id AND contract_id = :cid LIMIT 1');
            $invCheck->execute(['id' => $invoiceId, 'cid' => (int) $contractId]);
            if (!$invCheck->fetchColumn()) {
                throw new DomainException('Hóa đơn được chọn không thuộc hợp đồng của bạn.');
            }
        }

        $statement = $db->prepare("INSERT INTO feedbacks (tenant_id, room_id, invoice_id, type, content, status)
            VALUES (:tenant_id, :room_id, :invoice_id, :type, :content, 'PENDING')");
        $statement->execute([
            'tenant_id' => $tenantId,
            'room_id' => $roomId,
            'invoice_id' => $invoiceId,
            'type' => $type,
            'content' => $content,
        ]);
        return (int) $db->lastInsertId();
    }

    // Kiểm tra quyền tòa nhà và phản ánh tồn tại trước khi lưu nội dung trả lời.
    public static function reply(PDO $db, User $user, int $buildingId, int $feedbackId, string $status, string $reply): void
    {
        $status = strtoupper(trim($status));
        if (!isset(self::STATUSES[$status])) {
            throw new DomainException('Trạng thái xử lý phản ánh không hợp lệ.');
        }

        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $statement = $db->prepare('UPDATE feedbacks fb
                JOIN rooms r ON r.id = fb.room_id
                SET fb.status = :status, fb.manager_reply = :reply, fb.handled_by = :handler
                WHERE fb.id = :id AND r.building_id = :building');
            $statement->execute([
                'status' => $status,
                'reply' => trim($reply) === '' ? null : trim($reply),
                'handler' => $user->getId(),
                'id' => $feedbackId,
                'building' => $buildingId,
            ]);
            if ($statement->rowCount() === 0) {
                throw new DomainException('Không tìm thấy phản ánh trong tòa nhà.');
            }
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }
}
