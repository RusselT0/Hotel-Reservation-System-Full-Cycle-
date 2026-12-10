<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/database.php';
$pdo->exec('ALTER TABLE booking ADD COLUMN IF NOT EXISTS deposit_Percent DECIMAL(11,8) NULL');
$pdo->exec('UPDATE booking SET deposit_Percent=ROUND(required_Downpayment/booking_Amount*100,8) WHERE deposit_Percent IS NULL AND booking_Amount>0');
$pdo->exec("CREATE TABLE IF NOT EXISTS stay_extension_request (
    request_ID INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_ID INT UNSIGNED NOT NULL,
    old_Checkin DATETIME NOT NULL,
    old_Checkout DATETIME NOT NULL,
    old_Total DECIMAL(12,2) NOT NULL,
    old_Deposit DECIMAL(12,2) NOT NULL,
    new_Checkout DATETIME NOT NULL,
    new_Total DECIMAL(12,2) NOT NULL,
    new_Deposit DECIMAL(12,2) NOT NULL,
    topup_Amount DECIMAL(12,2) NOT NULL,
    reason VARCHAR(250) NOT NULL,
    created_By INT UNSIGNED NOT NULL,
    created_At DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_At DATETIME NOT NULL,
    decision ENUM('Pending','Approved','Declined','Expired') NOT NULL DEFAULT 'Pending',
    decided_By INT UNSIGNED NULL,
    decided_At DATETIME NULL,
    payment_ID INT UNSIGNED NULL,
    pending_Booking_ID INT UNSIGNED AS (CASE WHEN decision='Pending' THEN booking_ID ELSE NULL END) PERSISTENT,
    UNIQUE KEY uq_pending_extension (pending_Booking_ID),
    INDEX idx_extension_booking (booking_ID, request_ID),
    FOREIGN KEY (booking_ID) REFERENCES booking(booking_ID),
    FOREIGN KEY (created_By) REFERENCES users(user_ID),
    FOREIGN KEY (decided_By) REFERENCES users(user_ID),
    FOREIGN KEY (payment_ID) REFERENCES payment(payment_ID),
    CHECK (new_Checkout>old_Checkout AND new_Total>old_Total AND new_Deposit>=old_Deposit AND topup_Amount>=0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "Extension deposit snapshots and requests ready.\n";
