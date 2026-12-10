<?php

// Called in the checkout transaction, with the room and booking already locked.
function queueCheckoutCleaning(PDO $pdo, int $bookingID, int $roomID, int $adminID, bool $demo): void {
    $pending = $pdo->query("SELECT housekeeping_Status_ID FROM housekeeping_status WHERE housekeeping_Status_Name='Pending' AND is_Active=1")->fetchColumn();
    if (!$pending) throw new RuntimeException('Pending housekeeping status is unavailable.');
    $stmt = $pdo->prepare("SELECT ht.task_ID FROM housekeeping_task ht JOIN housekeeping_status hs ON hs.housekeeping_Status_ID=ht.housekeeping_Status_ID
        WHERE ht.room_ID=? AND ht.deleted_At IS NULL AND hs.housekeeping_Status_Name NOT IN ('Verified','Cancelled') FOR UPDATE");
    $stmt->execute([$roomID]);
    if ($stmt->fetchColumn() !== false) throw new RuntimeException('An unfinished housekeeping task already exists for this room. Review its status.');
    $stmt = $pdo->prepare('INSERT INTO housekeeping_task (booking_ID,room_ID,created_By,created_At,housekeeping_Status_ID,remarks) VALUES (?,?,?,NOW(),?,?)');
    $stmt->execute([$bookingID,$roomID,$adminID,$pending,$demo ? 'Classroom demo checkout; cleaning required.' : 'Guest checked out; cleaning required.']);
}
