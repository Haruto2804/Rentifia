<?php

require_once __DIR__ . '/../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Core/Config.php';
require_once __DIR__ . '/../Core/Form.php';
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/BuildingController.php';
require_once __DIR__ . '/RoomController.php';
require_once __DIR__ . '/ServiceController.php';
require_once __DIR__ . '/TenantController.php';

final class ContractController
{
    // Chọn tòa nhà rồi lấy đúng các hợp đồng trong phạm vi của phiên làm việc.
    public static function index(array $get): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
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

        $status = strtoupper(Form::text($get, 'status'));
        $status = isset(self::STATUSES[$status]) ? $status : '';
        $contracts = $buildingId === null ? [] : self::inBuilding($db, $user, $buildingId, $status);

        $notice = $_SESSION['contract_notice'] ?? '';
        unset($_SESSION['contract_notice']);
        $title = 'Hợp đồng lưu trú';
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        return compact(
            'buildings', 'buildingId', 'building', 'status', 'contracts',
            'notice', 'title', 'dashboardUrl',
        );
    }

    // Xác minh phòng, người đại diện và dữ liệu bàn giao trước khi gửi yêu cầu lập hợp đồng.
    public static function createForm(array $get): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        return self::loadCreateForm($user, $get);
    }

    public static function createContract(array $get, array $post): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        if (!Form::hasValidToken($post)) {
            http_response_code(403);
            echo 'Phiên biểu mẫu đã hết hiệu lực. Mở lại trang để tiếp tục.';
            return null;
        }

        $data = self::loadCreateForm($user, $get);
        if ($data === null) {
            return null;
        }
        $db = Database::getConnection();
        $buildingId = $data['buildingId'];
        $values = $data['values'];

        foreach (array_keys($values) as $field) {
            $values[$field] = Form::text($post, $field);
        }
        $values['record_deposit'] = isset($post['record_deposit']) ? '1' : '';

        $roomId = Form::id($values['room_id']);
        $repId = Form::id($values['representative_id']);
        $errors = self::validateCreate($values, $roomId, $repId);
        if (!$errors) {
            try {
                $depositReceipt = null;
                if ($values['record_deposit'] === '1' && (float) $values['deposit_amount'] > 0) {
                    $depositReceipt = [
                        'amount' => $values['deposit_amount'],
                        'payment_method' => $values['deposit_method'] ?: 'CASH',
                        'note' => $values['deposit_note'],
                    ];
                }
                $contractId = self::create($db, $user, $buildingId, [
                    'room_id' => $roomId,
                    'representative_id' => $repId,
                    'contract_code' => $values['contract_code'],
                    'start_date' => $values['start_date'],
                    'end_date' => $values['end_date'] === '' ? null : $values['end_date'],
                    'agreed_rent_price' => $values['agreed_rent_price'],
                    'deposit_amount' => $values['deposit_amount'],
                    'initial_electric_index' => (int) $values['initial_electric_index'],
                    'initial_water_index' => (int) $values['initial_water_index'],
                    'status' => $values['status'],
                ], $depositReceipt);
                $selectedServices = $post['services'] ?? [];
                if (is_array($selectedServices)) {
                    foreach ($selectedServices as $sidRaw => $svcInput) {
                        $sid = Form::id($sidRaw);
                        if ($sid !== null && is_array($svcInput) && !empty($svcInput['enabled'])) {
                            $qty = Form::id($svcInput['quantity'] ?? 1) ?? 1;
                            ServiceController::registerForContract($db, $user, $buildingId, $contractId, $sid, $qty);
                        }
                    }
                }
                $_SESSION['contract_notice'] = 'Đã lập hợp đồng và đồng bộ trạng thái phòng.';
                header('Location: ' . Config::url('/manager/contracts/show.php?building_id=' . $buildingId . '&id=' . $contractId), true, 303);
                return null;
            } catch (DomainException $e) {
                $errors['details'] = $e->getMessage();
            } catch (PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    $errors['contract_code'] = 'Mã hợp đồng đã tồn tại.';
                } else {
                    throw $e;
                }
            }
        }
        http_response_code(422);
        $data['values'] = $values;
        $data['errors'] = $errors;
        return $data;
    }

    private static function loadCreateForm(User $user, array $get): ?array
    {
        $db = Database::getConnection();
        $buildingId = Form::id($get['building_id'] ?? null);
        $building = $buildingId === null ? null : (BuildingController::visible($db, $user, $buildingId)[0] ?? null);
        if ($building === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return null;
        }

        $rooms = [];
        $roomsById = [];
        // View cần danh sách để dựng dropdown. Controller tra theo ID để tìm phòng đã chọn.
        foreach (RoomController::inBuilding($db, $buildingId) as $room) {
            $status = strtoupper($room['status'] ?? '');
            if (in_array($status, ['AVAILABLE', 'RESERVED'], true)) {
                $rooms[] = $room;
                $roomsById[(int) $room['id']] = $room;
            }
        }
        $tenants = self::selectableTenants($db, $user, $buildingId);
        $buildingServices = self::selectableServices($db, $user, $buildingId);
        $lastMeterByRoom = [];
        $mStmt = $db->prepare('SELECT ur.room_id, ur.electric_new, ur.water_new
            FROM utility_readings ur
            JOIN rooms r ON r.id = ur.room_id
            WHERE r.building_id = :b
            ORDER BY ur.billing_year DESC, ur.billing_month DESC, ur.id DESC');
        $mStmt->execute(['b' => $buildingId]);
        foreach ($mStmt->fetchAll() as $mr) {
            // SQL sắp bản chốt mới nhất trước. Chỉ gán lần đầu gặp mỗi phòng để lấy số bàn giao.
            $lastMeterByRoom[(int) $mr['room_id']] ??= [
                'electric' => (int) $mr['electric_new'],
                'water' => (int) $mr['water_new'],
            ];
        }

        $preferredRoomId = Form::id($get['room_id'] ?? null);
        // Nếu đi từ nút lập hợp đồng ở sơ đồ, ưu tiên phòng được truyền qua URL khi còn chọn được.
        $selectedRoom = $rooms[0] ?? null;
        if ($preferredRoomId !== null && isset($roomsById[$preferredRoomId])) {
            $selectedRoom = $roomsById[$preferredRoomId];
        }
        $selectedRoomId = (int) ($selectedRoom['id'] ?? 0);
        $basePrice = (string) ($selectedRoom['base_price'] ?? '');
        $selectedMeter = $lastMeterByRoom[$selectedRoomId] ?? ['electric' => 0, 'water' => 0];

        $values = [
            'room_id' => $selectedRoomId > 0 ? (string) $selectedRoomId : '',
            'representative_id' => (string) ($tenants[0]['id'] ?? ''),
            'contract_code' => '',
            'start_date' => date('Y-m-d'),
            'end_date' => date('Y-m-d', strtotime('+1 year')),
            'agreed_rent_price' => $basePrice,
            'deposit_amount' => $basePrice,
            'initial_electric_index' => (string) $selectedMeter['electric'],
            'initial_water_index' => (string) $selectedMeter['water'],
            'status' => 'ACTIVE',
            'record_deposit' => '1',
            'deposit_method' => 'CASH',
            'deposit_note' => 'Thu tiền cọc khi lập hợp đồng',
        ];
        $errors = [];

        $listUrl = Config::url('/manager/contracts/index.php?building_id=' . $buildingId);
        $title = 'Lập hợp đồng mới';
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        return compact(
            'buildingId', 'building', 'rooms', 'tenants', 'buildingServices',
            'lastMeterByRoom', 'values', 'errors', 'listUrl', 'title',
            'dashboardUrl',
        );
    }

    // Mở chi tiết hợp đồng và phân biệt kích hoạt, thu cọc, gia hạn, thanh lý hoặc xử lý người ở ghép.
    public static function show(array $get): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        return self::loadDetails($user, $get);
    }

    public static function updateContract(array $get, array $post): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        if (!Form::hasValidToken($post)) {
            http_response_code(403);
            echo 'Phiên biểu mẫu đã hết hiệu lực. Mở lại trang để tiếp tục.';
            return null;
        }

        $data = self::loadDetails($user, $get);
        if ($data === null) {
            return null;
        }
        $db = Database::getConnection();
        $buildingId = $data['buildingId'];
        $id = $data['id'];
        $contract = $data['contract'];
        $errors = $data['errors'];

        $action = Form::text($post, 'action');
        try {
            if ($action === 'activate') {
                self::activate($db, $user, $buildingId, $id);
                $_SESSION['contract_notice'] = 'Đã kích hoạt hợp đồng và chuyển phòng sang Đang thuê.';
            } elseif ($action === 'add_member') {
                $tenantId = Form::id($post['tenant_id'] ?? null);
                if ($tenantId === null) {
                    throw new DomainException('Chọn hồ sơ cư dân để thêm vào phòng.');
                }
                self::addMember($db, $user, $buildingId, $id, $tenantId);
                $_SESSION['contract_notice'] = 'Đã thêm thành viên vào hợp đồng.';
            } elseif ($action === 'remove_member') {
                $tenantId = Form::id($post['tenant_id'] ?? null);
                if ($tenantId === null) {
                    throw new DomainException('Mã cư dân không hợp lệ.');
                }
                self::removeMember($db, $user, $buildingId, $id, $tenantId);
                $_SESSION['contract_notice'] = 'Đã cập nhật rời phòng cho thành viên.';
            } elseif ($action === 'renew') {
                $newEndDate = Form::text($post, 'new_end_date');
                $newRentPrice = Form::text($post, 'new_rent_price');
                if (!self::isValidDate($newEndDate)) {
                    throw new DomainException('Nhập ngày kết thúc gia hạn hợp lệ (YYYY-MM-DD).');
                }
                if ($newRentPrice !== '' && !self::isDecimal($newRentPrice)) {
                    throw new DomainException('Giá thuê mới không hợp lệ.');
                }
                self::renew($db, $user, $buildingId, $id, $newEndDate, $newRentPrice === '' ? null : $newRentPrice);
                $_SESSION['contract_notice'] = 'Đã gia hạn hợp đồng.';
            } elseif ($action === 'terminate') {
                $terminatedAt = Form::text($post, 'terminated_at') ?: date('Y-m-d');
                $deduction = Form::text($post, 'deposit_deduction_amount') ?: '0';
                $note = Form::text($post, 'termination_note');
                if (!self::isValidDate($terminatedAt)) {
                    throw new DomainException('Ngày thanh lý không hợp lệ.');
                }
                if (!self::isDecimal($deduction)) {
                    throw new DomainException('Số tiền khấu trừ cọc không hợp lệ.');
                }
                self::terminate($db, $user, $buildingId, $id, $terminatedAt, $deduction, $note);
                $archiveMsg = '';
                if (!empty($post['archive_on_terminate'])) {
                    try {
                        TenantController::archive($db, $user, $buildingId, (int) $contract['representative_id']);
                        $archiveMsg = ' Đã lưu trữ hồ sơ người đại diện và khóa tài khoản liên kết.';
                    } catch (DomainException $e) {
                        $archiveMsg = ' (' . $e->getMessage() . ')';
                    }
                }
                $_SESSION['contract_notice'] = 'Đã thanh lý hợp đồng và cập nhật trạng thái phòng.' . $archiveMsg;
            } elseif ($action === 'record_deposit') {
                $amount = Form::text($post, 'amount');
                $method = strtoupper(Form::text($post, 'payment_method') ?: 'CASH');
                $txRef = Form::text($post, 'transaction_ref');
                $note = Form::text($post, 'note');
                if (!self::isDecimal($amount) || (float) $amount <= 0) {
                    throw new DomainException('Số tiền biên nhận cọc phải lớn hơn 0.');
                }
                if (!in_array($method, ['CASH', 'BANK_TRANSFER'], true)) {
                    throw new DomainException('Phương thức thanh toán không hợp lệ.');
                }
                self::recordDeposit($db, $user, $buildingId, $id, [
                    'amount' => $amount,
                    'payment_method' => $method,
                    'transaction_ref' => $txRef,
                    'note' => $note,
                ]);
                $_SESSION['contract_notice'] = 'Đã lưu biên nhận cọc hợp đồng.';
            } else {
                throw new DomainException('Thao tác không hợp lệ.');
            }

            header('Location: ' . Config::url('/manager/contracts/show.php?building_id=' . $buildingId . '&id=' . $id), true, 303);
            return null;
        } catch (DomainException $e) {
            $errors[] = $e->getMessage();
            http_response_code(422);
        }
        $data['errors'] = $errors;
        return $data;
    }

    private static function loadDetails(User $user, array $get): ?array
    {
        $db = Database::getConnection();
        $buildingId = Form::id($get['building_id'] ?? null);
        $id = Form::id($get['id'] ?? null);
        $building = $buildingId === null ? null : (BuildingController::visible($db, $user, $buildingId)[0] ?? null);
        $contract = $building === null || $id === null ? null : (self::inBuilding($db, $user, $buildingId, '', $id)[0] ?? null);
        if ($contract === null) {
            http_response_code(404);
            echo 'Không tìm thấy hợp đồng trong phạm vi của bạn.';
            return null;
        }

        $errors = [];

        $members = self::members($db, $id);
        $deposits = self::deposits($db, $id);
        $contractServices = ServiceController::forContract($db, $id);
        $buildingServices = self::selectableServices($db, $user, $buildingId);
        $occupantCount = count(self::activeOccupantIds($db, $id));
        $selectableTenants = self::selectableTenants($db, $user, $buildingId);
        $notice = $_SESSION['contract_notice'] ?? '';
        unset($_SESSION['contract_notice']);
        $listUrl = Config::url('/manager/contracts/index.php?building_id=' . $buildingId);
        $title = 'Hợp đồng ' . ($contract['contract_code'] ?? '#' . $id);
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        return compact(
            'buildingId', 'id', 'contract', 'errors', 'members',
            'deposits', 'contractServices', 'buildingServices', 'occupantCount', 'selectableTenants',
            'notice', 'listUrl', 'title', 'dashboardUrl',
        );
    }

    // Điện và nước tính từ công tơ. Biểu mẫu chỉ cho đăng ký các dịch vụ còn lại.
    private static function selectableServices(PDO $db, User $user, int $buildingId): array
    {
        $services = [];
        foreach (ServiceController::inBuilding($db, $user, $buildingId, true) as $service) {
            if (strtoupper($service['calc_type'] ?? '') !== 'METER') {
                $services[] = $service;
            }
        }
        return $services;
    }

    // Dùng danh sách hồ sơ trong phạm vi tòa để làm lựa chọn người đại diện hoặc người ở ghép.
    private static function selectableTenants(PDO $db, User $user, int $buildingId): array
    {
        if (strtolower($user->getRole()) === 'admin') {
            return $db->query('SELECT id, full_name, cccd, phone FROM tenants ORDER BY full_name, id')->fetchAll();
        }
        return TenantController::inBuilding($db, $user, $buildingId);
    }

    // Trả lỗi biểu mẫu theo trường trước khi controller kiểm tra lại quy tắc nghiệp vụ với MySQL.
    private static function validateCreate(array $values, ?int $roomId, ?int $repId): array
    {
        $errors = [];
        if ($roomId === null) {
            $errors['room_id'] = 'Chọn phòng hợp lệ.';
        }
        if ($repId === null) {
            $errors['representative_id'] = 'Chọn người đại diện hợp đồng.';
        }
        if (mb_strlen($values['contract_code'], 'UTF-8') > 50) {
            $errors['contract_code'] = 'Mã hợp đồng tối đa 50 ký tự.';
        }
        if (!self::isValidDate($values['start_date'])) {
            $errors['start_date'] = 'Nhập ngày bắt đầu hợp lệ (YYYY-MM-DD).';
        }
        if ($values['end_date'] !== '' && (!self::isValidDate($values['end_date']) || $values['end_date'] < $values['start_date'])) {
            $errors['end_date'] = 'Ngày kết thúc phải sau hoặc bằng ngày bắt đầu.';
        }
        if (!self::isDecimal($values['agreed_rent_price']) || (float) $values['agreed_rent_price'] <= 0) {
            $errors['agreed_rent_price'] = 'Giá thuê thỏa thuận phải lớn hơn 0.';
        }
        if (!self::isDecimal($values['deposit_amount'])) {
            $errors['deposit_amount'] = 'Tiền cọc phải là số không âm.';
        }
        if (!ctype_digit($values['initial_electric_index']) || !ctype_digit($values['initial_water_index'])) {
            $errors['details'] = 'Chỉ số điện/nước bàn giao phải là số nguyên không âm.';
        }
        return $errors;
    }

    // Đối chiếu chuỗi ngày sau khi phân tích để loại các ngày bị tự điều chỉnh sang tháng khác.
    private static function isValidDate(string $value): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
            return false;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $value));
        return checkdate($m, $d, $y);
    }

    // Kiểm tra định dạng tiền trước khi dữ liệu đi vào cột DECIMAL.
    private static function isDecimal(string $value): bool
    {
        return (bool) preg_match('/^[0-9]{1,16}(?:\.[0-9]{1,2})?$/D', $value);
    }

    // Dùng ID tài khoản hiện tại để tra hợp đồng người thuê có quyền thấy.
    public static function tenantContracts(): ?array
    {
        $user = AuthMiddleware::requireRole('tenant');
        $db = Database::getConnection();
        $contracts = self::forAccount($db, (int) $user->getId());
        $title = 'Hợp đồng lưu trú của tôi';
        $dashboardUrl = AuthMiddleware::dashboardUrl('tenant');
        return compact(
            'contracts', 'title', 'dashboardUrl',
        );
    }

    public const STATUSES = [
        'ACTIVE' => 'Đang hiệu lực',
        'DRAFT' => 'Nháp / Đặt cọc',
        'TERMINATED' => 'Đã thanh lý',
        'EXPIRED' => 'Hết hạn',
        'CANCELLED' => 'Đã hủy',
    ];

    // Kiểm tra quyền tòa nhà trước khi ghép thông tin hợp đồng với phòng và người đại diện.
    public static function inBuilding(PDO $db, User $user, int $buildingId, string $status = '', ?int $id = null, bool $lock = false): array
    {
        if (!BuildingController::visible($db, $user, $buildingId)) {
            return [];
        }

        $conditions = ['r.building_id = :building'];
        $params = ['building' => $buildingId];
        if ($status !== '') {
            $conditions[] = 'UPPER(c.status) = :status';
            $params['status'] = strtoupper($status);
        }
        if ($id !== null) {
            $conditions[] = 'c.id = :id';
            $params['id'] = $id;
        }

        $sql = 'SELECT c.*, r.room_code, r.status AS room_status, r.max_occupants, r.building_id,
                f.name AS floor_name, t.full_name AS representative_name, t.cccd AS representative_cccd
            FROM contracts c
            JOIN rooms r ON r.id = c.room_id
            JOIN floors f ON f.id = r.floor_id
            JOIN tenants t ON t.id = c.representative_id
            WHERE ' . implode(' AND ', $conditions) . '
            ORDER BY c.id DESC' . ($lock ? ' FOR UPDATE OF c' : '');

        $statement = $db->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll();
    }

    // Khách thuê xem các hợp đồng mình đại diện hoặc còn tham gia với vai trò thành viên.
    public static function forAccount(PDO $db, int $userId): array
    {
        $statement = $db->prepare("SELECT DISTINCT c.*, r.room_code, b.name AS building_name, f.name AS floor_name,
                rep.full_name AS representative_name
            FROM tenants self_t
            JOIN contracts c ON c.representative_id = self_t.id
                OR EXISTS (
                    SELECT 1 FROM contract_members cm
                    WHERE cm.contract_id = c.id AND cm.tenant_id = self_t.id AND COALESCE(cm.is_active, 1) = 1
                )
            JOIN rooms r ON r.id = c.room_id
            JOIN floors f ON f.id = r.floor_id
            JOIN buildings b ON b.id = f.building_id
            JOIN tenants rep ON rep.id = c.representative_id
            WHERE self_t.user_id = :user_id
            ORDER BY c.id DESC");
        $statement->execute(['user_id' => $userId]);
        return $statement->fetchAll();
    }

    // Tra lịch sử người ở ghép từ contract_members để biết ngày vào và ngày rời.
    public static function members(PDO $db, int $contractId): array
    {
        $statement = $db->prepare('SELECT cm.id, cm.contract_id, cm.tenant_id, cm.is_active, cm.joined_at, cm.left_at,
                t.full_name, t.cccd, t.phone, t.email,
                (t.id = c.representative_id) AS is_representative
            FROM contract_members cm
            JOIN contracts c ON c.id = cm.contract_id
            JOIN tenants t ON t.id = cm.tenant_id
            WHERE cm.contract_id = :contract_id
            ORDER BY is_representative DESC, cm.is_active DESC, t.full_name, t.id');
        $statement->execute(['contract_id' => $contractId]);
        return $statement->fetchAll();
    }

    // Đọc phiếu cọc riêng với phiếu thu hóa đơn.
    public static function deposits(PDO $db, int $contractId): array
    {
        $statement = $db->prepare('SELECT d.*, u.username AS confirmer_name
            FROM contract_deposits d
            LEFT JOIN users u ON u.id = d.confirmed_by
            WHERE d.contract_id = :contract_id
            ORDER BY d.paid_at DESC, d.id DESC');
        $statement->execute(['contract_id' => $contractId]);
        return $statement->fetchAll();
    }

    // Lấy ID người ở hiện tại để kiểm tra sức chứa và tính dịch vụ theo đầu người.
    public static function activeOccupantIds(PDO $db, int $contractId): array
    {
        $statement = $db->prepare("SELECT c.representative_id AS tenant_id FROM contracts c WHERE c.id = ?
            UNION
            SELECT cm.tenant_id FROM contract_members cm WHERE cm.contract_id = ? AND COALESCE(cm.is_active, 1) = 1");
        $statement->execute([$contractId, $contractId]);
        return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    // Khóa phòng, kiểm tra chồng lấn, ghi hợp đồng và cập nhật trạng thái phòng.
    public static function create(PDO $db, User $user, int $buildingId, array $data, ?array $depositReceipt = null): int
    {
        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }

            $room = RoomController::inBuilding($db, $buildingId, null, '', (int) $data['room_id'], true)[0] ?? null;
            if ($room === null) {
                throw new DomainException('Không tìm thấy phòng trong tòa nhà.');
            }
            if (strtoupper($room['status'] ?? '') === 'MAINTENANCE') {
                throw new DomainException('Phòng đang bảo trì, không thể lập hợp đồng.');
            }

            // Dùng hồ sơ hợp lệ và kiểm tra thời gian có bị trùng hợp đồng đã có ở cùng phòng.
            self::assertTenantAllowed($db, $user, $buildingId, (int) $data['representative_id']);
            self::assertNoOverlap($db, (int) $data['room_id'], $data['start_date'], $data['end_date'], null);

            $status = strtoupper($data['status'] ?? 'ACTIVE');
            if (!in_array($status, ['ACTIVE', 'DRAFT'], true)) {
                throw new DomainException('Trạng thái khởi tạo hợp đồng chỉ hỗ trợ ACTIVE hoặc DRAFT.');
            }

            $code = trim((string) ($data['contract_code'] ?? ''));
            // Người dùng có thể tự nhập mã. Form bỏ trống thì tạo mã tự động theo ngày.
            if ($code === '') {
                $code = 'HD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
            }

            $insert = $db->prepare('INSERT INTO contracts (
                    contract_code, room_id, representative_id, start_date, end_date,
                    agreed_rent_price, deposit_amount, initial_electric_index, initial_water_index, status
                ) VALUES (
                    :contract_code, :room_id, :representative_id, :start_date, :end_date,
                    :agreed_rent_price, :deposit_amount, :initial_electric_index, :initial_water_index, :status
                )');
            $insert->execute([
                'contract_code' => $code,
                'room_id' => (int) $data['room_id'],
                'representative_id' => (int) $data['representative_id'],
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'agreed_rent_price' => $data['agreed_rent_price'],
                'deposit_amount' => $data['deposit_amount'],
                'initial_electric_index' => (int) $data['initial_electric_index'],
                'initial_water_index' => (int) $data['initial_water_index'],
                'status' => $status,
            ]);
            $contractId = (int) $db->lastInsertId();

            // Người đại diện cũng là thành viên cư trú và được tính trong sức chứa phòng.
            $member = $db->prepare('INSERT INTO contract_members (contract_id, tenant_id, joined_at, is_active)
                VALUES (:contract_id, :tenant_id, :joined_at, 1)
                ON DUPLICATE KEY UPDATE is_active = 1, joined_at = VALUES(joined_at), left_at = NULL');
            $member->execute([
                'contract_id' => $contractId,
                'tenant_id' => (int) $data['representative_id'],
                'joined_at' => $data['start_date'],
            ]);

            // Mức cọc thỏa thuận đã lưu. Chỉ tạo thêm biên nhận khi thực tế có thu cọc.
            if ($depositReceipt !== null && (float) ($depositReceipt['amount'] ?? 0) > 0) {
                self::insertDepositReceipt($db, $contractId, (int) $user->getId(), $depositReceipt);
            }

            // Đồng bộ trạng thái phòng trong giao dịch đang lưu hợp đồng và thành viên.
            self::syncRoomStatus($db, (int) $data['room_id']);
            $db->commit();
            return $contractId;
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Chỉ ghi cọc sau khi đã khóa hợp đồng trong phạm vi tòa nhà được phép.
    public static function recordDeposit(PDO $db, User $user, int $buildingId, int $contractId, array $receipt): void
    {
        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $contract = self::inBuilding($db, $user, $buildingId, '', $contractId, true)[0] ?? null;
            if ($contract === null || in_array(strtoupper($contract['status'] ?? ''), ['TERMINATED', 'CANCELLED'], true)) {
                throw new DomainException('Hợp đồng không hợp lệ để ghi biên nhận cọc.');
            }
            self::insertDepositReceipt($db, $contractId, (int) $user->getId(), $receipt);
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Chuyển hợp đồng sang hiệu lực và đồng bộ phòng khi các điều kiện đã thỏa.
    public static function activate(PDO $db, User $user, int $buildingId, int $contractId): void
    {
        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $contract = self::inBuilding($db, $user, $buildingId, '', $contractId, true)[0] ?? null;
            if ($contract === null) {
                throw new DomainException('Không tìm thấy hợp đồng.');
            }
            if (strtoupper($contract['status'] ?? '') !== 'DRAFT') {
                throw new DomainException('Chỉ hợp đồng nháp mới có thể kích hoạt.');
            }
            $roomId = (int) $contract['room_id'];
            RoomController::inBuilding($db, $buildingId, null, '', $roomId, true);
            self::assertNoOverlap($db, $roomId, $contract['start_date'], $contract['end_date'], $contractId);

            $statement = $db->prepare("UPDATE contracts SET status = 'ACTIVE' WHERE id = :id");
            $statement->execute(['id' => $contractId]);
            self::syncRoomStatus($db, $roomId);
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Khóa hợp đồng để hai yêu cầu thêm người không dùng cùng số chỗ trống.
    public static function addMember(PDO $db, User $user, int $buildingId, int $contractId, int $tenantId): void
    {
        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $contract = self::inBuilding($db, $user, $buildingId, '', $contractId, true)[0] ?? null;
            if ($contract === null || strtoupper($contract['status'] ?? '') !== 'ACTIVE') {
                throw new DomainException('Chỉ thêm người ở ghép vào hợp đồng đang hiệu lực.');
            }
            $room = RoomController::inBuilding($db, $buildingId, null, '', (int) $contract['room_id'], true)[0] ?? null;
            if ($room === null) {
                throw new DomainException('Không tìm thấy phòng của hợp đồng.');
            }

            self::assertTenantAllowed($db, $user, $buildingId, $tenantId);
            $occupants = self::activeOccupantIds($db, $contractId);
            if (in_array($tenantId, $occupants, true)) {
                throw new DomainException('Cư dân này đã là thành viên trong hợp đồng.');
            }
            if (count($occupants) >= (int) $room['max_occupants']) {
                throw new DomainException('Phòng đã đủ sức chứa tối đa (' . (int) $room['max_occupants'] . ' người).');
            }

            $statement = $db->prepare('INSERT INTO contract_members (contract_id, tenant_id, joined_at, is_active)
                VALUES (:contract_id, :tenant_id, CURRENT_DATE, 1)
                ON DUPLICATE KEY UPDATE is_active = 1, joined_at = COALESCE(joined_at, CURRENT_DATE), left_at = NULL');
            $statement->execute(['contract_id' => $contractId, 'tenant_id' => $tenantId]);
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Cập nhật thành viên đã rời để vẫn giữ lịch sử cư trú.
    public static function removeMember(PDO $db, User $user, int $buildingId, int $contractId, int $tenantId): void
    {
        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $contract = self::inBuilding($db, $user, $buildingId, '', $contractId, true)[0] ?? null;
            if ($contract === null) {
                throw new DomainException('Không tìm thấy hợp đồng.');
            }
            if ((int) $contract['representative_id'] === $tenantId) {
                throw new DomainException('Không thể xóa người đại diện khỏi hợp đồng.');
            }

            $statement = $db->prepare('UPDATE contract_members SET is_active = 0, left_at = CURRENT_DATE
                WHERE contract_id = :contract_id AND tenant_id = :tenant_id AND COALESCE(is_active, 1) = 1');
            $statement->execute(['contract_id' => $contractId, 'tenant_id' => $tenantId]);
            if ($statement->rowCount() === 0) {
                throw new DomainException('Thành viên không còn hoạt động trong hợp đồng.');
            }
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Kiểm tra ngày và trùng lịch phòng trước khi gia hạn hợp đồng.
    public static function renew(PDO $db, User $user, int $buildingId, int $contractId, string $newEndDate, ?string $newRentPrice = null): void
    {
        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $contract = self::inBuilding($db, $user, $buildingId, '', $contractId, true)[0] ?? null;
            if ($contract === null || strtoupper($contract['status'] ?? '') !== 'ACTIVE') {
                throw new DomainException('Chỉ có thể gia hạn hợp đồng đang hiệu lực.');
            }
            if ($contract['start_date'] !== null && $newEndDate <= $contract['start_date']) {
                throw new DomainException('Ngày kết thúc mới phải sau ngày bắt đầu.');
            }
            if ($contract['end_date'] !== null && $newEndDate <= $contract['end_date']) {
                throw new DomainException('Ngày kết thúc gia hạn phải sau ngày hết hạn hiện tại.');
            }

            $roomId = (int) $contract['room_id'];
            RoomController::inBuilding($db, $buildingId, null, '', $roomId, true);
            self::assertNoOverlap($db, $roomId, $contract['start_date'], $newEndDate, $contractId);

            $statement = $db->prepare('UPDATE contracts
                SET end_date = :end_date, agreed_rent_price = COALESCE(:rent_price, agreed_rent_price)
                WHERE id = :id');
            $statement->execute([
                'end_date' => $newEndDate,
                'rent_price' => $newRentPrice,
                'id' => $contractId,
            ]);
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Lưu kết quả thanh lý, hoàn hoặc khấu trừ cọc và đồng bộ trạng thái phòng.
    public static function terminate(
        PDO $db,
        User $user,
        int $buildingId,
        int $contractId,
        string $terminatedAt,
        string $deductionAmount = '0.00',
        string $note = ''
    ): void {
        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $contract = self::inBuilding($db, $user, $buildingId, '', $contractId, true)[0] ?? null;
            if ($contract === null || !in_array(strtoupper($contract['status'] ?? ''), ['ACTIVE', 'DRAFT'], true)) {
                throw new DomainException('Hợp đồng không ở trạng thái có thể thanh lý.');
            }

            $roomId = (int) $contract['room_id'];
            RoomController::inBuilding($db, $buildingId, null, '', $roomId, true);

            $deposit = (float) ($contract['deposit_amount'] ?? 0);
            $deduction = max(0.0, (float) $deductionAmount);
            if ($deduction > $deposit) {
                throw new DomainException('Số tiền khấu trừ cọc không được vượt quá tiền cọc (' . number_format($deposit, 0, ',', '.') . ' đ).');
            }
            $refund = number_format(max(0.0, $deposit - $deduction), 2, '.', '');
            $deductionFormatted = number_format($deduction, 2, '.', '');

            $update = $db->prepare("UPDATE contracts
                SET status = 'TERMINATED', terminated_at = :terminated_at, termination_note = :note,
                    deposit_deduction_amount = :deduction, deposit_refund_amount = :refund
                WHERE id = :id");
            $update->execute([
                'terminated_at' => $terminatedAt,
                'note' => $note === '' ? null : $note,
                'deduction' => $deductionFormatted,
                'refund' => $refund,
                'id' => $contractId,
            ]);

            $deactivate = $db->prepare('UPDATE contract_members SET is_active = 0, left_at = COALESCE(left_at, :left_at)
                WHERE contract_id = :contract_id AND COALESCE(is_active, 1) = 1');
            $deactivate->execute(['left_at' => $terminatedAt, 'contract_id' => $contractId]);

            self::syncRoomStatus($db, $roomId);
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Kiểm tra các trạng thái vận hành được đổi khi phòng có ràng buộc hợp đồng.
    public static function setRoomOperationalStatus(PDO $db, User $user, int $buildingId, int $roomId, string $targetStatus): void
    {
        $target = strtoupper($targetStatus);
        if (!in_array($target, ['AVAILABLE', 'MAINTENANCE'], true)) {
            throw new DomainException('Chỉ chuyển thủ công giữa Trống và Bảo trì.');
        }

        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $room = RoomController::inBuilding($db, $buildingId, null, '', $roomId, true)[0] ?? null;
            if ($room === null) {
                throw new DomainException('Không tìm thấy phòng trong tòa nhà.');
            }

            $check = $db->prepare("SELECT id FROM contracts WHERE room_id = :room_id AND status IN ('ACTIVE', 'DRAFT') LIMIT 1 FOR UPDATE");
            $check->execute(['room_id' => $roomId]);
            if ($check->fetchColumn() !== false) {
                throw new DomainException('Phòng đang có hợp đồng hiệu lực hoặc đặt cọc, không thể đổi trạng thái thủ công.');
            }

            $statement = $db->prepare('UPDATE rooms SET status = :status WHERE id = :id');
            $statement->execute(['status' => $target, 'id' => $roomId]);
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Suy ra trạng thái phòng từ hợp đồng còn hiệu lực hoặc đang đặt cọc.
    private static function syncRoomStatus(PDO $db, int $roomId): void
    {
        $statement = $db->prepare("SELECT status FROM contracts WHERE room_id = :room_id AND status IN ('ACTIVE', 'DRAFT') FOR UPDATE");
        $statement->execute(['room_id' => $roomId]);
        $statuses = array_map('strtoupper', $statement->fetchAll(PDO::FETCH_COLUMN));

        $nextRoomStatus = 'AVAILABLE';
        if (in_array('ACTIVE', $statuses, true)) {
            $nextRoomStatus = 'OCCUPIED';
        } elseif (in_array('DRAFT', $statuses, true)) {
            $nextRoomStatus = 'RESERVED';
        }

        $update = $db->prepare("UPDATE rooms SET status = :next WHERE id = :id AND (UPPER(status) <> 'MAINTENANCE' OR :next_check <> 'AVAILABLE')");
        $update->execute(['next' => $nextRoomStatus, 'id' => $roomId, 'next_check' => $nextRoomStatus]);
    }

    // Từ chối các khoảng thuê giao nhau với hợp đồng của cùng phòng.
    private static function assertNoOverlap(PDO $db, int $roomId, ?string $startDate, ?string $endDate, ?int $excludeContractId): void
    {
        $sql = "SELECT id FROM contracts
            WHERE room_id = :room_id
              AND status IN ('ACTIVE', 'DRAFT')
              AND id <> :exclude_id
              AND (:end_a IS NULL OR start_date IS NULL OR start_date <= :end_b)
              AND (end_date IS NULL OR :start_a IS NULL OR end_date >= :start_b)
            LIMIT 1 FOR UPDATE";
        $statement = $db->prepare($sql);
        $statement->execute([
            'room_id' => $roomId,
            'exclude_id' => $excludeContractId ?? 0,
            'end_a' => $endDate,
            'end_b' => $endDate,
            'start_a' => $startDate,
            'start_b' => $startDate,
        ]);
        if ($statement->fetchColumn() !== false) {
            throw new DomainException('Khoảng thời gian hợp đồng bị chồng lấn với hợp đồng khác của phòng này.');
        }
    }

    // Dùng phạm vi tài khoản để xác minh hồ sơ được chọn cho hợp đồng.
    private static function assertTenantAllowed(PDO $db, User $user, int $buildingId, int $tenantId): void
    {
        if (strtolower($user->getRole()) === 'admin') {
            $statement = $db->prepare('SELECT id FROM tenants WHERE id = :id FOR UPDATE');
            $statement->execute(['id' => $tenantId]);
            if (!$statement->fetchColumn()) {
                throw new DomainException('Không tìm thấy hồ sơ cư dân.');
            }
            return;
        }
        if (!TenantController::inBuilding($db, $user, $buildingId, $tenantId)) {
            throw new DomainException('Hồ sơ cư dân không thuộc tòa nhà đang quản lý hoặc đang cư trú nơi khác.');
        }
    }

    // Ghi số tiền, phương thức, ghi chú và người xác nhận tiền cọc.
    private static function insertDepositReceipt(PDO $db, int $contractId, int $confirmerId, array $receipt): void
    {
        $code = trim((string) ($receipt['receipt_code'] ?? ''));
        if ($code === '') {
            $code = 'COC-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
        }
        $statement = $db->prepare('INSERT INTO contract_deposits (
                contract_id, receipt_code, amount, payment_method, transaction_ref, confirmed_by, paid_at, note
            ) VALUES (
                :contract_id, :receipt_code, :amount, :payment_method, :transaction_ref, :confirmed_by, NOW(), :note
            )');
        $statement->execute([
            'contract_id' => $contractId,
            'receipt_code' => $code,
            'amount' => $receipt['amount'],
            'payment_method' => strtoupper($receipt['payment_method'] ?? 'CASH'),
            'transaction_ref' => ($receipt['transaction_ref'] ?? '') === '' ? null : $receipt['transaction_ref'],
            'confirmed_by' => $confirmerId,
            'note' => ($receipt['note'] ?? '') === '' ? null : $receipt['note'],
        ]);
    }
}
