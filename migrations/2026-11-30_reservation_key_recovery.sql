CREATE TABLE IF NOT EXISTS reservation_key_recovery (
    recovery_ID INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    booking_ID INT UNSIGNED NOT NULL,
    email_Hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    token_Hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    created_At DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_At DATETIME NOT NULL,
    used_At DATETIME DEFAULT NULL,
    revoked_At DATETIME DEFAULT NULL,
    KEY idx_recovery_booking (booking_ID,created_At),
    CONSTRAINT fk_recovery_booking FOREIGN KEY (booking_ID) REFERENCES booking (booking_ID),
    CONSTRAINT chk_recovery_expiry CHECK (expires_At > created_At),
    CONSTRAINT chk_recovery_consumption CHECK (used_At IS NULL OR revoked_At IS NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
