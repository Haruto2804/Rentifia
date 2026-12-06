<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../../Core/Database.php';
require_once __DIR__ . '/../../Controllers/Admin/UserController.php';
require_once __DIR__ . '/../../Models/Building.php';
require_once __DIR__ . '/../../Models/Room.php';
require_once __DIR__ . '/../../Models/Tenant.php';
require_once __DIR__ . '/../../Models/Contract.php';
require_once __DIR__ . '/../../Models/Service.php';
require_once __DIR__ . '/../../Models/Residence.php';
require_once __DIR__ . '/../../Models/UtilityReading.php';
require_once __DIR__ . '/../../Models/Invoice.php';
require_once __DIR__ . '/../../Models/Payment.php';
require_once __DIR__ . '/../../Models/Feedback.php';
require_once __DIR__ . '/../../Models/Report.php';

use App\Controllers\Admin\UserController;
use App\Core\Database;
use App\Model\Building;
use App\Model\Contract;
use App\Model\Feedback;
use App\Model\Invoice;
use App\Model\Payment;
use App\Model\Report;
use App\Model\Residence;
use App\Model\Room;
use App\Model\Service;
use App\Model\Tenant;
use App\Model\UtilityReading;

$db = Database::getConnection();
$uc = new UserController();
$admin = $uc->findByUsername('demo_admin');
$mgrA = $uc->findByUsername('demo_manager_a');
$mgrB = $uc->findByUsername('demo_manager_b');
$tenA = $uc->findByUsername('demo_tenant_link');
$tenB = $uc->findByUsername('demo_tenant_b');
assert($admin && $mgrA && $mgrB && $tenA && $tenB, 'Missing demo accounts');

// 1. Admin creates building with VietQR bank info and floor
$buildingId = Building::save($db, $admin, null, [
    'name' => 'Tòa nhà E2E Tuần 6',
    'address' => '123 Nguyễn Văn Cừ, Q5',
    'manager_id' => $mgrA->getId(),
    'bank_id' => '970415',
    'bank_account_no' => '113366668888',
    'bank_account_name' => 'NGUYEN VAN CHU',
], [], ['Tầng 1', 'Tầng 2'], []);
$floors = Building::floors($db, $buildingId);
assert(count($floors) === 2);

// 2. Manager A creates room + resident, Admin links demo_tenant_link
Room::save($db, $mgrA, $buildingId, null, [
    'floor_id' => (int) $floors[0]['id'],
    'room_code' => 'W6-101',
    'base_price' => '3000000.00',
    'max_occupants' => 2,
]);
$room = Room::inBuilding($db, $buildingId)[0];
$roomId = (int) $room['id'];

$t1 = Tenant::saveForManager($db, $mgrA, $buildingId, null, [
    'full_name' => 'Cư dân E2E A',
    'cccd' => '099988887771',
    'phone' => '0909887771',
    'email' => 'e2e_a@rentifia.example',
    'hometown' => 'TP.HCM',
], []);
Tenant::linkAccount($db, $t1['id'], (int) $tenA->getId());
$tenantAId = (int) $t1['id'];
$tExtra = Tenant::saveForManager($db, $mgrA, $buildingId, null, [
    'full_name' => 'Cư dân thứ 3',
    'cccd' => '099988887773',
    'phone' => '0909887773',
    'email' => null,
    'hometown' => 'Cần Thơ',
], []);
$guestMate = Tenant::saveForManager($db, $mgrA, $buildingId, null, [
    'full_name' => 'Người ở ghép E2E',
    'cccd' => '099988887772',
    'phone' => '0909887772',
    'email' => null,
    'hometown' => 'Long An',
], []);

