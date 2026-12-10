<?php
require_once __DIR__ . '/../includes/auth_session.php';
require_once __DIR__ . '/../includes/recaptcha.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/guest_activation.php';

$isReset = defined('BELLA_VISTA_PASSWORD_RESET');
$purpose = $isReset ? 'Password Reset' : 'Activation';
$heading = $isReset ? 'Reset Password' : 'Activate Guest Account';
$action = $isReset ? 'reset_password.php' : 'activate.php';
$attemptKey = $isReset ? 'reset_attempts' : 'activation_attempts';
$codeLabel = $isReset ? 'Password reset code' : 'Activation code';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

if (authCurrentUser($pdo)) {
    $_SESSION['auth_guard_error'] = 'Sign out before continuing with guest account recovery or activation.';
    header('Location: auth_account.php', true, 303);
    exit;
}

$authError = '';
$authNotice = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $requestCode = authPost('action')==='request_code';
    $email = strtolower(trim(authPost('email')));
    $code = strtolower(trim(authPost('activation_code')));
    $password = authPost('password');
    $confirm = authPost('confirm_password');

    // Basic session-based throttling; stronger shared throttling is a separate security milestone.
    $now = time();
    $submissionKey = $requestCode ? ($isReset?'reset_email_requests':'activation_email_requests') : $attemptKey;
    $attempts = $_SESSION[$submissionKey] ?? [];
    $attempts = array_values(array_filter($attempts, static fn($t) => is_int($t) && $t > $now - 900));
    $_SESSION[$submissionKey] = $attempts;

    if (!validAuthToken()) {
        $authError = 'Invalid request. Please try again.';
    } elseif (count($attempts) >= 5) {
        $authError = 'Too many attempts. Please wait 15 minutes and try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $authError = 'Please enter a valid email address.';
    } elseif ($requestCode) {
        $authError = recaptchaError();
        if ($authError==='') {
            $_SESSION[$submissionKey][]=$now;
            try { requestGuestActivationEmail($pdo,$email,$purpose); }
            catch (Throwable $e) { error_log('Guest account email request failed.'); }
            $authNotice='If this email is eligible, a code will be sent. Check your inbox. You can request another code after one minute or contact reception.';
        }
    } elseif (!preg_match('/\A[0-9a-f]{64}\z/', $code)) {
        $authError = 'Enter the complete code from your email or reception.';
    } elseif (strlen($password) < 12 || strlen($password) > 72 || strpos($password, "\0") !== false) {
        $authError = 'Your password must contain at least 12 characters and not exceed 72 bytes.';
    } elseif ($password !== $confirm) {
        $authError = 'Passwords do not match.';
    } elseif (($authError = recaptchaError()) !== '') {
        // Feedback is displayed using the existing modal.
    } else {
        $_SESSION[$attemptKey][] = $now;
        try {
            if (redeemGuestActivation($pdo, $email, $code, $password, $purpose)) {
                unset($_SESSION[$attemptKey]);
                $_SESSION['auth_success'] = $isReset ? 'Your password has been reset. Sign in with your new password.' : 'Your guest account has been activated. Sign in with your new password.';
                if ($isReset) {
                    require_once __DIR__.'/../includes/hotel_mailer.php';
                    if (!sendHotelEmail($email,'Password changed - Bella Vista Hotel','Your account password was changed. If you did not request this change, contact the hotel.')) {
                        $_SESSION['auth_success'].=' Email confirmation unavailable; your new password is saved.';
                    }
                }
                header('Location: login.php', true, 303);
                exit;
            }
            $authError = 'The code or account details are invalid or expired. Contact the hotel for assistance.';
        } catch (Throwable $e) {
            error_log('Guest account token redemption failed.');
            $authError = 'Unable to complete your request. Please try again or contact the hotel.';
        }
    }
    unset($code, $password, $confirm);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= authEscape($heading) ?> | Bella Vista Hotel</title>
    <link rel="stylesheet" href="../assets/css/global_style.css?v=10">
    <link rel="stylesheet" href="../assets/css/login.css?v=15">
    <link rel="stylesheet" href="../assets/css/password_visibility.css?v=1">
    <link rel="stylesheet" href="../assets/css/responsive_landing.css?v=23">
    <link rel="stylesheet" href="../assets/css/auth_compact.css?v=11">
    <link rel="stylesheet" href="../assets/css/public_footer.css?v=1">
