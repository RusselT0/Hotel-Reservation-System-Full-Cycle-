<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/database.php';
// A reported completion may have no recorded start. Never fabricate one.
$pdo->exec('ALTER TABLE housekeeping_task DROP CONSTRAINT chk_hkt_time_completed, ADD CONSTRAINT chk_hkt_time_completed CHECK (completed_At IS NULL OR (assigned_At IS NOT NULL AND completed_At>=assigned_At AND (started_At IS NULL OR completed_At>=started_At)))');
$pdo->exec('ALTER TABLE housekeeping_inspection MODIFY started_At DATETIME NULL DEFAULT NULL');
$pdo->exec("CREATE TABLE IF NOT EXISTS housekeeping_progress_report (
    report_ID INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    task_ID INT UNSIGNED NOT NULL, staff_ID INT UNSIGNED NOT NULL, recorded_By INT UNSIGNED NOT NULL,
    action ENUM('Started','Completed') NOT NULL, report_Method ENUM('Staff dashboard','Admin assisted') NOT NULL,
    reported_At DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, inspection_revision INT UNSIGNED NOT NULL DEFAULT 0,
    INDEX idx_progress_task (task_ID,report_ID),
    FOREIGN KEY (task_ID) REFERENCES housekeeping_task(task_ID), FOREIGN KEY (staff_ID) REFERENCES users(user_ID), FOREIGN KEY (recorded_By) REFERENCES users(user_ID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "Hybrid housekeeping reporting ready.\n";
