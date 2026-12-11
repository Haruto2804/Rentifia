<?php /* Dùng lại bố cục xác nhận xóa. URL, tên đối tượng và mã CSRF do controller chuẩn bị. */ use App\Core\Form; ?>

<section class="panel management-form">
    <h2><?= $escape($itemName) ?></h2>
    <p><?= $escape($description) ?></p>
    <?php if ($error !== ''): ?>
        <p class="field-error" role="alert"><?= $escape($error) ?></p>
    <?php endif; ?>
    <form class="workspace-actions" method="post">
        <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
        <button class="workspace-button danger-button" type="submit"><?= $escape($title) ?></button>
        <a href="<?= $escape($cancelUrl) ?>">Quay lại</a>
    </form>
</section>
