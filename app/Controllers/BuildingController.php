<?php

require_once __DIR__ . '/../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Core/Config.php';
require_once __DIR__ . '/../Core/Form.php';
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/ManagerBankAccountController.php';
require_once __DIR__ . '/ServiceController.php';

final class BuildingController
{
    // Lấy dữ liệu phòng thực tế theo tòa rồi đưa danh sách vào giao diện quản trị.
    public static function index(): ?array
    {
        $admin = AuthMiddleware::requireRole('admin');
        $buildings = self::inventory(Database::getConnection(), $admin);
        foreach ($buildings as $i => $building) {
            $buildings[$i]['has_owner_bank_account'] = self::hasOwnerBankAccount($building);
        }
        $notice = $_SESSION['building_list_notice'] ?? '';
        unset($_SESSION['building_list_notice']);
        $title = 'Tòa nhà và tầng';
        $dashboardUrl = AuthMiddleware::dashboardUrl('admin');
        return compact(
            'buildings', 'notice', 'title', 'dashboardUrl',
        );
    }

    // GET đọc thông tin hiện tại để điền biểu mẫu.
    public static function edit(mixed $rawId): ?array
    {
        $admin = AuthMiddleware::requireRole('admin');
        return self::loadForm($admin, $rawId);
    }

    // POST lấy mã tòa nhà từ URL và các trường người dùng nhập từ biểu mẫu.
    public static function saveBuilding(mixed $rawId, array $post): ?array
    {
        $admin = AuthMiddleware::requireRole('admin');
        if (!Form::hasValidToken($post)) {
            http_response_code(403);
            echo 'Phiên biểu mẫu đã hết hiệu lực. Mở lại trang để tiếp tục.';
            return null;
        }

        $data = self::loadForm($admin, $rawId);
        if ($data === null) {
            return null;
        }
        $db = Database::getConnection();
        $id = $data['id'];
        $floorNames = $data['floorNames'];

        $values = [
            'name' => Form::text($post, 'name'),
            'address' => Form::text($post, 'address'),
            'manager_id' => Form::text($post, 'manager_id'),
            'bank_id' => Form::text($post, 'bank_id'),
            'bank_account_no' => Form::text($post, 'bank_account_no'),
            'bank_account_name' => mb_strtoupper(Form::text($post, 'bank_account_name'), 'UTF-8'),
        ];
        $submitted = $post['floors'] ?? [];
        $submittedNew = $post['new_floors'] ?? [];
        $submittedRemoved = $post['remove_floors'] ?? [];
        // HTML gửi nhóm ô có dấu [] dưới dạng mảng. Từ chối nếu dữ liệu gửi lên sai dạng.
        if (!is_array($submitted) || !is_array($submittedNew) || !is_array($submittedRemoved)) {
            http_response_code(422);
            echo 'Dữ liệu tầng không hợp lệ.';
            return null;
        }
        // Chỉ nhận đổi tên cho các ID tầng controller vừa đọc từ tòa này.
        foreach (array_keys($floorNames) as $floorId) {
            if (array_key_exists($floorId, $submitted)) {
                $floorNames[$floorId] = Form::text($submitted, (string) $floorId);
            }
        }
        $newFloors = [];
        $floorsToAdd = [];
        foreach ($submittedNew as $name) {
            $name = is_string($name) ? trim($name) : '';
            // Giữ ô trống để dựng lại form khi có lỗi. Chỉ chuyển tên có nội dung sang hàm lưu.
            $newFloors[] = $name;
            if ($name !== '') {
                $floorsToAdd[] = $name;
            }
        }

        $removed = [];
        foreach ($submittedRemoved as $rawFloorId) {
            // Checkbox chỉ gửi ID được đánh dấu. Chuyển ID hợp lệ thành số nguyên.
            $floorId = Form::id($rawFloorId);
            if ($floorId !== null) {
                $removed[] = $floorId;
            }
        }

        $managerId = Form::id($values['manager_id']);
        $errors = self::validate($values, $managerId, $floorNames, $newFloors, $removed);
        if (!$errors) {
            try {
                $saved = self::save($db, $admin, $id, [
                    'name' => $values['name'],
                    'address' => $values['address'],
                    'manager_id' => $managerId,
                    'bank_id' => $values['bank_id'] === '' ? null : $values['bank_id'],
                    'bank_account_no' => $values['bank_account_no'] === '' ? null : $values['bank_account_no'],
                    'bank_account_name' => $values['bank_account_name'] === '' ? null : $values['bank_account_name'],
                ], $floorNames, $floorsToAdd, $removed);
                // Tạo bảng giá mẫu theo lựa chọn lúc thêm tòa. Khi sửa thì dùng bảng giá hiện có.
                if ($id === null && isset($post['seed_default_services'])) {
                    foreach ([
                        ['name' => 'Điện sinh hoạt', 'calc_type' => 'METER', 'current_price' => '3500.00', 'unit' => 'kWh', 'is_active' => 1],
                        ['name' => 'Nước máy', 'calc_type' => 'METER', 'current_price' => '18000.00', 'unit' => 'm3', 'is_active' => 1],
                        ['name' => 'Internet & Rác', 'calc_type' => 'FIXED_ROOM', 'current_price' => '150000.00', 'unit' => 'Phòng/Tháng', 'is_active' => 1],
                        ['name' => 'Giữ xe máy', 'calc_type' => 'PER_UNIT', 'current_price' => '120000.00', 'unit' => 'Xe/Tháng', 'is_active' => 1],
                    ] as $svc) {
                        ServiceController::save($db, $admin, $saved, null, $svc);
                    }
                }
                $_SESSION['building_notice'] = 'Đã lưu tòa nhà và các tầng.';
                header('Location: ' . Config::url('/admin/buildings/edit.php?id=' . $saved), true, 303);
                return null;
            } catch (DomainException $failure) {
                $errors[] = $failure->getMessage();
            }
        }
        http_response_code(422);
        $data['values'] = $values;
        $data['floorNames'] = $floorNames;
        $data['newFloors'] = $newFloors;
        $data['removed'] = $removed;
        $data['errors'] = $errors;
        return $data;
    }

