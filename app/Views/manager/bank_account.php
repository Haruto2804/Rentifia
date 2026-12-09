<?php use App\Core\Form; ?>

<?php if ($notice !== ''): ?><p class="feedback feedback-success" role="status"><?= $escape($notice) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="feedback feedback-error" role="alert"><?= $escape($error) ?></p><?php endif; ?>

<section class="panel">
    <p>Khách thuê dùng tài khoản này để thanh toán hóa đơn của các tòa nhà bạn được giao. Mỗi hóa đơn lưu lại tài khoản nhận đã công bố.</p>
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
