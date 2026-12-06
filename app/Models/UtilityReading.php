<?php

namespace App\Model;

use DomainException;
use PDO;
use PDOException;
use Throwable;

require_once __DIR__ . '/Building.php';
require_once __DIR__ . '/Contract.php';

final class UtilityReading
{
    public static function previousIndices(PDO $db, int $contractId, int $year, int $month): array
    {
        $stmt = $db->prepare('SELECT electric_new, water_new
            FROM utility_readings
            WHERE contract_id = :contract_id
              AND (billing_year < :year_a OR (billing_year = :year_b AND billing_month < :month))
            ORDER BY billing_year DESC, billing_month DESC, id DESC
            LIMIT 1');
        $stmt->execute([
            'contract_id' => $contractId,
            'year_a' => $year,
            'year_b' => $year,
            'month' => $month,
        ]);
        $prev = $stmt->fetch();
        if ($prev) {
            return [
                'electric_old' => (int) $prev['electric_new'],
                'water_old' => (int) $prev['water_new'],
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

    public static function inBuilding(PDO $db, User $user, int $buildingId, ?int $year = null, ?int $month = null, ?int $id = null, bool $lock = false): array
    {
        if (!Building::visible($db, $user, $buildingId)) {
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

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function findVisibleForViewer(PDO $db, User $user, int $readingId): ?array
    {
        $stmt = $db->prepare('SELECT ur.*, r.building_id, c.representative_id
            FROM utility_readings ur
            JOIN rooms r ON r.id = ur.room_id
            JOIN contracts c ON c.id = ur.contract_id
            WHERE ur.id = :id LIMIT 1');
        $stmt->execute(['id' => $readingId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        $role = strtolower($user->getRole());
        if (in_array($role, ['admin', 'manager'], true)) {
            return Building::visible($db, $user, (int) $row['building_id']) ? $row : null;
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
        if ($month < 1 || $month > 12 || $year < 2000 || $year > 2100) {
            throw new DomainException('Kỳ chốt tháng/năm không hợp lệ.');
        }

        $db->beginTransaction();
        try {
            if (!Building::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $contract = Contract::inBuilding($db, $user, $buildingId, '', $contractId, true)[0] ?? null;
            if ($contract === null || strtoupper($contract['status'] ?? '') !== 'ACTIVE') {
                throw new DomainException('Chỉ chốt điện nước cho hợp đồng đang hiệu lực.');
            }

            $prev = self::previousIndices($db, $contractId, $year, $month);
            if ($electricNew < $prev['electric_old']) {
                throw new DomainException('Chỉ số điện mới (' . $electricNew . ') không được nhỏ hơn chỉ số cũ (' . $prev['electric_old'] . ').');
            }
            if ($waterNew < $prev['water_old']) {
                throw new DomainException('Chỉ số nước mới (' . $waterNew . ') không được nhỏ hơn chỉ số cũ (' . $prev['water_old'] . ').');
            }

            $stmt = $db->prepare('INSERT INTO utility_readings (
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
            $stmt->execute([
                'room_id' => (int) $contract['room_id'],
                'contract_id' => $contractId,
                'month' => $month,
                'year' => $year,
                'electric_old' => $prev['electric_old'],
                'electric_new' => $electricNew,
                'electric_img' => $images['electric'] ?? null,
                'water_old' => $prev['water_old'],
                'water_new' => $waterNew,
                'water_img' => $images['water'] ?? null,
                'recorded_by' => $user->getId(),
            ]);
            $id = (int) $db->lastInsertId();
            $db->commit();
            return $id;
        } catch (PDOException $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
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
            if (!Building::visible($db, $user, $buildingId, true)) {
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

            $nextStmt = $db->prepare('SELECT id FROM utility_readings
                WHERE contract_id = :cid
                  AND (billing_year > :y1 OR (billing_year = :y2 AND billing_month > :m))
                LIMIT 1 FOR UPDATE');
            $nextStmt->execute([
                'cid' => $reading['contract_id'],
                'y1' => $reading['billing_year'],
                'y2' => $reading['billing_year'],
                'm' => $reading['billing_month'],
            ]);
            if ($nextStmt->fetchColumn() !== false) {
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

    private static function syncUnpaidInvoiceUtility(PDO $db, array $invoice, int $eOld, int $eNew, int $wOld, int $wNew): void
    {
        $invoiceId = (int) $invoice['id'];
        $eQty = $eNew - $eOld;
        $wQty = $wNew - $wOld;

        $details = $db->prepare('SELECT id, item_name, unit_price_snapshot FROM invoice_details WHERE invoice_id = :id FOR UPDATE');
        $details->execute(['id' => $invoiceId]);
        $utilityAmount = 0.0;
        $updDetail = $db->prepare('UPDATE invoice_details SET old_index = :old, new_index = :new, quantity = :qty, subtotal = :sub WHERE id = :id');
        foreach ($details->fetchAll() as $row) {
            $name = mb_strtolower((string) $row['item_name'], 'UTF-8');
            if (str_contains($name, 'điện')) {
                $sub = round($eQty * (float) $row['unit_price_snapshot'], 2);
                $updDetail->execute(['old' => $eOld, 'new' => $eNew, 'qty' => $eQty, 'sub' => number_format($sub, 2, '.', ''), 'id' => $row['id']]);
                $utilityAmount += $sub;
            } elseif (str_contains($name, 'nước')) {
                $sub = round($wQty * (float) $row['unit_price_snapshot'], 2);
                $updDetail->execute(['old' => $wOld, 'new' => $wNew, 'qty' => $wQty, 'sub' => number_format($sub, 2, '.', ''), 'id' => $row['id']]);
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
