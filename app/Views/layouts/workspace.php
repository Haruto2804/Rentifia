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
        $navLinks[] = ['/admin/buildings', 'Tòa nhà'];
        $navLinks[] = ['/admin/users', 'Tài khoản'];
        $navLinks[] = ['/admin/tenant-links', 'Liên kết cư dân'];
    } else {
        $navLinks[] = ['/manager/buildings', 'Tòa nhà'];
        $navLinks[] = ['/manager/bank-account', 'Tài khoản nhận tiền'];
    }
    $navLinks[] = ['/manager/rooms' . $bQuery, 'Sơ đồ phòng', '/manager/rooms'];
    if ($role === 'manager') {
        $navLinks[] = ['/manager/tenants' . $bQuery, 'Cư dân', '/manager/tenants'];
    }
    $navLinks[] = ['/manager/contracts' . $bQuery, 'Hợp đồng', '/manager/contracts'];
    $navLinks[] = ['/manager/services' . $bQuery, 'Dịch vụ', '/manager/services'];
    $navLinks[] = ['/manager/meters' . $bQuery, 'Điện nước', '/manager/meters'];
    $navLinks[] = ['/manager/invoices' . $bQuery, 'Hóa đơn', '/manager/invoices'];
    $navLinks[] = ['/' . $role . '/remittances', 'Đối soát nộp tiền'];
    if ($role === 'admin') {
        $navLinks[] = ['/admin/sepay', 'Giao dịch SePay'];
    }
    $navLinks[] = ['/manager/residence' . $bQuery, 'Cư trú R2', '/manager/residence'];
    $navLinks[] = ['/manager/feedbacks' . $bQuery, 'Phản ánh', '/manager/feedbacks'];
    $navLinks[] = ['/manager/reports' . ($activeBuildingId ? '?building_id=' . $activeBuildingId : ''), 'Báo cáo', '/manager/reports'];
} elseif ($role === 'tenant') {
    $navLinks[] = ['/tenant/profile', 'Hồ sơ của tôi', '/tenant/profile'];
    $navLinks[] = ['/tenant/contracts', 'Hợp đồng', '/tenant/contracts'];
    $navLinks[] = ['/tenant/invoices', 'Hóa đơn', '/tenant/invoices'];
    $navLinks[] = ['/tenant/feedbacks', 'Phản ánh', '/tenant/feedbacks'];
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
            <a href="<?= $escape(Config::url('/app/Views/auth/logout.php')) ?>">Đăng xuất</a>
        </div>
    </header>
    <?php if ($navLinks): ?>
        <nav class="workspace-nav" aria-label="Điều hướng phân hệ">
            <div class="workspace-nav-inner">
                <?php foreach ($navLinks as $item):
                    $href = $item[0];
                    $label = $item[1];
                    $prefix = $item[2] ?? $href;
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
