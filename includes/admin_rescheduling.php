<?php

require_once __DIR__.'/auth_session.php';
require_once __DIR__.'/room_availability.php';
require_once __DIR__.'/cancellation_policy.php';

// Date-only changes preserve the original stay duration, arrival and departure times,
// and accepted cancellation-policy interval. The form preview is checked against this calculation.
function adminRescheduleDatePlan(array $booking, string $newCheckinDay): array {
    $timezone = new DateTimeZone('Asia/Manila');
    $arrival = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $booking['checkin_Date'], $timezone);
    $departure = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $booking['checkout_Date'], $timezone);
    $deadline = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $booking['refund_Deadline'] ?? '', $timezone);
    if (!$arrival || !$departure || !$deadline || $arrival->format('Y-m-d H:i:s') !== $booking['checkin_Date']
        || $departure->format('Y-m-d H:i:s') !== $booking['checkout_Date']
        || $deadline->format('Y-m-d H:i:s') !== $booking['refund_Deadline'] || $departure <= $arrival) {
        throw new RuntimeException('Original stay dates or refund deadline require review.');
    }
    $nights = (int)$arrival->setTime(0, 0)->diff($departure->setTime(0, 0))->days;
    $policySeconds = $arrival->getTimestamp() - $deadline->getTimestamp();
    if ($nights < 1 || $policySeconds < 86400 || $policySeconds > 365 * 86400 || $policySeconds % 86400 !== 0) {
        throw new RuntimeException('Original stay duration or refund policy requires review.');
    }

    if (!preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/', $newCheckinDay)) {
        throw new RuntimeException('Select a valid new check-in date.');
    }
    $newDay = DateTimeImmutable::createFromFormat('!Y-m-d', $newCheckinDay, $timezone);
    if (!$newDay || $newDay->format('Y-m-d') !== $newCheckinDay) {
        throw new RuntimeException('Select a valid new check-in date.');
    }
    if ($newCheckinDay === $arrival->format('Y-m-d')) {
        throw new RuntimeException('Choose a different check-in date.');
    }

    $newArrival = $newCheckinDay.' '.$arrival->format('H:i:s');
    $newDeparture = $newDay->modify('+'.$nights.' days')->format('Y-m-d').' '.$departure->format('H:i:s');
    if (strlen($newDeparture) !== 19) throw new RuntimeException('The new checkout date is outside the supported range.');
    $newDeadline = cancellationDeadline($newArrival, intdiv($policySeconds, 86400));
    return [
        'checkin_Date' => $newArrival,
        'checkout_Date' => $newDeparture,
        'refund_Deadline' => min($booking['refund_Deadline'], $newDeadline),
        'nights' => $nights,
    ];
}

function adminRescheduleReviewToken(array $booking, string $secret): string {
    return hash_hmac('sha256', json_encode([
        (int)$booking['booking_ID'], $booking['checkin_Date'], $booking['checkout_Date'],
        $booking['refund_Deadline'], (string)$booking['booking_Amount'], (string)$booking['required_Downpayment'],
    ], JSON_THROW_ON_ERROR), $secret);
}

