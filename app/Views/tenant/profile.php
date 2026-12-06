<?php if ($profile === null): ?>
    <p class="panel">Chưa có hồ sơ cư dân khả dụng. Vui lòng liên hệ quản lý để kiểm tra liên kết với tài khoản.</p>
<?php else: ?>
    <dl class="panel">
        <dt>Họ và tên</dt>
        <dd><?= $escape($profile['full_name'] ?? 'Chưa cập nhật') ?></dd>
        <dt>Email</dt>
        <dd><?= $escape($profile['email'] ?? 'Chưa cập nhật') ?></dd>
        <dt>Số điện thoại</dt>
        <dd><?= $escape($profile['phone'] ?? 'Chưa cập nhật') ?></dd>
    </dl>
<?php endif; ?>
