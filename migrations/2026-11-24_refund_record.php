<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/database.php';
$pdo->exec("CREATE TABLE IF NOT EXISTS refund_record (
    payment_ID INT UNSIGNED PRIMARY KEY,
    cancellation_ID INT UNSIGNED NOT NULL,
    is_Demo TINYINT(1) NOT NULL DEFAULT 0,
    receipt_Mime VARCHAR(32) NULL,
    receipt_Data MEDIUMBLOB NULL,
    INDEX idx_refund_cancellation (cancellation_ID),
    FOREIGN KEY (payment_ID) REFERENCES payment(payment_ID),
    FOREIGN KEY (cancellation_ID) REFERENCES cancellation_request(cancellation_ID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "Refund records ready.\n";
