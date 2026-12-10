<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/database.php';
$pdo->exec('ALTER TABLE users ADD COLUMN IF NOT EXISTS auth_Version INT UNSIGNED NOT NULL DEFAULT 0');
$pdo->exec("CREATE TABLE IF NOT EXISTS user_status_history (
    change_ID INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_ID INT UNSIGNED NOT NULL, changed_By INT UNSIGNED NOT NULL,
    previous_Status_ID INT UNSIGNED NOT NULL, new_Status_ID INT UNSIGNED NOT NULL,
    reason VARCHAR(500) NOT NULL, changed_At DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_status_history_user (user_ID,change_ID),
    FOREIGN KEY (user_ID) REFERENCES users(user_ID), FOREIGN KEY (changed_By) REFERENCES users(user_ID),
    FOREIGN KEY (previous_Status_ID) REFERENCES account_status(account_Status_ID), FOREIGN KEY (new_Status_ID) REFERENCES account_status(account_Status_ID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "Account status management ready.\n";
