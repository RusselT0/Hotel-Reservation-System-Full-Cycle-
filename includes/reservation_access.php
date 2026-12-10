<?php

function newReservationReference(): string {
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $code = '';
    for ($i = 0; $i < 12; $i++) {
        $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return 'BR-' . implode('-', str_split($code, 4));
}

function normalizeReservationReference(string $code): ?string {
    $code = strtoupper(trim($code));
    if (preg_match('/\ABR-[0-9A-F]{32}\z/', $code)) return $code;
    if (preg_match('/\ABR-([A-HJ-NP-Z2-9]{4})-?([A-HJ-NP-Z2-9]{4})-?([A-HJ-NP-Z2-9]{4})\z/', $code, $groups)) {
        return 'BR-' . $groups[1] . '-' . $groups[2] . '-' . $groups[3];
    }
    return null;
}

function newReservationAccessKey(): string {
    return strtoupper(bin2hex(random_bytes(16)));
}

// Only a matching live Guest owner or a booking-specific secret grants access.
function retrieveReservation(PDO $pdo, string $code, string $email, string $key, ?int $guestID): ?int {
    $code = normalizeReservationReference($code);
    $email = trim($email);
    $key = strtoupper(trim($key));
    if ($code === null || strlen($email)>190 || !filter_var($email,FILTER_VALIDATE_EMAIL)) return null;
    if ($guestID === null && !preg_match('/\A[0-9A-F]{32}\z/', $key)) return null;
    $sql = "SELECT b.booking_ID,b.guest_Access_Hash FROM booking b JOIN users u ON u.user_ID=b.user_ID
        JOIN user_role ur ON ur.role_ID=u.role_ID JOIN account_status ast ON ast.account_Status_ID=u.account_Status_ID
        WHERE b.reservation_Reference=? AND u.email_Address=? AND b.deleted_At IS NULL AND u.deleted_At IS NULL
        AND ur.role_Name='Guest' AND ur.is_Active=1 AND ast.account_Status_Name='Active' AND ast.is_Active=1";
    $params=[$code,$email];
    if ($guestID !== null) {
        $sql .= ' AND b.user_ID=?';
        $params[]=$guestID;
    } else {
        $sql .= ' AND u.password_Hash IS NULL AND NOW() < DATE_ADD(b.checkout_Date, INTERVAL 7 DAY)';
    }
    $stmt=$pdo->prepare($sql);
    $stmt->execute($params);
    $row=$stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || ($guestID===null && (!is_string($row['guest_Access_Hash']) || !hash_equals($row['guest_Access_Hash'],hash('sha256',$key))))) return null;
    return (int)$row['booking_ID'];
}

// Revalidate a recovered anonymous session on each receipt/payment request.
function recoveredReservationAccessValid(PDO $pdo, int $bookingID, array $session, bool $lock = false): bool {
    if (!empty($session['requires_account']) || !is_string($session['recovered_access_hash']??null)) return false;
    $stmt=$pdo->prepare("SELECT b.guest_Access_Hash FROM booking b JOIN users u ON u.user_ID=b.user_ID
        JOIN user_role ur ON ur.role_ID=u.role_ID JOIN account_status ast ON ast.account_Status_ID=u.account_Status_ID
        WHERE b.booking_ID=? AND b.deleted_At IS NULL AND u.deleted_At IS NULL AND u.password_Hash IS NULL
        AND ur.role_Name='Guest' AND ur.is_Active=1 AND ast.account_Status_Name='Active' AND ast.is_Active=1
        AND NOW()<DATE_ADD(b.checkout_Date, INTERVAL 7 DAY)".($lock?' FOR UPDATE':''));
    $stmt->execute([$bookingID]);
    $hash=$stmt->fetchColumn();
    return is_string($hash) && hash_equals($hash,$session['recovered_access_hash']);
}
