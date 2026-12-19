<?php

// Bố cục chung cho các màn hình theo vai trò. Controller chọn tệp nội dung bằng biến pageView.

use App\Core\Config;

// Escape dữ liệu trước khi chèn vào HTML để chữ người dùng nhập được hiển thị như văn bản.
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
$role = strtolower((string) ($_SESSION['role'] ?? ''));
$currentPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');

// Ưu tiên tòa nhà controller đang hiển thị. Nếu thiếu, dùng lựa chọn đã nhớ trong phiên.
$activeBuildingId = null;
if (isset($buildingId) && is_int($buildingId)) {
    $activeBuildingId = $buildingId;
} elseif (isset($_SESSION['active_building_id'])) {
    $activeBuildingId = (int) $_SESSION['active_building_id'];
}
$bQuery = $activeBuildingId ? ('?building_id=' . $activeBuildingId) : '';

// Menu giúp tìm màn hình theo vai trò. Quyền truy cập thực sự vẫn do controller kiểm tra.
$navLinks = [];
if (in_array($role, ['admin', 'manager'], true)) {
    if ($role === 'admin') {
        $navLinks[] = ['/admin/buildings/index.php', 'Tòa nhà'];
        $navLinks[] = ['/admin/users/index.php', 'Tài khoản'];
        $navLinks[] = ['/admin/tenant-links/index.php', 'Liên kết cư dân'];
    } else {
        $navLinks[] = ['/manager/buildings/index.php', 'Tòa nhà'];
        $navLinks[] = ['/manager/bank-account.php', 'Tài khoản nhận tiền'];
    }
    $navLinks[] = ['/manager/rooms/index.php' . $bQuery, 'Sơ đồ phòng', '/manager/rooms/index.php'];
    if ($role === 'manager') {
        $navLinks[] = ['/manager/tenants/index.php' . $bQuery, 'Cư dân', '/manager/tenants/index.php'];
    }
    $navLinks[] = ['/manager/contracts/index.php' . $bQuery, 'Hợp đồng', '/manager/contracts/index.php'];
    $navLinks[] = ['/manager/services/index.php' . $bQuery, 'Dịch vụ', '/manager/services/index.php'];
    $navLinks[] = ['/manager/meters/index.php' . $bQuery, 'Điện nước', '/manager/meters/index.php'];
    $navLinks[] = ['/manager/invoices/index.php' . $bQuery, 'Hóa đơn', '/manager/invoices/index.php'];
    $navLinks[] = ['/' . $role . '/remittances.php', 'Đối soát nộp tiền'];
    $navLinks[] = ['/manager/residence/index.php' . $bQuery, 'Cư trú R2', '/manager/residence/index.php'];
    $navLinks[] = ['/manager/feedbacks.php' . $bQuery, 'Phản ánh', '/manager/feedbacks.php'];
    $navLinks[] = ['/manager/reports.php' . ($activeBuildingId ? '?building_id=' . $activeBuildingId : ''), 'Báo cáo', '/manager/reports.php'];
} elseif ($role === 'tenant') {
    $navLinks[] = ['/tenant/profile.php', 'Hồ sơ của tôi', '/tenant/profile.php'];
    $navLinks[] = ['/tenant/contracts/index.php', 'Hợp đồng', '/tenant/contracts/index.php'];
    $navLinks[] = ['/tenant/invoices/index.php', 'Hóa đơn', '/tenant/invoices/index.php'];
    $navLinks[] = ['/tenant/feedbacks.php', 'Phản ánh', '/tenant/feedbacks.php'];
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $escape($title) ?> | Rentifia</title>
    <link rel="stylesheet" href="<?= $escape(Config::url('/assets/css/workspace.css')) ?>">
</head>
<body>
    <header class="site-header">
        <a class="brand" href="<?= $escape(Config::url()) ?>">Rentifia</a>
        <div class="header-links">
            <?php if ($currentPath !== $dashboardUrl): ?>
                <a href="<?= $escape($dashboardUrl) ?>">Về bảng điều khiển</a>
            <?php endif; ?>
            <a href="<?= $escape(Config::url('/auth/logout.php')) ?>">Đăng xuất</a>
        </div>
    </header>
    <?php if ($navLinks): ?>
        <nav class="workspace-nav" aria-label="Điều hướng phân hệ">
            <div class="workspace-nav-inner">
                <?php foreach ($navLinks as $item):
                    $href = $item[0];
                    $label = $item[1];
                    $prefix = $item[2] ?? $href;
                    // Các trang sửa và xem chi tiết dùng chung mục menu với trang danh sách.
                    if (str_ends_with($prefix, '/index.php')) {
                        $prefix = dirname($prefix) . '/';
                    }
                    $isActive = str_contains($currentPath, $prefix);
                ?>
                    <a class="<?= $isActive ? 'is-active' : '' ?>" href="<?= $escape(Config::url($href)) ?>"><?= $escape($label) ?></a>
                <?php endforeach; ?>
            </div>
        </nav>
    <?php endif; ?>
    <main>
        <h1><?= $escape($title) ?></h1>
        <?php require $pageView; ?>
    </main>
</body>
</html>
