<?php
// CLI only. Back up the database before applying.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/database.php';
$pdo->exec("CREATE TABLE IF NOT EXISTS payment_evidence (
    payment_ID INT UNSIGNED NOT NULL PRIMARY KEY,
    normalized_Reference VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    is_Demo TINYINT(1) NOT NULL DEFAULT 1,
    receipt_Mime VARCHAR(32) NOT NULL,
    receipt_Data MEDIUMBLOB NOT NULL,
    submitted_At DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_evidence_payment FOREIGN KEY (payment_ID) REFERENCES payment(payment_ID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo 'Payment evidence table ready.' . PHP_EOL;
