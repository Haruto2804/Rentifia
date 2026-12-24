<?php

// Nhận dữ liệu hợp đồng, chọn thao tác từ biểu mẫu và giao cho controller xử lý ràng buộc thuê phòng.

namespace App\Controllers\Manager;

use App\Core\Config;
use App\Core\Database;
use App\Core\Form;
use App\Middlewares\AuthMiddleware;
use App\Controllers\Domain\BuildingController;
use App\Controllers\Domain\ContractController as DomainContractController;
use App\Controllers\Domain\RoomController;
use App\Controllers\Domain\TenantController;
use DomainException;
use PDO;
use PDOException;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../../Core/Form.php';
require_once __DIR__ . '/../Domain/ContractController.php';
require_once __DIR__ . '/../Domain/ServiceController.php';
require_once __DIR__ . '/../Domain/ResidenceController.php';

final class ContractController
{
    // Chọn tòa nhà rồi lấy đúng các hợp đồng trong phạm vi của phiên làm việc.
    public static function index(): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $db = Database::getConnection();
        $buildingContext = BuildingController::resolveContext($db, $user, Form::id($_GET['building_id'] ?? null), isset($_GET['building_id']));
        $buildings = $buildingContext['buildings'];
        $buildingId = $buildingContext['building_id'];
        $building = $buildingContext['building'];
        if (isset($_GET['building_id']) && $building === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return null;
        }

        $status = strtoupper(Form::text($_GET, 'status'));
        $status = isset(DomainContractController::STATUSES[$status]) ? $status : '';
        $contracts = $buildingId === null ? [] : DomainContractController::inBuilding($db, $user, $buildingId, $status);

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
    public static function create(): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $db = Database::getConnection();
        $buildingId = Form::id($_GET['building_id'] ?? null);
        $building = $buildingId === null ? null : (BuildingController::visible($db, $user, $buildingId)[0] ?? null);
        if ($building === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return null;
        }