    private static function loadForm(User $admin, mixed $rawId): ?array
    {
        $db = Database::getConnection();
        $id = Form::id($rawId);
        $building = $id === null ? null : (self::visible($db, $admin, $id)[0] ?? null);
        if ($rawId !== null && $building === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà.';
            return null;
        }

        $floors = $id === null ? [] : self::floors($db, $id);
        $managers = self::activeManagers($db);
        $managerBankAccount = empty($building['manager_id']) ? null : ManagerBankAccountController::current($db, (int) $building['manager_id']);
        $values = [
            'name' => $building['name'] ?? '',
            'address' => $building['address'] ?? '',
            'manager_id' => (string) ($building['manager_id'] ?? ''),
            'bank_id' => $building['bank_id'] ?? '',
            'bank_account_no' => $building['bank_account_no'] ?? '',
            'bank_account_name' => $building['bank_account_name'] ?? '',
        ];
        $floorNames = array_column($floors, 'name', 'id');
        $newFloors = [''];
        $removed = [];
        $errors = [];

        $notice = $_SESSION['building_notice'] ?? '';
        unset($_SESSION['building_notice']);
        $title = $id === null ? 'Thêm tòa nhà' : 'Sửa tòa nhà';
        $dashboardUrl = AuthMiddleware::dashboardUrl('admin');
        return compact(
            'id', 'floors', 'managers', 'managerBankAccount', 'values',
            'floorNames', 'newFloors', 'removed', 'errors', 'notice',
            'title', 'dashboardUrl',
        );
    }

    // Hiện trang xác nhận trước khi gọi controller kiểm tra tòa nhà còn phụ thuộc dữ liệu hay không.
    public static function confirmDelete(mixed $rawId): ?array
    {
        $admin = AuthMiddleware::requireRole('admin');
        return self::loadDeleteForm($admin, $rawId);
    }

