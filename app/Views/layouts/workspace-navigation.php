<?php

use App\Core\Config;

$isActiveLink = static fn (array $link): bool => str_contains($currentPath, $link[2] ?? $link[0]);
?>
<nav class="workspace-nav" aria-label="Điều hướng phân hệ">
    <a href="<?= $escape($dashboardUrl) ?>"<?= $currentPath === $dashboardUrl ? ' aria-current="page"' : '' ?>>Tổng quan</a>
    <?php foreach ($navGroups as $groupLabel => $links): ?>
        <details class="workspace-nav-group"<?= !$mobileNavigation || array_filter($links, $isActiveLink) ? ' open' : '' ?>>
            <summary><?= $escape($groupLabel) ?></summary>
            <ul>
                <?php foreach ($links as $link): ?>
                    <li><a href="<?= $escape(Config::url($link[0])) ?>"<?= $isActiveLink($link) ? ' aria-current="page"' : '' ?>><?= $escape($link[1]) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endforeach; ?>
</nav>
<div class="workspace-account">
    <div>
        <strong><?= $escape($username) ?></strong>
        <span><?= $escape($roleLabel) ?></span>
    </div>
    <a href="<?= $escape(Config::url('/app/Views/auth/logout.php')) ?>">Đăng xuất</a>
</div>
