<?php

// Kiểm thử luồng tòa nhà, cư trú, điện nước, hóa đơn và thu tiền trên cơ sở dữ liệu mẫu.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../../Core/Database.php';
require_once __DIR__ . '/../../Controllers/Admin/UserController.php';
require_once __DIR__ . '/../../Controllers/Domain/BuildingController.php';
require_once __DIR__ . '/../../Controllers/Domain/RoomController.php';
require_once __DIR__ . '/../../Controllers/Domain/TenantController.php';
require_once __DIR__ . '/../../Controllers/Domain/ContractController.php';
require_once __DIR__ . '/../../Controllers/Domain/ServiceController.php';
require_once __DIR__ . '/../../Controllers/Domain/ResidenceController.php';
require_once __DIR__ . '/../../Controllers/Domain/UtilityReadingController.php';
require_once __DIR__ . '/../../Controllers/Domain/InvoiceController.php';
require_once __DIR__ . '/../../Controllers/Domain/PaymentController.php';
require_once __DIR__ . '/../../Controllers/Domain/RemittanceController.php';
require_once __DIR__ . '/../../Controllers/Domain/FeedbackController.php';
require_once __DIR__ . '/../../Controllers/Domain/ReportController.php';

use App\Controllers\Admin\UserController;
use App\Core\Database;
use App\Controllers\Domain\BuildingController;
use App\Controllers\Domain\ContractController;
use App\Controllers\Domain\FeedbackController;
use App\Controllers\Domain\InvoiceController;
use App\Controllers\Domain\PaymentController;
use App\Controllers\Domain\RemittanceController;
use App\Controllers\Domain\ReportController;
use App\Controllers\Domain\ResidenceController;
use App\Controllers\Domain\RoomController;
use App\Controllers\Domain\ServiceController;
use App\Controllers\Domain\TenantController;
use App\Controllers\Domain\UtilityReadingController;

$db = Database::getConnection();
// Ngày vào ở ghép do MySQL ghi. Cố định đồng hồ chỉ cho kết nối kiểm thử theo ngày dùng để tra R2.
$db->exec("SET timestamp = UNIX_TIMESTAMP('2026-12-06 12:00:00')");
$uc = new UserController();
$admin = $uc->findByUsername('demo_admin');
$mgrA = $uc->findByUsername('demo_manager_a');
$mgrB = $uc->findByUsername('demo_manager_b');
$tenA = $uc->findByUsername('demo_tenant_link');
$tenB = $uc->findByUsername('demo_tenant_b');
assert($admin && $mgrA && $mgrB && $tenA && $tenB, 'Missing demo accounts');

// 1. Admin tạo tòa, tầng và cấu hình tài khoản VietQR.
$buildingId = BuildingController::save($db, $admin, null, [
    'name' => 'Tòa nhà E2E Tuần 6',
    'address' => '123 Nguyễn Văn Cừ, Q5',
    'manager_id' => $mgrA->getId(),
    'bank_id' => '970415',
    'bank_account_no' => '113366668888',
    'bank_account_name' => 'NGUYEN VAN CHU',
], [], ['Tầng 1', 'Tầng 2'], []);
$floors = BuildingController::floors($db, $buildingId);
assert(count($floors) === 2);

// 2. Manager A tạo phòng và cư dân. Admin gắn tài khoản thử vào hồ sơ.
RoomController::save($db, $mgrA, $buildingId, null, [
    'floor_id' => (int) $floors[0]['id'],
    'room_code' => 'W6-101',
    'base_price' => '3000000.00',
    'max_occupants' => 2,
]);
$room = RoomController::inBuilding($db, $buildingId)[0];
$roomId = (int) $room['id'];