    public static function deleteBuilding(mixed $rawId, array $post): ?array
    {
        $admin = AuthMiddleware::requireRole('admin');
        if (!Form::hasValidToken($post)) {
            http_response_code(403);
            echo 'Phiên biểu mẫu đã hết hiệu lực. Mở lại trang để tiếp tục.';
            return null;
        }

        $data = self::loadDeleteForm($admin, $rawId);
        if ($data === null) {
            return null;
        }
        $db = Database::getConnection();
        $id = $data['id'];
        $cancelUrl = $data['cancelUrl'];

        try {
            self::delete($db, $admin, $id);
            $_SESSION['building_list_notice'] = 'Đã xóa tòa nhà.';
            header('Location: ' . $cancelUrl, true, 303);
            return null;
        } catch (DomainException $failure) {
            $error = $failure->getMessage();
            http_response_code(409);
        }
        $data['error'] = $error;
        return $data;
    }

    private static function loadDeleteForm(User $admin, mixed $rawId): ?array
    {
        $db = Database::getConnection();
        $id = Form::id($rawId);
        $building = $id === null ? null : (self::visible($db, $admin, $id)[0] ?? null);
        if ($building === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà.';
            return null;
        }

        $error = '';
        $cancelUrl = Config::url('/admin/buildings/index.php');

        $title = 'Xóa tòa nhà';
        $itemName = $building['name'] ?? 'Tòa nhà #' . $id;
        $description = 'Thao tác này xóa tòa nhà cùng các tầng trống. Tòa nhà cần hết dữ liệu phụ thuộc để xóa.';
        $dashboardUrl = AuthMiddleware::dashboardUrl('admin');
        return compact(
            'id',
            'error', 'cancelUrl', 'title', 'itemName', 'description',
            'dashboardUrl',
        );
    }

    // Gom lỗi theo tên trường để người dùng sửa dữ liệu mà vẫn giữ các giá trị vừa nhập.
    private static function validate(array $building, ?int $managerId, array $floors, array $newFloors, array $removed): array
    {
        $errors = [];
        if ($building['name'] === '' || mb_strlen($building['name'], 'UTF-8') > 50) {
            $errors[] = 'Nhập tên tòa nhà, tối đa 50 ký tự.';
        }
        if ($building['address'] === '' || mb_strlen($building['address'], 'UTF-8') > 255) {
            $errors[] = 'Nhập địa chỉ, tối đa 255 ký tự.';
        }
        if ($building['manager_id'] !== '' && $managerId === null) {
            $errors[] = 'Mã Manager không hợp lệ.';
        }
        if ($building['bank_id'] !== '' && !preg_match('/^[0-9]{6}$/D', $building['bank_id'])) {
            $errors[] = 'Nhập mã BIN ngân hàng gồm 6 chữ số.';
        }
        $accountNo = $building['bank_account_no'] ?? '';
        if ($accountNo !== '' && !preg_match('/^[A-Za-z0-9]{4,19}$/D', $accountNo)) {
            $errors[] = 'Nhập số tài khoản từ 4 đến 19 ký tự chữ hoặc số.';
        }
        if (mb_strlen($building['bank_account_name'] ?? '', 'UTF-8') > 100) {
            $errors[] = 'Tên chủ tài khoản tối đa 100 ký tự.';
        }
        foreach ($floors as $id => $name) {
            if (!in_array((int) $id, $removed, true) && ($name === '' || mb_strlen($name, 'UTF-8') > 50)) {
                $errors[] = 'Tên tầng hiện có cần từ 1 đến 50 ký tự.';
                break;
            }
        }
        foreach ($newFloors as $name) {
            if (mb_strlen($name, 'UTF-8') > 50) {
                $errors[] = 'Tên tầng mới tối đa 50 ký tự.';
                break;
            }
        }
        return $errors;
    }

