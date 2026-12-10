<?php

namespace App\Model;

use App\Core\Config;
use App\Services\InvoiceVietQr;
use DomainException;
use PDO;
use Throwable;

require_once __DIR__ . '/Payment.php';
require_once __DIR__ . '/../Services/InvoiceVietQr.php';

final class SePayTransaction
{
    public const PAGE_SIZE = 30;

    private const BANKS = [
        'vietcombank' => '970436', 'vcb' => '970436',
        'mbbank' => '970422', 'mb' => '970422',
        'bidv' => '970418',
        'acb' => '970416',
        'tpbank' => '970423',
        'vpbank' => '970432',
        'vietinbank' => '970415',
        'sacombank' => '970403',
        'ocb' => '970448',
        'msb' => '970426',
        'kienlongbank' => '970452',
        'shinhanbank' => '970424', 'shinhan' => '970424',
    ];

    public static function receive(PDO $db, array $transfer): void
    {
        $db->beginTransaction();
        try {
            $insert = $db->prepare('INSERT INTO sepay_transactions (
                    sepay_id, gateway, account_number, sub_account, transaction_at, amount, bank_reference, content
                ) VALUES (
                    :sepay_id, :gateway, :account_number, :sub_account, :transaction_at, :amount, :bank_reference, :content
                ) ON DUPLICATE KEY UPDATE sepay_id = sepay_transactions.sepay_id');
            $insert->execute($transfer);

            // Kết quả và phiếu thu được commit cùng lúc với báo có.
            $locked = $db->prepare('SELECT payment_id, review_reason FROM sepay_transactions WHERE sepay_id = ? FOR UPDATE');
            $locked->execute([$transfer['sepay_id']]);
            $event = $locked->fetch();
            if ($event['payment_id'] !== null || $event['review_reason'] !== null) {
                $db->commit();
                return;
            }

            $invoice = null;
            $paymentId = null;
            $reason = null;
            try {
                $invoice = self::matchInvoice($db, $transfer['content']);
                $gateway = preg_replace('/[^a-z0-9]/', '', strtolower($transfer['gateway']));
                $bankId = self::BANKS[$gateway] ?? null;
                if ($bankId === null) {
                    throw new DomainException('Chưa nhận diện được ngân hàng gửi báo có.');
                }
                $accounts = [$transfer['account_number']];
                $virtualAccounts = json_decode(Config::get('SEPAY_VA_ACCOUNTS', '{}'), true);
                $subAccount = $transfer['sub_account'];
                if ($subAccount !== '' && ($virtualAccounts[$bankId][$subAccount] ?? null) === $transfer['account_number']) {
                    $accounts[] = $subAccount;
                }
                $paymentId = Payment::recordSePay($db, $invoice, $transfer, $bankId, $accounts);
            } catch (DomainException $error) {
                $reason = $error->getMessage();
            }
            $update = $db->prepare('UPDATE sepay_transactions SET invoice_id = ?, payment_id = ?, review_reason = ?
                WHERE sepay_id = ?');
            $update->execute([$invoice['id'] ?? null, $paymentId, $reason, $transfer['sepay_id']]);
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    public static function recent(PDO $db, bool $reviewOnly, int $page): array
    {
        $limit = self::PAGE_SIZE + 1;
        $offset = ($page - 1) * self::PAGE_SIZE;
        $where = $reviewOnly ? 'WHERE t.review_reason IS NOT NULL' : '';
        return $db->query("SELECT t.*, i.invoice_code, b.name AS building_name, p.receipt_code
            FROM sepay_transactions t
            LEFT JOIN invoices i ON i.id = t.invoice_id
            LEFT JOIN rooms r ON r.id = i.room_id
            LEFT JOIN buildings b ON b.id = r.building_id
            LEFT JOIN payments p ON p.id = t.payment_id
            $where
            ORDER BY t.received_at DESC, t.sepay_id DESC
            LIMIT $limit OFFSET $offset")->fetchAll();
    }

    private static function matchInvoice(PDO $db, string $content): array
    {
        preg_match_all('/(?<![A-Z0-9-])INV-(?:[0-9]{6}-[A-Z0-9]+-[0-9]+|[0-9]+)(?![A-Z0-9-])/i', $content, $matches);
        $memos = array_values(array_unique(array_map('strtoupper', $matches[0])));
        if (count($memos) !== 1) {
            throw new DomainException('Nội dung chuyển khoản cần chứa đúng một mã hóa đơn Rentifia.');
        }
        $memo = $memos[0];
        $short = preg_match('/^INV-([1-9][0-9]{0,9})$/D', $memo, $parts) === 1;
        $condition = $short ? 'i.id = ?' : 'i.invoice_code = ?';
        $select = $db->prepare("SELECT i.id, i.invoice_code, r.building_id
            FROM invoices i JOIN rooms r ON r.id = i.room_id
            WHERE $condition LIMIT 1");
        $select->execute([$short ? $parts[1] : $memo]);
        $invoice = $select->fetch();
        if (!$invoice || InvoiceVietQr::transferMemo($invoice) !== $memo) {
            throw new DomainException('Không tìm thấy hóa đơn theo nội dung chuyển khoản.');
        }
        return $invoice;
    }
}
