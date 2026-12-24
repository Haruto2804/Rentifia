<?php

// Mở phiếu báo tiền chỉ đọc bằng token. Người nhận có thể xem hóa đơn và QR từ liên kết đã gửi.

namespace App\Controllers\Guest;

use App\Core\Database;
use App\Core\Form;
use App\Controllers\Domain\InvoiceController;
use App\Services\InvoiceVietQr;

require_once __DIR__ . '/../../Core/Database.php';
require_once __DIR__ . '/../../Core/Form.php';
require_once __DIR__ . '/../Domain/InvoiceController.php';
require_once __DIR__ . '/../../Services/InvoiceVietQr.php';

final class PublicInvoiceController
{
    // Tra token hợp lệ trước khi đọc các dòng tính tiền và dựng mã VietQR.
    public static function show(): ?array
    {
        header('Cache-Control: private, no-store');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');
        $token = Form::text($_GET, 'token');
        $db = Database::getConnection();
        $invoice = InvoiceController::findByPublicToken($db, $token);
        if ($invoice === null) {
            http_response_code(404);
            echo 'Không tìm thấy hóa đơn hoặc liên kết không hợp lệ.';
            return null;
        }

        $details = InvoiceController::details($db, (int) $invoice['id']);
        $paymentQr = InvoiceVietQr::png($invoice);
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        return compact(
            'invoice', 'details', 'paymentQr', 'escape',
        );
    }
}