$t1 = TenantController::saveForManager($db, $mgrA, $buildingId, null, [
    'full_name' => 'Cư dân E2E A',
    'cccd' => '099988887771',
    'phone' => '0909887771',
    'email' => 'e2e_a@rentifia.example',
    'hometown' => 'TP.HCM',
], []);
TenantController::linkAccount($db, $t1['id'], (int) $tenA->getId());
$tenantAId = (int) $t1['id'];
$tExtra = TenantController::saveForManager($db, $mgrA, $buildingId, null, [
    'full_name' => 'Cư dân thứ 3',
    'cccd' => '099988887773',
    'phone' => '0909887773',
    'email' => null,
    'hometown' => 'Cần Thơ',
], []);
$guestMate = TenantController::saveForManager($db, $mgrA, $buildingId, null, [
    'full_name' => 'Người ở ghép E2E',
    'cccd' => '099988887772',
    'phone' => '0909887772',
    'email' => null,
    'hometown' => 'Long An',
], []);

// 3. Manager A lập hợp đồng hiệu lực cho W6-101 rồi kiểm tra phòng chuyển sang đang thuê.
$contractId = ContractController::create($db, $mgrA, $buildingId, [
    'room_id' => $roomId,
    'representative_id' => $tenantAId,
    'contract_code' => 'HD-E2E-W6',
    'start_date' => '2026-10-01',
    'end_date' => '2027-10-01',
    'agreed_rent_price' => '3000000.00',
    'deposit_amount' => '3000000.00',
    'initial_electric_index' => 100,
    'initial_water_index' => 10,
    'status' => 'ACTIVE',
], ['amount' => '3000000.00', 'payment_method' => 'CASH', 'note' => 'Thu cọc E2E']);
assert(RoomController::inBuilding($db, $buildingId, null, '', $roomId)[0]['status'] === 'OCCUPIED');

// Manager B không được xem tòa nhà và hợp đồng thuộc Manager A.
assert(BuildingController::visible($db, $mgrB, $buildingId) === []);
assert(ContractController::inBuilding($db, $mgrB, $buildingId) === []);

// Người ở ghép thứ hai vừa đủ sức chứa. Người thứ ba phải bị từ chối.
ContractController::addMember($db, $mgrA, $buildingId, $contractId, $guestMate['id']);
$capBlocked = false;
try {
    ContractController::addMember($db, $mgrA, $buildingId, $contractId, $tExtra['id']);
} catch (DomainException $e) {
    $capBlocked = true;
}
assert($capBlocked);

// 4. Khai báo dịch vụ, phương tiện rồi kiểm tra danh sách cư trú theo ngày.
$eSvc = ServiceController::save($db, $mgrA, $buildingId, null, ['name' => 'Điện sinh hoạt', 'calc_type' => 'METER', 'current_price' => '3000.00', 'unit' => 'kWh', 'is_active' => 1]);
$wSvc = ServiceController::save($db, $mgrA, $buildingId, null, ['name' => 'Nước máy', 'calc_type' => 'METER', 'current_price' => '15000.00', 'unit' => 'm3', 'is_active' => 1]);
$netSvc = ServiceController::save($db, $mgrA, $buildingId, null, ['name' => 'Internet', 'calc_type' => 'FIXED_ROOM', 'current_price' => '80000.00', 'unit' => 'Phòng/Tháng', 'is_active' => 1]);
ServiceController::registerForContract($db, $mgrA, $buildingId, $contractId, $netSvc, 1);
ResidenceController::addVehicle($db, $mgrA, $buildingId, $contractId, $tenantAId, ['vehicle_type' => 'MOTORBIKE', 'license_plate' => '59X1-66688']);
$r2 = ResidenceController::r2List($db, $mgrA, $buildingId, null, '2026-12-06');
assert(count($r2) === 2, 'Expected 2 residents in R2');

// 5. Tháng 10 phát sinh nợ 100.000 đồng. Tháng 11 dùng 20 kWh điện và 4 m3 nước.
$inv10 = InvoiceController::issue($db, $mgrA, $buildingId, $contractId, 2026, 10, '2980000.00');
assert($inv10['invoice']['total_amount'] === '100000.00');

