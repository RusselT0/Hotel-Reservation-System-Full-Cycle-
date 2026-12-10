<?php
// CLI-only: preserve previously rejected receipt revisions.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/database.php';
$pdo->exec("CREATE TABLE IF NOT EXISTS payment_evidence_history (
    history_ID INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payment_ID INT UNSIGNED NOT NULL,
    receipt_Mime VARCHAR(32) NOT NULL,
    receipt_Data MEDIUMBLOB NOT NULL,
    submitted_At DATETIME NOT NULL,
    rejected_By INT UNSIGNED NULL,
    archived_At DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_evidence_history_payment FOREIGN KEY (payment_ID) REFERENCES payment(payment_ID),
    CONSTRAINT fk_evidence_history_actor FOREIGN KEY (rejected_By) REFERENCES users(user_ID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo 'Payment evidence history ready.' . PHP_EOL;
