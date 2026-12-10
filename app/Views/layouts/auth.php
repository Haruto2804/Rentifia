<?php

use App\Core\Config;

?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $escape($authTitle) ?> | Rentifia</title>
    <link rel="stylesheet" href="<?= $escape(Config::assetUrl('css/workspace.css')) ?>">
    <link rel="stylesheet" href="<?= $escape(Config::assetUrl('css/auth.css')) ?>">
    <script src="<?= $escape(Config::assetUrl('js/auth.js')) ?>" defer></script>
</head>
<body class="auth-page">
    <header class="site-header">
        <a class="brand" href="<?= $escape(Config::url()) ?>">Rentifia</a>
    </header>
    <main class="auth-shell">
        <section class="auth-content" aria-labelledby="auth-title">
            <?php if (isset($authStep)): ?>
                <p class="auth-step"><?= $escape($authStep) ?></p>
            <?php endif; ?>
            <h1 id="auth-title"><?= $escape($authTitle) ?></h1>
            <?php if (isset($authIntro)): ?>
                <p class="auth-intro"><?= $escape($authIntro) ?></p>
            <?php endif; ?>
            <?= $authContent ?>
        </section>
    </main>
</body>
</html>
