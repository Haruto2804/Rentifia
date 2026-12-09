-- FR24–FR27: ghi nhận yêu cầu gửi Zalo để các lần bấm lặp không phát sinh thêm tin.
CREATE TABLE invoice_zalo_notifications (
    invoice_id INT NOT NULL,
    mode ENUM('development', 'production') NOT NULL,
    tracking_id CHAR(32) NOT NULL,
    message_id VARCHAR(128) NULL,
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (invoice_id, mode),
    CONSTRAINT fk_invoice_zalo_invoice FOREIGN KEY (invoice_id) REFERENCES invoices (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Mỗi mã làm mới do Zalo cấp chỉ được dùng một lần.
CREATE TABLE zalo_oa_tokens (
    credential_id CHAR(64) PRIMARY KEY,
    access_token TEXT NULL,
    refresh_token TEXT NOT NULL,
    expires_at BIGINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
