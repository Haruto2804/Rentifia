<?php

require_once __DIR__ . '/../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Core/Config.php';
require_once __DIR__ . '/../Core/Form.php';
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/../Services/MeterImages.php';
require_once __DIR__ . '/BuildingController.php';
require_once __DIR__ . '/ContractController.php';

final class UtilityReadingController
{
    // Lấy chỉ số kỳ trước để điền bảng nhập. POST xử lý các dòng đã chọn của cùng tòa nhà.
    public static function index(array $get): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $data = self::loadPage($user, $get);
        return $data === null ? null : self::listData($user, $data);
    }

    public static function recordReadings(array $get, array $post, array $files): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        if (!Form::hasValidToken($post)) {
            http_response_code(403);
            echo 'Phiên biểu mẫu đã hết hiệu lực.';
            return null;
        }

        $data = self::loadPage($user, $get);
        if ($data === null) {
            return null;
        }
        if ($data['building'] === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return null;
        }
        $db = Database::getConnection();
        $buildingId = $data['buildingId'];
        $month = $data['month'];
        $year = $data['year'];
        $floorId = $data['floorId'];
        $errors = $data['errors'];
        $submittedRows = $data['submittedRows'];

        $pMonth = Form::id($post['billing_month'] ?? $month) ?? $month;
        $pYear = Form::id($post['billing_year'] ?? $year) ?? $year;
        $action = Form::text($post, 'action');

        if ($action === 'record_batch') {
            $rows = $post['rows'] ?? [];
            if (!is_array($rows)) {
                $errors[] = 'Dữ liệu bảng chốt không hợp lệ.';
            } else {
                $savedCount = 0;
                foreach ($rows as $cidRaw => $vals) {
                    $cid = Form::id($cidRaw);
                    if ($cid === null || !is_array($vals)) {
                        continue;
                    }
                    $eRaw = trim((string) ($vals['electric_new'] ?? ''));
                    $wRaw = trim((string) ($vals['water_new'] ?? ''));
                    if ($eRaw === '' && $wRaw === '') {
                        continue;
                    }
                    $submittedRows[$cid] = ['electric_new' => $eRaw, 'water_new' => $wRaw];
                    if (!ctype_digit($eRaw) || !ctype_digit($wRaw)) {
                        $errors[] = "Hợp đồng #{$cid}: Cần nhập đủ chỉ số điện và nước mới (số nguyên không âm).";
                        continue;
                    }
                    $images = [];
                    $stored = false;
                    try {
                        foreach (['electric', 'water'] as $kind) {
                            $file = self::extractBatchFile($files[$kind . '_images'] ?? null, (string) $cid);
                            $key = MeterImages::upload($file);
                            if ($key !== null) {
                                $images[$kind] = $key;
                            }
                        }
                        // Controller tra chỉ số cũ và kiểm tra hợp đồng trước khi ghi dòng trong bảng chốt.
                        self::record($db, $user, $buildingId, $cid, $pYear, $pMonth, (int) $eRaw, (int) $wRaw, $images);
                        $stored = true;
                        $savedCount++;
                    } catch (InvalidArgumentException | DomainException $e) {
                        $errors[] = "Hợp đồng #{$cid}: " . $e->getMessage();
                    } finally {
                        if (!$stored) {
                            foreach ($images as $k) {
                                MeterImages::remove($k);
                            }
                        }
                    }
                }
                if (!$errors && $savedCount > 0) {
                    $_SESSION['meter_notice'] = "Đã chốt thành công {$savedCount} phòng cho kỳ {$pMonth}/{$pYear}.";
                    header('Location: ' . Config::url("/manager/meters/index.php?building_id={$buildingId}&month={$pMonth}&year={$pYear}" . ($floorId ? "&floor_id={$floorId}" : '')), true, 303);
                    return null;
                }
                if ($savedCount === 0 && !$errors) {
                    $errors[] = 'Chưa nhập chỉ số mới cho phòng nào.';
                } elseif ($savedCount > 0) {
                    array_unshift($errors, "Đã lưu {$savedCount} phòng hợp lệ; vui lòng kiểm tra các dòng lỗi bên dưới:");
                }
            }
        } else {
            // Giữ tương thích form chốt đơn lẻ nếu gửi trực tiếp contract_id
            $contractId = Form::id($post['contract_id'] ?? null);
            $eNew = Form::text($post, 'electric_new');
            $wNew = Form::text($post, 'water_new');
            if ($contractId === null || !ctype_digit($eNew) || !ctype_digit($wNew)) {
                $errors[] = 'Chọn hợp đồng và nhập chỉ số điện/nước mới là số nguyên không âm.';
            } else {
                $images = [];
                $stored = false;
                try {
                    foreach (['electric', 'water'] as $kind) {
                        $key = MeterImages::upload($files[$kind . '_image'] ?? null);
                        if ($key !== null) {
                            $images[$kind] = $key;
                        }
                    }
                    // Luồng chốt một phòng dùng cùng điều kiện nghiệp vụ với chốt hàng loạt.
                    self::record($db, $user, $buildingId, $contractId, $pYear, $pMonth, (int) $eNew, (int) $wNew, $images);
                    $stored = true;
                    $_SESSION['meter_notice'] = "Đã chốt chỉ số điện/nước kỳ {$pMonth}/{$pYear}.";
                    header('Location: ' . Config::url("/manager/meters/index.php?building_id={$buildingId}&month={$pMonth}&year={$pYear}"), true, 303);
                    return null;
                } catch (InvalidArgumentException | DomainException $e) {
                    $errors[] = $e->getMessage();
                } finally {
                    if (!$stored) {
                        foreach ($images as $k) {
                            MeterImages::remove($k);
                        }
                    }
                }
            }
        }
        http_response_code(422);
        $data['errors'] = $errors;
        $data['submittedRows'] = $submittedRows;
        return self::listData($user, $data);
    }

    private static function loadPage(User $user, array $get): ?array
    {
        $db = Database::getConnection();
        $buildingContext = BuildingController::resolveContext($db, $user, Form::id($get['building_id'] ?? null), isset($get['building_id']));
        $buildings = $buildingContext['buildings'];
        $buildingId = $buildingContext['building_id'];
        $building = $buildingContext['building'];
        if (isset($get['building_id']) && $building === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return null;
        }

        $month = Form::id($get['month'] ?? date('n')) ?? (int) date('n');
        $year = Form::id($get['year'] ?? date('Y')) ?? (int) date('Y');
        if ($month < 1 || $month > 12) {
            $month = (int) date('n');
        }
        $floorId = Form::id($get['floor_id'] ?? null);
        $unrecordedOnly = ($get['unrecorded_only'] ?? '') === '1';

        $errors = [];
        $submittedRows = [];

        return compact(
            'buildings', 'buildingId', 'building', 'month', 'year',
            'floorId', 'unrecordedOnly', 'errors', 'submittedRows',
        );
    }

    private static function listData(User $user, array $data): array
    {
        $db = Database::getConnection();
        $buildings = $data['buildings'];
        $buildingId = $data['buildingId'];
        $building = $data['building'];
        $month = $data['month'];
        $year = $data['year'];
        $floorId = $data['floorId'];
        $unrecordedOnly = $data['unrecordedOnly'];
        $errors = $data['errors'];
        $submittedRows = $data['submittedRows'];
        $floors = $buildingId === null ? [] : BuildingController::floors($db, $buildingId);
        $contracts = $buildingId === null ? [] : ContractController::inBuilding($db, $user, $buildingId, 'ACTIVE');
        $readings = $buildingId === null ? [] : self::inBuilding($db, $user, $buildingId, $year, $month);
        $readingByContract = [];
        foreach ($readings as $r) {
            $readingByContract[(int) $r['contract_id']] = $r;
        }

        $batchRows = [];
        foreach ($contracts as $c) {
            if ($floorId !== null) {
                $roomFloor = $db->prepare('SELECT floor_id FROM rooms WHERE id = :id LIMIT 1');
                $roomFloor->execute(['id' => (int) $c['room_id']]);
                if ((int) $roomFloor->fetchColumn() !== $floorId) {
                    continue;
                }
            }
            $cid = (int) $c['id'];
            $recorded = $readingByContract[$cid] ?? null;
            if ($unrecordedOnly && $recorded !== null) {
                continue;
            }
            $batchRows[] = [
                'contract' => $c,
                'recorded' => $recorded,
                'prev' => self::previousIndices($db, $cid, $year, $month),
            ];
        }

        $notice = $_SESSION['meter_notice'] ?? '';
        unset($_SESSION['meter_notice']);

        $title = 'Chốt & hiệu chỉnh điện nước';
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        return compact(
            'buildings', 'buildingId', 'building', 'month', 'year',
            'floorId', 'unrecordedOnly', 'errors', 'submittedRows', 'floors',
            'batchRows', 'notice', 'title', 'dashboardUrl',
        );
    }

    // Ghép chỉ số sửa, lý do và ảnh mới với bản chốt mà người dùng được phép mở.
    public static function adjustForm(array $get): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        return self::loadAdjustForm($user, $get);
    }

    public static function adjustReading(array $get, array $post, array $files): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        if (!Form::hasValidToken($post)) {
            http_response_code(403);
            echo 'Phiên biểu mẫu đã hết hiệu lực.';
            return null;
        }

        $data = self::loadAdjustForm($user, $get);
        if ($data === null) {
            return null;
        }
        $db = Database::getConnection();
        $id = $data['id'];
        $buildingId = $data['buildingId'];
        $reading = $data['reading'];
        $errors = $data['errors'];
        $values = $data['values'];

        foreach (array_keys($values) as $k) {
            $values[$k] = Form::text($post, $k);
        }
        if (!ctype_digit($values['electric_new']) || !ctype_digit($values['water_new'])) {
            $errors[] = 'Chỉ số điện/nước mới phải là số nguyên không âm.';
        } else {
            $images = [];
            $stored = false;
            try {
                foreach (['electric', 'water'] as $kind) {
                    $key = MeterImages::upload($files[$kind . '_image'] ?? null);
                    if ($key !== null) {
                        $images[$kind] = $key;
                    }
                }
                $res = self::adjust(
                    $db,
                    $user,
                    $buildingId,
                    $id,
                    (int) $values['electric_new'],
                    (int) $values['water_new'],
                    $values['adjustment_reason'],
                    $images
                );
                $stored = true;
                foreach ($res['replaced'] as $oldKey) {
                    MeterImages::remove($oldKey);
                }
                $_SESSION['meter_notice'] = 'Đã hiệu chỉnh chỉ số điện nước.';
                header('Location: ' . Config::url("/manager/meters/index.php?building_id={$buildingId}&month={$reading['billing_month']}&year={$reading['billing_year']}"), true, 303);
                return null;
            } catch (InvalidArgumentException | DomainException $e) {
                $errors[] = $e->getMessage();
            } finally {
                if (!$stored) {
                    foreach ($images as $k) {
                        MeterImages::remove($k);
                    }
                }
            }
        }
        http_response_code(422);
        $data['values'] = $values;
        $data['errors'] = $errors;
        return $data;
    }

    private static function loadAdjustForm(User $user, array $get): ?array
    {
        $db = Database::getConnection();
        $buildingId = Form::id($get['building_id'] ?? null);
        $id = Form::id($get['id'] ?? null);
        $reading = $buildingId === null || $id === null
            ? null
            : (self::inBuilding($db, $user, $buildingId, null, null, $id)[0] ?? null);
        if ($reading === null) {
            http_response_code(404);
            echo 'Không tìm thấy bản chốt điện nước trong phạm vi của bạn.';
            return null;
        }

        $errors = [];
        $values = [
            'electric_new' => (string) $reading['electric_new'],
            'water_new' => (string) $reading['water_new'],
            'adjustment_reason' => (string) ($reading['adjustment_reason'] ?? ''),
        ];

        $listUrl = Config::url("/manager/meters/index.php?building_id={$buildingId}&month={$reading['billing_month']}&year={$reading['billing_year']}");
        $title = 'Hiệu chỉnh chỉ số phòng ' . $reading['room_code'];
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        return compact(
            'id',
            'buildingId', 'reading', 'errors', 'values', 'listUrl',
            'title', 'dashboardUrl',
        );
    }

    // Kiểm tra quyền xem bản chốt trước khi trả ảnh công tơ cho trình duyệt.
    public static function image(array $get): void
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin', 'tenant']);
        $id = Form::id($get['id'] ?? null);
        $type = Form::text($get, 'type');
        if ($id !== null && in_array($type, ['electric', 'water'], true)) {
            $reading = self::findVisibleForViewer(Database::getConnection(), $user, $id);
            if ($reading !== null && MeterImages::send($reading[$type . '_image_url'] ?? null)) {
                return;
            }
        }
        http_response_code(404);
        echo 'Không tìm thấy ảnh công tơ trong phạm vi của bạn.';
    }

    // Đổi dữ liệu nhiều tệp của PHP thành một phần tử upload theo dòng nhập.
    private static function extractBatchFile(?array $bucket, string $key): ?array
    {
        if ($bucket === null || !isset($bucket['name'][$key])) {
            return null;
        }
        return [
            'name' => $bucket['name'][$key] ?? '',
            'type' => $bucket['type'][$key] ?? '',
            'tmp_name' => $bucket['tmp_name'][$key] ?? '',
            'error' => $bucket['error'][$key] ?? UPLOAD_ERR_NO_FILE,
            'size' => $bucket['size'][$key] ?? 0,
        ];
    }

    // Lấy số cũ từ bản chốt gần nhất hoặc chỉ số bàn giao của hợp đồng.
    public static function previousIndices(PDO $db, int $contractId, int $year, int $month): array
    {
        $statement = $db->prepare('SELECT electric_new, water_new
            FROM utility_readings
            WHERE contract_id = :contract_id
              AND (billing_year < :year_a OR (billing_year = :year_b AND billing_month < :month))
            ORDER BY billing_year DESC, billing_month DESC, id DESC
            LIMIT 1');
        $statement->execute([
            'contract_id' => $contractId,
            'year_a' => $year,
            'year_b' => $year,
            'month' => $month,
        ]);
        $previousIndices = $statement->fetch();
        if ($previousIndices) {
            return [
                'electric_old' => (int) $previousIndices['electric_new'],
                'water_old' => (int) $previousIndices['water_new'],
            ];
        }

        $contractStmt = $db->prepare('SELECT initial_electric_index, initial_water_index FROM contracts WHERE id = :id LIMIT 1');
        $contractStmt->execute(['id' => $contractId]);
        $contract = $contractStmt->fetch();
        return [
            'electric_old' => (int) ($contract['initial_electric_index'] ?? 0),
            'water_old' => (int) ($contract['initial_water_index'] ?? 0),
        ];
    }

    // Lọc bản chốt theo tòa nhà, kỳ và quyền trước khi đọc chi tiết.
    public static function inBuilding(PDO $db, User $user, int $buildingId, ?int $year = null, ?int $month = null, ?int $id = null, bool $lock = false): array
    {
        if (!BuildingController::visible($db, $user, $buildingId)) {
            return [];
        }

        $conditions = ['r.building_id = :building'];
        $params = ['building' => $buildingId];
        if ($year !== null) {
            $conditions[] = 'ur.billing_year = :year';
            $params['year'] = $year;
        }
        if ($month !== null) {
            $conditions[] = 'ur.billing_month = :month';
            $params['month'] = $month;
        }
        if ($id !== null) {
            $conditions[] = 'ur.id = :id';
            $params['id'] = $id;
        }

        $sql = 'SELECT ur.*, c.contract_code, r.room_code, r.building_id, f.name AS floor_name,
                t.full_name AS representative_name, rec.username AS recorder_name, adj.username AS adjuster_name,
                inv.id AS invoice_id, inv.invoice_code, inv.status AS invoice_status, COALESCE(inv.paid_amount, 0) AS invoice_paid_amount
            FROM utility_readings ur
            JOIN contracts c ON c.id = ur.contract_id
            JOIN rooms r ON r.id = ur.room_id
            JOIN floors f ON f.id = r.floor_id
            JOIN tenants t ON t.id = c.representative_id
            LEFT JOIN users rec ON rec.id = ur.recorded_by
            LEFT JOIN users adj ON adj.id = ur.adjusted_by
            LEFT JOIN invoices inv ON inv.utility_reading_id = ur.id
            WHERE ' . implode(' AND ', $conditions) . '
            ORDER BY ur.billing_year DESC, ur.billing_month DESC, r.room_code, ur.id DESC'
            . ($lock ? ' FOR UPDATE OF ur' : '');

        $statement = $db->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll();
    }

    // Dùng quyền người quản lý hoặc quan hệ thuê để xác định ai được xem bản chốt.
    public static function findVisibleForViewer(PDO $db, User $user, int $readingId): ?array
    {
        $statement = $db->prepare('SELECT ur.*, r.building_id, c.representative_id
            FROM utility_readings ur
            JOIN rooms r ON r.id = ur.room_id
            JOIN contracts c ON c.id = ur.contract_id
            WHERE ur.id = :id LIMIT 1');
        $statement->execute(['id' => $readingId]);
        $row = $statement->fetch();
        if (!$row) {
            return null;
        }

        $role = strtolower($user->getRole());
        if (in_array($role, ['admin', 'manager'], true)) {
            return BuildingController::visible($db, $user, (int) $row['building_id']) ? $row : null;
        }

        if ($role === 'tenant') {
            $access = $db->prepare("SELECT 1 FROM tenants t
                WHERE t.user_id = :user_id AND (
                    t.id = :rep_id
                    OR EXISTS (SELECT 1 FROM contract_members cm WHERE cm.contract_id = :cid AND cm.tenant_id = t.id AND COALESCE(cm.is_active, 1) = 1)
                ) LIMIT 1");
            $access->execute([
                'user_id' => $user->getId(),
                'rep_id' => $row['representative_id'],
                'cid' => $row['contract_id'],
            ]);
            return $access->fetchColumn() ? $row : null;
        }

        return null;
    }

    // Kiểm tra chỉ số tăng, hợp đồng và kỳ rồi lưu bản chốt cùng khóa ảnh.
    public static function record(
        PDO $db,
        User $user,
        int $buildingId,
        int $contractId,
        int $year,
        int $month,
        int $electricNew,
        int $waterNew,
        array $images = []
    ): int {
        // Tháng và năm là một phần khóa của bản chốt. Loại kỳ sai trước khi truy cập MySQL.
        if ($month < 1 || $month > 12 || $year < 2000 || $year > 2100) {
            throw new DomainException('Kỳ chốt tháng/năm không hợp lệ.');
        }

        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            // Chỉ lấy hợp đồng ở đúng tòa đã được phép và khóa bản ghi trong lúc chốt.
            $contract = ContractController::inBuilding($db, $user, $buildingId, '', $contractId, true)[0] ?? null;
            if ($contract === null || strtoupper($contract['status'] ?? '') !== 'ACTIVE') {
                throw new DomainException('Chỉ chốt điện nước cho hợp đồng đang hiệu lực.');
            }

            // Chỉ số cũ do hệ thống tra từ dữ liệu đã chốt, thay vì tin số cũ từ biểu mẫu.
            $previousIndices = self::previousIndices($db, $contractId, $year, $month);
            if ($electricNew < $previousIndices['electric_old']) {
                throw new DomainException('Chỉ số điện mới (' . $electricNew . ') không được nhỏ hơn chỉ số cũ (' . $previousIndices['electric_old'] . ').');
            }
            if ($waterNew < $previousIndices['water_old']) {
                throw new DomainException('Chỉ số nước mới (' . $waterNew . ') không được nhỏ hơn chỉ số cũ (' . $previousIndices['water_old'] . ').');
            }

            // Lưu cả chỉ số cũ, số mới, khóa ảnh và người ghi để truy vết khi lập hóa đơn.
            $statement = $db->prepare('INSERT INTO utility_readings (
                    room_id, contract_id, billing_month, billing_year,
                    electric_old, electric_new, electric_image_url,
                    water_old, water_new, water_image_url,
                    recorded_by, recorded_at
                ) VALUES (
                    :room_id, :contract_id, :month, :year,
                    :electric_old, :electric_new, :electric_img,
                    :water_old, :water_new, :water_img,
                    :recorded_by, NOW()
                )');
            $statement->execute([
                // ID phòng lấy từ hợp đồng đã kiểm tra. Các giá trị mới lấy từ form ghi chỉ số.
                'room_id' => (int) $contract['room_id'],
                'contract_id' => $contractId,
                'month' => $month,
                'year' => $year,
                'electric_old' => $previousIndices['electric_old'],
                'electric_new' => $electricNew,
                'electric_img' => $images['electric'] ?? null,
                'water_old' => $previousIndices['water_old'],
                'water_new' => $waterNew,
                'water_img' => $images['water'] ?? null,
                'recorded_by' => $user->getId(),
            ]);
            // Trả ID vừa tạo cho luồng gọi để theo dõi bản chốt vừa được ghi.
            $id = (int) $db->lastInsertId();
            $db->commit();
            return $id;
        } catch (PDOException $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            // Khóa duy nhất trong MySQL vẫn chặn chốt trùng kỳ khi hai yêu cầu đến gần nhau.
            if ((int) ($failure->errorInfo[1] ?? 0) === 1062) {
                throw new DomainException("Hợp đồng này đã có bản chốt điện/nước trong kỳ {$month}/{$year}.", 0, $failure);
            }
            throw $failure;
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Khóa bản chốt và hóa đơn liên quan để quyết định điều kiện hiệu chỉnh.
    public static function adjust(
        PDO $db,
        User $user,
        int $buildingId,
        int $readingId,
        int $electricNew,
        int $waterNew,
        string $reason,
        array $images = []
    ): array {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason, 'UTF-8') > 255) {
            throw new DomainException('Cần nhập lý do hiệu chỉnh chỉ số (tối đa 255 ký tự).');
        }

        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $reading = self::inBuilding($db, $user, $buildingId, null, null, $readingId, true)[0] ?? null;
            if ($reading === null) {
                throw new DomainException('Không tìm thấy bản chốt điện nước trong tòa nhà.');
            }

            if ($electricNew < (int) $reading['electric_old']) {
                throw new DomainException('Chỉ số điện mới không được nhỏ hơn chỉ số cũ (' . (int) $reading['electric_old'] . ').');
            }
            if ($waterNew < (int) $reading['water_old']) {
                throw new DomainException('Chỉ số nước mới không được nhỏ hơn chỉ số cũ (' . (int) $reading['water_old'] . ').');
            }

            // Bản chốt kỳ sau có thể đã dùng chỉ số kỳ này làm số cũ.
            $findLaterReading = $db->prepare('SELECT id FROM utility_readings
                WHERE contract_id = :cid
                  AND (billing_year > :y1 OR (billing_year = :y2 AND billing_month > :m))
                LIMIT 1 FOR UPDATE');
            $findLaterReading->execute([
                'cid' => $reading['contract_id'],
                'y1' => $reading['billing_year'],
                'y2' => $reading['billing_year'],
                'm' => $reading['billing_month'],
            ]);
            if ($findLaterReading->fetchColumn() !== false) {
                throw new DomainException('Đã có bản chốt ở kỳ sau, không thể hiệu chỉnh số đo kỳ trước.');
            }

            // Kiểm tra hóa đơn liên quan: khóa và từ chối nếu đã thu tiền hoặc đã chuyển nợ
            $invStmt = $db->prepare('SELECT * FROM invoices
                WHERE utility_reading_id = :rid OR (contract_id = :cid AND billing_year = :y AND billing_month = :m)
                LIMIT 1 FOR UPDATE');
            $invStmt->execute([
                'rid' => $readingId,
                'cid' => $reading['contract_id'],
                'y' => $reading['billing_year'],
                'm' => $reading['billing_month'],
            ]);
            $invoice = $invStmt->fetch();
            if ($invoice) {
                if ((float) ($invoice['paid_amount'] ?? 0) > 0 || in_array(strtoupper($invoice['status'] ?? ''), ['PAID', 'PARTIAL', 'ROLLED_OVER'], true)) {
                    throw new DomainException('Hóa đơn kỳ này đã phát sinh thanh toán hoặc chuyển nợ, không thể hiệu chỉnh chỉ số.');
                }
            }

            $update = $db->prepare('UPDATE utility_readings
                SET electric_new = :enew,
                    water_new = :wnew,
                    electric_image_url = COALESCE(:eimg, electric_image_url),
                    water_image_url = COALESCE(:wimg, water_image_url),
                    adjusted_by = :adj_by,
                    adjusted_at = NOW(),
                    adjustment_reason = :reason
                WHERE id = :id');
            $update->execute([
                'enew' => $electricNew,
                'wnew' => $waterNew,
                'eimg' => $images['electric'] ?? null,
                'wimg' => $images['water'] ?? null,
                'adj_by' => $user->getId(),
                'reason' => $reason,
                'id' => $readingId,
            ]);

            // Hóa đơn chưa thu được tính lại tiền điện nước với chỉ số vừa hiệu chỉnh.
            if ($invoice) {
                self::syncUnpaidInvoiceUtility($db, $invoice, (int) $reading['electric_old'], $electricNew, (int) $reading['water_old'], $waterNew);
            }

            $db->commit();
            $replaced = [];
            foreach (['electric', 'water'] as $kind) {
                if (!empty($images[$kind]) && !empty($reading[$kind . '_image_url'])) {
                    $replaced[] = $reading[$kind . '_image_url'];
                }
            }
            return ['replaced' => $replaced];
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Cập nhật các dòng tiền điện nước và tổng hóa đơn chưa thu khi chỉ số được sửa.
    private static function syncUnpaidInvoiceUtility(PDO $db, array $invoice, int $oldElectricIndex, int $newElectricIndex, int $oldWaterIndex, int $newWaterIndex): void
    {
        $invoiceId = (int) $invoice['id'];
        $eQty = $newElectricIndex - $oldElectricIndex;
        $wQty = $newWaterIndex - $oldWaterIndex;

        $details = $db->prepare('SELECT id, item_name, unit_price_snapshot FROM invoice_details WHERE invoice_id = :id FOR UPDATE');
        $details->execute(['id' => $invoiceId]);
        $utilityAmount = 0.0;
        $updDetail = $db->prepare('UPDATE invoice_details SET old_index = :old, new_index = :new, quantity = :qty, subtotal = :sub WHERE id = :id');
        foreach ($details->fetchAll() as $row) {
            $name = mb_strtolower((string) $row['item_name'], 'UTF-8');
            if (str_contains($name, 'điện')) {
                $sub = round($eQty * (float) $row['unit_price_snapshot'], 2);
                $updDetail->execute(['old' => $oldElectricIndex, 'new' => $newElectricIndex, 'qty' => $eQty, 'sub' => number_format($sub, 2, '.', ''), 'id' => $row['id']]);
                $utilityAmount += $sub;
            } elseif (str_contains($name, 'nước')) {
                $sub = round($wQty * (float) $row['unit_price_snapshot'], 2);
                $updDetail->execute(['old' => $oldWaterIndex, 'new' => $newWaterIndex, 'qty' => $wQty, 'sub' => number_format($sub, 2, '.', ''), 'id' => $row['id']]);
                $utilityAmount += $sub;
            }
        }

        $total = max(
            0.0,
            (float) $invoice['room_amount'] + $utilityAmount + (float) $invoice['service_amount']
            + (float) $invoice['previous_debt'] - (float) $invoice['discount_or_deduction']
        );
        $updInv = $db->prepare('UPDATE invoices SET utility_amount = :u, total_amount = :t WHERE id = :id');
        $updInv->execute([
            'u' => number_format($utilityAmount, 2, '.', ''),
            't' => number_format($total, 2, '.', ''),
            'id' => $invoiceId,
        ]);
    }
}
