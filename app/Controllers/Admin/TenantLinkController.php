<?php

// Admin ghép hồ sơ cư dân với tài khoản Tenant để lần đăng nhập sau mở đúng dữ liệu người thuê.

namespace App\Controllers\Admin;

use App\Core\Config;
use App\Core\Database;
use App\Core\Form;
use App\Middlewares\AuthMiddleware;
use App\Controllers\Domain\TenantController;
use DomainException;
use PDOException;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../../Core/Form.php';
require_once __DIR__ . '/../Domain/TenantController.php';

final class TenantLinkController
{
    // Tách thao tác gắn tài khoản từ POST khỏi việc dựng danh sách để chọn trên GET.
    public static function index(): ?array
    {
        AuthMiddleware::requireRole('admin');
        $db = Database::getConnection();
        $url = Config::url('/admin/tenant-links/index.php');
        $errors = [];
        $tenantId = null;
        $userId = null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực. Mở lại trang để tiếp tục.';
                return null;
            }

            $tenantId = Form::id($_POST['tenant_id'] ?? null);
            $userId = Form::id($_POST['user_id'] ?? null);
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
        }

        $profiles = $db->query('SELECT t.id, t.full_name, RIGHT(t.cccd, 4) AS cccd_tail, t.user_id, u.username
            FROM tenants t LEFT JOIN users u ON u.id = t.user_id ORDER BY t.full_name, t.id')->fetchAll();
        $unlinked = array_filter($profiles, static fn ($profile) => $profile['user_id'] === null);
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