<?php include __DIR__."/../includes/theme_head.php"; ?>
</head>
<body class="auth-page auth-compact">
<div class="auth-layout-shell">
    <main class="auth-layout">
        <section class="auth-visual">
            <div class="auth-overlay"></div>
            <div class="auth-visual-content"><span class="auth-eyebrow">WELCOME TO BELLA VISTA</span><h1>Your Peaceful<br>Sanctuary Awaits.</h1><p><?= $isReset ? 'Recover access to your guest account securely.' : 'Activate your guest account to keep your existing reservation history.' ?></p><div class="auth-accent-line"></div><span class="auth-visual-caption">Bella Vista Hotel &amp; Events Place</span></div>
        </section>
        <section class="auth-panel">
            <header class="auth-header"><a href="../index.php" class="auth-back-link">&#8592; Back to Home</a></header>
            <div class="auth-form-wrapper">
                <div class="auth-brand"><img src="../assets/images/logo-removebg.png" alt="Bella Vista Hotel Logo" class="auth-logo"><h2>Bella Vista Hotel</h2><span>&amp; Events Place</span></div>
                <div class="auth-heading"><h1><?= authEscape($heading) ?></h1><p><?= $isReset ? 'Guests and housekeeping staff can recover their account. Enter your registered email, complete reCAPTCHA and select Send reset code. Then enter the emailed code, set a new password and complete a new reCAPTCHA. Reception can also assist.' : 'Previously booked without an account? Enter your booking email, complete reCAPTCHA and select Send activation code. Then enter the emailed code, set your password and complete a new reCAPTCHA. Reception can also assist.' ?></p></div>
                <form id="activateForm" class="auth-form" method="POST" action="<?= authEscape($action) ?>" novalidate>
                    <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
                    <div class="auth-field auth-field-wide"><label for="email"><?= $isReset?'Registered email address':'Booking email address' ?></label><input type="email" id="email" name="email" maxlength="190" autocomplete="email" value="<?= authEscape($email) ?>" required></div>
                    <div class="auth-field auth-field-wide"><label for="activation_code"><?= authEscape($codeLabel) ?></label><input type="text" id="activation_code" name="activation_code" maxlength="64" pattern="[0-9a-fA-F]{64}" autocomplete="off" spellcheck="false" required></div>
                    <div class="auth-field"><label for="password">Password (12+ characters)</label><div class="auth-password-wrapper"><input type="password" id="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" required><button type="button" id="togglePassword" class="auth-toggle-password" aria-label="Show password" aria-pressed="false">Show</button></div></div>
                    <div class="auth-field"><label for="confirm_password">Confirm password</label><div class="auth-password-wrapper"><input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" minlength="12" maxlength="72" required><button type="button" class="auth-toggle-password" data-password-toggle="confirm_password" aria-label="Show password" aria-pressed="false">Show</button></div></div>
                    <?php renderRecaptcha(); ?>
                    <button type="submit" name="action" value="request_code" class="auth-submit-btn auth-quiet-btn"><?= $isReset?'Send reset code':'Send activation code' ?></button>
                    <button type="submit" class="auth-submit-btn"><?= $isReset ? 'Reset password' : 'Activate account' ?></button>
                </form>
                <?php $authLinkPage=$isReset?'reset':'activate'; require __DIR__.'/../includes/auth_related_links.php'; ?>
            </div>
        </section>
    </main>
</div>
<?php require __DIR__.'/../includes/public_footer.php'; ?>
    <dialog id="loginFeedbackModal" class="auth-feedback-modal" data-auto-open="<?= ($authError || $authNotice) ? 'true' : 'false' ?>" aria-labelledby="authModalTitle" aria-describedby="authModalMessage">
        <div class="auth-modal-content"><div class="auth-modal-icon <?= $authNotice?'is-success':'' ?>" aria-hidden="true"><?= $authNotice?'&#10003;':'!' ?></div><h2 id="authModalTitle"><?= $authNotice?($isReset?'Password reset code request':'Activation code request'):($isReset ? 'Password Reset Error' : 'Activation Error') ?></h2><p id="authModalMessage"><?= authEscape($authNotice?:$authError) ?></p><form method="dialog"><button type="submit" class="auth-submit-btn">Okay</button></form></div>
    </dialog>
    <script src="../assets/js/password_visibility.js?v=1" defer></script>
    <script src="../assets/js/login.js?v=9" defer></script>
</body>
</html>