// 3. Manager A creates & activates contract on W6-101
$contractId = Contract::create($db, $mgrA, $buildingId, [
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
assert(Room::inBuilding($db, $buildingId, null, '', $roomId)[0]['status'] === 'OCCUPIED');

// Manager B blocked from building A
assert(Building::visible($db, $mgrB, $buildingId) === []);
assert(Contract::inBuilding($db, $mgrB, $buildingId) === []);

// Add roommate (2/2 ok), third blocked
Contract::addMember($db, $mgrA, $buildingId, $contractId, $guestMate['id']);
$capBlocked = false;
try {
    Contract::addMember($db, $mgrA, $buildingId, $contractId, $tExtra['id']);
} catch (DomainException $e) {
    $capBlocked = true;
}
assert($capBlocked);

// 4. Services + Vehicle + R2
$eSvc = Service::save($db, $mgrA, $buildingId, null, ['name' => 'Điện sinh hoạt', 'calc_type' => 'METER', 'current_price' => '3000.00', 'unit' => 'kWh', 'is_active' => 1]);
$wSvc = Service::save($db, $mgrA, $buildingId, null, ['name' => 'Nước máy', 'calc_type' => 'METER', 'current_price' => '15000.00', 'unit' => 'm3', 'is_active' => 1]);
$netSvc = Service::save($db, $mgrA, $buildingId, null, ['name' => 'Internet', 'calc_type' => 'FIXED_ROOM', 'current_price' => '80000.00', 'unit' => 'Phòng/Tháng', 'is_active' => 1]);
Service::registerForContract($db, $mgrA, $buildingId, $contractId, $netSvc, 1);
Residence::addVehicle($db, $mgrA, $buildingId, $contractId, $tenantAId, ['vehicle_type' => 'MOTORBIKE', 'license_plate' => '59X1-66688']);
$r2 = Residence::r2List($db, $mgrA, $buildingId, null, '2026-12-06');
assert(count($r2) === 2, 'Expected 2 residents in R2');

// 5. Prior invoice 10/2026 with 100,000 debt, then reading 11/2026 (20 kWh + 4 m3 = 120,000)
$inv10 = Invoice::issue($db, $mgrA, $buildingId, $contractId, 2026, 10, '2980000.00');
assert($inv10['invoice']['total_amount'] === '100000.00');

$rid11 = UtilityReading::record($db, $mgrA, $buildingId, $contractId, 2026, 11, 118, 14);
// Adjust before invoice payment (118 -> 120)
UtilityReading::adjust($db, $mgrA, $buildingId, $rid11, 120, 14, 'Kiểm tra lại công tơ thực tế');

// Issue 11/2026 invoice: 3,000,000 + 120,000 + 80,000 + 100,000 - 50,000 = 3,250,000
$inv11 = Invoice::issue($db, $mgrA, $buildingId, $contractId, 2026, 11, '50000.00');
$inv11Id = (int) $inv11['invoice']['id'];
assert($inv11['invoice']['total_amount'] === '3250000.00');

// Re-issue idempotency
$inv11Again = Invoice::issue($db, $mgrA, $buildingId, $contractId, 2026, 11, '50000.00');
assert($inv11Again['already_issued'] === true && (int) $inv11Again['invoice']['id'] === $inv11Id);

// Adjust reading before payment still works when unpaid, then after partial payment MUST be blocked
UtilityReading::adjust($db, $mgrA, $buildingId, $rid11, 120, 14, 'Xác nhận trước thu tiền');

// 6. Partial payment 1,000,000 -> remaining 2,250,000 -> status PARTIAL
$pay1 = Payment::recordInternal($db, $mgrA, $inv11Id, '1000000.00', 'CASH', null, 'Thu đợt 1');
assert($pay1['status'] === 'PARTIAL' && $pay1['remaining'] === '2250000.00');

// Adjust reading AFTER payment must fail
$adjAfterPayBlocked = false;
try {
    UtilityReading::adjust($db, $mgrA, $buildingId, $rid11, 125, 14, 'Thử sửa sau thu tiền');
} catch (DomainException $e) {
    $adjAfterPayBlocked = true;
}
assert($adjAfterPayBlocked);

// Overpayment must fail
$overpayBlocked = false;
try {
    Payment::recordInternal($db, $mgrA, $inv11Id, '3000000.00', 'CASH');
} catch (DomainException $e) {
    $overpayBlocked = true;
}
assert($overpayBlocked);

// Paying rolled-over inv10 must fail (prevent double collection)
$doubleCollectBlocked = false;
try {
    Payment::recordInternal($db, $mgrA, (int) $inv10['invoice']['id'], '100000.00', 'CASH');
} catch (DomainException $e) {
    $doubleCollectBlocked = true;
}
assert($doubleCollectBlocked);

// 7. Tenant A views invoice & submits feedback; Tenant B blocked
assert(Invoice::findVisible($db, $tenA, $inv11Id) !== null);
assert(Invoice::findVisible($db, $tenB, $inv11Id) === null);
$fbId = Feedback::createForTenant($db, $tenA, $roomId, $inv11Id, 'BILLING', 'Đã đóng 1 triệu tiền mặt đợt 1');
$tenBBlocked = false;
try {
    Feedback::createForTenant($db, $tenB, $roomId, null, 'GENERAL', 'Spam từ tòa khác');
} catch (DomainException $e) {
    $tenBBlocked = true;
}
assert($tenBBlocked);
Feedback::reply($db, $mgrA, $buildingId, $fbId, 'RESOLVED', 'Đã xác nhận phiếu thu đợt 1.');

// 8. Report summary reconciles billed, collected, debt, and occupancy
$report = Report::summary($db, $mgrA, $buildingId);
assert(count($report['buildings']) === 1);
$row = $report['buildings'][0];
assert((int) $row['occupied_count'] === 1 && (int) $row['room_count'] === 1);
assert($row['total_collected'] === '1000000.00');
assert($row['outstanding_debt'] === '2250000.00');
assert(Report::summary($db, $mgrB, $buildingId)['buildings'] === []);

echo "WEEK 6 E2E MODEL ASSERTIONS PASSED" . PHP_EOL;
