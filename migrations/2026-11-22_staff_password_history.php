<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/database.php';
$pdo->exec("CREATE TABLE IF NOT EXISTS staff_password_history (
    reset_ID INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_ID INT UNSIGNED NOT NULL, reset_By INT UNSIGNED NOT NULL,
    reset_At DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reason VARCHAR(500) NOT NULL,
    INDEX idx_staff_reset_user (user_ID,reset_ID),
    FOREIGN KEY (user_ID) REFERENCES users(user_ID), FOREIGN KEY (reset_By) REFERENCES users(user_ID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "Staff password history ready.\n";
