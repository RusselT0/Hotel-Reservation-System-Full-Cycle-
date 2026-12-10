<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/database.php';
$pdo->exec("CREATE TABLE IF NOT EXISTS housekeeping_inspection (
    inspection_ID INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    task_ID INT UNSIGNED NOT NULL, inspected_By INT UNSIGNED NOT NULL,
    staff_ID INT UNSIGNED NOT NULL, started_At DATETIME NOT NULL, completed_At DATETIME NOT NULL,
    inspected_At DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    decision ENUM('Verified','Needs Recleaning') NOT NULL, reason VARCHAR(500) NULL,
    INDEX idx_inspection_task (task_ID,inspection_ID),
    FOREIGN KEY (task_ID) REFERENCES housekeeping_task(task_ID),
    FOREIGN KEY (inspected_By) REFERENCES users(user_ID), FOREIGN KEY (staff_ID) REFERENCES users(user_ID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "Housekeeping inspection history ready.\n";
