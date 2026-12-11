<?php

// Xác thực webhook ở cửa vào HTTP. Model SePayTransaction chịu trách nhiệm đối chiếu với hóa đơn.

namespace App\Controllers;

use App\Core\Config;
use App\Core\Database;
use App\Core\Form;
use App\Middlewares\AuthMiddleware;
use App\Model\SePayTransaction;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Throwable;

require_once __DIR__ . '/../Core/Form.php';
require_once __DIR__ . '/../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../Models/SePayTransaction.php';

final class SePayController
{
    private const MAX_BODY = 65536;

    public static function webhook(): void
    {
        // Thiếu khóa HMAC thì điểm nhận webhook chưa sẵn sàng.
        $secret = Config::get('SEPAY_WEBHOOK_SECRET');
        if (trim($secret) === '') {
            self::reply(503);
            return;
        }
        // Giữ nguyên nội dung HTTP để xác minh chữ ký. Đọc thêm một byte để phát hiện quá giới hạn.
        $requestBody = file_get_contents('php://input', false, null, 0, self::MAX_BODY + 1);
        if ($requestBody === false || strlen($requestBody) > self::MAX_BODY) {
            self::reply(413);
            return;
        }

        $timestamp = $_SERVER['HTTP_X_SEPAY_TIMESTAMP'] ?? '';
        $receivedSignature = $_SERVER['HTTP_X_SEPAY_SIGNATURE'] ?? '';

        // SePay gửi thời gian Unix tính theo giây. Chấp nhận độ lệch tối đa 5 phút.
        if (!preg_match('/^[0-9]{10}$/D', $timestamp) || abs(time() - (int) $timestamp) > 300) {
            self::reply(401);
            return;
        }

        // Tính chữ ký từ thời gian, dấu chấm và đúng nội dung giao dịch đã nhận.
        $signedMessage = $timestamp . '.' . $requestBody;
        $expectedSignature = 'sha256=' . hash_hmac('sha256', $signedMessage, $secret);
        if (!hash_equals($expectedSignature, $receivedSignature)) {
            self::reply(401);
            return;
        }

        // Chỉ giải mã và kiểm tra dữ liệu giao dịch sau khi chữ ký đã khớp.
        $payload = json_decode($requestBody, true);
        if (!is_array($payload) || !is_int($payload['id'] ?? null) || $payload['id'] < 0
            || !in_array($payload['transferType'] ?? null, ['in', 'out'], true)) {
            self::reply(422);
            return;
        }

        // ID 0 là báo có thử từ màn hình thiết lập webhook.
        if ($payload['id'] === 0 || $payload['transferType'] === 'out') {
            self::reply(200);
            return;
        }
        try {
            // Model tự tìm hóa đơn hoặc lưu lý do cần kiểm tra cho Admin.
            $db = Database::getConnection();
            $transfer = self::transfer($payload);
            SePayTransaction::receive($db, $transfer);
            self::reply(200);
        } catch (InvalidArgumentException) {
            self::reply(422);
        } catch (Throwable $error) {
            error_log('Rentifia: lỗi ghi nhận báo có SePay (' . $error::class . ').');
            self::reply(500);
        }
    }

    // Admin xem các báo có mới nhất. Model đọc dư một hàng để xác định có trang tiếp theo.
    public static function index(): void
    {
        AuthMiddleware::requireRole('admin');
        $reviewOnly = ($_GET['status'] ?? '') === 'review';
        $page = min(100000, Form::id($_GET['page'] ?? null) ?? 1);
        $transfers = SePayTransaction::recent(Database::getConnection(), $reviewOnly, $page);
        $hasNextPage = count($transfers) > SePayTransaction::PAGE_SIZE;
        if ($hasNextPage) {
            array_pop($transfers);
        }
        $configured = trim(Config::get('SEPAY_WEBHOOK_SECRET')) !== '';
        $title = 'Giao dịch SePay';
        $dashboardUrl = AuthMiddleware::dashboardUrl('admin');
        $pageView = __DIR__ . '/../Views/admin/sepay/index.php';
        require __DIR__ . '/../Views/layouts/workspace.php';
    }

    private static function transfer(array $payload): array
    {
        // Kiểm tra tiền VND nguyên, thời điểm theo giờ Việt Nam và tài khoản trên báo có.
        $amount = $payload['transferAmount'] ?? null;
        $date = self::field($payload, 'transactionDate', 19);
        if (!preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $date)) {
            throw new InvalidArgumentException('Invalid SePay transfer date.');
        }
        $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $date, new DateTimeZone('Asia/Ho_Chi_Minh'));
        $account = self::field($payload, 'accountNumber', 64);
        $gateway = self::field($payload, 'gateway', 64);
        if (!is_int($amount) || $amount <= 0 || $amount > 9999999999999 || $gateway === ''
            || !$parsedDate || $parsedDate->format('Y-m-d H:i:s') !== $date
            || !preg_match('/^[A-Za-z0-9]{4,64}$/D', $account)) {
            throw new InvalidArgumentException('Invalid SePay transfer.');
        }

        // Đổi tên các trường do SePay gửi sang tên cột mà model sẽ lưu trong MySQL.
        return [
            'sepay_id' => $payload['id'],
            'gateway' => $gateway,
            'account_number' => $account,
            'sub_account' => self::field($payload, 'subAccount', 64, true),
            'transaction_at' => $date,
            'amount' => $amount,
            'bank_reference' => self::field($payload, 'referenceCode', 100, true),
            'content' => self::field($payload, 'content', 4000),
        ];
    }

    // Nhận trường chuỗi trong JSON và kiểm tra độ dài. Trường tùy chọn bị thiếu dùng chuỗi rỗng.
    private static function field(array $payload, string $key, int $limit, bool $optional = false): string
    {
        $value = $payload[$key] ?? ($optional ? '' : null);
        if (!is_string($value) || mb_strlen($value, 'UTF-8') > $limit) {
            throw new InvalidArgumentException('Invalid SePay field.');
        }
        return trim($value);
    }

    // Trả mã HTTP cùng nội dung JSON để SePay phân biệt xử lý thành công với lỗi.
    private static function reply(int $status): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo $status === 200 ? '{"success": true}' : '{"success": false}';
    }
}
