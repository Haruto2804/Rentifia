<?php

require_once __DIR__ . '/../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Core/Config.php';
require_once __DIR__ . '/../Core/Form.php';
require_once __DIR__ . '/TenantController.php';

final class TenantLinkController
{
    // Tách thao tác gắn tài khoản từ POST khỏi việc dựng danh sách để chọn trên GET.
    public static function index(): ?array
    {
        AuthMiddleware::requireRole('admin');
        return self::loadPage();
    }

    public static function linkTenant(array $post): ?array
    {
        AuthMiddleware::requireRole('admin');
        if (!Form::hasValidToken($post)) {
            http_response_code(403);
            echo 'Phiên biểu mẫu đã hết hiệu lực. Mở lại trang để tiếp tục.';
            return null;
        }

        $data = self::loadPage();
        $db = Database::getConnection();
        $url = $data['url'];
        $errors = $data['errors'];

        // Hai danh sách chọn gửi riêng mã hồ sơ cư dân và mã tài khoản muốn gắn.
        $tenantId = Form::id($post['tenant_id'] ?? null);
        $userId = Form::id($post['user_id'] ?? null);
        if ($tenantId === null || $userId === null) {
            $errors[] = 'Chọn hồ sơ cư dân và tài khoản Tenant cần liên kết.';
        } else {
            try {
                TenantController::linkAccount($db, $tenantId, $userId);
                $_SESSION['tenant_link_notice'] = 'Đã liên kết hồ sơ với tài khoản Tenant.';
                header('Location: ' . $url, true, 303);
                return null;
            } catch (DomainException $failure) {
                $errors[] = $failure->getMessage();
            } catch (PDOException $failure) {
                if ((int) ($failure->errorInfo[1] ?? 0) !== 1062) {
                    throw $failure;
                }
                $errors[] = 'Tài khoản Tenant đã liên kết với hồ sơ khác.';
            }
        }
        http_response_code(422);
        $data['tenantId'] = $tenantId;
        $data['userId'] = $userId;
        $data['errors'] = $errors;
        return $data;
    }

    private static function loadPage(): array
    {
        $db = Database::getConnection();
        $url = Config::url('/admin/tenant-links/index.php');
        $errors = [];
        $tenantId = null;
        $userId = null;

        $profiles = $db->query('SELECT t.id, t.full_name, RIGHT(t.cccd, 4) AS cccd_tail, t.user_id, u.username
            FROM tenants t LEFT JOIN users u ON u.id = t.user_id ORDER BY t.full_name, t.id')->fetchAll();
        // Tách nhóm hồ sơ chưa gắn tài khoản để đưa vào danh sách lựa chọn.
        $unlinked = [];
        foreach ($profiles as $index => $profile) {
            if ($profile['user_id'] === null) {
                $unlinked[$index] = $profile;
            }
        }
        // NOT EXISTS lọc tài khoản Tenant chưa xuất hiện trong user_id của bất kỳ hồ sơ nào.
        $accounts = $db->query("SELECT u.id, u.username, u.email FROM users u
            WHERE u.role = 'tenant' AND COALESCE(u.is_active, 1) = 1
              AND NOT EXISTS (SELECT 1 FROM tenants t WHERE t.user_id = u.id)
            ORDER BY u.username, u.id")->fetchAll();
        $notice = $_SESSION['tenant_link_notice'] ?? '';
        unset($_SESSION['tenant_link_notice']);
        $title = 'Liên kết tài khoản cư dân';
        $dashboardUrl = AuthMiddleware::dashboardUrl('admin');
        return compact(
            'url', 'errors', 'tenantId', 'userId', 'profiles',
            'unlinked', 'accounts', 'notice', 'title', 'dashboardUrl',
        );
    }
}
