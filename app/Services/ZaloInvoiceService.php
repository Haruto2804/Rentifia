<?php

// Đọc cấu hình, định dạng người nhận và gửi thông báo hóa đơn qua kênh Zalo đã chọn.

namespace App\Services;

use App\Core\Config;
use App\Model\Invoice;
use App\Model\Tenant;
use DomainException;
use PDO;
use PDOException;
use Throwable;

require_once __DIR__ . '/../Core/Config.php';
require_once __DIR__ . '/../Models/Invoice.php';
require_once __DIR__ . '/../Models/Tenant.php';

final class ZaloInvoiceService
{
    // Đọc chế độ gửi đang cấu hình để màn hình biết kênh dùng API hay chuyển thủ công.
    public static function mode(): string
    {
        return strtolower(trim(Config::get('ZALO_SEND_MODE', 'off')));
    }

    // Báo thiếu cấu hình trước khi quản lý yêu cầu gửi thông báo.
    public static function setupError(): ?string
    {
        if (!in_array(self::mode(), ['development', 'production'], true)) {
            return 'Kênh Zalo chưa bật.';
        }
        $appUrl = Config::get('APP_URL');
        $host = rtrim(strtolower((string) parse_url($appUrl, PHP_URL_HOST)), '.');
        if (filter_var($appUrl, FILTER_VALIDATE_URL) === false || parse_url($appUrl, PHP_URL_SCHEME) !== 'https'
            || !str_contains($host, '.') || str_ends_with($host, '.localhost')
            || (filter_var($host, FILTER_VALIDATE_IP)
                && !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))) {
            return 'Cài APP_URL thành địa chỉ HTTPS công khai đã khai báo trong mẫu Zalo.';
        }
        if (!function_exists('curl_init') || !preg_match('/^[a-zA-Z0-9]{1,64}$/D', Config::get('ZALO_TEMPLATE_ID'))) {
            return 'Cần bật PHP cURL và cấu hình mã mẫu tin Zalo đã duyệt.';
        }
        if (Config::get('ZALO_OA_REFRESH_TOKEN') !== '') {
            return ctype_digit(Config::get('ZALO_APP_ID')) && self::validHeaderValue(Config::get('ZALO_APP_SECRET'))
                ? null : 'Thiếu App ID hoặc khóa bí mật của ứng dụng Zalo.';
        }

