<?php

namespace App\Model;

use DomainException;
use PDO;
use Throwable;

require_once __DIR__ . '/Building.php';

final class Tenant
{
    public static function inBuilding(PDO $db, User $manager, int $buildingId, ?int $tenantId = null): array
    {
        $sql = "WITH residence AS (
            SELECT c.representative_id AS tenant_id, f.building_id,
                c.status = 'ACTIVE' AND (c.start_date IS NULL OR c.start_date <= CURRENT_DATE)
                AND (c.end_date IS NULL OR c.end_date >= CURRENT_DATE) AS staying
            FROM contracts c JOIN rooms r ON r.id = c.room_id JOIN floors f ON f.id = r.floor_id
            UNION ALL
            SELECT cm.tenant_id, f.building_id,
                c.status = 'ACTIVE' AND (c.start_date IS NULL OR c.start_date <= CURRENT_DATE)
                AND (c.end_date IS NULL OR c.end_date >= CURRENT_DATE) AND COALESCE(cm.is_active, 1) = 1
            FROM contract_members cm JOIN contracts c ON c.id = cm.contract_id
            JOIN rooms r ON r.id = c.room_id JOIN floors f ON f.id = r.floor_id
        )
        SELECT t.id, t.full_name, t.cccd, t.phone, t.email, t.hometown, t.user_id, t.cccd_front_key, t.cccd_back_key
        FROM tenants t JOIN buildings b ON b.id = :building AND b.manager_id = :manager
        WHERE (
            EXISTS (SELECT 1 FROM residence x WHERE x.tenant_id = t.id AND x.staying AND x.building_id = b.id)
            OR (
                NOT EXISTS (SELECT 1 FROM residence x WHERE x.tenant_id = t.id AND x.staying)
                AND (t.intake_building_id = b.id OR (
                    t.intake_building_id IS NULL AND EXISTS (
                        SELECT 1 FROM residence x WHERE x.tenant_id = t.id AND x.building_id = b.id
                    )
                ))
            )
        )";
        $params = ['building' => $buildingId, 'manager' => $manager->getId()];
        if ($tenantId !== null) {
            $sql .= ' AND t.id = :tenant';
            $params['tenant'] = $tenantId;
        }
        $statement = $db->prepare($sql . ' ORDER BY t.full_name, t.id');
        $statement->execute($params);

