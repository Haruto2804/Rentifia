<?php

use App\Core\Config;

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$role = strtolower((string) ($_SESSION['role'] ?? ''));
$roleLabel = match ($role) {
    'admin' => 'Chủ trọ',
    'manager' => 'Quản lý',
    'tenant' => 'Khách thuê',
    default => 'Tài khoản',
};
$username = (string) ($_SESSION['username'] ?? '');
$currentPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$activeBuildingId = isset($buildingId) && is_int($buildingId)
    ? $buildingId
    : (isset($_SESSION['active_building_id']) ? (int) $_SESSION['active_building_id'] : null);
$bQuery = $activeBuildingId ? ('?building_id=' . $activeBuildingId) : '';

$navGroups = [];
if (in_array($role, ['admin', 'manager'], true)) {
    $operations = [
        ['/' . $role . '/buildings', 'Tòa nhà'],
        ['/manager/rooms' . $bQuery, 'Sơ đồ phòng', '/manager/rooms'],
    ];
    if ($role === 'manager') {
        $operations[] = ['/manager/tenants' . $bQuery, 'Cư dân', '/manager/tenants'];
    }
    $navGroups['Vận hành'] = array_merge($operations, [
        ['/manager/contracts' . $bQuery, 'Hợp đồng', '/manager/contracts'],
        ['/manager/services' . $bQuery, 'Dịch vụ', '/manager/services'],
        ['/manager/meters' . $bQuery, 'Điện nước', '/manager/meters'],
        ['/manager/residence' . $bQuery, 'Cư trú R2', '/manager/residence'],
        ['/manager/feedbacks' . $bQuery, 'Phản ánh', '/manager/feedbacks'],
    ]);
    $payments = [
        ['/manager/invoices' . $bQuery, 'Hóa đơn', '/manager/invoices'],
        ['/' . $role . '/remittances', 'Đối soát nộp tiền'],
    ];
    if ($role === 'admin') {
        $payments[] = ['/admin/sepay', 'Giao dịch SePay'];
    }
    $payments[] = ['/manager/reports' . $bQuery, 'Báo cáo', '/manager/reports'];
    $navGroups['Thu chi'] = $payments;
    $navGroups['Tài khoản'] = $role === 'admin'
        ? [['/admin/users', 'Quản lý tài khoản'], ['/admin/tenant-links', 'Liên kết cư dân']]
        : [['/manager/bank-account', 'Tài khoản nhận tiền']];
} elseif ($role === 'tenant') {
    $navGroups['Thuê phòng'] = [
        ['/tenant/invoices', 'Hóa đơn'],
        ['/tenant/contracts', 'Hợp đồng'],
        ['/tenant/feedbacks', 'Phản ánh'],
        ['/tenant/profile', 'Hồ sơ của tôi'],
    ];
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $escape($title) ?> | Rentifia</title>
    <link rel="stylesheet" href="<?= $escape(Config::assetUrl('css/workspace.css')) ?>">
</head>
<body class="workspace-layout">
    <a class="skip-link" href="#workspace-content">Đến nội dung chính</a>
    <header class="workspace-mobile">
        <a class="brand" href="<?= $escape($dashboardUrl) ?>">Rentifia</a>
        <details class="workspace-mobile-menu">
            <summary>Menu</summary>
            <div class="workspace-mobile-panel">
                <?php
                $mobileNavigation = true;
                require __DIR__ . '/workspace-navigation.php';
                ?>
            </div>
        </details>
    </header>
    <aside class="workspace-sidebar">
        <a class="brand" href="<?= $escape($dashboardUrl) ?>">Rentifia</a>
        <?php
        $mobileNavigation = false;
        require __DIR__ . '/workspace-navigation.php';
        ?>
    </aside>
    <main id="workspace-content" class="workspace-main" tabindex="-1">
        <header class="workspace-page-header">
            <h1><?= $escape($title) ?></h1>
        </header>
        <?php require $pageView; ?>
    </main>
</body>
</html>
