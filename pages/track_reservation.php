<?php
require_once __DIR__ . '/../includes/auth_session.php';
require_once __DIR__ . '/../includes/recaptcha.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/reservation_tracking.php';
require_once __DIR__ . '/../includes/reservation_access.php';
require_once __DIR__ . '/../includes/reservation_key_recovery.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$currentUser = authCurrentUser($pdo);
$status = null;
$feedback = '';
$reference=''; $email='';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $reference=mb_substr(trim(authPost('code')),0,35);
    $email=mb_substr(trim(authPost('email')),0,190);
    $now = time();
    $attempts = array_values(array_filter($_SESSION['tracking_attempts'] ?? [], static fn($t) => is_int($t) && $t > $now - 900));
    $_SESSION['tracking_attempts'] = $attempts;
    if (!validAuthToken()) {
        $feedback = 'Invalid request. Please try again.';
    } elseif (count($attempts) >= 5) {
        $feedback = 'Too many tracking requests. Please wait 15 minutes and try again.';
    } elseif ($currentUser && $currentUser['role'] !== 'Guest') {
        $feedback = 'Please use your staff dashboard for reservation management.';
    } elseif (($feedback = recaptchaError()) !== '') {
        // Feedback is displayed using the existing modal.
    } else {
        $_SESSION['tracking_attempts'][] = $now;
        try {
            $action=authPost('lookup_action');
            if (in_array($action,['request_key','recover_key'],true) && !$currentUser) {
                if (normalizeReservationReference(authPost('code'))===null || !filter_var(authPost('email'),FILTER_VALIDATE_EMAIL) || strlen(authPost('email'))>190) {
                    $feedback='Enter your reservation reference and booking email.';
                } elseif ($action==='request_key') {
                    requestReservationKeyRecovery($pdo,$reference,$email);
                    $feedback='If the reservation is eligible, a recovery code will be emailed. Check your inbox. The code expires in 10 minutes.';
                } else {
                    $recovered=redeemReservationKeyRecovery($pdo,$reference,$email,authPost('recovery_code'));
                    if (!$recovered) {
                        $feedback='Unable to recover the reservation. Check your details and recovery code.';
                    } else {
                        session_regenerate_id(true);
                        $_SESSION['booking_success']=['booking_id'=>$recovered['booking_id'],'requires_account'=>false,'issued_access_key'=>$recovered['key'],'recovered_access_hash'=>hash('sha256',$recovered['key'])];
                        unset($_SESSION['payment_token'],$_SESSION['payment_message'],$_SESSION['payment_error']);
                        header('Location: booking_created.php',true,303);
                        exit;
                    }
                }
            } elseif ($action === 'open') {
                $accessKey = strtoupper(trim(authPost('access_key')));
                $bookingID = retrieveReservation($pdo, authPost('code'), authPost('email'), $accessKey, $currentUser['user_id'] ?? null);
                if ($bookingID === null) {
                    $feedback = 'Unable to open the reservation. Check your reference, booking email and private access key, or sign in as the reservation owner. Contact the hotel if you lost your key.';
                } else {
                    session_regenerate_id(true);
                    $_SESSION['booking_success'] = ['booking_id' => $bookingID, 'requires_account' => $currentUser !== null];
                    if (!$currentUser) $_SESSION['booking_success']['recovered_access_hash'] = hash('sha256', $accessKey);
                    unset($_SESSION['payment_token'], $_SESSION['payment_message'], $_SESSION['payment_error']);
                    header('Location: booking_created.php', true, 303);
                    exit;
                }
            } else {
            $status = reservationTrackingStatus($pdo, authPost('code'), authPost('email'), $currentUser['user_id'] ?? null);
            $feedback = $status !== null ? 'Current reservation status: ' . $status . '.' : 'Unable to find a reservation matching those details. Check your private code and booking email or contact the hotel.';
            if ($status === 'Pending Payment') $feedback .= ' Open your reservation with your private access key or sign in as its owner to check for payment correction instructions and continue payment before the hold expires.';
            if ($status === 'Declined') $feedback .= ' Open your reservation to view the reason, or contact the hotel.';
            }
        } catch (Throwable $e) {
            error_log('Reservation tracking request failed.');
            $feedback = 'Unable to check your reservation right now. Please try again later.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Track Reservation | Bella Vista Hotel</title>
    <link rel="stylesheet" href="../assets/css/global_style.css?v=10">
    <link rel="stylesheet" href="../assets/css/login.css?v=15">
    <link rel="stylesheet" href="../assets/css/password_visibility.css?v=1">
    <link rel="stylesheet" href="../assets/css/responsive_landing.css?v=23">
    <link rel="stylesheet" href="../assets/css/auth_compact.css?v=12">
    <link rel="stylesheet" href="../assets/css/public_footer.css?v=1">
<?php include __DIR__."/../includes/theme_head.php"; ?>
</head>
<body class="auth-page auth-compact">
<div class="auth-layout-shell">
    <main class="auth-layout">
        <section class="auth-visual">
            <div class="auth-overlay"></div>
            <div class="auth-visual-content"><span class="auth-eyebrow">WELCOME TO BELLA VISTA</span><h1>Your Peaceful<br>Sanctuary Awaits.</h1><p>Check the latest status of your reservation, even without an account.</p><div class="auth-accent-line"></div><span class="auth-visual-caption">Bella Vista Hotel &amp; Events Place</span></div>
        </section>
        <section class="auth-panel">
            <header class="auth-header"><a href="../index.php" class="auth-back-link">&#8592; Back to Home</a></header>
            <div class="auth-form-wrapper">
                <div class="auth-brand"><img src="../assets/images/logo-removebg.png" alt="Bella Vista Hotel Logo" class="auth-logo"><h2>Bella Vista Hotel</h2><span>&amp; Events Place</span></div>
                <div class="auth-heading"><h1>Track Reservation</h1><p>Use the reference and email from your booking.</p></div>
                <form id="trackingForm" class="auth-form" method="POST" action="track_reservation.php" novalidate>
                    <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
                    <div class="auth-field"><label for="code">Reservation reference</label><input type="text" id="code" name="code" maxlength="35" autocomplete="off" spellcheck="false" placeholder="BR-K7M4-X9P2-A6T8" value="<?= authEscape($reference) ?>" required></div>
                    <div class="auth-field"><label for="email">Booking email address</label><input type="email" id="email" name="email" maxlength="190" autocomplete="email" value="<?= authEscape($email) ?>" required></div>
                    <?php if (!$currentUser): ?>
                        <div class="auth-field"><label for="access_key">Private access key</label><div class="auth-password-wrapper"><input type="password" id="access_key" name="access_key" maxlength="32" autocomplete="off" spellcheck="false" placeholder="Required to open the receipt"><button type="button" class="auth-toggle-password" data-password-label="private access key" aria-label="Show private access key" aria-pressed="false">Show</button></div></div>
                    <?php endif; ?>
                    <?php if (!$currentUser): ?>
                    <details class="auth-help auth-key-recovery" <?= in_array(authPost('lookup_action'),['request_key','recover_key'],true)?'open':'' ?>><summary>Forgot access key?</summary>
                        <div class="auth-key-recovery-fields">
                        <p>Enter your reference and booking email above. Complete reCAPTCHA below and select Send recovery code. Enter the emailed code here, complete a new reCAPTCHA below and select Recover access.</p>
                        <div class="auth-field"><label for="recovery_code">Email recovery code</label><input type="text" id="recovery_code" name="recovery_code" maxlength="64" autocomplete="off" spellcheck="false" placeholder="Paste the emailed recovery code"></div>
                        <div class="auth-tracking-actions"><button type="submit" class="auth-submit-btn auth-quiet-btn" name="lookup_action" value="request_key">Send recovery code</button><button type="submit" class="auth-submit-btn" name="lookup_action" value="recover_key">Recover access</button></div>
                        </div>
                    </details>
                    <?php endif; ?>
                    <?php renderRecaptcha(); ?>
                    <div class="auth-tracking-actions">
                        <button type="submit" class="auth-submit-btn auth-quiet-btn" name="lookup_action" value="status">Check status</button>
                        <button type="submit" class="auth-submit-btn" name="lookup_action" value="open">Open receipt</button>
                    </div>
                </form>
                <div class="auth-register"><p>Keep these details private. Use Forgot access key or contact reception if you lose your key.</p></div>
                <?php if (!$currentUser): ?>
                    <?php $authLinkPage='tracking'; require __DIR__.'/../includes/auth_related_links.php'; ?>
                <?php else: ?><div class="auth-related"><div class="auth-related-group"><h2>Your account</h2><a class="auth-text-btn" href="../<?= authEscape(authDashboardPath($currentUser['role'])) ?>">Return to dashboard</a></div></div><?php endif; ?>
            </div>
        </section>
    </main>
</div>
<?php require __DIR__.'/../includes/public_footer.php'; ?>
    <dialog id="loginFeedbackModal" class="auth-feedback-modal" data-auto-open="<?= $feedback !== '' ? 'true' : 'false' ?>" aria-labelledby="authModalTitle" aria-describedby="authModalMessage">
        <div class="auth-modal-content"><div class="auth-modal-icon <?= $status !== null ? 'is-success' : '' ?>" aria-hidden="true"><?= $status !== null ? '&#10003;' : '!' ?></div><h2 id="authModalTitle"><?= $status !== null ? 'Reservation Status' : 'Tracking Information' ?></h2><p id="authModalMessage"><?= authEscape($feedback) ?></p><form method="dialog"><button type="submit" class="auth-submit-btn">Okay</button></form></div>
    </dialog>
    <script src="../assets/js/password_visibility.js?v=1" defer></script>
    <script src="../assets/js/login.js?v=8" defer></script>
</body>
</html>
