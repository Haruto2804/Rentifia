<?php

namespace App\Services;

use App\Core\Config;
use App\Model\Invoice;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;

require_once __DIR__ . '/../Core/Config.php';
require_once __DIR__ . '/../Models/Invoice.php';

final class InvoiceVietQr
{
    public static function png(array $invoice): ?string
    {
        $amount = Invoice::amountToCollect($invoice);
        $bank = (string) ($invoice['bank_id'] ?? '');
        $account = (string) ($invoice['bank_account_no'] ?? '');
        if ($amount === null || !Invoice::hasReceivingBankAccount($invoice)
            || !preg_match('/^([1-9][0-9]{0,12})(?:\.00)?$/D', $amount, $dong)
            || !preg_match('/^[0-9]{6}$/D', $bank)
            || !preg_match('/^[A-Za-z0-9]{4,19}$/D', $account)) {
            return null;
        }

        $autoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
        if (PHP_VERSION_ID < 80100 || !is_readable($autoload) || !extension_loaded('gd')) {
            return null;
        }
        require_once $autoload;
        if (!class_exists(QrCode::class)) {
            return null;
        }

        // NAPAS 247, chuyển nhanh đến số tài khoản, dùng số tiền động theo hóa đơn.
        $beneficiary = self::field('00', $bank) . self::field('01', $account);
        $merchantAccount = self::field('00', 'A000000727') . self::field('01', $beneficiary) . self::field('02', 'QRIBFTTA');
        $payload = '000201010212' . self::field('38', $merchantAccount) . '5303704'
            . self::field('54', $dong[1]) . '5802VN' . self::field('62', self::field('08', self::transferMemo($invoice))) . '6304';
        $payload .= sprintf('%04X', self::crc($payload));

        $qr = QrCode::create($payload)->setEncoding(new Encoding('ISO-8859-1'))->setSize(280)->setMargin(24);
        return (new PngWriter())->write($qr)->getString();
    }

    public static function sandboxSimulationUrl(array $invoice): ?string
    {
        if (Config::get('APP_ENV') !== 'test' || !Invoice::usesOwnerBankAccount($invoice)
            || !Invoice::hasReceivingBankAccount($invoice)) {
            return null;
        }

        $remaining = Invoice::amountToCollect($invoice);
        if ($remaining === null || !preg_match('/^[0-9]{1,9}(?:\.00)?$/D', $remaining)) {
            return null;
        }
        $amount = (int) $remaining;
        if ($amount < 1000 || $amount > 499000000) {
            return null;
        }

        $accounts = json_decode(Config::get('SEPAY_TEST_BANK_ACCOUNTS', '{}'), true);
        $bankAccountId = $accounts[$invoice['bank_id']][$invoice['bank_account_no']] ?? null;
        if (!is_string($bankAccountId) || !preg_match('/^ba_[A-Za-z0-9]+$/D', $bankAccountId)) {
            return null;
        }

        return 'https://my.sepay.vn/testmode/transaction/simulate?' . http_build_query([
            'type' => 'qr',
            'bank_account_id' => $bankAccountId,
            'amount' => $amount,
            'des' => self::transferMemo($invoice),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public static function transferMemo(array $invoice): string
    {
        // Trường nội dung chuyển khoản trong QR IBFT nhận tối đa 25 ký tự.
        $code = (string) ($invoice['invoice_code'] ?? '');
        return preg_match('/^[A-Za-z0-9 -]{1,25}$/D', $code) ? $code : 'INV-' . (int) $invoice['id'];
    }

    private static function field(string $id, string $value): string
    {
        return sprintf('%s%02d%s', $id, strlen($value), $value);
    }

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
