<?php

use App\Core\Config;

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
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
        <a href="<?= $escape($dashboardUrl) ?>">Về bảng điều khiển</a>
    </header>
    <main>
        <h1><?= $escape($title) ?></h1>
        <?php require $pageView; ?>
    </main>
</body>
</html>