        return self::validHeaderValue(Config::get('ZALO_OA_ACCESS_TOKEN')) ? null : 'Thiếu mã truy cập Zalo OA.';
    }

    // Chuẩn hóa số điện thoại lấy từ hồ sơ đại diện để gửi qua Zalo.
    public static function phone(array $invoice): ?string
    {
        $number = Tenant::normalizePhone((string) ($invoice['representative_phone'] ?? ''));
        return preg_match('/^(?:0|84)([35789][0-9]{8})$/D', $number, $parts) ? '84' . $parts[1] : null;
    }

    // Đọc lịch sử gửi theo ID hóa đơn để hiển thị trạng thái.
    public static function notification(PDO $db, int $invoiceId): ?array
    {
        $query = $db->prepare('SELECT tracking_id, message_id FROM invoice_zalo_notifications WHERE invoice_id = ? AND mode = ?');
        $query->execute([$invoiceId, self::mode()]);
        return $query->fetch() ?: null;
    }

    // Kiểm tra dữ liệu, gọi dịch vụ Zalo và lưu lại kết quả gửi để theo dõi.
    public static function send(PDO $db, array $invoice): void
    {
        $setupError = self::setupError();
        if ($setupError !== null) {
            throw new DomainException($setupError);
        }
        $amount = Invoice::amountToCollect($invoice);
        if ($amount === null) {
            throw new DomainException('Chỉ gửi tin Zalo cho hóa đơn còn phải thu.');
        }
        $phone = self::phone($invoice);
        if ($phone === null) {
            throw new DomainException('Hồ sơ người đại diện cần có số di động Việt Nam hợp lệ để gửi Zalo.');
        }
        $token = (string) ($invoice['public_token'] ?? '');
        if (!preg_match('/^[a-f0-9]{48}$/D', $token)) {
            throw new DomainException('Hóa đơn thiếu liên kết phiếu báo tiền hợp lệ.');
        }

        $invoiceId = (int) $invoice['id'];
        $mode = self::mode();
        $trackingId = bin2hex(random_bytes(16));
        $dueDate = strtotime((string) ($invoice['due_date'] ?? ''));
        $payload = [
            'phone' => $phone,
            'template_id' => Config::get('ZALO_TEMPLATE_ID'),
            'template_data' => [
                'customer_name' => $invoice['representative_name'],
                'invoice_code' => $invoice['invoice_code'],
                'room_code' => $invoice['room_code'],
                'amount_due' => str_ends_with($amount, '.00') ? substr($amount, 0, -3) : $amount,
                'due_date' => $dueDate === false ? 'Chưa ấn định' : date('d/m/Y', $dueDate),
                'invoice_token' => $token,
            ],
            'tracking_id' => $trackingId,
        ];
        if ($mode === 'development') {
            $payload['mode'] = 'development';
        }
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (self::notification($db, $invoiceId) !== null) {
            throw new DomainException('Hóa đơn đã có yêu cầu gửi Zalo. Xem trạng thái trong chi tiết hóa đơn.');
        }
        $accessToken = self::accessToken($db);

        // Giữ dấu gửi trước khi gọi API để một hóa đơn chỉ phát sinh một yêu cầu đang xử lý.
        try {
            $insert = $db->prepare('INSERT INTO invoice_zalo_notifications (invoice_id, mode, tracking_id) VALUES (?, ?, ?)');
            $insert->execute([$invoiceId, $mode, $trackingId]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) !== 1062) {
                throw $e;
            }
            throw new DomainException('Hóa đơn đã có yêu cầu gửi Zalo. Xem trạng thái trong chi tiết hóa đơn.');
        }

        [$httpStatus, $result, $transportError] = self::post('https://business.openapi.zalo.me/message/template', $body, [
            'Content-Type: application/json',
            'access_token: ' . $accessToken,
        ]);
        $code = filter_var($result['error'] ?? null, FILTER_VALIDATE_INT);
        $failedToConnect = in_array($transportError, [
            CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_RESOLVE_PROXY, CURLE_COULDNT_CONNECT,
            CURLE_SSL_CONNECT_ERROR, CURLE_SSL_CACERT, CURLE_SSL_CACERT_BADFILE,
        ], true);
        $rejected = $httpStatus >= 200 && $httpStatus < 500 && $code !== false && $code !== 0;
        if ($failedToConnect || $rejected) {
            $delete = $db->prepare('DELETE FROM invoice_zalo_notifications WHERE invoice_id = ? AND mode = ? AND tracking_id = ?');
            $delete->execute([$invoiceId, $mode, $trackingId]);
            if ($failedToConnect) {
                throw new DomainException('Chưa kết nối được tới Zalo. Kiểm tra mạng và chứng chỉ PHP cURL rồi thử lại.');
            }
            throw new DomainException("Zalo từ chối yêu cầu gửi (mã {$code}). Tra bảng mã lỗi Zalo trước khi thử lại.");
        }
        $messageId = $result['data']['msg_id'] ?? null;
        if ($httpStatus < 200 || $httpStatus >= 300 || $code !== 0 || !is_string($messageId) || $messageId === '' || strlen($messageId) > 128) {
            throw new DomainException('Chưa xác định kết quả gửi Zalo. Tra cứu bằng mã đối soát trên chi tiết hóa đơn.');
        }

        $update = $db->prepare('UPDATE invoice_zalo_notifications SET message_id = ? WHERE invoice_id = ? AND mode = ?');
        $update->execute([$messageId, $invoiceId, $mode]);
    }

    // Lấy hoặc làm mới token dùng khi gọi API Zalo theo cấu hình đã lưu.
    private static function accessToken(PDO $db): string
    {
        $initialRefresh = Config::get('ZALO_OA_REFRESH_TOKEN');
        if ($initialRefresh === '') {
            return Config::get('ZALO_OA_ACCESS_TOKEN');
        }

        $appId = Config::get('ZALO_APP_ID');
        $credentialId = hash('sha256', $appId . ':' . $initialRefresh);
        $db->beginTransaction();
        try {
            $insert = $db->prepare('INSERT INTO zalo_oa_tokens (credential_id, refresh_token) VALUES (?, ?)
                ON DUPLICATE KEY UPDATE credential_id = credential_id');
            $insert->execute([$credentialId, $initialRefresh]);
            $select = $db->prepare('SELECT access_token, refresh_token, expires_at FROM zalo_oa_tokens WHERE credential_id = ? FOR UPDATE');
            $select->execute([$credentialId]);
            $credentials = $select->fetch();
            $access = $credentials['access_token'];
            if ($credentials['expires_at'] <= time() + 60) {
                [$status, $result] = self::post('https://oauth.zaloapp.com/v4/oa/access_token', http_build_query([
                    'app_id' => $appId,
                    'refresh_token' => $credentials['refresh_token'],
                    'grant_type' => 'refresh_token',
                ]), ['Content-Type: application/x-www-form-urlencoded', 'secret_key: ' . Config::get('ZALO_APP_SECRET')]);
                $access = $result['access_token'] ?? '';
                $refresh = $result['refresh_token'] ?? '';
                $expiresIn = (int) ($result['expires_in'] ?? 0);
                if ($status !== 200 || !self::validHeaderValue($access) || !self::validHeaderValue($refresh) || $expiresIn <= 60) {
                    throw new DomainException('Chưa làm mới được mã truy cập Zalo. Kiểm tra kết nối và quyền của ứng dụng OA.');
                }
                $update = $db->prepare('UPDATE zalo_oa_tokens SET access_token = ?, refresh_token = ?, expires_at = ? WHERE credential_id = ?');
                $update->execute([$access, $refresh, time() + $expiresIn, $credentialId]);
            }
            $db->commit();
            return $access;
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    // Kiểm tra giá trị trước khi đưa vào header HTTP.
    private static function validHeaderValue(mixed $value): bool
    {
        return is_string($value) && (bool) preg_match('/^[\x21-\x7E]+$/D', $value);
    }

    // Gửi nội dung HTTP đến dịch vụ và trả thông tin phản hồi cho bước lưu trạng thái.
    private static function post(string $url, string $body, array $headers): array
    {
        $request = curl_init($url);
        curl_setopt_array($request, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 8,
        ]);
        $response = curl_exec($request);
        $status = (int) curl_getinfo($request, CURLINFO_RESPONSE_CODE);
        $decoded = is_string($response) ? json_decode($response, true) : null;

        return [$status, is_array($decoded) ? $decoded : [], curl_errno($request)];
    }
}