// The caller commits or rolls back both the booking update and its audit entry.
function adminRescheduleReservation(PDO $pdo, int $bookingID, int $adminID, string $newCheckinDay, string $reason, string $reviewToken, bool $guestConsented): array {
    if (!$pdo->inTransaction()) throw new LogicException('Rescheduling requires a transaction.');
    $reason = trim($reason);
    if (!$guestConsented || $reason === '' || strlen($reason) > 250) {
        throw new RuntimeException('Confirm the guest agreed to the new dates and enter a reason of up to 250 bytes.');
    }

    $stmt = $pdo->prepare('SELECT room_ID FROM booking_room WHERE booking_ID=? AND deleted_At IS NULL ORDER BY room_ID');
    $stmt->execute([$bookingID]);
    $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    if (!$ids) throw new RuntimeException('No assigned rooms found.');

    // Serialize against reservation creation, check-in, cancellation and inventory updates.
    $lockRoom = $pdo->prepare('SELECT room_ID FROM room WHERE room_ID=? AND deleted_At IS NULL FOR UPDATE');
    foreach ($ids as $id) {
        $lockRoom->execute([$id]);
        if ($lockRoom->fetchColumn() === false) throw new RuntimeException('An assigned room is unavailable.');
    }
    $stmt = $pdo->prepare('SELECT b.*, bs.booking_Status_Name, bs.is_Active, bs.blocks_Availability, NOW() AS actual_now
        FROM booking b JOIN booking_status bs USING(booking_Status_ID)
        WHERE b.booking_ID=? AND b.deleted_At IS NULL FOR UPDATE');
    $stmt->execute([$bookingID]);
    $booking = $stmt->fetch();
    if (!$booking || $booking['booking_Status_Name'] !== 'Confirmed' || !(int)$booking['is_Active'] || !(int)$booking['blocks_Availability']) {
        throw new RuntimeException('Only confirmed reservations can be rescheduled.');
    }
    $stmt=$pdo->prepare("SELECT request_ID FROM stay_extension_request WHERE booking_ID=? AND decision='Pending' AND (expires_At>NOW() OR payment_ID IS NOT NULL) LIMIT 1 FOR UPDATE");
    $stmt->execute([$bookingID]); if ($stmt->fetchColumn()) throw new RuntimeException('Resolve the pending extension request before rescheduling.');

    // The booking lock serializes all attempts; the existing audit record enforces the one-change limit.
    $stmt = $pdo->prepare("SELECT log_ID FROM booking_log WHERE booking_ID=? AND action_Type='Rescheduled' LIMIT 1 FOR UPDATE");
    $stmt->execute([$bookingID]);
    if ($stmt->fetchColumn() !== false) throw new RuntimeException('This reservation has already been rescheduled.');
    if (!hash_equals(adminRescheduleReviewToken($booking, $_SESSION['auth_token']), $reviewToken)) {
        throw new RuntimeException('Reservation details changed. Review the reservation again.');
    }
    $plan = adminRescheduleDatePlan($booking, $newCheckinDay);
    if ($booking['checkin_Date'] <= $booking['actual_now']) throw new RuntimeException('Rescheduling is available only before the original scheduled check-in.');
    if ($newCheckinDay <= substr($booking['actual_now'], 0, 10)) throw new RuntimeException('Select tomorrow or a later date for rescheduling.');

    $stmt = $pdo->prepare('SELECT room_ID, checked_In_At, checked_Out_At FROM booking_room WHERE booking_ID=? AND deleted_At IS NULL ORDER BY room_ID FOR UPDATE');
    $stmt->execute([$bookingID]);
    $rooms = $stmt->fetchAll();
    if (array_map('intval', array_column($rooms, 'room_ID')) !== $ids) throw new RuntimeException('Room assignments changed.');
    foreach ($rooms as $room) {
        if ($room['checked_In_At'] !== null || $room['checked_Out_At'] !== null) {
            throw new RuntimeException('A stay with recorded arrival or departure cannot be rescheduled.');
        }
    }
    $stmt = $pdo->prepare("SELECT cancellation_ID FROM cancellation_request WHERE booking_ID=? AND decision='Pending' LIMIT 1 FOR UPDATE");
    $stmt->execute([$bookingID]);
    if ($stmt->fetchColumn() !== false) throw new RuntimeException('Resolve the pending cancellation request first.');
    $stmt = $pdo->prepare("SELECT p.payment_ID FROM payment p JOIN payment_status ps USING(payment_Status_ID)
        WHERE p.booking_ID=? AND p.deleted_At IS NULL AND ps.payment_Status_Name='Pending' LIMIT 1 FOR UPDATE");
    $stmt->execute([$bookingID]);
    if ($stmt->fetchColumn() !== false) throw new RuntimeException('Resolve pending payments before rescheduling.');

    $conflict = $pdo->prepare('SELECT b.booking_ID FROM booking_room br JOIN booking b USING(booking_ID)
        JOIN booking_status bs USING(booking_Status_ID) WHERE br.room_ID=? AND b.booking_ID<>?
        AND '.roomBlockingReservationSql().' AND b.checkin_Date<? AND '.roomBlockingCheckoutSql(true).'>? LIMIT 1 FOR UPDATE');
    foreach ($ids as $id) {
        if (!roomBookableInAdvance($pdo, $id, true)) throw new RuntimeException('An assigned room is unavailable or requires cleaning.');
        $conflict->execute([$id, $bookingID, $plan['checkout_Date'], $plan['checkin_Date']]);
        if ($conflict->fetchColumn() !== false) throw new RuntimeException('An assigned room is reserved or held for another booking on the new dates.');
    }
    $actor = authCurrentUser($pdo, true);
    if (!$actor || $actor['role'] !== 'Admin' || $actor['user_id'] !== $adminID) throw new RuntimeException('Your administrator session is no longer valid.');

    // Recheck actual Philippine time after waiting for locks. The demo stay clock is not used.
    $now = $pdo->query('SELECT NOW()')->fetchColumn();
    if ($booking['checkin_Date'] <= $now) throw new RuntimeException('Rescheduling is available only before the original scheduled check-in.');
    if ($newCheckinDay <= substr($now, 0, 10)) throw new RuntimeException('Select tomorrow or a later date for rescheduling.');

    $remarks = 'From '.$booking['checkin_Date'].' - '.$booking['checkout_Date'].' to '.$plan['checkin_Date'].' - '.$plan['checkout_Date']
        .'. Refund deadline: '.$booking['refund_Deadline'].' -> '.$plan['refund_Deadline'].'. Guest consent confirmed. Reason: '.$reason;
    if (strlen($remarks) > 500) throw new RuntimeException('The rescheduling reason is too long for the audit record.');
    $stmt = $pdo->prepare('UPDATE booking SET checkin_Date=?, checkout_Date=?, refund_Deadline=? WHERE booking_ID=?');
    $stmt->execute([$plan['checkin_Date'], $plan['checkout_Date'], $plan['refund_Deadline'], $bookingID]);
    if ($stmt->rowCount() !== 1) throw new RuntimeException('The reservation dates could not be updated.');
    $stmt = $pdo->prepare("INSERT INTO booking_log (booking_ID,user_ID,booking_Status_ID,action_Type,remarks) VALUES (?,?,?,'Rescheduled',?)");
    $stmt->execute([$bookingID, $adminID, $booking['booking_Status_ID'], $remarks]);
    return $plan;
}