        $rooms = array_values(array_filter(
            RoomController::inBuilding($db, $buildingId),
            static fn (array $r): bool => in_array(strtoupper($r['status'] ?? ''), ['AVAILABLE', 'RESERVED'], true)
        ));
        $tenants = self::selectableTenants($db, $user, $buildingId);
        $buildingServices = array_values(array_filter(
            \App\Controllers\Domain\ServiceController::inBuilding($db, $user, $buildingId, true),
            static fn (array $s): bool => strtoupper($s['calc_type'] ?? '') !== 'METER'
        ));
        $lastMeterByRoom = [];
        $mStmt = $db->prepare('SELECT ur.room_id, ur.electric_new, ur.water_new
            FROM utility_readings ur
            JOIN rooms r ON r.id = ur.room_id
            WHERE r.building_id = :b
            ORDER BY ur.billing_year DESC, ur.billing_month DESC, ur.id DESC');
        $mStmt->execute(['b' => $buildingId]);
        foreach ($mStmt->fetchAll() as $mr) {
            $lastMeterByRoom[(int) $mr['room_id']] ??= [
                'electric' => (int) $mr['electric_new'],
                'water' => (int) $mr['water_new'],
            ];
        }

        $preferredRoom = Form::id($_GET['room_id'] ?? null);
        $roomMap = [];
        foreach ($rooms as $r) {
            $roomMap[(int) $r['id']] = $r;
        }
        $selectedRoomId = $preferredRoom !== null && isset($roomMap[$preferredRoom]) ? $preferredRoom : (int) ($rooms[0]['id'] ?? 0);
        $selectedMeter = $lastMeterByRoom[$selectedRoomId] ?? ['electric' => 0, 'water' => 0];

        $values = [
            'room_id' => $selectedRoomId > 0 ? (string) $selectedRoomId : '',
            'representative_id' => (string) ($tenants[0]['id'] ?? ''),
            'contract_code' => '',
            'start_date' => date('Y-m-d'),
            'end_date' => date('Y-m-d', strtotime('+1 year')),
            'agreed_rent_price' => (string) ($roomMap[$selectedRoomId]['base_price'] ?? ''),
            'deposit_amount' => (string) ($roomMap[$selectedRoomId]['base_price'] ?? ''),
            'initial_electric_index' => (string) $selectedMeter['electric'],
            'initial_water_index' => (string) $selectedMeter['water'],
            'status' => 'ACTIVE',
            'record_deposit' => '1',
            'deposit_method' => 'CASH',
            'deposit_note' => 'Thu tiền cọc khi lập hợp đồng',
        ];
        $errors = [];

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực. Mở lại trang để tiếp tục.';
                return null;
            }
            foreach (array_keys($values) as $field) {
                $values[$field] = Form::text($_POST, $field);
            }
            $values['record_deposit'] = isset($_POST['record_deposit']) ? '1' : '';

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
                    $contractId = DomainContractController::create($db, $user, $buildingId, [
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
                    $selectedServices = $_POST['services'] ?? [];
                    if (is_array($selectedServices)) {
                        foreach ($selectedServices as $sidRaw => $svcInput) {
                            $sid = Form::id($sidRaw);
                            if ($sid !== null && is_array($svcInput) && !empty($svcInput['enabled'])) {
                                $qty = Form::id($svcInput['quantity'] ?? 1) ?? 1;
                                \App\Controllers\Domain\ServiceController::registerForContract($db, $user, $buildingId, $contractId, $sid, $qty);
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
        }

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
    public static function show(): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $db = Database::getConnection();
        $buildingId = Form::id($_GET['building_id'] ?? null);
        $id = Form::id($_GET['id'] ?? null);
        $building = $buildingId === null ? null : (BuildingController::visible($db, $user, $buildingId)[0] ?? null);
        $contract = $building === null || $id === null ? null : (DomainContractController::inBuilding($db, $user, $buildingId, '', $id)[0] ?? null);
        if ($contract === null) {
            http_response_code(404);
            echo 'Không tìm thấy hợp đồng trong phạm vi của bạn.';
            return null;
        }

        $errors = [];
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực. Mở lại trang để tiếp tục.';
                return null;
            }
            $action = Form::text($_POST, 'action');
            try {
                if ($action === 'activate') {
                    DomainContractController::activate($db, $user, $buildingId, $id);
                    $_SESSION['contract_notice'] = 'Đã kích hoạt hợp đồng và chuyển phòng sang Đang thuê.';
                } elseif ($action === 'add_member') {
                    $tenantId = Form::id($_POST['tenant_id'] ?? null);
                    if ($tenantId === null) {
                        throw new DomainException('Chọn hồ sơ cư dân để thêm vào phòng.');
                    }
                    DomainContractController::addMember($db, $user, $buildingId, $id, $tenantId);
                    $_SESSION['contract_notice'] = 'Đã thêm thành viên vào hợp đồng.';
                } elseif ($action === 'remove_member') {
                    $tenantId = Form::id($_POST['tenant_id'] ?? null);
                    if ($tenantId === null) {
                        throw new DomainException('Mã cư dân không hợp lệ.');
                    }
                    DomainContractController::removeMember($db, $user, $buildingId, $id, $tenantId);
                    $_SESSION['contract_notice'] = 'Đã cập nhật rời phòng cho thành viên.';
                } elseif ($action === 'renew') {
                    $newEndDate = Form::text($_POST, 'new_end_date');
                    $newRentPrice = Form::text($_POST, 'new_rent_price');
                    if (!self::isValidDate($newEndDate)) {
                        throw new DomainException('Nhập ngày kết thúc gia hạn hợp lệ (YYYY-MM-DD).');
                    }
                    if ($newRentPrice !== '' && !self::isDecimal($newRentPrice)) {
                        throw new DomainException('Giá thuê mới không hợp lệ.');
                    }
                    DomainContractController::renew($db, $user, $buildingId, $id, $newEndDate, $newRentPrice === '' ? null : $newRentPrice);
                    $_SESSION['contract_notice'] = 'Đã gia hạn hợp đồng.';
                } elseif ($action === 'terminate') {
                    $terminatedAt = Form::text($_POST, 'terminated_at') ?: date('Y-m-d');
                    $deduction = Form::text($_POST, 'deposit_deduction_amount') ?: '0';
                    $note = Form::text($_POST, 'termination_note');
                    if (!self::isValidDate($terminatedAt)) {
                        throw new DomainException('Ngày thanh lý không hợp lệ.');
                    }
                    if (!self::isDecimal($deduction)) {
                        throw new DomainException('Số tiền khấu trừ cọc không hợp lệ.');
                    }
                    DomainContractController::terminate($db, $user, $buildingId, $id, $terminatedAt, $deduction, $note);
                    $archiveMsg = '';
                    if (!empty($_POST['archive_on_terminate'])) {
                        try {
                            TenantController::archive($db, $user, $buildingId, (int) $contract['representative_id']);
                            $archiveMsg = ' Đã lưu trữ hồ sơ người đại diện và khóa tài khoản liên kết.';
                        } catch (DomainException $e) {
                            $archiveMsg = ' (' . $e->getMessage() . ')';
                        }
                    }
                    $_SESSION['contract_notice'] = 'Đã thanh lý hợp đồng và cập nhật trạng thái phòng.' . $archiveMsg;
                } elseif ($action === 'record_deposit') {
                    $amount = Form::text($_POST, 'amount');
                    $method = strtoupper(Form::text($_POST, 'payment_method') ?: 'CASH');
                    $txRef = Form::text($_POST, 'transaction_ref');
                    $note = Form::text($_POST, 'note');
                    if (!self::isDecimal($amount) || (float) $amount <= 0) {
                        throw new DomainException('Số tiền biên nhận cọc phải lớn hơn 0.');
                    }
                    if (!in_array($method, ['CASH', 'BANK_TRANSFER'], true)) {
                        throw new DomainException('Phương thức thanh toán không hợp lệ.');
                    }
                    DomainContractController::recordDeposit($db, $user, $buildingId, $id, [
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
        }

        $members = DomainContractController::members($db, $id);
        $deposits = DomainContractController::deposits($db, $id);
        $contractServices = \App\Controllers\Domain\ServiceController::forContract($db, $id);
        $buildingServices = array_values(array_filter(
            \App\Controllers\Domain\ServiceController::inBuilding($db, $user, $buildingId, true),
            static fn (array $s): bool => strtoupper($s['calc_type'] ?? '') !== 'METER'
        ));
        $vehicles = \App\Controllers\Domain\ResidenceController::vehicles($db, $user, $buildingId, $id);
        $occupantCount = count(DomainContractController::activeOccupantIds($db, $id));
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

    // Dùng quyền theo tòa và mã CSRF khi nhận thao tác thay đổi trạng thái vận hành của phòng.
    public static function roomStatus(): void
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !Form::hasValidToken()) {
            http_response_code(403);
            echo 'Phiên biểu mẫu đã hết hiệu lực.';
            return;
        }
        $db = Database::getConnection();
        $buildingId = Form::id($_POST['building_id'] ?? null);
        $roomId = Form::id($_POST['room_id'] ?? null);
        $target = Form::text($_POST, 'status');
        if ($buildingId === null || $roomId === null) {
            http_response_code(422);
            echo 'Thiếu thông tin phòng.';
            return;
        }
        try {
            DomainContractController::setRoomOperationalStatus($db, $user, $buildingId, $roomId, $target);
            $_SESSION['room_notice'] = 'Đã cập nhật trạng thái phòng.';
            header('Location: ' . Config::url('/manager/rooms/index.php?building_id=' . $buildingId), true, 303);
        } catch (DomainException $e) {
            $_SESSION['room_notice'] = $e->getMessage();
            header('Location: ' . Config::url('/manager/rooms/index.php?building_id=' . $buildingId), true, 303);
        }
    }

    // Dùng danh sách hồ sơ trong phạm vi tòa để làm lựa chọn người đại diện hoặc người ở ghép.
    private static function selectableTenants(PDO $db, \App\Model\User $user, int $buildingId): array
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
}
