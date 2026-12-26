<?php

require_once __DIR__ . '/../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once __DIR__ . '/../../Controllers/FeedbackController.php';

// GET xem phản ánh của phiên hiện tại. POST chuyển phòng, hóa đơn tùy chọn và nội dung cần gửi.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = FeedbackController::sendFeedback($_POST);
} else {
    $data = FeedbackController::tenantFeedbacks();
}
if ($data === null) {
    return;
}
$contracts = $data['contracts'];
$invoices = $data['invoices'];
$errors = $data['errors'];
$feedbacks = $data['feedbacks'];
$notice = $data['notice'];
$title = $data['title'];
$dashboardUrl = $data['dashboardUrl'];

require __DIR__ . '/../layouts/header.php';

// Hiển thị lịch sử phản ánh và biểu mẫu gửi về phòng, hóa đơn mà người thuê được chọn.

?>
<?php if ($notice !== ''): ?>
    <p class="feedback feedback-success" role="status"><?= $escape($notice) ?></p>
<?php endif; ?>
<?php if ($errors): ?>
    <ul class="feedback feedback-error" role="alert">
        <?php foreach ($errors as $err): ?><li><?= $escape($err) ?></li><?php endforeach; ?>
    </ul>
<?php endif; ?>

<section class="panel">
    <h2>Gửi phản ánh / báo hỏng mới</h2>
    <?php if (!$contracts): ?>
        <p>Bạn chưa có hợp đồng đang hiệu lực để gửi phản ánh.</p>
    <?php else: ?>
        <!-- Gửi POST về chính trang này, giữ nguyên tham số trên URL. -->
        <form class="management-form" method="post">
            <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
            <label>Phòng
                <select name="room_id" required>
                    <?php foreach ($contracts as $c): ?>
                        <option value="<?= (int) $c['room_id'] ?>"><?= $escape($c['building_name']) ?> · <?= $escape($c['room_code']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Hóa đơn liên quan (nếu có)
                <select name="invoice_id">
                    <option value="">Không gắn hóa đơn</option>
                    <?php foreach ($invoices as $inv): ?>
                        <option value="<?= (int) $inv['id'] ?>"><?= $escape($inv['invoice_code']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Loại phản ánh
                <select name="type">
                    <?php foreach (FeedbackController::TYPES as $k => $label): ?>
                        <option value="<?= $escape($k) ?>"><?= $escape($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Nội dung phản ánh
                <input name="content" required maxlength="1000" placeholder="Mô tả sự cố hoặc thắc mắc...">
            </label>
            <button class="workspace-button" type="submit">Gửi phản ánh</button>
        </form>
    <?php endif; ?>
</section>

<section class="panel" style="margin-top: 1rem;">
    <h2>Lịch sử phản ánh của bạn</h2>
    <?php if (!$feedbacks): ?>
        <p>Chưa có phản ánh nào.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table class="workspace-table">
                <thead><tr><th>Phòng</th><th>Loại</th><th>Nội dung</th><th>Trạng thái</th><th>Phản hồi quản lý</th></tr></thead>
                <tbody>
                    <?php foreach ($feedbacks as $fb):
                        $st = strtoupper($fb['status'] ?? 'PENDING');
                    ?>
                        <tr>
                            <td><?= $escape($fb['building_name']) ?> · <?= $escape($fb['room_code']) ?></td>
                            <td><?= $escape(FeedbackController::TYPES[strtoupper($fb['type'] ?? '')] ?? $fb['type']) ?></td>
                            <td><?= $escape($fb['content']) ?></td>
                            <td><?= $escape(FeedbackController::STATUSES[$st] ?? $st) ?></td>
                            <td><?= $escape($fb['manager_reply'] ?? '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
