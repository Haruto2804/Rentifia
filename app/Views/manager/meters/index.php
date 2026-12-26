<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once __DIR__ . '/../../../Controllers/UtilityReadingController.php';

// GET chọn kỳ và tòa. POST gửi chỉ số theo hợp đồng, còn ảnh tải lên đi qua $_FILES.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = UtilityReadingController::recordReadings($_GET, $_POST, $_FILES);
} else {
    $data = UtilityReadingController::index($_GET);
}
if ($data === null) {
    return;
}
$buildings = $data['buildings'];
$buildingId = $data['buildingId'];
$building = $data['building'];
$month = $data['month'];
$year = $data['year'];
$floorId = $data['floorId'];
$unrecordedOnly = $data['unrecordedOnly'];
$errors = $data['errors'];
$submittedRows = $data['submittedRows'];
$floors = $data['floors'];
$batchRows = $data['batchRows'];
$notice = $data['notice'];
$title = $data['title'];
$dashboardUrl = $data['dashboardUrl'];

require __DIR__ . '/../../layouts/header.php';

// Mỗi hàng nhập điện nước bám theo ID hợp đồng để POST xác định đúng bản chốt cần lưu.

$metersUrl = url('/manager/meters/index.php');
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
        <form class="filter-form" method="get" action="<?= $escape($metersUrl) ?>">
            <label>Tòa nhà
                <select name="building_id">
                    <?php foreach ($buildings as $item): ?>
                        <option value="<?= (int) $item['id'] ?>"<?= $buildingId === (int) $item['id'] ? ' selected' : '' ?>>
                            <?= $escape($item['name'] ?? 'Tòa nhà') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Tầng
                <select name="floor_id">
                    <option value="">Tất cả tầng</option>
                    <?php foreach ($floors as $f): ?>
                        <option value="<?= (int) $f['id'] ?>"<?= $floorId === (int) $f['id'] ? ' selected' : '' ?>><?= $escape($f['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Tháng <input type="number" name="month" min="1" max="12" value="<?= $month ?>" style="width:5rem;"></label>
            <label>Năm <input type="number" name="year" min="2000" max="2100" value="<?= $year ?>" style="width:6rem;"></label>
            <label class="checkbox-label">
                <input type="checkbox" name="unrecorded_only" value="1"<?= $unrecordedOnly ? ' checked' : '' ?>>
                Chỉ phòng chưa chốt
            </label>
            <button class="secondary-button" type="submit">Xem kỳ chốt</button>
        </form>
        <a class="workspace-button" href="<?= $escape(url("/manager/invoices/index.php?building_id={$buildingId}&month={$month}&year={$year}")) ?>">Sang phát hành hóa đơn</a>
    </section>

    <section class="panel" style="margin-top: 1rem;">
        <h2>Bảng chốt nhanh điện nước (Kỳ <?= $month ?>/<?= $year ?>)</h2>
        <?php if (!$batchRows): ?>
            <p>Không có phòng đang thuê nào phù hợp bộ lọc trong kỳ này.</p>
        <?php else: ?>
            <?php $hasUnrecorded = false; ?>
            <!-- Gửi POST về chính trang này, giữ nguyên tham số trên URL. -->
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
                <input type="hidden" name="action" value="record_batch">
                <input type="hidden" name="billing_month" value="<?= $month ?>">
                <input type="hidden" name="billing_year" value="<?= $year ?>">

                <div class="table-scroll">
                    <table class="workspace-table">
                        <thead>
                            <tr>
                                <th>Phòng / HĐ</th>
                                <th>Điện cũ</th>
                                <th>Điện mới & Ảnh</th>
                                <th>Nước cũ</th>
                                <th>Nước mới & Ảnh</th>
                                <th>Trạng thái / Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($batchRows as $row):
                                $c = $row['contract'];
                                $cid = (int) $c['id'];
                                $r = $row['recorded'];
                                $prev = $row['prev'];
                                if ($r === null) {
                                    $hasUnrecorded = true;
                                }
                                $eVal = $submittedRows[$cid]['electric_new'] ?? '';
                                $wVal = $submittedRows[$cid]['water_new'] ?? '';
                            ?>
                                <tr>
                                    <td>
                                        <strong><?= $escape($c['room_code']) ?></strong><br>
                                        <small><?= $escape($c['contract_code']) ?> · <?= $escape($c['representative_name']) ?></small>
                                    </td>
                                    <?php if ($r !== null): ?>
                                        <td><?= (int) $r['electric_old'] ?></td>
                                        <td>
                                            <strong><?= (int) $r['electric_new'] ?></strong>
                                            <span class="meter-delta">+<?= (int) $r['electric_new'] - (int) $r['electric_old'] ?> kWh</span>
                                            <?php if (MeterImages::isLocalKey($r['electric_image_url'] ?? null)): ?>
                                                <a href="<?= $escape(url('/manager/meters/image.php?id=' . $r['id'] . '&type=electric')) ?>">Ảnh điện</a>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= (int) $r['water_old'] ?></td>
                                        <td>
                                            <strong><?= (int) $r['water_new'] ?></strong>
                                            <span class="meter-delta">+<?= (int) $r['water_new'] - (int) $r['water_old'] ?> m³</span>
                                            <?php if (MeterImages::isLocalKey($r['water_image_url'] ?? null)): ?>
                                                <a href="<?= $escape(url('/manager/meters/image.php?id=' . $r['id'] . '&type=water')) ?>">Ảnh nước</a>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge-pill">Đã chốt</span><br>
                                            <a href="<?= $escape(url('/manager/meters/adjust.php?building_id=' . $buildingId . '&id=' . $r['id'])) ?>">Hiệu chỉnh</a>
                                        </td>
                                    <?php else: ?>
                                        <td><?= $prev['electric_old'] ?></td>
                                        <td>
                                            <input type="number" class="meter-input" data-old="<?= $prev['electric_old'] ?>" data-unit="kWh"
                                                name="rows[<?= $cid ?>][electric_new]" min="<?= $prev['electric_old'] ?>"
                                                value="<?= $escape($eVal) ?>" placeholder="Số điện mới..." style="width:8.5rem;">
                                            <span class="meter-delta"></span>
                                            <input type="file" name="electric_images[<?= $cid ?>]" accept="image/jpeg,image/png,image/webp" style="max-width:12rem;">
                                        </td>
                                        <td><?= $prev['water_old'] ?></td>
                                        <td>
                                            <input type="number" class="meter-input" data-old="<?= $prev['water_old'] ?>" data-unit="m³"
                                                name="rows[<?= $cid ?>][water_new]" min="<?= $prev['water_old'] ?>"
                                                value="<?= $escape($wVal) ?>" placeholder="Số nước mới..." style="width:8.5rem;">
                                            <span class="meter-delta"></span>
                                            <input type="file" name="water_images[<?= $cid ?>]" accept="image/jpeg,image/png,image/webp" style="max-width:12rem;">
                                        </td>
                                        <td><span class="badge-pill is-warn">Chưa chốt</span></td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($hasUnrecorded): ?>
                    <button class="workspace-button" type="submit">Lưu tất cả phòng đã nhập</button>
                <?php endif; ?>
            </form>
        <?php endif; ?>
    </section>

    <script>
        document.querySelectorAll('.meter-input').forEach((input) => {
            const deltaEl = input.parentElement.querySelector('.meter-delta');
            const updateDelta = () => {
                if (input.value === '') {
                    deltaEl.textContent = '';
                    deltaEl.classList.remove('is-error');
                    return;
                }
                const oldVal = parseInt(input.dataset.old || '0', 10);
                const newVal = parseInt(input.value, 10);
                const unit = input.dataset.unit || '';
                if (Number.isNaN(newVal)) {
                    deltaEl.textContent = '';
                } else if (newVal < oldVal) {
                    deltaEl.textContent = `Nhỏ hơn số cũ (${oldVal})`;
                    deltaEl.classList.add('is-error');
                } else {
                    deltaEl.textContent = `+${newVal - oldVal} ${unit}`;
                    deltaEl.classList.remove('is-error');
                }
            };
            input.addEventListener('input', updateDelta);
            updateDelta();
        });
    </script>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
