<?php

require_once __DIR__ . '/../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Core/Config.php';
require_once __DIR__ . '/../Core/Form.php';
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/../Services/TenantDocuments.php';
require_once __DIR__ . '/BuildingController.php';

final class TenantController
{
    // Chuyển hồ sơ sang lưu trữ qua controller sau khi kiểm tra yêu cầu từ biểu mẫu.
    public static function archiveTenant(array $post): void
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        if (!Form::hasValidToken($post)) {
            http_response_code(403);
            echo 'Phiên biểu mẫu đã hết hiệu lực.';
            return;
        }
        $db = Database::getConnection();
        $buildingId = Form::id($post['building_id'] ?? null);
        $tenantId = Form::id($post['tenant_id'] ?? null);
        if ($buildingId === null || $tenantId === null) {
            http_response_code(422);
            echo 'Thiếu thông tin cư dân.';
            return;
        }
        try {
            self::archive($db, $user, $buildingId, $tenantId);
            $_SESSION['resident_notice'] = 'Đã lưu trữ hồ sơ cư dân và khóa tài khoản liên kết (nếu có).';
        } catch (DomainException $e) {
            $_SESSION['resident_notice'] = $e->getMessage();
        }
        header('Location: ' . Config::url('/manager/tenants/index.php?building_id=' . $buildingId), true, 303);
    }

    // Chọn tòa nhà và đọc danh sách hồ sơ mà tài khoản hiện tại có quyền xem.
    public static function index(array $get): ?array
    {
        $manager = AuthMiddleware::requireRole('manager');
        $db = Database::getConnection();
        $buildingContext = BuildingController::resolveContext($db, $manager, Form::id($get['building_id'] ?? null), isset($get['building_id']));
        $buildings = $buildingContext['buildings'];
        $buildingId = $buildingContext['building_id'];
        $building = $buildingContext['building'];
        if (isset($get['building_id']) && $building === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return null;
        }

        $residents = $buildingId === null ? [] : self::inBuilding($db, $manager, $buildingId);
        $activeTenantIds = [];
        if ($buildingId !== null && $residents) {
            $activeRows = $db->query("SELECT c.representative_id FROM contracts c WHERE c.status IN ('ACTIVE', 'DRAFT')
                UNION
                SELECT cm.tenant_id FROM contract_members cm JOIN contracts c ON c.id = cm.contract_id
                WHERE COALESCE(cm.is_active, 1) = 1 AND c.status IN ('ACTIVE', 'DRAFT')")->fetchAll(PDO::FETCH_COLUMN);
            $activeTenantIds = array_flip(array_map('intval', $activeRows));
        }
        $notice = $_SESSION['resident_notice'] ?? '';
        unset($_SESSION['resident_notice']);
        $title = 'Hồ sơ cư dân';
        $dashboardUrl = AuthMiddleware::dashboardUrl('manager');
        return compact(
            'buildings', 'buildingId', 'building', 'residents', 'activeTenantIds',
            'notice', 'title', 'dashboardUrl',
        );
    }

    // Kiểm tra dữ liệu liên hệ và xử lý tệp tải lên trước khi lưu thông tin hồ sơ.
    public static function edit(array $get): ?array
    {
        $manager = AuthMiddleware::requireRole('manager');
        return self::loadForm($manager, $get);
    }

    public static function saveTenant(array $get, array $post, array $files): ?array
    {
        $manager = AuthMiddleware::requireRole('manager');
        if (!Form::hasValidToken($post)) {
            http_response_code(403);
            echo 'Phiên biểu mẫu đã hết hiệu lực. Mở lại trang để tiếp tục.';
            return null;
        }

        $data = self::loadForm($manager, $get);
        if ($data === null) {
            return null;
        }
        $db = Database::getConnection();
        $buildingId = $data['buildingId'];
        $id = $data['id'];
        $values = $data['values'];
        $listUrl = $data['listUrl'];

        // Chỉ đọc các khóa đã có trong mảng biểu mẫu. POST không tự thêm được cột mới để lưu.
        foreach (array_keys($values) as $field) {
            $values[$field] = Form::text($post, $field);
        }

        // Chuẩn hóa về cùng một dạng trước khi kiểm tra trùng số điện thoại.
        $phone = self::normalizePhone($values['phone']);
        $errors = self::validate($values, $phone);
        if (!$errors) {
            // Lưu ảnh mới trước. controller trả khóa ảnh nào cần dọn sau khi cập nhật thành công.
            $documents = [];
            $stored = false;
            try {
                foreach (['front', 'back'] as $side) {
                    $key = TenantDocuments::upload($files['cccd_' . $side] ?? null);
                    if ($key !== null) {
                        $documents[$side] = $key;
                    }
                }

                // Chuyển dữ liệu đã kiểm tra sang controller để lưu đúng hồ sơ trong tòa hiện tại.
                $result = self::saveForManager($db, $manager, $buildingId, $id, [
                    'full_name' => $values['full_name'],
                    'cccd' => $values['cccd'],
                    'phone' => $phone === '' ? null : $phone,
                    'email' => $values['email'] === '' ? null : $values['email'],
                    'hometown' => $values['hometown'] === '' ? null : $values['hometown'],
                ], $documents);
                $stored = true;
                foreach ($result['replaced'] as $old) {
                    // Dọn ảnh cũ sau khi dữ liệu đã trỏ đến ảnh mới.
                    TenantDocuments::remove($old);
                }
                $_SESSION['resident_notice'] = 'Đã lưu hồ sơ cư dân.';
                header('Location: ' . $listUrl, true, 303);
                return null;
            } catch (InvalidArgumentException $failure) {
                $errors['cccd_' . $side] = $failure->getMessage();
            } catch (DomainException $failure) {
                $errors['details'] = $failure->getMessage();
            } catch (PDOException $failure) {
                if ((int) ($failure->errorInfo[1] ?? 0) !== 1062) {
                    throw $failure;
                }
                $field = str_contains($failure->getMessage(), 'cccd') ? 'cccd' : 'phone';
                $errors[$field] = $field === 'cccd'
                    ? 'CCCD đã có trong một hồ sơ khác.'
                    : 'Số điện thoại đã có trong một hồ sơ khác.';
            } finally {
                if (!$stored) {
                    // Nếu chỉ tải ảnh thành công nhưng lưu hồ sơ thất bại, dọn ảnh vừa tải.
                    foreach ($documents as $key) {
                        TenantDocuments::remove($key);
                    }
                }
            }
        }
        http_response_code(422);
        $data['values'] = $values;
        $data['errors'] = $errors;
        return $data;
    }

    private static function loadForm(User $manager, array $get): ?array
    {
        $db = Database::getConnection();
        $buildingId = Form::id($get['building_id'] ?? null);
        $building = $buildingId === null ? null : (BuildingController::visible($db, $manager, $buildingId)[0] ?? null);
        if ($building === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return null;
        }

        $id = Form::id($get['id'] ?? null);
        $resident = $id === null ? null : (self::inBuilding($db, $manager, $buildingId, $id)[0] ?? null);
        if (isset($get['id']) && $resident === null) {
            http_response_code(404);
            echo 'Không tìm thấy hồ sơ trong phạm vi của bạn.';
            return null;
        }

        $values = [];
        foreach (['full_name', 'cccd', 'phone', 'email', 'hometown'] as $field) {
            $values[$field] = $resident[$field] ?? '';
        }
        $listUrl = Config::url('/manager/tenants/index.php?building_id=' . $buildingId);
        $errors = [];

        $title = $id === null ? 'Thêm hồ sơ cư dân' : 'Sửa hồ sơ cư dân';
        $dashboardUrl = AuthMiddleware::dashboardUrl('manager');
        return compact(
            'buildingId', 'building', 'id', 'resident', 'values',
            'listUrl', 'errors', 'title', 'dashboardUrl',
        );
    }

    // Dùng ID hồ sơ và loại ảnh để chọn đúng tệp sau khi đã kiểm tra quyền.
    public static function document(array $get): void
    {
        $manager = AuthMiddleware::requireRole('manager');
        $buildingId = Form::id($get['building_id'] ?? null);
        $id = Form::id($get['id'] ?? null);
        $side = Form::text($get, 'side');
        if ($buildingId !== null && $id !== null && in_array($side, ['front', 'back'], true)) {
            $resident = self::inBuilding(Database::getConnection(), $manager, $buildingId, $id)[0] ?? null;
            if (TenantDocuments::send($resident['cccd_' . $side . '_key'] ?? null)) {
                return;
            }
        }
        http_response_code(404);
        echo 'Không tìm thấy ảnh giấy tờ trong phạm vi của bạn.';
    }

    // Kiểm tra họ tên, CCCD và liên hệ để trả lỗi thân thiện ngay trong biểu mẫu.
    private static function validate(array $values, string $phone): array
    {
        $errors = self::contactErrors($phone, $values['email']);
        if ($values['full_name'] === '' || mb_strlen($values['full_name'], 'UTF-8') > 100) {
            $errors['full_name'] = 'Nhập họ và tên, tối đa 100 ký tự.';
        }
        if (!preg_match('/^[0-9]{12}$/D', $values['cccd'])) {
            $errors['cccd'] = 'CCCD phải gồm đúng 12 chữ số.';
        }
        if (mb_strlen($values['hometown'], 'UTF-8') > 100) {
            $errors['hometown'] = 'Quê quán tối đa 100 ký tự.';
        }
        return $errors;
    }

    // Tìm hồ sơ theo ID tài khoản thay vì nhận ID hồ sơ từ biểu mẫu.
    public static function profile(): ?array
    {
        $user = AuthMiddleware::requireRole('tenant');
        return self::loadProfile($user);
    }

    public static function updateProfile(array $post): ?array
    {
        $user = AuthMiddleware::requireRole('tenant');
        if (!Form::hasValidToken($post)) {
            http_response_code(403);
            echo 'Phiên biểu mẫu đã hết hiệu lực. Mở lại trang để tiếp tục.';
            return null;
        }

        $data = self::loadProfile($user);
        $db = Database::getConnection();
        $profile = $data['profile'];

        if ($profile === null) {
            http_response_code(404);
            echo 'Chưa có hồ sơ liên kết với tài khoản.';
            return null;
        }

        $values = ['phone' => Form::text($post, 'phone'), 'email' => Form::text($post, 'email')];
        $phone = self::normalizePhone($values['phone']);
        $errors = self::contactErrors($phone, $values['email']);
        if (!$errors) {
            try {
                self::saveContact($db, (int) $user->getId(), [
                    'phone' => $phone === '' ? null : $phone,
                    'email' => $values['email'] === '' ? null : $values['email'],
                ]);
                $_SESSION['contact_notice'] = 'Đã cập nhật thông tin liên hệ.';
                header('Location: ' . Config::url('/tenant/profile.php'), true, 303);
                return null;
            } catch (DomainException $failure) {
                $errors['details'] = $failure->getMessage();
            } catch (PDOException $failure) {
                if ((int) ($failure->errorInfo[1] ?? 0) !== 1062) {
                    throw $failure;
                }
                $errors['phone'] = 'Số điện thoại đã có trong một hồ sơ khác.';
            }
        }
        http_response_code(422);
        $data['values'] = $values;
        $data['errors'] = $errors;
        return $data;
    }

    private static function loadProfile(User $user): array
    {
        $db = Database::getConnection();
        $userId = (int) $user->getId();
        $profile = self::forAccount($db, $userId);
        $values = ['phone' => $profile['phone'] ?? '', 'email' => $profile['email'] ?? ''];
        $errors = [];

        $notice = $_SESSION['contact_notice'] ?? '';
        unset($_SESSION['contact_notice']);
        $title = 'Hồ sơ của tôi';
        $dashboardUrl = AuthMiddleware::dashboardUrl('tenant');
        return compact(
            'profile', 'values', 'errors', 'notice', 'title',
            'dashboardUrl',
        );
    }

    // Lấy hồ sơ gắn với tòa qua tiếp nhận hoặc hợp đồng, theo phạm vi quản lý.
    public static function inBuilding(PDO $db, User $manager, int $buildingId, ?int $tenantId = null, bool $includeArchived = false): array
    {
        $isAdmin = strtolower($manager->getRole()) === 'admin';
        $buildingJoin = $isAdmin
            ? 'JOIN buildings b ON b.id = :building'
            : 'JOIN buildings b ON b.id = :building AND b.manager_id = :manager';
        $archivedFilter = $includeArchived ? '' : ' AND COALESCE(t.is_archived, 0) = 0';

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
        SELECT t.id, t.full_name, t.cccd, t.phone, t.email, t.hometown, t.user_id, t.cccd_front_key, t.cccd_back_key,
            COALESCE(t.is_archived, 0) AS is_archived, t.archived_at
        FROM tenants t $buildingJoin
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
        )$archivedFilter";
        $params = ['building' => $buildingId];
        if (!$isAdmin) {
            $params['manager'] = $manager->getId();
        }
        if ($tenantId !== null) {
            $sql .= ' AND t.id = :tenant';
            $params['tenant'] = $tenantId;
        }
        $statement = $db->prepare($sql . ' ORDER BY t.full_name, t.id');
        $statement->execute($params);

        return $statement->fetchAll();
    }

    // Dùng user_id để tra hồ sơ của chính người thuê đang đăng nhập.
    public static function forAccount(PDO $db, int $userId, bool $lock = false): ?array
    {
        $statement = $db->prepare('SELECT id, full_name, email, phone FROM tenants WHERE user_id = :user LIMIT 2'
            . ($lock ? ' FOR UPDATE' : ''));
        $statement->execute(['user' => $userId]);
        $profiles = $statement->fetchAll();
        return count($profiles) === 1 ? $profiles[0] : null;
    }

    // Đưa số điện thoại về dạng thống nhất trước khi kiểm tra trùng hoặc gửi thông báo.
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

    // Trả lỗi theo từng trường để dùng lại cùng quy tắc cho cả quản lý lẫn khách thuê.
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

    // Lưu hồ sơ theo quyền tòa nhà và trả khóa ảnh cũ để controller có thể dọn tệp thay thế.
    public static function saveForManager(PDO $db, User $manager, int $buildingId, ?int $id, array $profile, array $documents): array
    {
        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $manager, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }

            $current = null;
            if ($id !== null) {
                // Khi sửa, khóa hồ sơ để hai lượt cập nhật không cùng thay hoặc xóa ảnh cũ.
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
                // Hồ sơ mới thuộc tòa tiếp nhận. Hồ sơ có thể chưa được đưa vào hợp đồng hoặc gắn tài khoản.
                $insert = $db->prepare('INSERT INTO tenants (intake_building_id, full_name, cccd, phone, email, hometown,
                        cccd_front_key, cccd_back_key)
                    VALUES (:building, :full_name, :cccd, :phone, :email, :hometown, :front, :back)');
                $insert->execute($parameters + ['building' => $buildingId]);
                $id = (int) $db->lastInsertId();
            } else {
                // COALESCE giữ khóa ảnh cũ khi người dùng sửa hồ sơ mà không chọn ảnh thay thế.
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

    // Chỉ thay đổi trường liên hệ được phép, dựa vào tài khoản đang đăng nhập.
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

    // Khóa hồ sơ và tài khoản trước khi tạo liên kết một tài khoản với một người thuê.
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
            $profile = $db->prepare('SELECT user_id, COALESCE(is_archived, 0) AS is_archived FROM tenants WHERE id = :id FOR UPDATE');
            $profile->execute(['id' => $tenantId]);
            $row = $profile->fetch();
            // Từ chối khi hồ sơ không còn, đã lưu trữ hoặc đã được gắn tài khoản.
            if (!$row || $row['user_id'] !== null || (int) $row['is_archived'] === 1) {
                throw new DomainException('Chọn hồ sơ cư dân chưa lưu trữ và chưa có tài khoản.');
            }
            $duplicate = $db->prepare('SELECT id FROM tenants WHERE user_id = :user LIMIT 1');
            $duplicate->execute(['user' => $userId]);
            // Kiểm tra chiều ngược lại để cùng một tài khoản không được gắn vào hai hồ sơ.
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

    // Kiểm tra cư trú hiện tại trước khi lưu trữ hồ sơ và xử lý tài khoản liên kết.
    public static function archive(PDO $db, User $user, int $buildingId, int $tenantId): void
    {
        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $lock = $db->prepare('SELECT id, user_id, COALESCE(is_archived, 0) AS is_archived FROM tenants WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $tenantId]);
            $tenant = $lock->fetch();
            if (!$tenant || !self::inBuilding($db, $user, $buildingId, $tenantId, true)) {
                throw new DomainException('Hồ sơ không còn trong phạm vi quản lý.');
            }
            if ((int) $tenant['is_archived'] === 1) {
                throw new DomainException('Hồ sơ cư dân này đã được lưu trữ.');
            }

            $active = $db->prepare("SELECT 1 FROM contracts c
                WHERE c.representative_id = :t1 AND c.status IN ('ACTIVE', 'DRAFT')
                UNION ALL
                SELECT 1 FROM contract_members cm JOIN contracts c ON c.id = cm.contract_id
                WHERE cm.tenant_id = :t2 AND COALESCE(cm.is_active, 1) = 1 AND c.status IN ('ACTIVE', 'DRAFT')
                LIMIT 1 FOR UPDATE");
            $active->execute(['t1' => $tenantId, 't2' => $tenantId]);
            if ($active->fetchColumn() !== false) {
                throw new DomainException('Cư dân vẫn đang có hợp đồng hiệu lực hoặc đang ở ghép, chưa thể lưu trữ.');
            }

            $archive = $db->prepare('UPDATE tenants SET is_archived = 1, archived_at = NOW() WHERE id = :id');
            $archive->execute(['id' => $tenantId]);

            if ($tenant['user_id'] !== null) {
                $lockUser = $db->prepare('UPDATE users SET is_active = 0 WHERE id = :user_id');
                $lockUser->execute(['user_id' => (int) $tenant['user_id']]);
            }

            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Tìm số điện thoại trùng, bỏ qua chính hồ sơ đang sửa.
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
