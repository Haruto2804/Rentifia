<?php

use App\Core\Config;
use App\Core\Form;
use App\Services\MeterImages;

$metersUrl = Config::url('/manager/meters');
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
            <label>Tháng <input type="number" name="month" min="1" max="12" value="<?= $month ?>" style="width:5rem;"></label>
            <label>Năm <input type="number" name="year" min="2000" max="2100" value="<?= $year ?>" style="width:6rem;"></label>
            <button class="secondary-button" type="submit">Xem kỳ chốt</button>
        </form>
        <a class="workspace-button" href="<?= $escape(Config::url("/manager/invoices?building_id={$buildingId}&month={$month}&year={$year}")) ?>">Phát hành hóa đơn kỳ này</a>
    </section>

    <section class="panel" style="margin-top: 1rem;">
        <h2>Chốt chỉ số mới (Kỳ <?= $month ?>/<?= $year ?>)</h2>
        <?php if (!$contracts): ?>
            <p>Không có hợp đồng đang hiệu lực trong tòa nhà.</p>
        <?php else: ?>
            <form class="management-form" method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
                <input type="hidden" name="billing_month" value="<?= $month ?>">
                <input type="hidden" name="billing_year" value="<?= $year ?>">

                <label>Hợp đồng & Phòng
                    <select name="contract_id" required>
                        <?php foreach ($contracts as $c):
                            $prev = $prevByContract[(int) $c['id']] ?? ['electric_old' => 0, 'water_old' => 0];
                        ?>
                            <option value="<?= (int) $c['id'] ?>">
                                <?= $escape($c['room_code']) ?> · <?= $escape($c['contract_code']) ?> (Điện cũ: <?= $prev['electric_old'] ?>, Nước cũ: <?= $prev['water_old'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Chỉ số điện mới <input name="electric_new" type="number" min="0" required></label>
                <label>Ảnh công tơ điện (tùy chọn) <input name="electric_image" type="file" accept="image/jpeg,image/png,image/webp"></label>
                <label>Chỉ số nước mới <input name="water_new" type="number" min="0" required></label>
                <label>Ảnh công tơ nước (tùy chọn) <input name="water_image" type="file" accept="image/jpeg,image/png,image/webp"></label>
                <button class="workspace-button" type="submit">Lưu bản chốt kỳ <?= $month ?>/<?= $year ?></button>
            </form>
        <?php endif; ?>
    </section>

    <section class="panel" style="margin-top: 1rem;">
        <h2>Danh sách bản chốt điện nước kỳ <?= $month ?>/<?= $year ?></h2>
        <?php if (!$readings): ?>
            <p>Chưa có bản chốt nào trong kỳ này.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="workspace-table">
                    <thead>
                        <tr><th>Phòng</th><th>Hợp đồng</th><th>Điện (Cũ → Mới)</th><th>Nước (Cũ → Mới)</th><th>Ảnh</th><th>Người chốt / Hiệu chỉnh</th><th>Thao tác</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($readings as $r): ?>
                            <tr>
                                <td><?= $escape($r['room_code']) ?></td>
                                <td><?= $escape($r['contract_code']) ?></td>
                                <td><?= (int) $r['electric_old'] ?> → <?= (int) $r['electric_new'] ?> (<?= (int) $r['electric_new'] - (int) $r['electric_old'] ?> kWh)</td>
                                <td><?= (int) $r['water_old'] ?> → <?= (int) $r['water_new'] ?> (<?= (int) $r['water_new'] - (int) $r['water_old'] ?> m³)</td>
                                <td>
                                    <?php if (MeterImages::isLocalKey($r['electric_image_url'] ?? null)): ?>
                                        <a href="<?= $escape(Config::url('/manager/meters/image?id=' . $r['id'] . '&type=electric')) ?>">Ảnh điện</a>
                                    <?php endif; ?>
                                    <?php if (MeterImages::isLocalKey($r['water_image_url'] ?? null)): ?>
                                        <a href="<?= $escape(Config::url('/manager/meters/image?id=' . $r['id'] . '&type=water')) ?>">Ảnh nước</a>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= $escape($r['recorder_name'] ?? '—') ?> (<?= $escape((string) $r['recorded_at']) ?>)
                                    <?php if (!empty($r['adjusted_at'])): ?>
                                        <br><small>Hiệu chỉnh bởi <?= $escape($r['adjuster_name'] ?? '') ?>: <?= $escape($r['adjustment_reason'] ?? '') ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="<?= $escape(Config::url('/manager/meters/adjust?building_id=' . $buildingId . '&id=' . $r['id'])) ?>">Hiệu chỉnh</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>