$rid11 = UtilityReadingController::record($db, $mgrA, $buildingId, $contractId, 2026, 11, 118, 14);
// Adjust before invoice payment (118 -> 120)
UtilityReadingController::adjust($db, $mgrA, $buildingId, $rid11, 120, 14, 'Kiểm tra lại công tơ thực tế');

// Issue 11/2026 invoice: 3,000,000 + 120,000 + 80,000 + 100,000 - 50,000 = 3,250,000
$inv11 = InvoiceController::issue($db, $mgrA, $buildingId, $contractId, 2026, 11, '50000.00');
$inv11Id = (int) $inv11['invoice']['id'];
assert($inv11['invoice']['total_amount'] === '3250000.00');

// Gửi lại yêu cầu phát hành cùng kỳ phải nhận về đúng ID hóa đơn đã tạo.
$inv11Again = InvoiceController::issue($db, $mgrA, $buildingId, $contractId, 2026, 11, '50000.00');
assert($inv11Again['already_issued'] === true && (int) $inv11Again['invoice']['id'] === $inv11Id);

// Adjust reading before payment still works when unpaid, then after partial payment MUST be blocked
UtilityReadingController::adjust($db, $mgrA, $buildingId, $rid11, 120, 14, 'Xác nhận trước thu tiền');

// 6. Thu 1.000.000 đồng. Hóa đơn phải còn nợ 2.250.000 đồng và ở trạng thái PARTIAL.
$pay1 = PaymentController::recordInternal($db, $mgrA, $inv11Id, '1000000.00', 'CASH', null, 'Thu đợt 1');
assert($pay1['status'] === 'PARTIAL' && $pay1['remaining'] === '2250000.00');

// Adjust reading AFTER payment must fail
$adjAfterPayBlocked = false;
try {
    UtilityReadingController::adjust($db, $mgrA, $buildingId, $rid11, 125, 14, 'Thử sửa sau thu tiền');
} catch (DomainException $e) {
    $adjAfterPayBlocked = true;
}
assert($adjAfterPayBlocked);

// Overpayment must fail
$overpayBlocked = false;
try {
    PaymentController::recordInternal($db, $mgrA, $inv11Id, '3000000.00', 'CASH');
} catch (DomainException $e) {
    $overpayBlocked = true;
}
assert($overpayBlocked);

// Paying rolled-over inv10 must fail (prevent double collection)
$doubleCollectBlocked = false;
try {
    PaymentController::recordInternal($db, $mgrA, (int) $inv10['invoice']['id'], '100000.00', 'CASH');
} catch (DomainException $e) {
    $doubleCollectBlocked = true;
}
assert($doubleCollectBlocked);

// 7. Tenant A xem hóa đơn và gửi phản ánh của mình. Tenant B phải bị chặn.
assert(InvoiceController::findVisible($db, $tenA, $inv11Id) !== null);
assert(InvoiceController::findVisible($db, $tenB, $inv11Id) === null);
$fbId = FeedbackController::createForTenant($db, $tenA, $roomId, $inv11Id, 'BILLING', 'Đã đóng 1 triệu tiền mặt đợt 1');
$tenBBlocked = false;
try {
    FeedbackController::createForTenant($db, $tenB, $roomId, null, 'GENERAL', 'Spam từ tòa khác');
} catch (DomainException $e) {
    $tenBBlocked = true;
}
assert($tenBBlocked);
FeedbackController::reply($db, $mgrA, $buildingId, $fbId, 'RESOLVED', 'Đã xác nhận phiếu thu đợt 1.');

// 8. Báo cáo phải khớp số phòng, tiền đã thu và dư nợ từ hóa đơn và phiếu thu.
$report = ReportController::summary($db, $mgrA, $buildingId);
assert(count($report['buildings']) === 1);
$row = $report['buildings'][0];
assert((int) $row['occupied_count'] === 1 && (int) $row['room_count'] === 1);
assert($row['total_collected'] === '1000000.00');
assert($row['outstanding_debt'] === '2250000.00');
assert(ReportController::summary($db, $mgrB, $buildingId)['buildings'] === []);

