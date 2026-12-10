<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/cancellation_policy.php';
$days=cancellationPolicyDays($pdo);
$pdo->exec('ALTER TABLE booking ADD COLUMN IF NOT EXISTS refund_Deadline DATETIME NULL');
// Existing bookings accepted the same three-day policy; preserve their original arrival time.
$pdo->exec('UPDATE booking SET refund_Deadline=DATE_SUB(checkin_Date,INTERVAL '.($days*24).' HOUR) WHERE refund_Deadline IS NULL');
$pdo->exec("CREATE TABLE IF NOT EXISTS cancellation_request (
    cancellation_ID INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_ID INT UNSIGNED NOT NULL,
    previous_Status_ID INT UNSIGNED NOT NULL,
    requested_By INT UNSIGNED NOT NULL,
    origin ENUM('Guest','Hotel','No show') NOT NULL,
    reason VARCHAR(500) NOT NULL,
    requested_At DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    policy_Request_At DATETIME NOT NULL,
    refund_Deadline DATETIME NOT NULL,
    decision ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
    decided_By INT UNSIGNED NULL,
    decided_At DATETIME NULL,
    decision_Reason VARCHAR(500) NULL,
    approved_Refund DECIMAL(12,2) NULL,
    retained_Amount DECIMAL(12,2) NULL,
    pending_Booking_ID INT UNSIGNED AS (CASE WHEN decision='Pending' THEN booking_ID ELSE NULL END) PERSISTENT,
    UNIQUE KEY uq_pending_cancellation (pending_Booking_ID),
    INDEX idx_cancellation_booking (booking_ID,cancellation_ID),
    FOREIGN KEY (booking_ID) REFERENCES booking(booking_ID),
    FOREIGN KEY (previous_Status_ID) REFERENCES booking_status(booking_Status_ID),
    FOREIGN KEY (requested_By) REFERENCES users(user_ID),
    FOREIGN KEY (decided_By) REFERENCES users(user_ID),
    CHECK (approved_Refund IS NULL OR approved_Refund>=0),
    CHECK (retained_Amount IS NULL OR retained_Amount>=0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "Cancellation policy foundation ready.\n";
