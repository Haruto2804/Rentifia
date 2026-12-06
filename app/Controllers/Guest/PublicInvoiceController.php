<?php

namespace App\Controllers\Guest;

use App\Core\Database;
use App\Core\Form;
use App\Model\Invoice;

require_once __DIR__ . '/../../Core/Database.php';
require_once __DIR__ . '/../../Core/Form.php';
require_once __DIR__ . '/../../Models/Invoice.php';

final class PublicInvoiceController
{
    public static function show(): void
    {
        $token = Form::text($_GET, 'token');
        $db = Database::getConnection();
        $invoice = Invoice::findByPublicToken($db, $token);
        if ($invoice === null) {
            http_response_code(404);
            echo 'Không tìm thấy hóa đơn hoặc liên kết không hợp lệ.';
            return;
        }

        $details = Invoice::details($db, (int) $invoice['id']);
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        require __DIR__ . '/../../Views/guest/invoice.php';
    }
}
