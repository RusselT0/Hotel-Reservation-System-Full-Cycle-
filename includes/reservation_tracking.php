<?php
require_once __DIR__.'/reservation_access.php';

// Return only a status, never guest details, room assignments or payment data.
function reservationTrackingStatus(PDO $pdo, string $code, string $email, ?int $guestID = null): ?string {
    $code = strtoupper(trim($code));
    $email = trim($email);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) return null;
    $reference = normalizeReservationReference($code);
    if ($reference !== null) {
        $code = $reference;
        $column = 'b.reservation_Reference';
    } elseif (preg_match('/\ABV-[0-9A-F]{24}\z/', $code)) {
        // Read-only compatibility for codes issued before reference-only approval.
        $column = 'b.confirmation_Code';
    } else {
        return null;
    }
    $sql = "SELECT CASE WHEN bs.requires_Hold_Expiry_Check = 1 AND b.hold_Expires_At IS NOT NULL
        AND b.hold_Expires_At <= NOW() THEN 'Expired' ELSE bs.booking_Status_Name END AS public_status
        FROM booking b JOIN booking_status bs ON bs.booking_Status_ID = b.booking_Status_ID
        JOIN users u ON u.user_ID = b.user_ID
        JOIN user_role ur ON ur.role_ID = u.role_ID
        JOIN account_status ast ON ast.account_Status_ID = u.account_Status_ID
        WHERE $column = :code AND u.email_Address = :email AND b.deleted_At IS NULL
          AND u.deleted_At IS NULL AND ur.role_Name = 'Guest' AND ur.is_Active = 1
          AND ast.account_Status_Name = 'Active' AND ast.is_Active = 1";
    $params = ['code' => $code, 'email' => $email];
    if ($guestID !== null) {
        $sql .= ' AND b.user_ID = :guest_id';
        $params['guest_id'] = $guestID;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $status = $stmt->fetchColumn();
    return is_string($status) ? $status : null;
}
