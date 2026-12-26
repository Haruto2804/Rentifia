<?php

// Tạo ảnh VietQR từ thông tin hóa đơn.

use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;

require_once __DIR__ . '/../Controllers/InvoiceController.php';

final class InvoiceVietQr
{
    public static function png(array $invoice): ?string
    {
        // QR mang số tiền còn phải thu và tài khoản được công bố trên hóa đơn.
        $amount = InvoiceController::amountToCollect($invoice);
        $bankId = (string) ($invoice['bank_id'] ?? '');
        $accountNumber = (string) ($invoice['bank_account_no'] ?? '');
        if ($amount === null || !InvoiceController::hasReceivingBankAccount($invoice)
            || !preg_match('/^([1-9][0-9]{0,12})(?:\.00)?$/D', $amount, $amountParts)
            || !preg_match('/^[0-9]{6}$/D', $bankId)
            || !preg_match('/^[A-Za-z0-9]{4,19}$/D', $accountNumber)) {
            return null;
        }

        // Composer nạp thư viện tạo mã. GD hỗ trợ kết xuất ảnh PNG.
        $autoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
        if (PHP_VERSION_ID < 80100 || !is_readable($autoload) || !extension_loaded('gd')) {
            return null;
        }
        require_once $autoload;
        if (!class_exists(QrCode::class)) {
            return null;
        }

        // NAPAS 247, chuyển nhanh đến số tài khoản, dùng số tiền động theo hóa đơn.
        $beneficiary = self::field('00', $bankId) . self::field('01', $accountNumber);
        $merchantAccount = self::field('00', 'A000000727') . self::field('01', $beneficiary) . self::field('02', 'QRIBFTTA');
        $transferMemo = self::transferMemo($invoice);
        $payload = '000201010212' . self::field('38', $merchantAccount) . '5303704'
            . self::field('54', $amountParts[1]) . '5802VN' . self::field('62', self::field('08', $transferMemo)) . '6304';
        // Bốn ký tự cuối giúp ứng dụng ngân hàng phát hiện dữ liệu QR bị lỗi.
        $payload .= sprintf('%04X', self::crc($payload));

        // Dùng thư viện đổi chuỗi dữ liệu thanh toán thành ảnh, rồi trả byte PNG về nơi gọi.
        $qr = QrCode::create($payload)->setEncoding(new Encoding('ISO-8859-1'))->setSize(280)->setMargin(24);
        return (new PngWriter())->write($qr)->getString();
    }

    public static function transferMemo(array $invoice): string
    {
        // Trường nội dung chuyển khoản trong QR IBFT nhận tối đa 25 ký tự.
        $code = (string) ($invoice['invoice_code'] ?? '');
        return preg_match('/^[A-Za-z0-9 -]{1,25}$/D', $code) ? $code : 'INV-' . (int) $invoice['id'];
    }

    // Một trường QR gồm mã, hai chữ số độ dài và dữ liệu theo đúng thứ tự.
    private static function field(string $id, string $value): string
    {
        return sprintf('%s%02d%s', $id, strlen($value), $value);
    }

    // Tính mã kiểm lỗi CRC16 theo từng byte của chuỗi QR.
    private static function crc(string $payload): int
    {
        $crc = 0xFFFF;
        foreach (unpack('C*', $payload) as $byte) {
            $crc ^= $byte << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = (($crc << 1) ^ (($crc & 0x8000) ? 0x1021 : 0)) & 0xFFFF;
            }
        }

        return $crc;
    }
}
