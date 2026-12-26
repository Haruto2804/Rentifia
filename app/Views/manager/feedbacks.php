<?php

require_once __DIR__ . '/../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once __DIR__ . '/../../Controllers/FeedbackController.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = FeedbackController::replyToFeedback($_GET, $_POST);
} else {
    $data = FeedbackController::index($_GET);
}
if ($data === null) {
    return;
}
$buildings = $data['buildings'];
$buildingId = $data['buildingId'];
$building = $data['building'];
$errors = $data['errors'];
$status = $data['status'];
$feedbacks = $data['feedbacks'];
$notice = $data['notice'];
$title = $data['title'];
$dashboardUrl = $data['dashboardUrl'];

require __DIR__ . '/../layouts/header.php';

// Quản lý xem phản ánh theo tòa và gửi câu trả lời hoặc trạng thái qua biểu mẫu.

$fbUrl = url('/manager/feedbacks.php');
?>
<?php if ($notice !== ''): ?>
    <p class="feedback feedback-success" role="status"><?= $escape($notice) ?></p>
<?php endif; ?>
<?php if ($errors): ?>
    <ul class="feedback feedback-error" role="alert">
        <?php foreach ($errors as $err): ?><li><?= $escape($err) ?></li><?php endforeach; ?>
    </ul>
<?php endif; ?>

<?php if ($building === null): ?>
    <p class="panel">Bạn chưa có tòa nhà trong phạm vi quản lý.</p>
<?php else: ?>
    <section class="panel room-filters">
        <form class="filter-form" method="get" action="<?= $escape($fbUrl) ?>">
            <label>Tòa nhà
                <select name="building_id">
                    <?php foreach ($buildings as $item): ?>
                        <option value="<?= (int) $item['id'] ?>"<?= $buildingId === (int) $item['id'] ? ' selected' : '' ?>>
                            <?= $escape($item['name'] ?? 'Tòa nhà') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Trạng thái
                <select name="status">
                    <option value="">Tất cả</option>
                    <?php foreach (FeedbackController::STATUSES as $k => $label): ?>
                        <option value="<?= $escape($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= $escape($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="secondary-button" type="submit">Lọc phản ánh</button>
        </form>
    </section>

    <?php if (!$feedbacks): ?>
        <p class="panel" style="margin-top: 1rem;">Chưa có phản ánh nào trong tòa nhà.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table class="workspace-table">
                <thead><tr><th>Phòng</th><th>Cư dân</th><th>Loại</th><th>Nội dung</th><th>Trạng thái</th><th>Xử lý & Phản hồi</th></tr></thead>
                <tbody>
                    <?php foreach ($feedbacks as $fb):
                        $st = strtoupper($fb['status'] ?? 'PENDING');
                    ?>
                        <tr>
                            <td><?= $escape($fb['room_code']) ?></td>
                            <td><?= $escape($fb['tenant_name']) ?></td>
                            <td><?= $escape(FeedbackController::TYPES[strtoupper($fb['type'] ?? '')] ?? $fb['type']) ?></td>
                            <td>
                                <?= $escape($fb['content']) ?>
                                <?php if (!empty($fb['invoice_code'])): ?><br><small>HĐơn: <?= $escape($fb['invoice_code']) ?></small><?php endif; ?>
                            </td>
                            <td><?= $escape(FeedbackController::STATUSES[$st] ?? $st) ?></td>
                            <td>
                                <!-- Gửi POST về chính trang này, giữ nguyên tham số trên URL. -->
                                <form class="filter-form" method="post">
                                    <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
                                    <input type="hidden" name="feedback_id" value="<?= (int) $fb['id'] ?>">
                                    <select name="status">
                                        <?php foreach (FeedbackController::STATUSES as $k => $label): ?>
                                            <option value="<?= $escape($k) ?>"<?= $st === $k ? ' selected' : '' ?>><?= $escape($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input name="manager_reply" maxlength="500" placeholder="Nội dung phản hồi..." value="<?= $escape((string) ($fb['manager_reply'] ?? '')) ?>">
                                    <button class="secondary-button" type="submit">Lưu</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
