<?php

require_once __DIR__ . '/../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Core/Config.php';
require_once __DIR__ . '/../Core/Form.php';
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/BuildingController.php';
require_once __DIR__ . '/ContractController.php';

final class ServiceController
{
    // Mở danh mục dịch vụ và kiểm tra biểu mẫu trước khi tạo hoặc sửa đơn giá.
    public static function index(array $get): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        return self::loadPage($user, $get);
    }

    public static function saveService(array $get, array $post): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        if (!Form::hasValidToken($post)) {
            http_response_code(403);
            echo 'Phiên biểu mẫu đã hết hiệu lực.';
            return null;
        }

        $data = self::loadPage($user, $get);
        if ($data === null) {
            return null;
        }
        if ($data['building'] === null) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return null;
        }
        $db = Database::getConnection();
        $buildingId = $data['buildingId'];
        $errors = $data['errors'];

        $serviceId = Form::id($post['service_id'] ?? null);
        $name = Form::text($post, 'name');
        $calcType = strtoupper(Form::text($post, 'calc_type'));
        $price = Form::text($post, 'current_price');
        $unit = Form::text($post, 'unit');
        $isActive = isset($post['is_active']) ? 1 : 0;

        if ($name === '' || mb_strlen($name, 'UTF-8') > 100) {
            $errors[] = 'Nhập tên dịch vụ (tối đa 100 ký tự).';
        }
        if (!isset(self::CALC_TYPES[$calcType])) {
            $errors[] = 'Chọn cách tính giá hợp lệ.';
        }
        if (!preg_match('/^[0-9]{1,16}(?:\.[0-9]{1,2})?$/D', $price)) {
            $errors[] = 'Đơn giá dịch vụ không hợp lệ.';
        }
        if ($unit === '' || mb_strlen($unit, 'UTF-8') > 20) {
            $errors[] = 'Nhập đơn vị tính (tối đa 20 ký tự).';
        }

        if (!$errors) {
            try {
                self::save($db, $user, $buildingId, $serviceId, [
                    'name' => $name,
                    'calc_type' => $calcType,
                    'current_price' => $price,
                    'unit' => $unit,
                    'is_active' => $isActive,
                ]);
                $_SESSION['service_notice'] = $serviceId === null ? 'Đã thêm dịch vụ tòa nhà.' : 'Đã cập nhật đơn giá dịch vụ.';
                header('Location: ' . Config::url('/manager/services/index.php?building_id=' . $buildingId), true, 303);
                return null;
            } catch (DomainException $e) {
                $errors[] = $e->getMessage();
            }
        }
        http_response_code(422);
        $data['errors'] = $errors;
        return $data;
    }

    private static function loadPage(User $user, array $get): ?array
    {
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

        $errors = [];

        $services = $buildingId === null ? [] : self::inBuilding($db, $user, $buildingId);
        $notice = $_SESSION['service_notice'] ?? '';
        unset($_SESSION['service_notice']);
        $title = 'Bảng giá dịch vụ';
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        return compact(
            'buildings', 'buildingId', 'building', 'errors', 'services',
            'notice', 'title', 'dashboardUrl',
        );
    }

    // Tách đăng ký và xóa dịch vụ theo hợp đồng, sau khi xác nhận phạm vi thao tác.
    public static function contractServices(array $post): void
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        if (!Form::hasValidToken($post)) {
            http_response_code(403);
            echo 'Phiên biểu mẫu đã hết hiệu lực.';
            return;
        }
        $db = Database::getConnection();
        $buildingId = Form::id($post['building_id'] ?? null);
        $contractId = Form::id($post['contract_id'] ?? null);
        $serviceId = Form::id($post['service_id'] ?? null);
        $action = Form::text($post, 'action');
        if ($buildingId === null || $contractId === null || $serviceId === null) {
            http_response_code(422);
            echo 'Thiếu thông tin hợp đồng hoặc dịch vụ.';
            return;
        }
        try {
            if ($action === 'remove') {
                self::removeFromContract($db, $user, $buildingId, $contractId, $serviceId);
                $_SESSION['contract_notice'] = 'Đã hủy đăng ký dịch vụ khỏi hợp đồng.';
            } else {
                $qty = Form::id($post['quantity'] ?? 1) ?? 1;
                self::registerForContract($db, $user, $buildingId, $contractId, $serviceId, $qty);
                $_SESSION['contract_notice'] = 'Đã cập nhật dịch vụ cho hợp đồng.';
            }
        } catch (DomainException $e) {
            $_SESSION['contract_notice'] = $e->getMessage();
        }
        header('Location: ' . Config::url('/manager/contracts/show.php?building_id=' . $buildingId . '&id=' . $contractId), true, 303);
    }

    public const CALC_TYPES = [
        'FIXED_ROOM' => 'Cố định theo phòng/tháng',
        'PER_UNIT' => 'Theo số lượng đăng ký',
        'PER_PERSON' => 'Theo số người ở',
        'METER' => 'Theo chỉ số công tơ (Điện/Nước)',
    ];

    // Lấy dịch vụ trong phạm vi tòa và có thể giới hạn ở các dịch vụ đang hoạt động.
    public static function inBuilding(PDO $db, User $user, int $buildingId, bool $activeOnly = false): array
    {
        if (!BuildingController::visible($db, $user, $buildingId)) {
            return [];
        }
        // Màn quản lý cần thấy cả dịch vụ ngưng. Form hợp đồng và tính công tơ dùng danh sách đang hoạt động.
        $sql = 'SELECT id, building_id, name, calc_type, current_price, unit, COALESCE(is_active, 1) AS is_active
            FROM services
            WHERE building_id = :building' . ($activeOnly ? ' AND COALESCE(is_active, 1) = 1' : '') . '
            ORDER BY id';
        $statement = $db->prepare($sql);
        $statement->execute(['building' => $buildingId]);
        return $statement->fetchAll();
    }

    // Kiểm tra loại cách tính và quyền tòa nhà trước khi ghi đơn giá.
    public static function save(PDO $db, User $user, int $buildingId, ?int $serviceId, array $data): int
    {
        $calcType = strtoupper($data['calc_type'] ?? '');
        if (!isset(self::CALC_TYPES[$calcType])) {
            throw new DomainException('Cách tính giá dịch vụ không hợp lệ.');
        }

        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }

            if ($serviceId === null) {
                $statement = $db->prepare('INSERT INTO services (building_id, name, calc_type, current_price, unit, is_active)
                    VALUES (:building, :name, :calc_type, :current_price, :unit, :is_active)');
                $statement->execute([
                    'building' => $buildingId,
                    'name' => $data['name'],
                    'calc_type' => $calcType,
                    'current_price' => $data['current_price'],
                    'unit' => $data['unit'],
                    'is_active' => !empty($data['is_active']) ? 1 : 0,
                ]);
                $serviceId = (int) $db->lastInsertId();
            } else {
                // Khóa theo cả ID dịch vụ và tòa để chỉnh đúng bảng giá.
                $check = $db->prepare('SELECT id FROM services WHERE id = :id AND building_id = :building FOR UPDATE');
                $check->execute(['id' => $serviceId, 'building' => $buildingId]);
                if (!$check->fetchColumn()) {
                    throw new DomainException('Không tìm thấy dịch vụ trong tòa nhà.');
                }
                $statement = $db->prepare('UPDATE services
                    SET name = :name, calc_type = :calc_type, current_price = :current_price,
                        unit = :unit, is_active = :is_active
                    WHERE id = :id AND building_id = :building');
                $statement->execute([
                    'name' => $data['name'],
                    'calc_type' => $calcType,
                    'current_price' => $data['current_price'],
                    'unit' => $data['unit'],
                    'is_active' => !empty($data['is_active']) ? 1 : 0,
                    'id' => $serviceId,
                    'building' => $buildingId,
                ]);
            }

            $db->commit();
            return $serviceId;
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Trả dịch vụ đã đăng ký kèm số lượng, loại tính và giá để tính hóa đơn.
    public static function forContract(PDO $db, int $contractId): array
    {
        // contract_services có số lượng đã đăng ký. services có tên, đơn giá và cách tính.
        $statement = $db->prepare('SELECT cs.id, cs.contract_id, cs.service_id, cs.quantity,
                s.name, s.calc_type, s.current_price, s.unit
            FROM contract_services cs
            JOIN services s ON s.id = cs.service_id
            WHERE cs.contract_id = :contract_id
            ORDER BY s.id');
        $statement->execute(['contract_id' => $contractId]);
        return $statement->fetchAll();
    }

    // Chỉ gắn dịch vụ của cùng tòa vào hợp đồng đã kiểm tra phạm vi.
    public static function registerForContract(PDO $db, User $user, int $buildingId, int $contractId, int $serviceId, int $quantity): void
    {
        if ($quantity < 1 || $quantity > 100) {
            throw new DomainException('Số lượng đăng ký dịch vụ cần từ 1 đến 100.');
        }

        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $contract = ContractController::inBuilding($db, $user, $buildingId, '', $contractId, true)[0] ?? null;
            if ($contract === null || !in_array(strtoupper($contract['status'] ?? ''), ['ACTIVE', 'DRAFT'], true)) {
                throw new DomainException('Chỉ đăng ký dịch vụ cho hợp đồng đang hiệu lực hoặc đặt cọc.');
            }

            $svcStmt = $db->prepare('SELECT id, building_id, calc_type, COALESCE(is_active, 1) AS is_active
                FROM services WHERE id = :id FOR UPDATE');
            $svcStmt->execute(['id' => $serviceId]);
            $service = $svcStmt->fetch();
            if (!$service || (int) $service['building_id'] !== $buildingId) {
                throw new DomainException('Dịch vụ không thuộc cùng tòa nhà với hợp đồng.');
            }
            if (!(bool) $service['is_active']) {
                throw new DomainException('Dịch vụ này đang tạm ngưng áp dụng.');
            }
            if (strtoupper($service['calc_type'] ?? '') === 'METER') {
                throw new DomainException('Dịch vụ điện/nước theo công tơ được tính tự động từ bản chốt chỉ số.');
            }

            // Khóa hợp đồng + dịch vụ chỉ có một dòng. Đăng ký lại cập nhật số lượng dòng đó.
            $upsert = $db->prepare('INSERT INTO contract_services (contract_id, service_id, quantity)
                VALUES (:contract_id, :service_id, :quantity)
                ON DUPLICATE KEY UPDATE quantity = VALUES(quantity)');
            $upsert->execute([
                'contract_id' => $contractId,
                'service_id' => $serviceId,
                'quantity' => $quantity,
            ]);
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    // Bỏ dịch vụ khỏi hợp đồng theo đúng tòa nhà được phép thao tác.
    public static function removeFromContract(PDO $db, User $user, int $buildingId, int $contractId, int $serviceId): void
    {
        $db->beginTransaction();
        try {
            if (!BuildingController::visible($db, $user, $buildingId, true)) {
                throw new DomainException('Tòa nhà không còn trong phạm vi quản lý.');
            }
            $contract = ContractController::inBuilding($db, $user, $buildingId, '', $contractId, true)[0] ?? null;
            if ($contract === null) {
                throw new DomainException('Không tìm thấy hợp đồng.');
            }
            $statement = $db->prepare('DELETE FROM contract_services WHERE contract_id = :contract_id AND service_id = :service_id');
            $statement->execute(['contract_id' => $contractId, 'service_id' => $serviceId]);
            $db->commit();
        } catch (Throwable $failure) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }
}
