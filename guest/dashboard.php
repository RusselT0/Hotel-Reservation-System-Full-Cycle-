<?php

require_once __DIR__ . '/../includes/auth_session.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/guest_reservations.php';
require_once __DIR__ . '/../includes/guest_reservation_revision.php';

$user = authRequireRoles($pdo, ['Guest'], '../pages/login.php', '../pages/auth_account.php');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$dashboardTitle = 'Guest Dashboard';
$dashboardDescription = 'Manage your stay and view your reservation information.';
$dashboardSections = [];
$guestHistory = null;
$guestFeedback = '';
$dashboardRevision = null;
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $bookingID = filter_input(INPUT_POST, 'resume_booking_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!validAuthToken() || !$bookingID) throw new RuntimeException('Invalid reservation request.');
        $stmt = $pdo->prepare("SELECT b.booking_ID FROM booking b JOIN booking_status bs ON bs.booking_Status_ID=b.booking_Status_ID WHERE b.booking_ID=? AND b.user_ID=? AND b.deleted_At IS NULL AND bs.is_Active=1");
        $stmt->execute([$bookingID,$user['user_id']]);
        if (!$stmt->fetchColumn()) throw new RuntimeException('This reservation is not available.');
        $_SESSION['booking_success'] = ['booking_id' => $bookingID, 'requires_account' => true];
        unset($_SESSION['payment_token'], $_SESSION['payment_message'], $_SESSION['payment_error']);
        header('Location: ../pages/booking_created.php', true, 303);
        exit;
    }
    $page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
    $dashboardRevision = guestReservationRevision($pdo,$user['user_id']);
    $guestHistory = guestReservationHistory($pdo, $user['user_id'], $page);
} catch (Throwable $e) {
    error_log('Guest reservation history unavailable.');
    $guestFeedback = $e instanceof RuntimeException && !($e instanceof PDOException) ? $e->getMessage() : 'Unable to load your reservations right now. Please try again later.';
}

require __DIR__ . '/../includes/dashboard_layout.php';
