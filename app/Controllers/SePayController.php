<?php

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
        $secret = Config::get('SEPAY_WEBHOOK_SECRET');
        if (trim($secret) === '') {
            self::reply(503);
            return;
        }
        $body = file_get_contents('php://input', false, null, 0, self::MAX_BODY + 1);
        if ($body === false || strlen($body) > self::MAX_BODY) {
            self::reply(413);
            return;
        }

        $timestamp = $_SERVER['HTTP_X_SEPAY_TIMESTAMP'] ?? '';
        $signature = $_SERVER['HTTP_X_SEPAY_SIGNATURE'] ?? '';
        if (!preg_match('/^[0-9]{10}$/D', $timestamp) || abs(time() - (int) $timestamp) > 300
            || !hash_equals('sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret), $signature)) {
            self::reply(401);
            return;
        }
        $payload = json_decode($body, true);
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
            SePayTransaction::receive(Database::getConnection(), self::transfer($payload));
            self::reply(200);
        } catch (InvalidArgumentException) {
            self::reply(422);
        } catch (Throwable $error) {
            error_log('Rentifia: lỗi ghi nhận báo có SePay (' . $error::class . ').');
            self::reply(500);
        }
    }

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

    private static function field(array $payload, string $key, int $limit, bool $optional = false): string
    {
        $value = $payload[$key] ?? ($optional ? '' : null);
        if (!is_string($value) || mb_strlen($value, 'UTF-8') > $limit) {
            throw new InvalidArgumentException('Invalid SePay field.');
        }
        return trim($value);
    }

    private static function reply(int $status): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo $status === 200 ? '{"success": true}' : '{"success": false}';
    }
}
