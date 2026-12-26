<?php

require_once __DIR__ . '/../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once __DIR__ . '/../../Controllers/ManagerBankAccountController.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = ManagerBankAccountController::saveAccount($_POST);
} else {
    $data = ManagerBankAccountController::show();
}
if ($data === null) {
    return;
}
$account = $data['account'];
$values = $data['values'];
$error = $data['error'];
$notice = $data['notice'];
$title = $data['title'];
$dashboardUrl = $data['dashboardUrl'];

require __DIR__ . '/../layouts/header.php';

/* Hiển thị và gửi cấu hình tài khoản nhận tiền của quản lý theo đúng tên trường của controller. */
?>

<?php if ($notice !== ''): ?><p class="feedback feedback-success" role="status"><?= $escape($notice) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="feedback feedback-error" role="alert"><?= $escape($error) ?></p><?php endif; ?>

<section class="panel">
    <p>Tài khoản này dùng cho hóa đơn cũ còn phải thu đang thiếu tài khoản quản lý. Các hóa đơn mới dùng tài khoản chủ trọ của tòa nhà.</p>
    <!-- Gửi POST về chính trang này, giữ nguyên tham số trên URL. -->
    <form class="management-form" method="post">
        <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
        <label for="manager-bank-id">Mã BIN ngân hàng</label>
        <input id="manager-bank-id" name="bank_id" list="vietqr-banks" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required value="<?= $escape($values['bank_id']) ?>">
        <?php require __DIR__ . '/../layouts/vietqr_banks.php'; ?>
        <label for="manager-bank-no">Số tài khoản</label>
        <input id="manager-bank-no" name="bank_account_no" pattern="[A-Za-z0-9]{4,19}" maxlength="19" required value="<?= $escape($values['bank_account_no']) ?>">
        <label for="manager-bank-name">Tên chủ tài khoản</label>
        <input id="manager-bank-name" name="bank_account_name" maxlength="100" required value="<?= $escape($values['bank_account_name']) ?>">
        <button class="workspace-button" type="submit">Lưu tài khoản</button>
    </form>
    <?php if ($account !== null): ?>
        <p>Phiên bản đang dùng được lưu lúc <time><?= $escape($account['created_at']) ?></time>.</p>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
