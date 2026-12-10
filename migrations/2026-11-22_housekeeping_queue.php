<?php
// CLI-only. Run with the application idle after backing up the database.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/database.php';

// Separate creation from assignment; retain all existing task/assignment records.
$hasColumn = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='housekeeping_task' AND COLUMN_NAME='booking_ID'")->fetchColumn();
if (!(int)$hasColumn) {
    $pdo->exec("ALTER TABLE housekeeping_task
        MODIFY assigned_To INT UNSIGNED NULL DEFAULT NULL,
        MODIFY assigned_By INT UNSIGNED NULL DEFAULT NULL,
        MODIFY assigned_At DATETIME NULL DEFAULT NULL,
        ADD booking_ID INT UNSIGNED NULL,
        ADD created_By INT UNSIGNED NULL,
        ADD created_At DATETIME NULL DEFAULT NULL,
        ADD UNIQUE KEY uq_hkt_checkout (booking_ID, room_ID),
        ADD CONSTRAINT fk_hkt_checkout FOREIGN KEY (booking_ID, room_ID) REFERENCES booking_room(booking_ID, room_ID),
        ADD CONSTRAINT fk_hkt_creator FOREIGN KEY (created_By) REFERENCES users(user_ID)");
}

$pdo->beginTransaction();
try {
    $pdo->exec("INSERT INTO housekeeping_status (housekeeping_Status_Name,is_Active) VALUES ('Pending',1) ON DUPLICATE KEY UPDATE is_Active=1");
    $pending = $pdo->query("SELECT housekeeping_Status_ID FROM housekeeping_status WHERE housekeeping_Status_Name='Pending' AND is_Active=1")->fetchColumn();
    // Existing dirty rooms may predate the feature. Do not invent a booking or actor.
    $stmt = $pdo->prepare("INSERT INTO housekeeping_task (room_ID,housekeeping_Status_ID,created_At,remarks)
        SELECT r.room_ID,?,NOW(),'Existing Needs Cleaning room; queued during housekeeping migration.'
        FROM room r JOIN room_status rs ON rs.room_Status_ID=r.room_Status_ID
        WHERE r.deleted_At IS NULL AND rs.room_Status_Name='Needs Cleaning'
        AND NOT EXISTS (SELECT 1 FROM housekeeping_task ht JOIN housekeeping_status hs ON hs.housekeeping_Status_ID=ht.housekeeping_Status_ID
            WHERE ht.room_ID=r.room_ID AND ht.deleted_At IS NULL AND hs.housekeeping_Status_Name NOT IN ('Verified','Cancelled'))");
    $stmt->execute([$pending]);
    $count = $stmt->rowCount();
    $pdo->commit();
    echo "Housekeeping queue ready; $count existing dirty room(s) queued." . PHP_EOL;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
}