// FR26–FR27, BR19–BR21. Link công khai chỉ tra đúng hóa đơn có token tương ứng.
$token = $inv11['invoice']['public_token'];
assert(strlen($token) === 48);
assert((int) InvoiceController::findByPublicToken($db, $token)['id'] === $inv11Id);
assert(InvoiceController::findByPublicToken($db, 'sai-ma') === null);

// Từ chối thu ngoài phạm vi, phương thức đã bỏ và chuyển khoản thiếu mã sao kê.
foreach ([[$mgrB, 'BANK_TRANSFER', 'TEST-B'], [$mgrA, 'SEPAY', 'TEST-S'], [$mgrA, 'BANK_TRANSFER', '']] as $case) {
    [$collector, $method, $reference] = $case;
    try {
        PaymentController::recordInternal($db, $collector, $inv11Id, '100000', $method, $reference);
        assert(false, 'Đã nhận phiếu thu không hợp lệ');
    } catch (DomainException $error) {
        assert(!$db->inTransaction());
    }
}

// Manager đối chiếu sao kê nhưng tiền chuyển thẳng cho chủ trọ.
$transfer = PaymentController::recordInternal($db, $mgrA, $inv11Id, '250000', 'BANK_TRANSFER', 'W6-TRANSFER');
assert($transfer['remaining'] === '2000000.00');
$receipt = $db->prepare('SELECT confirmed_by, recipient_role, recipient_manager_id FROM payments WHERE id = ?');
$receipt->execute([$transfer['payment_id']]);
$saved = $receipt->fetch();
assert((int) $saved['confirmed_by'] === $mgrA->getId());
assert($saved['recipient_role'] === 'OWNER' && $saved['recipient_manager_id'] === null);
try {
    PaymentController::recordInternal($db, $mgrA, $inv11Id, '250000', 'BANK_TRANSFER', 'W6-TRANSFER');
    assert(false, 'Không được ghi nhận cùng mã giao dịch hai lần');
} catch (DomainException $error) {
    assert(InvoiceController::findByPublicToken($db, $token)['paid_amount'] === '1250000.00');
}
$finalPayment = PaymentController::recordInternal($db, $mgrA, $inv11Id, '2000000', 'BANK_TRANSFER', 'W6-FINAL');
assert($finalPayment['status'] === 'PAID');
assert(InvoiceController::findByPublicToken($db, $token)['status'] === 'PAID');

// Chỉ một triệu tiền mặt do Manager giữ cần nộp cho chủ trọ.
$balance = RemittanceController::balances($db, $mgrA, $buildingId)[0];
assert($balance['available'] === '1000000.00');
RemittanceController::submit($db, $mgrA, $buildingId, [
    'destination_key' => RemittanceController::destinationKey($balance),
    'amount' => '1000000',
    'transaction_ref' => 'W6-REMIT',
    'transfer_date' => date('Y-m-d', strtotime('yesterday')),
    'note' => 'Nộp tiền mặt đã thu',
]);
$remittanceId = (int) $db->query("SELECT id FROM manager_remittances WHERE transaction_ref = 'W6-REMIT'")->fetchColumn();
RemittanceController::review($db, $admin, $remittanceId, 'CONFIRMED', '');
$balance = RemittanceController::balances($db, $mgrA, $buildingId)[0];
assert($balance['available'] === '0.00' && $balance['confirmed'] === '1000000.00');

// FR13–FR16. Gia hạn rồi thanh lý, kiểm tra phòng được giải phóng.
ContractController::renew($db, $mgrA, $buildingId, $contractId, '2028-10-01');
assert(ContractController::inBuilding($db, $mgrA, $buildingId, '', $contractId)[0]['end_date'] === '2028-10-01');
ContractController::terminate($db, $mgrA, $buildingId, $contractId, '2026-12-06', '100000', 'Bàn giao phòng');
assert(RoomController::findInBuilding($db, $buildingId, $roomId)['status'] === 'AVAILABLE');

echo "WEEK 6 E2E CONTROLLER ASSERTIONS PASSED" . PHP_EOL;
