<?php

require_once __DIR__ . '/demo_stay_clock.php';

function adminExpireDemoHold(PDO $pdo, int $bookingID, int $adminID, bool $confirmed): string {
    if (!demoStayClockAvailable() || !$confirmed) {
        throw new RuntimeException('Confirm this is an unpaid, disposable classroom reservation on localhost.');
    }
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT b.booking_Status_ID, b.hold_Expires_At FROM booking b
            JOIN booking_status bs ON bs.booking_Status_ID=b.booking_Status_ID
            WHERE b.booking_ID=? AND b.deleted_At IS NULL AND bs.booking_Status_Name='Pending Payment'
            AND bs.is_Active=1 AND bs.blocks_Availability=1 AND bs.requires_Hold_Expiry_Check=1
            AND b.hold_Expires_At>NOW() FOR UPDATE");
        $stmt->execute([$bookingID]);
        $booking = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$booking) throw new RuntimeException('Only an active pending payment hold can be simulated.');

        // Only rejected (Failed) demo payments may exist; any other payment history,
        // including deleted records, makes this action unavailable.
        $stmt = $pdo->prepare("SELECT p.payment_ID FROM payment p JOIN payment_status ps ON ps.payment_Status_ID=p.payment_Status_ID
            LEFT JOIN payment_evidence pe ON pe.payment_ID=p.payment_ID
            WHERE p.booking_ID=? AND NOT (ps.payment_Status_Name='Failed' AND COALESCE(pe.is_Demo,0)=1) FOR UPDATE");
        $stmt->execute([$bookingID]);
        if ($stmt->fetchColumn() !== false) throw new RuntimeException('This reservation has a pending or verified payment and cannot use hold simulation.');
        $actor = authCurrentUser($pdo, true);
        if (!$actor || $actor['role'] !== 'Admin' || $actor['user_id'] !== $adminID) {
            throw new RuntimeException('Your administrator session is no longer valid.');
        }

        $stmt = $pdo->prepare('UPDATE booking SET hold_Expires_At=NOW() WHERE booking_ID=? AND hold_Expires_At>NOW() AND deleted_At IS NULL');
        $stmt->execute([$bookingID]);
        if ($stmt->rowCount() !== 1) throw new RuntimeException('The hold has already expired. Refresh the reservation.');
        $stmt = $pdo->prepare('INSERT INTO booking_log (booking_ID,user_ID,booking_Status_ID,action_Type,remarks) VALUES (?,?,?,?,?)');
        $stmt->execute([$bookingID,$adminID,$booking['booking_Status_ID'],'Demo Hold Expired','Admin designated a disposable classroom reservation with no funds received (only rejected demo payments, if any). Original hold deadline: '.$booking['hold_Expires_At'].'. Hold expired immediately for testing.']);
        $pdo->commit();
        return 'Classroom payment hold expired. The reservation no longer blocks availability, and its payment window cannot be reopened by resetting the stay clock.';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
