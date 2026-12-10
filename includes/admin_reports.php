<?php

require_once __DIR__.'/payment_balance.php';

function reportDateRange($from, $to): array {
    $zone = new DateTimeZone('Asia/Manila');
    foreach ([$from, $to] as $value) {
        $date = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value, $zone) : false;
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new RuntimeException('Select valid start and end dates.');
        }
    }
    $start = new DateTimeImmutable($from, $zone);
    $end = new DateTimeImmutable($to, $zone);
    if ($end < $start || $start->diff($end)->days > 365) {
        throw new RuntimeException('Select a date range of up to 366 days with the end on or after the start.');
    }
    return [$start, $end->modify('+1 day')];
}

function adminReport(PDO $pdo, DateTimeImmutable $start, DateTimeImmutable $end): array {
    $range = [$start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')];
    $stmt = $pdo->prepare("SELECT CASE WHEN bs.requires_Hold_Expiry_Check=1 AND b.hold_Expires_At<=NOW()
        THEN 'Expired' ELSE bs.booking_Status_Name END AS status, COUNT(*) AS total
        FROM booking b JOIN booking_status bs USING(booking_Status_ID)
        WHERE b.deleted_At IS NULL AND b.created_At>=? AND b.created_At<?
        GROUP BY status ORDER BY status");
    $stmt->execute($range);
    $bookings = $stmt->fetchAll();

    // The current inventory is the denominator; historical capacity snapshots are unavailable.
    $inventory = (int)$pdo->query('SELECT COUNT(*) FROM room r JOIN room_type rt USING(room_Type_ID)
        WHERE r.deleted_At IS NULL AND rt.deleted_At IS NULL')->fetchColumn();
    $currentlyOccupied = (int)$pdo->query('SELECT COUNT(DISTINCT br.room_ID)
        FROM booking_room br JOIN booking b USING(booking_ID) JOIN room r USING(room_ID)
        JOIN room_type rt USING(room_Type_ID)
        WHERE br.deleted_At IS NULL AND b.deleted_At IS NULL AND r.deleted_At IS NULL AND rt.deleted_At IS NULL
        AND br.checked_In_At IS NOT NULL AND br.checked_Out_At IS NULL')->fetchColumn();
    $stmt = $pdo->prepare("SELECT br.room_ID, DATE(b.checkin_Date) AS arrival, DATE(b.checkout_Date) AS departure
        FROM booking_room br JOIN booking b USING(booking_ID) JOIN booking_status bs USING(booking_Status_ID)
        JOIN room r USING(room_ID) JOIN room_type rt USING(room_Type_ID)
        WHERE br.deleted_At IS NULL AND b.deleted_At IS NULL AND r.deleted_At IS NULL AND rt.deleted_At IS NULL
        AND b.checkout_Date>? AND b.checkin_Date<?
        AND (bs.booking_Status_Name IN ('Confirmed','Checked In','Checked Out','Completed')
            OR (bs.booking_Status_Name='Cancellation Requested' AND EXISTS (
                SELECT 1 FROM cancellation_request cr JOIN booking_status prev ON prev.booking_Status_ID=cr.previous_Status_ID
                WHERE cr.booking_ID=b.booking_ID AND cr.decision='Pending' AND prev.booking_Status_Name='Confirmed')))");
    $stmt->execute($range);
    $nights = [];
    foreach ($stmt->fetchAll() as $stay) {
        $arrival = max($start, new DateTimeImmutable($stay['arrival'], $start->getTimezone()));
        $departure = min($end, new DateTimeImmutable($stay['departure'], $start->getTimezone()));
        for ($night = $arrival; $night < $departure; $night = $night->modify('+1 day')) {
            $nights[$night->format('Y-m-d')][(int)$stay['room_ID']] = true;
        }
    }
    $daily = [];
    for ($night = $start; $night < $end; $night = $night->modify('+1 day')) {
        $date = $night->format('Y-m-d');
        $daily[$date] = count($nights[$date] ?? []);
    }
    $occupied = array_sum($daily);
    $capacity = $inventory * count($daily);

    $undatedPayments=(int)$pdo->query("SELECT COUNT(*) FROM payment p JOIN booking b USING(booking_ID)
        JOIN payment_status ps USING(payment_Status_ID) JOIN payment_type pt USING(payment_Type_ID)
        WHERE p.deleted_At IS NULL AND b.deleted_At IS NULL AND ps.counts_As_Paid=1 AND pt.balance_Effect IN (1,-1)
        AND p.payment_Date IS NULL")->fetchColumn();
    $stmt = $pdo->prepare("SELECT pm.payment_Method_Name AS method, DATE(p.payment_Date) AS date,
        SUM(CASE WHEN pt.balance_Effect=1 THEN p.amount ELSE 0 END) AS received,
        SUM(CASE WHEN pt.balance_Effect=-1 THEN p.amount ELSE 0 END) AS refunded
        FROM payment p JOIN booking b USING(booking_ID) JOIN payment_status ps USING(payment_Status_ID)
        JOIN payment_type pt USING(payment_Type_ID) JOIN payment_method pm USING(payment_Method_ID)
        WHERE p.deleted_At IS NULL AND b.deleted_At IS NULL AND ps.counts_As_Paid=1 AND pt.balance_Effect IN (1,-1)
        AND p.payment_Date>=? AND p.payment_Date<? GROUP BY method,date ORDER BY method,date");
    $stmt->execute($range);
    $payments = [];
    $totals = ['received'=>0,'refunded'=>0];
    $paymentDaily = array_fill_keys(array_keys($daily), $totals);
    foreach ($stmt->fetchAll() as $row) {
        $method = $row['method'];
        $payments[$method] ??= ['method'=>$method,'received'=>0,'refunded'=>0];
        foreach (['received','refunded'] as $field) {
            $amount = paymentAmountCents($row[$field]);
            $totals[$field] += $amount;
            $payments[$method][$field] += $amount;
            $paymentDaily[$row['date']][$field] += $amount;
        }
    }

    $stmt = $pdo->prepare("SELECT cr.origin, COUNT(*) AS total,
        SUM(cr.approved_Refund) AS approved, SUM(cr.retained_Amount) AS retained,
        SUM(GREATEST(0, cr.approved_Refund-COALESCE(payout.paid,0))) AS due
        FROM cancellation_request cr JOIN booking b USING(booking_ID)
        LEFT JOIN (SELECT rr.cancellation_ID, SUM(p.amount) AS paid FROM refund_record rr
            JOIN cancellation_request linked ON linked.cancellation_ID=rr.cancellation_ID
            JOIN payment p ON p.payment_ID=rr.payment_ID AND p.booking_ID=linked.booking_ID
            JOIN payment_status ps USING(payment_Status_ID) JOIN payment_type pt USING(payment_Type_ID)
            WHERE p.deleted_At IS NULL AND ps.counts_As_Paid=1 AND pt.balance_Effect=-1 GROUP BY rr.cancellation_ID) payout USING(cancellation_ID)
        WHERE b.deleted_At IS NULL AND cr.decision='Approved' AND cr.decided_At>=? AND cr.decided_At<?
        GROUP BY cr.origin ORDER BY cr.origin");
    $stmt->execute($range);
    return ['bookings'=>$bookings,'inventory'=>$inventory,'currently_occupied'=>$currentlyOccupied,'daily'=>$daily,'occupied'=>$occupied,
        'capacity'=>$capacity,'undated_payments'=>$undatedPayments,'payments'=>array_values($payments),'totals'=>$totals,'payment_daily'=>$paymentDaily,'cancellations'=>$stmt->fetchAll()];
}