        return $statement->fetchAll();
    }

    public static function forAccount(PDO $db, int $userId, bool $lock = false): ?array
    {
        $statement = $db->prepare('SELECT id, full_name, email, phone FROM tenants WHERE user_id = :user LIMIT 2'
            . ($lock ? ' FOR UPDATE' : ''));
        $statement->execute(['user' => $userId]);
        $profiles = $statement->fetchAll();
        return count($profiles) === 1 ? $profiles[0] : null;
    }

    public static function normalizePhone(string $value): string
    {
        $phone = preg_replace('/[\s().-]+/u', '', $value) ?? $value;
        foreach (['+84', '0084'] as $prefix) {
            if (str_starts_with($phone, $prefix)) {
                return '0' . substr($phone, strlen($prefix));
            }
        }
        return $phone;
    }

    public static function contactErrors(string $phone, string $email): array
    {
        $errors = [];
        if ($phone !== '' && !preg_match('/^(?:[0-9]{8,15}|\+[1-9][0-9]{7,13})$/D', $phone)) {
            $errors['phone'] = 'Nhập số điện thoại hợp lệ hoặc để trống.';
        }
        if ($email !== '' && (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            $errors['email'] = 'Nhập email liên hệ hợp lệ, tối đa 100 ký tự.';
        }
        return $errors;
    }

    public static function saveForManager(PDO $db, User $manager, int $buildingId, ?int $id, array $profile, array $documents): array
    {
        $db->beginTransaction();
        try {
            if (!Building::visible($db, $manager, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }

            $current = null;
            if ($id !== null) {
                $lock = $db->prepare('SELECT cccd_front_key, cccd_back_key FROM tenants WHERE id = :id FOR UPDATE');
                $lock->execute(['id' => $id]);
                $current = $lock->fetch();
                if (!$current || !self::inBuilding($db, $manager, $buildingId, $id)) {
                    throw new DomainException('Hồ sơ không còn trong phạm vi quản lý.');
                }
            }

            self::checkPhoneAvailable($db, $profile['phone'], $id);
            $parameters = $profile + [
                'front' => $documents['front'] ?? null,
                'back' => $documents['back'] ?? null,
            ];
            if ($id === null) {
                $insert = $db->prepare('INSERT INTO tenants (intake_building_id, full_name, cccd, phone, email, hometown,
                        cccd_front_key, cccd_back_key)
                    VALUES (:building, :full_name, :cccd, :phone, :email, :hometown, :front, :back)');
                $insert->execute($parameters + ['building' => $buildingId]);
                $id = (int) $db->lastInsertId();
            } else {
                $update = $db->prepare('UPDATE tenants SET full_name = :full_name, cccd = :cccd, phone = :phone,
                    email = :email, hometown = :hometown, cccd_front_key = COALESCE(:front, cccd_front_key),
                    cccd_back_key = COALESCE(:back, cccd_back_key) WHERE id = :id');
                $update->execute($parameters + ['id' => $id]);
            }

            $db->commit();
            $replaced = [];
            foreach (array_keys($documents) as $side) {
                $key = $current['cccd_' . $side . '_key'] ?? null;
                if ($key !== null) {
                    $replaced[] = $key;
                }
            }
            return ['id' => $id, 'replaced' => $replaced];
        } catch (Throwable $failure) {
            $db->rollBack();
            throw $failure;
        }
    }

    public static function saveContact(PDO $db, int $userId, array $contact): void
    {
        $db->beginTransaction();
        try {
            $profile = self::forAccount($db, $userId, true);
            if ($profile === null) {
                throw new DomainException('Chưa có hồ sơ liên kết với tài khoản.');
            }

            self::checkPhoneAvailable($db, $contact['phone'], (int) $profile['id']);
            $statement = $db->prepare('UPDATE tenants SET phone = :phone, email = :email WHERE id = :id AND user_id = :user');
            $statement->execute($contact + ['id' => $profile['id'], 'user' => $userId]);
            $db->commit();
        } catch (Throwable $failure) {
            $db->rollBack();
            throw $failure;
        }
    }

    public static function linkAccount(PDO $db, int $tenantId, int $userId): void
    {
        $db->beginTransaction();
        try {
            $account = $db->prepare("SELECT id FROM users
                WHERE id = :id AND role = 'tenant' AND COALESCE(is_active, 1) = 1 FOR UPDATE");
            $account->execute(['id' => $userId]);
            if (!$account->fetchColumn()) {
                throw new DomainException('Chọn tài khoản Tenant đang hoạt động.');
            }
            $profile = $db->prepare('SELECT user_id FROM tenants WHERE id = :id FOR UPDATE');
            $profile->execute(['id' => $tenantId]);
            $row = $profile->fetch();
            if (!$row || $row['user_id'] !== null) {
                throw new DomainException('Chọn hồ sơ cư dân chưa có tài khoản.');
            }
            $duplicate = $db->prepare('SELECT id FROM tenants WHERE user_id = :user LIMIT 1');
            $duplicate->execute(['user' => $userId]);
            if ($duplicate->fetchColumn()) {
                throw new DomainException('Tài khoản Tenant đã liên kết với hồ sơ khác.');
            }

            $update = $db->prepare('UPDATE tenants SET user_id = :user WHERE id = :tenant');
            $update->execute(['user' => $userId, 'tenant' => $tenantId]);
            $db->commit();
        } catch (Throwable $failure) {
            $db->rollBack();
            throw $failure;
        }
    }

    private static function checkPhoneAvailable(PDO $db, ?string $phone, ?int $id): void
    {
        if ($phone === null) {
            return;
        }

        $statement = $db->prepare("WITH existing AS (
            SELECT REGEXP_REPLACE(phone, '[[:space:]().-]+', '') AS number
            FROM tenants WHERE phone IS NOT NULL AND id <> :id
        )
        SELECT 1 FROM existing
        WHERE CASE WHEN LEFT(number, 3) = '+84' THEN CONCAT('0', SUBSTRING(number, 4))
                   WHEN LEFT(number, 4) = '0084' THEN CONCAT('0', SUBSTRING(number, 5))
                   ELSE number END = :phone
        LIMIT 1");
        $statement->execute(['id' => $id ?? 0, 'phone' => $phone]);
        if ($statement->fetchColumn()) {
            throw new DomainException('Số điện thoại đã có trong một hồ sơ khác.');
        }
    }
}
