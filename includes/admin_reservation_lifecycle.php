<?php

require_once __DIR__ . '/payment_balance.php';
require_once __DIR__ . '/demo_stay_clock.php';
require_once __DIR__ . '/room_availability.php';
require_once __DIR__ . '/housekeeping_queue.php';

// Record actual arrival or departure for all rooms in a reservation together.
function adminReservationLifecycle(PDO $pdo, int $bookingID, string $action, int $adminID, ?string $displayedCheckout = null): string {
    if (!in_array($action, ['checkin', 'checkout'], true)) throw new RuntimeException('Invalid stay action.');
    $arrival = $action === 'checkin';
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT room_ID FROM booking_room WHERE booking_ID = ? AND deleted_At IS NULL ORDER BY room_ID');
        $stmt->execute([$bookingID]);
        $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        if (!$ids) throw new RuntimeException('No assigned rooms found.');

        // Match the room-first locking order of booking creation and approval.
        $lock = $pdo->prepare('SELECT r.room_ID, rs.room_Status_Name, rs.ready_For_Checkin, rs.is_Active FROM room r JOIN room_status rs ON rs.room_Status_ID = r.room_Status_ID WHERE r.room_ID = ? AND r.deleted_At IS NULL FOR UPDATE');
        foreach ($ids as $id) {
            $lock->execute([$id]);
            $room = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$room || !(int)$room['is_Active'] || (int)$room['ready_For_Checkin'] !== 1) throw new RuntimeException('An assigned room is not ready. Review its status first.');
            if ($arrival && !roomReadyForBooking($pdo, $id, true)) throw new RuntimeException('An assigned room is occupied or has unfinished housekeeping.');
        }

        $stmt = $pdo->prepare('SELECT b.booking_Status_ID, b.booking_Amount, b.checkin_Date, b.checkout_Date, NOW() AS actual_now, bs.booking_Status_Name, bs.is_Active, 1 AS demo_booking FROM booking b JOIN booking_status bs ON bs.booking_Status_ID = b.booking_Status_ID WHERE b.booking_ID = ? AND b.deleted_At IS NULL FOR UPDATE');
        $stmt->execute([$bookingID]);
        $booking = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$booking || !(int)$booking['is_Active'] || $booking['booking_Status_Name'] !== ($arrival ? 'Confirmed' : 'Checked In')) throw new RuntimeException('The reservation is not eligible for this action.');
        if ($displayedCheckout!==null && $displayedCheckout!==$booking['checkout_Date']) throw new RuntimeException('The stay dates changed. Review the reservation before confirming arrival or departure.');
        $demoClock=bookingDemoStayClock($bookingID,(bool)$booking['demo_booking']);
        $effectiveTime=$demoClock ?? $booking['actual_now'];
        if ($arrival && ($effectiveTime < $booking['checkin_Date'] || $effectiveTime >= $booking['checkout_Date'])) throw new RuntimeException('Check-in is available only during the confirmed stay dates and times.');

        if ($arrival) {
            $stmt=$pdo->prepare("SELECT request_ID FROM stay_extension_request WHERE booking_ID=? AND decision='Pending' AND (expires_At>NOW() OR payment_ID IS NOT NULL) LIMIT 1 FOR UPDATE");
            $stmt->execute([$bookingID]); if ($stmt->fetchColumn()) throw new RuntimeException('Resolve the pending stay extension before checking in.');
            // Lock the payment rows while the booking is locked, just as settlement does.
            $stmt = $pdo->prepare('SELECT p.amount, ps.payment_Status_Name, ps.counts_As_Paid, pt.balance_Effect
                FROM payment p JOIN payment_status ps ON ps.payment_Status_ID=p.payment_Status_ID
                JOIN payment_type pt ON pt.payment_Type_ID=p.payment_Type_ID
                WHERE p.booking_ID=? AND p.deleted_At IS NULL ORDER BY p.payment_ID FOR UPDATE');
            $stmt->execute([$bookingID]);
            $blockReason = checkinPaymentBlockReason($booking['booking_Amount'], $stmt->fetchAll(PDO::FETCH_ASSOC));
            if ($blockReason !== null) throw new RuntimeException($blockReason);
        }

        $stmt = $pdo->prepare('SELECT room_ID, checked_In_At, checked_Out_At FROM booking_room WHERE booking_ID = ? AND deleted_At IS NULL ORDER BY room_ID FOR UPDATE');
        $stmt->execute([$bookingID]);
        $rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (array_map('intval', array_column($rooms, 'room_ID')) !== $ids) throw new RuntimeException('Room assignments changed.');
        foreach ($rooms as $room) {
            if ($room['checked_Out_At'] !== null || ($arrival ? $room['checked_In_At'] !== null : $room['checked_In_At'] === null)) throw new RuntimeException('Actual stay records are inconsistent. Review the reservation.');
            if (!$arrival && $effectiveTime < $room['checked_In_At']) throw new RuntimeException('Checkout cannot occur before recorded check-in. Set the demo clock to a later time if applicable.');
        }

        if (!$arrival) {
            $stmt=$pdo->prepare("SELECT COUNT(*) FROM booking_log WHERE booking_ID=? AND action_Type='Demo Checked In'");
            $stmt->execute([$bookingID]);
            $simulatedArrival=(int)$stmt->fetchColumn()>0;
            if ($simulatedArrival && $demoClock===null) throw new RuntimeException('This simulated stay must be checked out using the demo clock.');
            if (!$simulatedArrival && $demoClock!==null) throw new RuntimeException('An actual check-in must be checked out using normal time.');
        }

        // Physical occupancy does not end automatically at the scheduled checkout time.
        $stmt = $pdo->prepare("SELECT b.booking_ID FROM booking_room br JOIN booking b ON b.booking_ID = br.booking_ID JOIN booking_status bs ON bs.booking_Status_ID = b.booking_Status_ID WHERE br.room_ID = ? AND b.booking_ID <> ? AND br.deleted_At IS NULL AND b.deleted_At IS NULL AND bs.booking_Status_Name = 'Checked In' LIMIT 1 FOR UPDATE");
        foreach ($ids as $id) {
            $stmt->execute([$id, $bookingID]);
            if ($stmt->fetchColumn()) throw new RuntimeException('An assigned room is occupied by another reservation.');
        }

        $actor = authCurrentUser($pdo, true);
        if (!$actor || $actor['role'] !== 'Admin' || $actor['user_id'] !== $adminID) throw new RuntimeException('Your administrator session is no longer valid.');
        // Recheck real time after waiting for the payment and room locks.
        if ($demoClock===null) {
            $effectiveTime=$pdo->query('SELECT NOW()')->fetchColumn();
            if ($arrival && ($effectiveTime<$booking['checkin_Date'] || $effectiveTime>=$booking['checkout_Date'])) throw new RuntimeException('The check-in window changed. Review the reservation again.');
            if (!$arrival) {
                foreach ($rooms as $room) if ($effectiveTime<$room['checked_In_At']) throw new RuntimeException('Checkout cannot occur before recorded check-in.');
            }
        }
        $target = $arrival ? 'Checked In' : 'Checked Out';
        $stmt = $pdo->prepare('SELECT booking_Status_ID FROM booking_status WHERE booking_Status_Name = ? AND is_Active = 1 AND blocks_Availability = ? AND requires_Hold_Expiry_Check = 0');
        $stmt->execute([$target, $arrival ? 1 : 0]);
        $statusID = $stmt->fetchColumn();
        if (!$statusID) throw new RuntimeException('Required booking status is unavailable.');

        if (!$arrival) {
            $cleaning = $pdo->query("SELECT room_Status_ID FROM room_status WHERE room_Status_Name = 'Needs Cleaning' AND is_Active = 1 AND ready_For_Checkin = 0")->fetchColumn();
            if (!$cleaning) throw new RuntimeException('The Needs Cleaning status is unavailable.');
            $stmt = $pdo->prepare('UPDATE room SET room_Status_ID = ? WHERE room_ID = ? AND deleted_At IS NULL');
            foreach ($ids as $id) {
                $stmt->execute([$cleaning, $id]);
                if ($stmt->rowCount() !== 1) throw new RuntimeException('Room status changed.');
                queueCheckoutCleaning($pdo, $bookingID, $id, $adminID, $demoClock !== null);
            }
        }

        $stmt = $pdo->prepare('UPDATE booking_room SET ' . ($arrival ? 'checked_In_At' : 'checked_Out_At') . ' = ? WHERE booking_ID = ? AND deleted_At IS NULL');
        $stmt->execute([$effectiveTime,$bookingID]);
        if ($stmt->rowCount() !== count($ids)) throw new RuntimeException('Room stay records changed.');
        $stmt = $pdo->prepare('UPDATE booking SET booking_Status_ID = ? WHERE booking_ID = ? AND booking_Status_ID = ? AND deleted_At IS NULL');
        $stmt->execute([$statusID, $bookingID, $booking['booking_Status_ID']]);
        if ($stmt->rowCount() !== 1) throw new RuntimeException('Booking status changed.');
        $stmt = $pdo->prepare('INSERT INTO booking_log (booking_ID, user_ID, booking_Status_ID, action_Type, remarks) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$bookingID, $adminID, $statusID, $demoClock!==null ? 'Demo '.$target : $target, $demoClock!==null ? 'Classroom simulated stay event at '.$effectiveTime.' (Philippine time); audit timestamp is real.'.(!$arrival ? ' Cleaning tasks queued.' : '') : ($arrival ? 'Admin confirmed actual arrival.' : 'Admin confirmed actual departure; assigned rooms need cleaning; cleaning tasks queued.')]);
        $pdo->commit();
        // Reset the session clock only after a successful simulated checkout.
        // The committed booking status, room status and timestamps stay intact.
        if (!$arrival && $demoClock !== null) {
            unset($_SESSION['demo_stay_clock']);
            return 'Demo checkout recorded. Pending housekeeping tasks created. Stay clock returned to normal time.';
        }
        return ($demoClock!==null ? 'Demo: ' : '') . ($arrival ? 'Guest checked in successfully.' : 'Guest checked out. Assigned rooms need cleaning; pending housekeeping tasks created.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
