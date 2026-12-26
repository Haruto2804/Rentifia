<?php

require_once __DIR__ . '/../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Core/Form.php';
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/BuildingController.php';

final class ReportController
{
    // Dùng bộ lọc kỳ và tòa nhà để lấy số liệu vận hành từ ReportController.
    public static function index(array $get): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $db = Database::getConnection();
        $buildings = BuildingController::visible($db, $user);
        $buildingId = isset($get['building_id']) && $get['building_id'] !== ''
            ? Form::id($get['building_id'])
            : null;
        if (isset($get['building_id']) && $get['building_id'] !== '' && ($buildingId === null || !BuildingController::visible($db, $user, $buildingId))) {
            http_response_code(404);
            echo 'Không tìm thấy tòa nhà trong phạm vi của bạn.';
            return null;
        }

        $year = isset($get['year']) && $get['year'] !== '' ? Form::id($get['year']) : null;
        $month = isset($get['month']) && $get['month'] !== '' ? Form::id($get['month']) : null;
        if ($month !== null && ($month < 1 || $month > 12)) {
            $month = null;
        }

        $report = self::summary($db, $user, $buildingId, $year, $month);
        $title = 'Báo cáo vận hành & công nợ';
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        return compact(
            'buildings', 'buildingId', 'year', 'month', 'report',
            'title', 'dashboardUrl',
        );
    }

    // Xác định các tòa người dùng được phép xem trước khi cộng số liệu theo kỳ.
    public static function summary(PDO $db, User $user, ?int $buildingId = null, ?int $year = null, ?int $month = null): array
    {
        $buildings = BuildingController::inventory($db, $user, $buildingId);
        if (!$buildings) {
            return [
                'buildings' => [],
                'totals' => [
                    'room_count' => 0,
                    'occupied_count' => 0,
                    'available_count' => 0,
                    'occupancy_rate' => 0.0,
                    'total_billed' => '0.00',
                    'total_collected' => '0.00',
                    'outstanding_debt' => '0.00',
                    'overdue_count' => 0,
                ],
            ];
        }

        // Dùng các ID đã được kiểm tra quyền làm phạm vi chung cho tất cả câu tổng hợp.
        $ids = array_map('intval', array_column($buildings, 'id'));
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));

        $periodFilter = '';
        $periodParams = [];
        if ($year !== null) {
            $periodFilter .= ' AND i.billing_year = ?';
            $periodParams[] = $year;
        }
        if ($month !== null) {
            $periodFilter .= ' AND i.billing_month = ?';
            $periodParams[] = $month;
        }

        // Doanh thu phát sinh kỳ (không cộng lại previous_debt để tránh đếm trùng nợ cũ)
        $billedStmt = $db->prepare("SELECT r.building_id,
                COALESCE(SUM(GREATEST(0, COALESCE(i.room_amount, 0) + COALESCE(i.utility_amount, 0) + COALESCE(i.service_amount, 0) - COALESCE(i.discount_or_deduction, 0))), 0) AS total_billed
            FROM invoices i
            JOIN rooms r ON r.id = i.room_id
            WHERE r.building_id IN ($placeholders) AND UPPER(i.status) <> 'CANCELLED' $periodFilter
            GROUP BY r.building_id");
        $billedStmt->execute(array_merge($ids, $periodParams));
        $billedMap = $billedStmt->fetchAll(PDO::FETCH_KEY_PAIR);

        // Cộng phiếu thu theo kỳ của hóa đơn được thanh toán. Một hóa đơn có thể có nhiều phiếu.
        $payPeriod = '';
        $payParams = [];
        if ($year !== null) {
            $payPeriod .= ' AND i.billing_year = ?';
            $payParams[] = $year;
        }
        if ($month !== null) {
            $payPeriod .= ' AND i.billing_month = ?';
            $payParams[] = $month;
        }
        $paidStmt = $db->prepare("SELECT r.building_id, COALESCE(SUM(p.amount_paid), 0) AS total_collected
            FROM payments p
            JOIN invoices i ON i.id = p.invoice_id
            JOIN rooms r ON r.id = i.room_id
            WHERE r.building_id IN ($placeholders) $payPeriod
            GROUP BY r.building_id");
        $paidStmt->execute(array_merge($ids, $payParams));
        $paidMap = $paidStmt->fetchAll(PDO::FETCH_KEY_PAIR);

        // Dư nợ hiện tại (chỉ tính các hóa đơn chưa chuyển nợ để không thu/đếm hai lần)
        $debtStmt = $db->prepare("SELECT r.building_id,
                COALESCE(SUM(GREATEST(0, COALESCE(i.total_amount, 0) - COALESCE(i.paid_amount, 0))), 0) AS outstanding_debt,
                COUNT(CASE WHEN i.due_date < CURRENT_DATE AND i.total_amount > COALESCE(i.paid_amount, 0) THEN 1 END) AS overdue_count
            FROM invoices i
            JOIN rooms r ON r.id = i.room_id
            WHERE r.building_id IN ($placeholders)
              AND i.carried_to_invoice_id IS NULL
              AND UPPER(i.status) IN ('UNPAID', 'PARTIAL', 'OVERDUE')
            GROUP BY r.building_id");
        $debtStmt->execute($ids);
        $debtMap = $debtStmt->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);

        $rows = [];
        $totRooms = 0;
        $totOcc = 0;
        $totAvail = 0;
        $totBilled = 0.0;
        $totCollected = 0.0;
        $totDebt = 0.0;
        $totOverdue = 0;

        foreach ($buildings as $b) {
            $bid = (int) $b['id'];
            $rooms = (int) ($b['room_count'] ?? 0);
            $occ = (int) ($b['occupied_count'] ?? 0);
            $avail = (int) ($b['available_count'] ?? 0);
            // Một tòa có thể chưa phát sinh hóa đơn hoặc phiếu thu nên chưa có trong mảng tổng hợp.
            $billed = (float) ($billedMap[$bid] ?? 0);
            $collected = (float) ($paidMap[$bid] ?? 0);
            $debt = (float) ($debtMap[$bid]['outstanding_debt'] ?? 0);
            $overdue = (int) ($debtMap[$bid]['overdue_count'] ?? 0);

            $totRooms += $rooms;
            $totOcc += $occ;
            $totAvail += $avail;
            $totBilled += $billed;
            $totCollected += $collected;
            $totDebt += $debt;
            $totOverdue += $overdue;

            // Ghép kết quả vào dòng của từng tòa, còn các biến tot được trả về ở phần tổng cộng.
            $rows[] = $b + [
                'occupancy_rate' => $rooms > 0 ? round(($occ / $rooms) * 100, 1) : 0.0,
                'total_billed' => number_format($billed, 2, '.', ''),
                'total_collected' => number_format($collected, 2, '.', ''),
                'outstanding_debt' => number_format($debt, 2, '.', ''),
                'overdue_count' => $overdue,
            ];
        }

        return [
            'buildings' => $rows,
            'totals' => [
                'room_count' => $totRooms,
                'occupied_count' => $totOcc,
                'available_count' => $totAvail,
                'occupancy_rate' => $totRooms > 0 ? round(($totOcc / $totRooms) * 100, 1) : 0.0,
                'total_billed' => number_format($totBilled, 2, '.', ''),
                'total_collected' => number_format($totCollected, 2, '.', ''),
                'outstanding_debt' => number_format($totDebt, 2, '.', ''),
                'overdue_count' => $totOverdue,
            ],
        ];
    }
}
