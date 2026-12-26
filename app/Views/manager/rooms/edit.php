<?php

// Nạp cấu hình URL, cookie phiên và các hàm dùng chung trước khi xử lý yêu cầu.
require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once __DIR__ . '/../../../Controllers/RoomController.php';

// ID tòa và phòng nằm trên URL. Các trường vừa nhập nằm trong dữ liệu POST.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = RoomController::saveRoom($_GET, $_POST);
} else {
    $data = RoomController::edit($_GET);
}
// Controller trả null sau khi đã trả lỗi hoặc chuyển hướng. Trang không dựng form nữa.
if ($data === null) {
    return;
}
// Đọc từng trường mà biểu mẫu cần từ mảng controller trả về.
$buildingId = $data['buildingId'];
$building = $data['building'];
$roomId = $data['roomId'];
$floors = $data['floors'];
$values = $data['values'];
$errors = $data['errors'];
$notice = $data['notice'];
$boardUrl = $data['boardUrl'];
$title = $data['title'];
$dashboardUrl = $data['dashboardUrl'];

require __DIR__ . '/../../layouts/header.php';

/* Form sửa hoặc tạo phòng. Nút lưu và thêm tiếp gửi cùng dữ liệu với thao tác riêng. */
?>

<p><a href="<?= $escape($boardUrl) ?>">Về sơ đồ phòng</a></p>
<p><?= $escape($building['name'] ?? 'Tòa nhà') ?></p>
<?php if (!empty($notice)): ?>
    <p class="feedback feedback-success" role="status"><?= $escape($notice) ?></p>
<?php endif; ?>
<?php if (isset($errors['details'])): ?>
    <p class="feedback feedback-error" role="alert"><?= $escape($errors['details']) ?></p>
<?php endif; ?>
<?php if (!$floors): ?>
    <p class="panel">Tòa nhà chưa có tầng. Thêm tầng trước khi tạo phòng.</p>
<?php else: ?>
    <!-- Gửi POST về chính trang này, giữ nguyên tham số trên URL. -->
    <form class="panel management-form" method="post">
        <?php // Gửi mã phiên trong ô ẩn để saveRoom() kiểm tra trước khi đổi dữ liệu. ?>
        <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
        <label for="room-floor">Tầng</label>
        <select id="room-floor" name="floor_id" required>
            <?php // Người dùng thấy tên tầng. POST gửi ID. selected giữ lựa chọn sau khi form báo lỗi. ?>
            <?php foreach ($floors as $floor): ?>
                <option value="<?= (int) $floor['id'] ?>"<?= $values['floor_id'] === (string) $floor['id'] ? ' selected' : '' ?>>
                    <?= $escape($floor['name'] ?? 'Tầng') ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php if (isset($errors['floor_id'])): ?><p class="field-error" role="alert"><?= $escape($errors['floor_id']) ?></p><?php endif; ?>

        <?php // name tạo khóa trong $_POST. value lấy dữ liệu cũ hoặc dữ liệu vừa nhập khi có lỗi. ?>
        <label for="room-code">Mã phòng</label>
        <input id="room-code" name="room_code" maxlength="20" required value="<?= $escape($values['room_code']) ?>"
            <?= isset($errors['room_code']) ? 'aria-invalid="true" aria-describedby="room-code-error"' : '' ?>>
        <?php if (isset($errors['room_code'])): ?><p id="room-code-error" class="field-error" role="alert"><?= $escape($errors['room_code']) ?></p><?php endif; ?>

        <?php // min và step hỗ trợ nhập ở trình duyệt. Controller vẫn kiểm tra giá và sức chứa. ?>
        <label for="room-price">Giá niêm yết (đồng)</label>
        <input id="room-price" name="base_price" type="number" min="0" step="0.01" required value="<?= $escape($values['base_price']) ?>">
        <?php if (isset($errors['base_price'])): ?><p class="field-error" role="alert"><?= $escape($errors['base_price']) ?></p><?php endif; ?>

        <label for="room-capacity">Sức chứa (người)</label>
        <input id="room-capacity" name="max_occupants" type="number" min="1" max="127" required value="<?= $escape($values['max_occupants']) ?>">
        <?php if (isset($errors['max_occupants'])): ?><p class="field-error" role="alert"><?= $escape($errors['max_occupants']) ?></p><?php endif; ?>

        <div class="workspace-actions">
            <button class="workspace-button" type="submit">Lưu phòng</button>
            <?php // Chỉ khi thêm mới mới có nút gửi save_and_next để tiếp tục điền phòng kế tiếp. ?>
            <?php if ($roomId === null): ?>
                <button class="secondary-button" type="submit" name="save_and_next" value="1">Lưu &amp; Thêm phòng tiếp</button>
            <?php endif; ?>
        </div>
    </form>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
