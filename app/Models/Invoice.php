<?php

namespace App\Model;

use DomainException;
use PDO;
use Throwable;

require_once __DIR__ . '/Building.php';
require_once __DIR__ . '/Contract.php';
require_once __DIR__ . '/Service.php';
require_once __DIR__ . '/UtilityReading.php';

final class Invoice
{
    public const STATUSES = [
        'UNPAID' => 'Chưa thanh toán',
        'PARTIAL' => 'Thanh toán một phần',
        'OVERDUE' => 'Quá hạn',
        'PAID' => 'Đã thanh toán',
        'ROLLED_OVER' => 'Đã chuyển nợ kỳ sau',
        'CANCELLED' => 'Đã hủy',
    ];

    public static function inBuilding(PDO $db, User $user, int $buildingId, ?int $year = null, ?int $month = null, string $status = ''): array
    {
        if (!Building::visible($db, $user, $buildingId)) {
            return [];
        }

        $conditions = ['r.building_id = :building'];
        $params = ['building' => $buildingId];
        if ($year !== null) {
            $conditions[] = 'i.billing_year = :year';
            $params['year'] = $year;
        }
        if ($month !== null) {
            $conditions[] = 'i.billing_month = :month';
            $params['month'] = $month;
        }
        if ($status !== '') {
            $conditions[] = 'UPPER(i.status) = :status';
            $params['status'] = strtoupper($status);
        }

        $stmt = $db->prepare('SELECT i.*, c.contract_code, r.room_code, f.name AS floor_name, t.full_name AS representative_name
            FROM invoices i
            JOIN contracts c ON c.id = i.contract_id
            JOIN rooms r ON r.id = i.room_id
            JOIN floors f ON f.id = r.floor_id
            JOIN tenants t ON t.id = c.representative_id
            WHERE ' . implode(' AND ', $conditions) . '
            ORDER BY i.billing_year DESC, i.billing_month DESC, r.room_code, i.id DESC');
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function forAccount(PDO $db, int $userId): array
    {
        $stmt = $db->prepare("SELECT DISTINCT i.*, c.contract_code, r.room_code, f.name AS floor_name, b.name AS building_name,
                GREATEST(COALESCE(i.total_amount, 0) - COALESCE(i.paid_amount, 0), 0) AS remaining_amount
            FROM tenants self_t
            JOIN contracts c ON c.representative_id = self_t.id
                OR EXISTS (
                    SELECT 1 FROM contract_members cm
                    WHERE cm.contract_id = c.id AND cm.tenant_id = self_t.id AND COALESCE(cm.is_active, 1) = 1
                )
            JOIN invoices i ON i.contract_id = c.id
            JOIN rooms r ON r.id = i.room_id
            JOIN floors f ON f.id = r.floor_id
            JOIN buildings b ON b.id = f.building_id
            WHERE self_t.user_id = :user_id
            ORDER BY i.billing_year DESC, i.billing_month DESC, i.id DESC");
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll();
    }

    public static function recentVisible(PDO $db, User $user, ?int $buildingId = null): array
    {
        $buildings = Building::visible($db, $user, $buildingId);
        if (!$buildings) {
            return [];
        }
        $ids = array_column($buildings, 'id');
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare("SELECT i.id, i.invoice_code, i.billing_month, i.billing_year, i.total_amount, i.paid_amount, i.status,
                r.room_code, b.name AS building_name
            FROM invoices i JOIN rooms r ON r.id = i.room_id
            JOIN buildings b ON b.id = r.building_id
            WHERE r.building_id IN ($placeholders)
            ORDER BY i.issued_at DESC, i.id DESC LIMIT 8");
        $stmt->execute($ids);
        return $stmt->fetchAll();
    }

    public static function findVisible(PDO $db, User $user, int $invoiceId): ?array
    {
        $role = strtolower($user->getRole());
        $scope = match ($role) {
            'admin' => 'r.building_id = b.id',
            'manager' => 'r.building_id = b.id AND b.manager_id = :user_id',
            'tenant' => 'EXISTS (SELECT 1 FROM tenants resident WHERE resident.user_id = :user_id AND (
                resident.id = c.representative_id OR EXISTS (
                    SELECT 1 FROM contract_members cm WHERE cm.contract_id = c.id
                    AND cm.tenant_id = resident.id AND COALESCE(cm.is_active, 1) = 1
                )
            ))',
            default => null,
        };
        if ($scope === null) {
            return null;
        }
        $params = ['id' => $invoiceId];
        if ($role !== 'admin') {
            $params['user_id'] = $user->getId();
        }
        $contactFields = $role === 'tenant' ? '' : 't.email AS representative_email, t.phone AS representative_phone,';

        $stmt = $db->prepare("SELECT i.*, c.contract_code, c.representative_id, r.room_code, r.building_id,
                f.name AS floor_name, b.name AS building_name, b.address AS building_address,
                CASE WHEN i.uses_owner_bank = 1 THEN i.owner_bank_id ELSE receiving.bank_id END AS bank_id,
                CASE WHEN i.uses_owner_bank = 1 THEN i.owner_bank_account_no ELSE receiving.bank_account_no END AS bank_account_no,
                CASE WHEN i.uses_owner_bank = 1 THEN i.owner_bank_account_name ELSE receiving.bank_account_name END AS bank_account_name,
                t.full_name AS representative_name, {$contactFields}
                GREATEST(COALESCE(i.total_amount, 0) - COALESCE(i.paid_amount, 0), 0) AS remaining_amount
            FROM invoices i
            JOIN contracts c ON c.id = i.contract_id
            JOIN rooms r ON r.id = i.room_id
            JOIN floors f ON f.id = r.floor_id
            JOIN buildings b ON b.id = f.building_id
            JOIN tenants t ON t.id = c.representative_id
            LEFT JOIN manager_bank_accounts receiving ON receiving.id = i.manager_bank_account_id
            WHERE i.id = :id AND ({$scope}) LIMIT 1");
        $stmt->execute($params);
        return $stmt->fetch() ?: null;
    }

    public static function findByPublicToken(PDO $db, string $token): ?array
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }
        $stmt = $db->prepare('SELECT i.*, c.contract_code, r.room_code, f.name AS floor_name,
                b.name AS building_name, b.address AS building_address,
                CASE WHEN i.uses_owner_bank = 1 THEN i.owner_bank_id ELSE receiving.bank_id END AS bank_id,
                CASE WHEN i.uses_owner_bank = 1 THEN i.owner_bank_account_no ELSE receiving.bank_account_no END AS bank_account_no,
                CASE WHEN i.uses_owner_bank = 1 THEN i.owner_bank_account_name ELSE receiving.bank_account_name END AS bank_account_name,
                t.full_name AS representative_name,
                GREATEST(COALESCE(i.total_amount, 0) - COALESCE(i.paid_amount, 0), 0) AS remaining_amount
            FROM invoices i
            JOIN contracts c ON c.id = i.contract_id
            JOIN rooms r ON r.id = i.room_id
            JOIN floors f ON f.id = r.floor_id
            JOIN buildings b ON b.id = f.building_id
            JOIN tenants t ON t.id = c.representative_id
            LEFT JOIN manager_bank_accounts receiving ON receiving.id = i.manager_bank_account_id
            WHERE i.public_token = :token LIMIT 1');
        $stmt->execute(['token' => $token]);
        return $stmt->fetch() ?: null;
    }

    public static function usesOwnerBankAccount(array $invoice): bool
    {
        return (int) ($invoice['uses_owner_bank'] ?? 0) === 1;
    }

    public static function receivingBankLabel(array $invoice): string
    {
        return self::usesOwnerBankAccount($invoice) ? 'Tài khoản nhận tiền của chủ trọ' : 'Tài khoản nhận tiền của quản lý';
    }

    public static function hasReceivingBankAccount(array $invoice): bool
    {
        return (self::usesOwnerBankAccount($invoice) || !empty($invoice['manager_bank_account_id']))
            && !empty($invoice['bank_id']) && !empty($invoice['bank_account_no']);
    }

    public static function hasDifferentPreviousBankAccount(array $invoice): bool
    {
        return !self::usesOwnerBankAccount($invoice) && self::hasReceivingBankAccount($invoice)
            && !empty($invoice['legacy_bank_id']) && !empty($invoice['legacy_bank_account_no'])
            && ($invoice['legacy_bank_id'] !== $invoice['bank_id'] || $invoice['legacy_bank_account_no'] !== $invoice['bank_account_no']);
    }

    public static function amountToCollect(array $invoice): ?string
    {
        $remaining = (string) ($invoice['remaining_amount'] ?? '0');
        $collectible = in_array(strtoupper((string) ($invoice['status'] ?? '')), ['UNPAID', 'PARTIAL', 'OVERDUE'], true);

        return $collectible && (float) $remaining > 0 ? $remaining : null;
    }

    public static function formatVnd(?string $amount): string
    {
        [$whole, $fraction] = array_pad(explode('.', $amount ?: '0', 2), 2, '');
        $grouped = preg_replace('/\B(?=(?:[0-9]{3})+(?![0-9]))/', '.', $whole);
        return $grouped . (trim($fraction, '0') === '' ? '' : ',' . str_pad($fraction, 2, '0')) . ' ₫';
    }

    public static function details(PDO $db, int $invoiceId): array
    {
        $stmt = $db->prepare('SELECT * FROM invoice_details WHERE invoice_id = :id ORDER BY id');
        $stmt->execute(['id' => $invoiceId]);
        return $stmt->fetchAll();
    }

    public static function payments(PDO $db, int $invoiceId): array
    {
        $stmt = $db->prepare('SELECT p.*, u.username AS confirmer_name, holder.username AS recipient_manager_name
            FROM payments p
            LEFT JOIN users u ON u.id = p.confirmed_by
            LEFT JOIN users holder ON holder.id = p.recipient_manager_id
            WHERE p.invoice_id = :id
            ORDER BY p.paid_at DESC, p.id DESC');
        $stmt->execute(['id' => $invoiceId]);
        return $stmt->fetchAll();
    }

    /**
     * Tính toán hóa đơn tách biệt hoàn toàn với bước phát hành.
     */
    public static function calculate(
        PDO $db,
        User $user,
        int $buildingId,
        int $contractId,
        int $year,
        int $month,
        string $discount = '0.00',
        ?int $actualStayDays = null,
        bool $lockPriorDebt = false
    ): array {
        if ($month < 1 || $month > 12 || $year < 2000 || $year > 2100) {
            throw new DomainException('Kỳ hóa đơn tháng/năm không hợp lệ.');
        }
        $contract = Contract::inBuilding($db, $user, $buildingId, '', $contractId)[0] ?? null;
        if ($contract === null || strtoupper($contract['status'] ?? '') !== 'ACTIVE') {
            throw new DomainException('Chỉ tính hóa đơn cho hợp đồng đang hiệu lực trong tòa nhà.');
        }

        $daysInMonth = (int) date('t', mktime(0, 0, 0, $month, 1, $year));
        $stayDays = $actualStayDays ?? $daysInMonth;
        if ($stayDays < 1 || $stayDays > $daysInMonth) {
            throw new DomainException("Số ngày ở thực tế cần từ 1 đến {$daysInMonth}.");
        }

        $agreedRent = (float) $contract['agreed_rent_price'];
        $roomAmount = $stayDays === $daysInMonth
            ? round($agreedRent, 2)
            : round($agreedRent * $stayDays / $daysInMonth, 0);

        $details = [[
            'item_name' => sprintf('Tiền thuê phòng %s (T%02d/%d%s)', $contract['room_code'], $month, $year, $stayDays < $daysInMonth ? " - {$stayDays}/{$daysInMonth} ngày" : ''),
            'old_index' => null,
            'new_index' => null,
            'quantity' => $stayDays === $daysInMonth ? '1.00' : number_format($stayDays / $daysInMonth, 2, '.', ''),
            'unit_price_snapshot' => number_format($agreedRent, 2, '.', ''),
            'subtotal' => number_format($roomAmount, 2, '.', ''),
        ]];

        // Điện nước từ bản chốt trong kỳ
        $readingStmt = $db->prepare('SELECT * FROM utility_readings
            WHERE contract_id = :cid AND billing_year = :y AND billing_month = :m LIMIT 1');
        $readingStmt->execute(['cid' => $contractId, 'y' => $year, 'm' => $month]);
        $reading = $readingStmt->fetch();

        $services = Service::inBuilding($db, $user, $buildingId, true);
        $meterPrices = self::resolveMeterPrices($services);
        $utilityAmount = 0.0;
        if ($reading) {
            $eOld = (int) $reading['electric_old'];
            $eNew = (int) $reading['electric_new'];
            $eQty = max(0, $eNew - $eOld);
            if ($eQty > 0 && $meterPrices['electric'] === null) {
                throw new DomainException('Chưa cấu hình dịch vụ đơn giá Điện (kWh) cho tòa nhà.');
            }
            $ePrice = $meterPrices['electric'] ?? 0.0;
            $eSub = round($eQty * $ePrice, 2);
            $utilityAmount += $eSub;
            $details[] = [
                'item_name' => 'Tiền điện',
                'old_index' => number_format($eOld, 2, '.', ''),
                'new_index' => number_format($eNew, 2, '.', ''),
                'quantity' => number_format($eQty, 2, '.', ''),
                'unit_price_snapshot' => number_format($ePrice, 2, '.', ''),
                'subtotal' => number_format($eSub, 2, '.', ''),
            ];

            $wOld = (int) $reading['water_old'];
            $wNew = (int) $reading['water_new'];
            $wQty = max(0, $wNew - $wOld);
            if ($wQty > 0 && $meterPrices['water'] === null) {
                throw new DomainException('Chưa cấu hình dịch vụ đơn giá Nước (m3) cho tòa nhà.');
            }
            $wPrice = $meterPrices['water'] ?? 0.0;
            $wSub = round($wQty * $wPrice, 2);
            $utilityAmount += $wSub;
            $details[] = [
                'item_name' => 'Tiền nước',
                'old_index' => number_format($wOld, 2, '.', ''),
                'new_index' => number_format($wNew, 2, '.', ''),
                'quantity' => number_format($wQty, 2, '.', ''),
                'unit_price_snapshot' => number_format($wPrice, 2, '.', ''),
                'subtotal' => number_format($wSub, 2, '.', ''),
            ];
        }

        // Dịch vụ đăng ký theo hợp đồng
        $contractServices = Service::forContract($db, $contractId);
        $occupants = count(Contract::activeOccupantIds($db, $contractId));
        $serviceAmount = 0.0;
        foreach ($contractServices as $cs) {
            $calcType = strtoupper($cs['calc_type'] ?? 'FIXED_ROOM');
            $qty = (int) ($cs['quantity'] ?? 1);
            if ($calcType === 'PER_PERSON') {
                $qty *= max(1, $occupants);
            }
            $price = (float) $cs['current_price'];
            $sub = round($qty * $price, 2);
            $serviceAmount += $sub;
            $details[] = [
                'item_name' => $cs['name'],
                'old_index' => null,
                'new_index' => null,
                'quantity' => number_format($qty, 2, '.', ''),
                'unit_price_snapshot' => number_format($price, 2, '.', ''),
                'subtotal' => number_format($sub, 2, '.', ''),
            ];
        }

        // Nợ chuyển kỳ từ các hóa đơn chưa tất toán và chưa chuyển nợ
        $debtSql = "SELECT id, total_amount, COALESCE(paid_amount, 0) AS paid_amount
            FROM invoices
            WHERE contract_id = :cid
              AND carried_to_invoice_id IS NULL
              AND UPPER(status) IN ('UNPAID', 'PARTIAL', 'OVERDUE')
              AND (billing_year < :y1 OR (billing_year = :y2 AND billing_month < :m))
              AND (total_amount - COALESCE(paid_amount, 0)) > 0"
            . ($lockPriorDebt ? ' FOR UPDATE' : '');
        $debtStmt = $db->prepare($debtSql);
        $debtStmt->execute(['cid' => $contractId, 'y1' => $year, 'y2' => $year, 'm' => $month]);
        $previousDebt = 0.0;
        $rolloverIds = [];
        foreach ($debtStmt->fetchAll() as $prior) {
            $rem = round((float) $prior['total_amount'] - (float) $prior['paid_amount'], 2);
            if ($rem > 0) {
                $previousDebt += $rem;
                $rolloverIds[] = (int) $prior['id'];
            }
        }

        $discountAmount = max(0.0, round((float) $discount, 2));
        $totalAmount = max(0.0, round($roomAmount + $utilityAmount + $serviceAmount + $previousDebt - $discountAmount, 2));

        return [
            'contract' => $contract,
            'utility_reading_id' => $reading ? (int) $reading['id'] : null,
            'billing_month' => $month,
            'billing_year' => $year,
            'actual_stay_days' => $stayDays,
            'room_amount' => number_format($roomAmount, 2, '.', ''),
            'utility_amount' => number_format($utilityAmount, 2, '.', ''),
            'service_amount' => number_format($serviceAmount, 2, '.', ''),
            'previous_debt' => number_format($previousDebt, 2, '.', ''),
            'discount_or_deduction' => number_format($discountAmount, 2, '.', ''),
            'total_amount' => number_format($totalAmount, 2, '.', ''),
            'rollover_invoice_ids' => $rolloverIds,
            'details' => $details,
        ];
    }

    public static function issue(
        PDO $db,
        User $user,
        int $buildingId,
        int $contractId,
        int $year,
        int $month,
        string $discount = '0.00',
        ?int $actualStayDays = null,
        ?string $dueDate = null
    ): array {
        $db->beginTransaction();
        try {
            $building = Building::visible($db, $user, $buildingId, true)[0] ?? null;
            if ($building === null) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $contract = Contract::inBuilding($db, $user, $buildingId, '', $contractId, true)[0] ?? null;
            if ($contract === null || strtoupper($contract['status'] ?? '') !== 'ACTIVE') {
                throw new DomainException('Chỉ phát hành hóa đơn cho hợp đồng đang hiệu lực.');
            }

            // Kiểm tra đã phát hành kỳ này chưa (idempotent theo hợp đồng + kỳ)
            $existingStmt = $db->prepare('SELECT * FROM invoices
                WHERE contract_id = :cid AND billing_year = :y AND billing_month = :m
                LIMIT 1 FOR UPDATE');
            $existingStmt->execute(['cid' => $contractId, 'y' => $year, 'm' => $month]);
            $existing = $existingStmt->fetch();
            if ($existing) {
                $db->commit();
                return ['invoice' => $existing, 'already_issued' => true];
            }

            $calc = self::calculate($db, $user, $buildingId, $contractId, $year, $month, $discount, $actualStayDays, true);
            $roomSlug = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $contract['room_code'])) ?: 'R' . $contract['room_id'];
            $invoiceCode = sprintf('INV-%04d%02d-%s-%d', $year, $month, $roomSlug, $contractId);
            $token = bin2hex(random_bytes(24));

            if ($dueDate === null || $dueDate === '') {
                $nextM = $month === 12 ? 1 : $month + 1;
                $nextY = $month === 12 ? $year + 1 : $year;
                $dueDate = sprintf('%04d-%02d-05', $nextY, $nextM);
            }

            $status = (float) $calc['total_amount'] <= 0 ? 'PAID' : 'UNPAID';
            $account = Building::hasOwnerVietQrAccount($building) ? $building : [];
            $insert = $db->prepare('INSERT INTO invoices (
                    invoice_code, public_token, contract_id, room_id, utility_reading_id,
                    uses_owner_bank, owner_bank_id, owner_bank_account_no, owner_bank_account_name,
                    billing_month, billing_year, actual_stay_days,
                    room_amount, utility_amount, service_amount, previous_debt, discount_or_deduction,
                    total_amount, paid_amount, status, due_date, issued_by, issued_at
                ) VALUES (
                    :invoice_code, :public_token, :contract_id, :room_id, :utility_reading_id,
                    1, :owner_bank_id, :owner_bank_account_no, :owner_bank_account_name,
                    :billing_month, :billing_year, :actual_stay_days,
                    :room_amount, :utility_amount, :service_amount, :previous_debt, :discount_or_deduction,
                    :total_amount, 0.00, :status, :due_date, :issued_by, NOW()
                )');
            $insert->execute([
                'invoice_code' => $invoiceCode,
                'public_token' => $token,
                'contract_id' => $contractId,
                'room_id' => (int) $contract['room_id'],
                'utility_reading_id' => $calc['utility_reading_id'],
                'owner_bank_id' => $account['bank_id'] ?? null,
                'owner_bank_account_no' => $account['bank_account_no'] ?? null,
                'owner_bank_account_name' => $account['bank_account_name'] ?? null,
                'billing_month' => $month,
                'billing_year' => $year,
                'actual_stay_days' => $calc['actual_stay_days'],
                'room_amount' => $calc['room_amount'],
                'utility_amount' => $calc['utility_amount'],
                'service_amount' => $calc['service_amount'],
                'previous_debt' => $calc['previous_debt'],
                'discount_or_deduction' => $calc['discount_or_deduction'],
                'total_amount' => $calc['total_amount'],
                'status' => $status,
                'due_date' => $dueDate,
                'issued_by' => $user->getId(),
            ]);
            $invoiceId = (int) $db->lastInsertId();

            $detStmt = $db->prepare('INSERT INTO invoice_details (
                    invoice_id, item_name, old_index, new_index, quantity, unit_price_snapshot, subtotal
                ) VALUES (
                    :invoice_id, :item_name, :old_index, :new_index, :quantity, :unit_price_snapshot, :subtotal
                )');
            foreach ($calc['details'] as $line) {
                $detStmt->execute(['invoice_id' => $invoiceId] + $line);
            }

            if ($calc['rollover_invoice_ids']) {
                $placeholders = implode(', ', array_fill(0, count($calc['rollover_invoice_ids']), '?'));
                $rollStmt = $db->prepare("UPDATE invoices SET carried_to_invoice_id = ?, status = 'ROLLED_OVER' WHERE id IN ($placeholders)");
                $rollStmt->execute(array_merge([$invoiceId], $calc['rollover_invoice_ids']));
            }

            $createdStmt = $db->prepare('SELECT * FROM invoices WHERE id = :id LIMIT 1');
            $createdStmt->execute(['id' => $invoiceId]);
            $created = $createdStmt->fetch();

            $db->commit();
            return ['invoice' => $created, 'already_issued' => false];
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    public static function issueForBuilding(PDO $db, User $user, int $buildingId, int $year, int $month): array
    {
        $contracts = Contract::inBuilding($db, $user, $buildingId, 'ACTIVE');
        $issuedCount = 0;
        $skippedCount = 0;
        $issuedIds = [];
        foreach ($contracts as $c) {
            $res = self::issue($db, $user, $buildingId, (int) $c['id'], $year, $month);
            if ($res['already_issued']) {
                $skippedCount++;
            } else {
                $issuedCount++;
                $issuedIds[] = (int) $res['invoice']['id'];
            }
        }
        return ['issued' => $issuedCount, 'existing' => $skippedCount, 'issued_ids' => $issuedIds];
    }

    public static function previewBuilding(PDO $db, User $user, int $buildingId, int $year, int $month): array
    {
        $contracts = Contract::inBuilding($db, $user, $buildingId, 'ACTIVE');
        $existingStmt = $db->prepare('SELECT contract_id, id, invoice_code, total_amount, status
            FROM invoices WHERE room_id IN (SELECT id FROM rooms WHERE building_id = :b)
              AND billing_year = :y AND billing_month = :m');
        $existingStmt->execute(['b' => $buildingId, 'y' => $year, 'm' => $month]);
        $existingByContract = [];
        foreach ($existingStmt->fetchAll() as $inv) {
            $existingByContract[(int) $inv['contract_id']] = $inv;
        }

        $items = [];
        foreach ($contracts as $c) {
            $cid = (int) $c['id'];
            if (isset($existingByContract[$cid])) {
                $items[] = [
                    'contract' => $c,
                    'status' => 'ALREADY_ISSUED',
                    'existing' => $existingByContract[$cid],
                    'calc' => null,
                    'error' => null,
                ];
                continue;
            }
            try {
                $calc = self::calculate($db, $user, $buildingId, $cid, $year, $month);
                $items[] = [
                    'contract' => $c,
                    'status' => $calc['utility_reading_id'] === null ? 'MISSING_METER' : 'READY',
                    'existing' => null,
                    'calc' => $calc,
                    'error' => null,
                ];
            } catch (DomainException $e) {
                $items[] = [
                    'contract' => $c,
                    'status' => 'ERROR',
                    'existing' => null,
                    'calc' => null,
                    'error' => $e->getMessage(),
                ];
            }
        }
        return $items;
    }

    private static function resolveMeterPrices(array $services): array
    {
        $electric = null;
        $water = null;
        foreach ($services as $svc) {
            if (strtoupper($svc['calc_type'] ?? '') !== 'METER') {
                continue;
            }
            $unit = mb_strtolower(trim((string) ($svc['unit'] ?? '')), 'UTF-8');
            $name = mb_strtolower(trim((string) ($svc['name'] ?? '')), 'UTF-8');
            if ($electric === null && ($unit === 'kwh' || str_contains($name, 'điện'))) {
                $electric = (float) $svc['current_price'];
            } elseif ($water === null && ($unit === 'm3' || str_contains($name, 'nước'))) {
                $water = (float) $svc['current_price'];
            }
        }
        return ['electric' => $electric, 'water' => $water];
    }
}
