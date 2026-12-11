<?php

// Lưu từng báo có, tìm đúng hóa đơn từ nội dung chuyển khoản rồi ghi kết quả đối soát.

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
        // Ghi báo có và kết quả đối soát trong cùng giao dịch để hai bảng luôn đồng bộ.
        $db->beginTransaction();
        try {
            // sepay_id là khóa duy nhất. Lần gửi lại giữ nguyên báo có đã lưu.
            $insert = $db->prepare('INSERT INTO sepay_transactions (
                    sepay_id, gateway, account_number, sub_account, transaction_at, amount, bank_reference, content
                ) VALUES (
                    :sepay_id, :gateway, :account_number, :sub_account, :transaction_at, :amount, :bank_reference, :content
                ) ON DUPLICATE KEY UPDATE sepay_id = sepay_transactions.sepay_id');
            $insert->execute($transfer);

            // Khóa hàng trong lúc xử lý để hai yêu cầu đến cùng lúc chỉ lập một phiếu thu.
            $lockTransfer = $db->prepare('SELECT payment_id, review_reason FROM sepay_transactions WHERE sepay_id = ? FOR UPDATE');
            $lockTransfer->execute([$transfer['sepay_id']]);
            $recordedTransfer = $lockTransfer->fetch();
            if ($recordedTransfer['payment_id'] !== null || $recordedTransfer['review_reason'] !== null) {
                $db->commit();
                return;
            }

            $invoice = null;
            $paymentId = null;
            $reviewReason = null;
            try {
                $invoice = self::matchInvoice($db, $transfer['content']);
                // Tên ngân hàng trong webhook được quy về mã BIN dùng trong hóa đơn.
                $gateway = preg_replace('/[^a-z0-9]/', '', strtolower($transfer['gateway']));
                $bankId = self::BANKS[$gateway] ?? null;
                if ($bankId === null) {
                    throw new DomainException('Chưa nhận diện được ngân hàng gửi báo có.');
                }
                $receivingAccounts = [$transfer['account_number']];
                $virtualAccounts = json_decode(Config::get('SEPAY_VA_ACCOUNTS', '{}'), true);
                $subAccount = $transfer['sub_account'];
                // Chỉ chấp nhận tài khoản ảo đã cấu hình thuộc đúng tài khoản ngân hàng nhận báo có.
                if ($subAccount !== '' && ($virtualAccounts[$bankId][$subAccount] ?? null) === $transfer['account_number']) {
                    $receivingAccounts[] = $subAccount;
                }
                $paymentId = Payment::recordSePay($db, $invoice, $transfer, $bankId, $receivingAccounts);
            } catch (DomainException $error) {
                // Lệch mã, tài khoản hoặc số tiền vẫn lưu báo có để Admin đối chiếu.
                $reviewReason = $error->getMessage();
            }
            $update = $db->prepare('UPDATE sepay_transactions SET invoice_id = ?, payment_id = ?, review_reason = ?
                WHERE sepay_id = ?');
            $update->execute([$invoice['id'] ?? null, $paymentId, $reviewReason, $transfer['sepay_id']]);
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    // Ghép báo có với hóa đơn, tòa nhà và phiếu thu để Admin tra cứu theo trang.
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
        // Lấy mã INV từ nội dung chuyển khoản và gộp các lần lặp lại cùng một mã.
        preg_match_all('/(?<![A-Z0-9-])INV-(?:[0-9]{6}-[A-Z0-9]+-[0-9]+|[0-9]+)(?![A-Z0-9-])/i', $content, $matches);
        $memos = array_values(array_unique(array_map('strtoupper', $matches[0])));
        if (count($memos) !== 1) {
            throw new DomainException('Nội dung chuyển khoản cần chứa đúng một mã hóa đơn Rentifia.');
        }
        $memo = $memos[0];
        // Nếu VietQR đã dùng mã rút gọn INV-<id>, tra theo ID thay cho mã hóa đơn dài.
        $isShortMemo = preg_match('/^INV-([1-9][0-9]{0,9})$/D', $memo, $parts) === 1;
        $condition = $isShortMemo ? 'i.id = ?' : 'i.invoice_code = ?';
        $invoiceKey = $isShortMemo ? $parts[1] : $memo;
        $select = $db->prepare("SELECT i.id, i.invoice_code, r.building_id
            FROM invoices i JOIN rooms r ON r.id = i.room_id
            WHERE $condition LIMIT 1");
        $select->execute([$invoiceKey]);
        $invoice = $select->fetch();
        // Mã tìm được phải đúng mã Rentifia đã dùng khi tạo QR cho hóa đơn này.
        if (!$invoice || InvoiceVietQr::transferMemo($invoice) !== $memo) {
            throw new DomainException('Không tìm thấy hóa đơn theo nội dung chuyển khoản.');
        }
        return $invoice;
    }
}
