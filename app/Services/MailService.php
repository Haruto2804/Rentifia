<?php

// Đóng gói cấu hình SMTP để các controller gửi OTP và thông báo hóa đơn qua một nơi.

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../Core/format.php';
require_once __DIR__ . '/../Core/Config.php';
require_once __DIR__ . '/../Controllers/InvoiceController.php';
require_once __DIR__ . '/InvoiceVietQr.php';
require_once __DIR__ . '/PHPMailer/Exception.php';
require_once __DIR__ . '/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/SMTP.php';

class MailService
{
    // Dựng đối tượng SMTP bằng cấu hình của ứng dụng và dùng chung cách thiết lập bảo mật.
    private static function getMailer(): PHPMailer
    {
        // true để PHPMailer báo lỗi qua exception, lần gửi thư có thể bắt lỗi và trả kết quả cho controller.
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = Config::get('MAIL_HOST', 'smtp.gmail.com');
        $mail->SMTPAuth = filter_var(Config::get('MAIL_SMTP_AUTH', 'true'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
        $mail->Username = Config::get('MAIL_USERNAME');
        $mail->Password = Config::get('MAIL_PASSWORD');
        $mail->SMTPSecure = match (strtolower(Config::get('MAIL_ENCRYPTION', 'tls'))) {
            'ssl', 'smtps' => PHPMailer::ENCRYPTION_SMTPS,
            'none' => '',
            default => PHPMailer::ENCRYPTION_STARTTLS,
        };
        $mail->SMTPAutoTLS = $mail->SMTPSecure !== '';
        $mail->Port = (int) Config::get('MAIL_PORT', '587');
        $mail->CharSet = 'UTF-8';

        // Nếu cấu hình bỏ trống địa chỉ gửi, dùng tài khoản SMTP đang đăng nhập.
        $fromAddress = Config::get('MAIL_FROM_ADDRESS') ?: $mail->Username;
        $fromName = Config::get('MAIL_FROM_NAME', 'Rentifia');
        $mail->setFrom($fromAddress, $fromName);

        return $mail;
    }

    /**
     * Gửi mã OTP xác thực email khi đăng ký tài khoản
     */
    public static function sendOtp(string $recipientEmail, string $otpCode): bool
    {
        try {
            $mail = self::getMailer();
            // Địa chỉ này lấy từ biểu mẫu đăng ký đã được kiểm tra trong AuthController.
            $mail->addAddress($recipientEmail);
            $mail->isHTML(true);
            $mail->Subject = "[$otpCode] Mã xác thực đăng ký tài khoản - Rentifia";

            $mail->Body = '
            <!DOCTYPE html>
            <html lang="vi">
            <head>
                <meta charset="UTF-8">
                <style>
                    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; background-color: #f1f5f9; margin: 0; padding: 24px; color: #1e293b; }
                    .container { max-width: 520px; margin: 0 auto; background: #ffffff; border-radius: 20px; overflow: hidden; box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05); border: 1px solid #e2e8f0; }
                    .header { background: linear-gradient(135deg, #09154a 0%, #0f172a 100%); padding: 32px 24px; text-align: center; }
                    .logo { font-size: 26px; font-weight: 800; color: #ffffff; letter-spacing: -0.5px; }
                    .logo span { color: #10b981; }
                    .content { padding: 32px 28px; }
                    .greeting { font-size: 18px; font-weight: 700; color: #0f172a; margin-bottom: 12px; }
                    .desc { font-size: 14px; color: #64748b; line-height: 1.6; margin-bottom: 24px; }
                    .otp-box { background: #f8fafc; border: 2px dashed #10b981; border-radius: 16px; padding: 20px; text-align: center; margin-bottom: 24px; }
                    .otp-label { font-size: 12px; font-weight: 600; text-transform: uppercase; color: #64748b; letter-spacing: 1px; margin-bottom: 8px; }
                    .otp-code { font-family: "Courier New", Courier, monospace; font-size: 34px; font-weight: 800; letter-spacing: 8px; color: #09154a; margin: 0; }
                    .warning { font-size: 13px; color: #94a3b8; line-height: 1.5; border-top: 1px solid #f1f5f9; padding-top: 20px; margin-top: 20px; }
                    .footer { background: #f8fafc; padding: 18px 24px; text-align: center; font-size: 12px; color: #94a3b8; border-top: 1px solid #e2e8f0; }
                </style>
            </head>
            <body>
                <div class="container">
                    <div class="header">
                        <div class="logo">Rent<span>ifia</span></div>
                    </div>
                    <div class="content">
                        <div class="greeting">Xác thực địa chỉ email của bạn 👋</div>
                        <div class="desc">
                            Cảm ơn bạn đã đăng ký tài khoản tại <strong>Rentifia</strong>. Vui lòng sử dụng mã xác thực (OTP) dưới đây để hoàn tất việc đăng ký:
                        </div>
                        <div class="otp-box">
                            <div class="otp-label">Mã xác thực OTP của bạn</div>
                            <div class="otp-code">' . htmlspecialchars($otpCode) . '</div>
                        </div>
                        <div class="warning">
                            ⏱️ Mã này có hiệu lực trong vòng <strong>5 phút</strong>.<br>
                            🔒 Tuyệt đối không chia sẻ mã này với bất kỳ ai để đảm bảo an toàn cho tài khoản.
                        </div>
                    </div>
                    <div class="footer">
                        © ' . date('Y') . ' Rentifia - Hệ Thống Quản Lý Căn Hộ & Phòng Trọ Thông Minh.
                    </div>
                </div>
            </body>
            </html>
            ';

            $mail->AltBody = "Mã xác thực đăng ký Rentifia của bạn là: {$otpCode}. Mã có hiệu lực trong vòng 5 phút. Vui lòng không chia sẻ mã này với bất kỳ ai.";

            return $mail->send();
        } catch (Exception $e) {
            error_log("Rentifia Mail Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Gửi thông báo hóa đơn kèm phiếu báo tiền và ảnh VietQR nếu có.
     */
    public static function sendInvoiceNotification(string $recipientEmail, array $invoice, string $publicUrl, ?string $paymentQr = null): bool
    {
        if (!filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        try {
            $mail = self::getMailer();
            $mail->Timeout = 10;
            $mail->addAddress($recipientEmail);
            $mail->isHTML(true);

            $code = (string) ($invoice['invoice_code'] ?? '');
            $room = (string) ($invoice['room_code'] ?? '');
            $building = (string) ($invoice['building_name'] ?? 'Rentifia');
            $period = sprintf('%02d/%d', (int) ($invoice['billing_month'] ?? 0), (int) ($invoice['billing_year'] ?? 0));
            $total = formatVnd($invoice['total_amount'] ?? null);
            $amount = InvoiceController::amountToCollect($invoice);
            $remaining = formatVnd($amount);
            $due = (string) ($invoice['due_date'] ?? '—');

            $bankHtml = '';
            $bankText = '';
            $hasBankAccount = InvoiceController::hasReceivingBankAccount($invoice);
            $bankLabel = InvoiceController::receivingBankLabel($invoice);
            if ($amount !== null && $hasBankAccount) {
                $memo = InvoiceVietQr::transferMemo($invoice);
                $bankHtml = '<p style="margin-top:12px;"><strong>' . htmlspecialchars($bankLabel) . ':</strong> '
                    . htmlspecialchars((string) $invoice['bank_id']) . ' · STK <strong>'
                    . htmlspecialchars((string) $invoice['bank_account_no']) . '</strong> · '
                    . htmlspecialchars((string) ($invoice['bank_account_name'] ?? ''))
                    . ' · Nội dung: <strong>' . htmlspecialchars($memo) . '</strong></p>';
                $bankText = " {$bankLabel}: {$invoice['bank_id']} · STK {$invoice['bank_account_no']} · Nội dung {$memo}.";
            } elseif ($amount !== null) {
                $message = 'Hóa đơn đang chờ thông tin chuyển khoản. Mở phiếu báo tiền để xem thông tin trước khi chuyển khoản.';
                $bankHtml = '<p>' . htmlspecialchars($message) . '</p>';
                $bankText = ' ' . $message;
            }

            $qrHtml = '';
            if ($amount !== null && $hasBankAccount && $paymentQr !== null) {
                $mail->addStringEmbeddedImage($paymentQr, 'vietqr-payment', 'vietqr.png', PHPMailer::ENCODING_BASE64, 'image/png');
                $qrHtml = '<p><img src="cid:vietqr-payment" alt="Mã VietQR chuyển khoản" width="220" height="220"></p>'
                    . '<p>Mở phiếu báo tiền để kiểm tra tài khoản nhận và số còn phải thu trước khi chuyển khoản.</p>';
            }

            $status = strtoupper((string) ($invoice['status'] ?? ''));
            $statusLabel = InvoiceController::STATUSES[$status] ?? $status;

            $mail->Subject = "[{$code}] Thông báo hóa đơn phòng {$room} kỳ {$period} - Rentifia";
            $mail->Body = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:0 auto;padding:20px;border:1px solid #d9e5db;border-radius:12px;">'
                . '<h2 style="color:#185c43;margin-top:0;">Thông báo hóa đơn kỳ ' . htmlspecialchars($period) . '</h2>'
                . '<p>Chào <strong>' . htmlspecialchars((string) ($invoice['representative_name'] ?? 'Quý cư dân')) . '</strong>,</p>'
                . '<p>Ban quản lý <strong>' . htmlspecialchars($building) . '</strong> gửi thông báo hóa đơn phòng <strong>' . htmlspecialchars($room) . '</strong>:</p>'
                . '<ul>'
                . '<li>Mã hóa đơn: <strong>' . htmlspecialchars($code) . '</strong></li>'
                . '<li>Tổng phải thu: <strong>' . $total . '</strong> (Còn lại: <strong>' . $remaining . '</strong>)</li>'
                . '<li>Trạng thái: <strong>' . htmlspecialchars($statusLabel) . '</strong></li>'
                . '<li>Hạn thanh toán: <strong>' . htmlspecialchars($due) . '</strong></li>'
                . '</ul>'
                . $bankHtml
                . $qrHtml
                . '<p style="margin:20px 0;"><a href="' . htmlspecialchars($publicUrl) . '" style="background:#185c43;color:#fff;padding:10px 18px;border-radius:6px;text-decoration:none;font-weight:bold;">Xem chi tiết hóa đơn</a></p>'
                . '<p style="font-size:12px;color:#64748b;">Nếu nút không bấm được, mở liên kết: ' . htmlspecialchars($publicUrl) . '</p>'
                . '</div>';
            $mail->AltBody = "Thông báo hóa đơn {$code} phòng {$room} kỳ {$period}. {$statusLabel}. Còn phải thu: {$remaining}. Hạn: {$due}.{$bankText} Xem chi tiết: {$publicUrl}";

            return $mail->send();
        } catch (Exception $e) {
            error_log('Rentifia: SMTP không chấp nhận email thông báo hóa đơn.');
            return false;
        }
    }
}
