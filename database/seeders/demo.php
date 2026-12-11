<?php

// Tạo tài khoản và dữ liệu mẫu khi được gọi từ CLI với cờ --demo trong môi trường local hoặc test.

use App\Core\Config;
use App\Core\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../../app/Core/Database.php';

if (($argv[1] ?? '') !== '--demo' || !in_array(Config::get('APP_ENV'), ['local', 'test'], true)) {
    fwrite(STDERR, "Dùng php database/seeders/demo.php --demo trong môi trường local hoặc test.\n");
    exit(1);
}

$roles = [
    'demo_admin' => 'admin',
    'demo_manager_a' => 'manager',
    'demo_manager_b' => 'manager',
    'demo_tenant_a' => 'tenant',
    'demo_tenant_b' => 'tenant',
    'demo_tenant_link' => 'tenant',
];
$password = 'RentifiaDemo2026!';
$db = null;

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    $findAccount = $db->prepare('SELECT id, username, email, role FROM users
        WHERE username = :username OR email = :email FOR UPDATE');
    $insertAccount = $db->prepare('INSERT INTO users (username, email, role, password_hash, is_active)
        VALUES (:username, :email, :role, :password_hash, 1)');
    $accountIds = [];
    foreach ($roles as $username => $role) {
        $email = $username . '@rentifia.example';
        $findAccount->execute(['username' => $username, 'email' => $email]);
        $matches = $findAccount->fetchAll();
        if ($matches) {
            $existing = $matches[0];
            if (count($matches) !== 1 || $existing['username'] !== $username
                || $existing['email'] !== $email || $existing['role'] !== $role) {
                throw new RuntimeException("Tài khoản mẫu $username trùng dữ liệu hiện có.");
            }
            $accountIds[$username] = (int) $existing['id'];
            continue;
        }

        $insertAccount->execute([
            'username' => $username,
            'email' => $email,
            'role' => $role,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ]);
        $accountIds[$username] = (int) $db->lastInsertId();
    }

    $findBuilding = $db->prepare('SELECT id, manager_id FROM buildings WHERE name = :name AND address = :address FOR UPDATE');
    $insertBuilding = $db->prepare('INSERT INTO buildings (name, address, manager_id) VALUES (:name, :address, :manager_id)');
    $findFloor = $db->prepare('SELECT id FROM floors WHERE building_id = :building AND name = :name LIMIT 1');
    $insertFloor = $db->prepare('INSERT INTO floors (building_id, name) VALUES (:building, :name)');
    $supportsIntake = (bool) $db->query("SHOW COLUMNS FROM tenants LIKE 'intake_building_id'")->fetch();
    $setIntake = $supportsIntake ? $db->prepare('UPDATE tenants SET intake_building_id = :building
        WHERE user_id = :user_id AND cccd = :cccd AND intake_building_id IS NULL') : null;
    $findTenant = $db->prepare('SELECT user_id, cccd FROM tenants WHERE user_id = :user_id OR cccd = :cccd FOR UPDATE');
    $insertTenant = $db->prepare('INSERT INTO tenants (user_id, full_name, cccd, email)
        VALUES (:user_id, :full_name, :cccd, :email)');

    foreach (['a' => '000000000001', 'b' => '000000000002'] as $site => $cccd) {
        $label = strtoupper($site);
        $building = ['name' => "Tòa nhà mẫu $label", 'address' => "Địa chỉ thử nghiệm $label"];
        $managerId = $accountIds["demo_manager_$site"];
        $findBuilding->execute($building);
        $matches = $findBuilding->fetchAll();
        if (!$matches) {
            $insertBuilding->execute($building + ['manager_id' => $managerId]);
            $buildingId = (int) $db->lastInsertId();
        } else {
            if (count($matches) !== 1 || (int) $matches[0]['manager_id'] !== $managerId) {
                throw new RuntimeException("Tòa nhà mẫu $label trùng dữ liệu hiện có.");
            }
            $buildingId = (int) $matches[0]['id'];
        }

        foreach (['Tầng 1', 'Tầng 2'] as $floorName) {
            $floor = ['building' => $buildingId, 'name' => $floorName];
            $findFloor->execute($floor);
            if (!$findFloor->fetchColumn()) {
                $insertFloor->execute($floor);
            }
        }

        $userId = $accountIds["demo_tenant_$site"];
        $tenant = ['user_id' => $userId, 'cccd' => $cccd];
        $findTenant->execute($tenant);
        $matches = $findTenant->fetchAll();
        if (!$matches) {
            $insertTenant->execute($tenant + [
                'full_name' => "Cư dân mẫu $label",
                'email' => "demo_tenant_$site@rentifia.example",
            ]);
        } elseif (count($matches) !== 1 || (int) $matches[0]['user_id'] !== $userId || $matches[0]['cccd'] !== $cccd) {
            throw new RuntimeException("Hồ sơ mẫu $label trùng dữ liệu hiện có.");
        }
        $setIntake?->execute($tenant + ['building' => $buildingId]);
    }

    $db->commit();
    echo "Dữ liệu mẫu đã sẵn sàng. Tài khoản: " . implode(', ', array_keys($roles)) . ".\n";
} catch (Throwable $error) {
    if ($db?->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, "Không thể chuẩn bị dữ liệu mẫu. " . $error->getMessage() . "\n");
    exit(1);
}