    public static function assigned(array $get): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $buildingId = isset($get['id'])
            ? filter_var($get['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : null;

        if ($buildingId === false) {
            http_response_code(400);
            echo 'Mã tòa nhà không hợp lệ.';
            return null;
        }

        $role = strtolower($user->getRole());
        $db = Database::getConnection();
        $buildings = self::inventory($db, $user, $buildingId);
        $floors = $buildingId !== null && $buildings ? self::floors($db, $buildingId) : [];

        $title = $role === 'manager' ? 'Tòa nhà được giao' : 'Danh sách tòa nhà';
        if ($buildingId !== null && !$buildings) {
            http_response_code(404);
        }

        $dashboardUrl = AuthMiddleware::dashboardUrl($role);
        $buildingsUrl = Config::url('/manager/buildings/index.php');
        return compact(
            'buildingId', 'buildings', 'floors', 'title', 'dashboardUrl',
            'buildingsUrl',
        );
    }

    // Tài khoản nhận cần đủ ngân hàng, số tài khoản và tên chủ tài khoản.
    public static function hasOwnerBankAccount(array $building): bool
    {
        return !empty($building['bank_id']) && !empty($building['bank_account_no']) && !empty($building['bank_account_name']);
    }

    // Kiểm tra mã BIN và định dạng số tài khoản để hóa đơn có thể tạo VietQR.
    public static function hasOwnerVietQrAccount(array $building): bool
    {
        return self::hasOwnerBankAccount($building)
            && preg_match('/^[0-9]{6}$/D', $building['bank_id']) === 1
            && preg_match('/^[A-Za-z0-9]{4,19}$/D', $building['bank_account_no']) === 1;
    }

    // Admin xem được tất cả tòa. Manager chỉ đọc tòa có manager_id trùng tài khoản hiện tại.
    public static function visible(PDO $db, User $user, ?int $id = null, bool $lock = false): array
    {
        $role = strtolower($user->getRole());
        if (!in_array($role, ['admin', 'manager'], true)) {
            return [];
        }

        $filters = [];
        $params = [];
        if ($role === 'manager') {
            $filters[] = 'b.manager_id = :manager_id';
            $params['manager_id'] = $user->getId();
        }
        if ($id !== null) {
            $filters[] = 'b.id = :id';
            $params['id'] = $id;
        }

        $sql = 'SELECT b.id, b.name, b.address, b.manager_id, b.bank_id, b.bank_account_no, b.bank_account_name,
                u.username AS manager_name
            FROM buildings b LEFT JOIN users u ON u.id = b.manager_id';
        if ($filters) {
            $sql .= ' WHERE ' . implode(' AND ', $filters);
        }
        $statement = $db->prepare($sql . ' ORDER BY b.name, b.id' . ($lock ? ' FOR UPDATE OF b' : ''));
        $statement->execute($params);

        return $statement->fetchAll();
    }

    // Đếm tầng, phòng và trạng thái theo từng tòa từ dữ liệu MySQL.
    public static function inventory(PDO $db, User $user, ?int $id = null): array
    {
        $buildings = self::visible($db, $user, $id);
        if (!$buildings) {
            return [];
        }

        $ids = array_column($buildings, 'id');
        // Mỗi ID tòa cần một dấu ? để MySQL nhận từng giá trị riêng trong mệnh đề IN.
        $bindings = implode(', ', array_fill(0, count($ids), '?'));
        $statement = $db->prepare("SELECT f.building_id,
                COUNT(DISTINCT f.id) AS floor_count, COUNT(r.id) AS room_count,
                COUNT(CASE WHEN r.status = 'AVAILABLE' THEN 1 END) AS available_count,
                COUNT(CASE WHEN r.status = 'OCCUPIED' THEN 1 END) AS occupied_count
            FROM floors f LEFT JOIN rooms r ON r.floor_id = f.id
            WHERE f.building_id IN ($bindings)
            GROUP BY f.building_id");
        $statement->execute($ids);
        // Cột đầu là ID tòa, dùng làm khóa để ghép số liệu với từng tòa trong danh sách.
        $counts = $statement->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
        $empty = ['floor_count' => 0, 'room_count' => 0, 'available_count' => 0, 'occupied_count' => 0];

        foreach ($buildings as $index => $building) {
            $buildingCounts = $counts[$building['id']] ?? $empty;
            $buildings[$index] = $building + $buildingCounts;
        }
        return $buildings;
    }

    // Chọn tòa nhà đang thao tác từ yêu cầu hoặc phiên, trong danh sách tòa đã kiểm tra quyền.
    public static function resolveContext(PDO $db, User $user, ?int $requestedId, bool $hasParam): array
    {
        $buildings = self::visible($db, $user);
        if (!$buildings) {
            return ['buildings' => [], 'building_id' => null, 'building' => null];
        }

        $byId = [];
        foreach ($buildings as $b) {
            $byId[(int) $b['id']] = $b;
        }

        if ($hasParam) {
            if ($requestedId === null || !isset($byId[$requestedId])) {
                return ['buildings' => $buildings, 'building_id' => null, 'building' => null];
            }
            $_SESSION['active_building_id'] = $requestedId;
            return ['buildings' => $buildings, 'building_id' => $requestedId, 'building' => $byId[$requestedId]];
        }

        $sessionId = isset($_SESSION['active_building_id']) ? (int) $_SESSION['active_building_id'] : null;
        if ($sessionId !== null && isset($byId[$sessionId])) {
            return ['buildings' => $buildings, 'building_id' => $sessionId, 'building' => $byId[$sessionId]];
        }

        $first = $buildings[0];
        $firstId = (int) $first['id'];
        $_SESSION['active_building_id'] = $firstId;
        return ['buildings' => $buildings, 'building_id' => $firstId, 'building' => $first];
    }

    // Đọc danh sách tầng để các biểu mẫu và sơ đồ dùng cùng dữ liệu.
    public static function floors(PDO $db, int $buildingId): array
    {
        $statement = $db->prepare('SELECT id, name FROM floors WHERE building_id = :building ORDER BY id');
        $statement->execute(['building' => $buildingId]);
        return $statement->fetchAll();
    }

    // Chỉ đưa tài khoản quản lý còn hoạt động vào lựa chọn phân công.
    public static function activeManagers(PDO $db): array
    {
        return $db->query("SELECT id, username FROM users
            WHERE role = 'manager' AND COALESCE(is_active, 1) = 1 ORDER BY username, id")->fetchAll();
    }

    // Lưu tòa và thay đổi tầng trong cùng giao dịch, kể cả cấu hình nhận tiền.
    public static function save(PDO $db, User $admin, ?int $id, array $building, array $floors, array $newFloors, array $removed): int
    {
        $db->beginTransaction();
        try {
            if ($id !== null && !self::visible($db, $admin, $id, true)) {
                throw new DomainException('Tòa nhà không còn khả dụng.');
            }
            if ($building['manager_id'] !== null) {
                $manager = $db->prepare("SELECT id FROM users
                    WHERE id = :id AND role = 'manager' AND COALESCE(is_active, 1) = 1 FOR UPDATE");
                $manager->execute(['id' => $building['manager_id']]);
                if (!$manager->fetchColumn()) {
                    throw new DomainException('Chọn một Manager đang hoạt động.');
                }
            }

            $building += [
                'bank_id' => null,
                'bank_account_no' => null,
                'bank_account_name' => null,
            ];

            if ($id === null) {
                $insert = $db->prepare('INSERT INTO buildings (name, address, manager_id, bank_id, bank_account_no, bank_account_name)
                    VALUES (:name, :address, :manager_id, :bank_id, :bank_account_no, :bank_account_name)');
                $insert->execute($building);
                $id = (int) $db->lastInsertId();
            } else {
                $update = $db->prepare('UPDATE buildings
                    SET name = :name, address = :address, manager_id = :manager_id,
                        bank_id = :bank_id, bank_account_no = :bank_account_no, bank_account_name = :bank_account_name
                    WHERE id = :id');
                $update->execute($building + ['id' => $id]);

                if (self::hasOwnerVietQrAccount($building)) {
                    $assign = $db->prepare("UPDATE invoices i JOIN rooms r ON r.id = i.room_id
                        SET i.owner_bank_id = ?, i.owner_bank_account_no = ?, i.owner_bank_account_name = ?
                        WHERE r.building_id = ? AND i.uses_owner_bank = 1 AND i.owner_bank_id IS NULL
                            AND i.carried_to_invoice_id IS NULL AND i.status IN ('UNPAID', 'PARTIAL', 'OVERDUE')
                            AND i.total_amount > COALESCE(i.paid_amount, 0)");
                    $assign->execute([$building['bank_id'], $building['bank_account_no'], $building['bank_account_name'], $id]);
                }
            }

            $knownFloors = array_column(self::floors($db, $id), 'name', 'id');
            if (array_diff(array_keys($floors), array_keys($knownFloors)) || array_diff($removed, array_keys($knownFloors))) {
                throw new DomainException('Danh sách tầng đã thay đổi. Mở lại tòa nhà để chỉnh sửa.');
            }

            self::saveFloors($db, $id, $floors, $newFloors, $removed);
            if ($building['manager_id'] !== null) {
                $account = ManagerBankAccountController::current($db, (int) $building['manager_id']);
                if ($account !== null) {
                    ManagerBankAccountController::assignMissingDestinations($db, (int) $building['manager_id'], (int) $account['id'], $id);
                }
            }
            $db->commit();
            return $id;
        } catch (Throwable $failure) {
            $db->rollBack();
            throw $failure;
        }
    }

    // Kiểm tra dữ liệu phòng rồi xóa tòa cùng các tầng khi điều kiện nghiệp vụ cho phép.
    public static function delete(PDO $db, User $admin, int $id): void
    {
        $db->beginTransaction();
        try {
            if (!self::visible($db, $admin, $id, true)) {
                throw new DomainException('Tòa nhà không còn khả dụng.');
            }

            $deleteFloors = $db->prepare('DELETE FROM floors WHERE building_id = :id');
            $deleteFloors->execute(['id' => $id]);
            $deleteBuilding = $db->prepare('DELETE FROM buildings WHERE id = :id');
            $deleteBuilding->execute(['id' => $id]);
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ($failure instanceof PDOException && (int) ($failure->errorInfo[1] ?? 0) === 1451) {
                throw new DomainException('Tòa nhà còn phòng, dịch vụ hoặc hồ sơ cư dân liên quan.', 0, $failure);
            }
            throw $failure;
        }
    }

    // Việc sửa, thêm và xóa tầng bám theo đúng ID tòa nhà đang được chỉnh.
    private static function saveFloors(PDO $db, int $buildingId, array $floors, array $newFloors, array $removed): void
    {
        $hasRooms = $db->prepare('SELECT id FROM rooms WHERE floor_id = :id LIMIT 1 FOR UPDATE');
        $delete = $db->prepare('DELETE FROM floors WHERE id = :id AND building_id = :building');
        foreach ($removed as $id) {
            $hasRooms->execute(['id' => $id]);
            $roomId = $hasRooms->fetchColumn();
            $hasRooms->closeCursor();
            if ($roomId !== false) {
                throw new DomainException('Tầng đang có phòng. Hãy giữ tầng này khi lưu.');
            }
            $delete->execute(['id' => $id, 'building' => $buildingId]);
        }

        $rename = $db->prepare('UPDATE floors SET name = :name WHERE id = :id AND building_id = :building');
        foreach ($floors as $id => $name) {
            if (!in_array((int) $id, $removed, true)) {
                $rename->execute(['name' => $name, 'id' => $id, 'building' => $buildingId]);
            }
        }

        $add = $db->prepare('INSERT INTO floors (building_id, name) VALUES (:building, :name)');
        foreach ($newFloors as $name) {
            $add->execute(['building' => $buildingId, 'name' => $name]);
        }
    }
}
