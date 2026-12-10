<?php
require_once __DIR__ . '/../includes/auth_session.php';
require_once __DIR__ . '/../includes/database.php';
$user = authRequireRoles($pdo, ['Admin'], '../pages/login.php', '../pages/auth_account.php');
require_once __DIR__ . '/../includes/admin_guest_activation.php';
require_once __DIR__ . '/../includes/hotel_mailer.php';

header('Cache-Control: no-store');
$isReset = ($_GET['mode'] ?? '') === 'reset';
$purpose = $isReset ? 'Password Reset' : 'Activation';
$pageTitle = $isReset ? 'Guest password recovery' : 'Guest activation';
$codeLabel = $isReset ? 'Password reset code' : 'Activation code';
$pageUrl = $isReset ? 'guest_activation.php?mode=reset' : 'guest_activation.php';
$adminSection = $isReset ? 'guest_password_recovery' : 'guest_activation';
$flashKey = $isReset ? 'guest_password_recovery_feedback' : 'guest_activation_feedback';
$feedback = $_SESSION[$flashKey] ?? null;
unset($_SESSION[$flashKey]);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && authPost('action') === 'issue') {
    $guestID = filter_input(INPUT_POST, 'guest_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    try {
        if (!validAuthToken() || !$guestID) throw new RuntimeException('Invalid request. Please try again.');
        if (authPost('identity_verified') !== '1') throw new RuntimeException('Independently verify guest identity before issuing this code.');
        $delivery=authPost('delivery');
        if (!in_array($delivery,['email','manual'],true)) throw new RuntimeException('Select a delivery method.');
        $recipient=null;
        $code = adminIssueGuestToken($pdo, $guestID, $user['user_id'], $purpose,$recipient);
        $minutes=GUEST_CODE_MINUTES;
        $body="Your Bella Vista Hotel $codeLabel is:\n\n$code\n\nThis code expires in $minutes minutes and can be used once. Enter it with your booking email on the hotel's ".($isReset?'Reset Password':'Activate Account')." page. Keep it private. If you did not request this code, contact the hotel.";
        if ($delivery==='email' && is_string($recipient) && sendHotelEmail($recipient,$codeLabel.' - Bella Vista Hotel',$body)) {
            $_SESSION[$flashKey]=['message'=>$codeLabel.' accepted by local Mailpit. It expires in '.$minutes.' minutes. Open the captured email to retrieve it.'];
        } else {
            $_SESSION[$flashKey]=['message'=>($delivery==='email'?'Email delivery failed. ':'').$codeLabel.' issued for private manual delivery to the verified guest. It expires in '.$minutes.' minutes and is shown only once.','code'=>$code];
        }
        unset($code,$body);
    } catch (Throwable $e) {
        $_SESSION[$flashKey] = ['message' => $e instanceof RuntimeException && !($e instanceof PDOException) ? $e->getMessage() : 'Unable to issue the code. Please try again.'];
        if (validAuthToken() && $guestID) $_SESSION[$flashKey]['retry_guest_id']=$guestID;
        // Never log raw codes, token hashes, contact information or SQL parameter values.
        if (!($e instanceof RuntimeException) || $e instanceof PDOException) error_log('Guest activation issuance failed.');
    }
    if (validAuthToken()) { $previousSearch=trim(authPost('search_email')); if(strlen($previousSearch)<=190 && ($previousSearch==='' || filter_var($previousSearch,FILTER_VALIDATE_EMAIL))) $_SESSION[$flashKey]['search']=$previousSearch; }
    header('Location: ' . $pageUrl, true, 303);
    exit;
}

$search = $_SERVER['REQUEST_METHOD'] === 'POST' && authPost('action') === 'search' ? trim(authPost('email')) : ($feedback['search']??'');
$guests = [];
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !validAuthToken()) {
        $feedback = ['message' => 'Invalid request. Please try again.'];
    } elseif ($search !== '' && (strlen($search) > 190 || !filter_var($search, FILTER_VALIDATE_EMAIL))) {
        $feedback = ['message' => 'Enter a valid guest email address.'];
    } else {
        $guests = adminGuestTokenCandidates($pdo, $search, $purpose);
    }
} catch (Throwable $e) {
    error_log('Could not load guest activation list.');
    $feedback = ['message' => 'Unable to load eligible guests. Please try again.'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= authEscape($pageTitle) ?> | Bella Vista Hotel</title>
    <link rel="stylesheet" href="../assets/css/global_style.css?v=11">
    <link rel="stylesheet" href="../assets/css/admin_dashboard.css?v=12">
    <link rel="stylesheet" href="../assets/css/admin_reservations.css?v=13">
    <link rel="stylesheet" href="../assets/css/admin_guest_activation.css?v=8">
    <script src="../assets/js/admin_guest_activation.js?v=1" defer></script>
    <script src="../assets/js/admin_dialogs.js?v=1" defer></script>
<?php include __DIR__."/../includes/theme_head.php"; ?>
</head>
<body class="admin-page">
    <a class="admin-skip" href="#admin-main">Skip to main content</a>
    <?php require __DIR__ . '/../includes/admin_sidebar.php'; ?>
    <div class="admin-workspace">
        <header class="admin-topbar"><div><p class="admin-breadcrumb">Management / Users / <?= authEscape($pageTitle) ?></p><p class="admin-topbar-title">Administration</p></div><?php require __DIR__.'/../includes/admin_account_menu.php'; ?></header>
        <main class="admin-main" id="admin-main">
            <section class="admin-welcome"><div><p class="admin-eyebrow">Account management</p><h1><?= authEscape($pageTitle) ?></h1><p><?= $isReset ? 'Issue a one-time recovery code for an independently verified guest who already has a password.' : 'Issue a one-time code for an independently verified guest who previously booked without a password.' ?></p></div><span class="admin-workspace-badge">Admin assisted</span></section>
            <section class="reservation-panel admin-section" aria-labelledby="eligible-guests">
                <div class="admin-section-heading"><h2 id="eligible-guests">Eligible guest records</h2><span class="admin-subtle">Up to 50 matching records</span></div>
                <p class="activation-guidance">Verify identity in person using appropriate identification and hotel records. Email, name or booking number alone is not proof of ownership. Never issue a code to an unverified requester.</p>
                <?php if ($isReset): ?><p class="activation-guidance">The verified guest can redeem the private code on the Reset Guest Password page. Share it privately with that guest only.</p><?php endif; ?>
                <form method="POST" action="<?= authEscape($pageUrl) ?>" class="activation-search" novalidate>
                    <input type="hidden" name="action" value="search"><input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
                    <label>Guest email<input type="email" name="email" maxlength="190" value="<?= authEscape($search) ?>" placeholder="Search exact email"></label>
                    <button class="reservation-button" type="submit">Search</button><a href="<?= authEscape($pageUrl) ?>" class="reservation-secondary">Reset</a>
                </form>
                <div class="reservation-table-wrap" tabindex="0" aria-label="Eligible guests; scroll horizontally if needed">
                    <table class="reservation-table activation-table"><thead><tr><th scope="col">Guest</th><th scope="col">Reservations</th><th scope="col">Code status</th><th scope="col">Issue code</th></tr></thead><tbody>
                    <?php foreach ($guests as $guest): ?>
                        <tr><td><strong><?= authEscape($guest['first_Name'].' '.$guest['last_Name']) ?></strong><span><?= authEscape($guest['email_Address']) ?></span><small>User #<?= (int)$guest['user_ID'] ?></small></td><td><?= (int)$guest['booking_count'] ?></td><td><?= $guest['has_active_token'] ? 'Code active' : 'No active code' ?></td><td>
                            <button class="reservation-button" type="button" data-open-dialog="issue-guest-<?= (int)$guest['user_ID'] ?>"><?= $guest['has_active_token'] ? 'Replace code' : 'Issue code' ?></button>
                        </td></tr>
                    <?php endforeach; ?>
                    <?php if (!$guests): ?><tr><td colspan="4" class="reservation-empty">No eligible guests match this search.</td></tr><?php endif; ?>
                    </tbody></table>
                </div>
            </section>
        </main><footer class="admin-footer">Bella Vista Hotel &amp; Events Place &middot; Administration</footer>
    </div>
    <?php foreach($guests as $guest): $id=(int)$guest['user_ID']; ?>
        <dialog id="issue-guest-<?= $id ?>" class="reservation-dialog activation-action-dialog" aria-labelledby="issue-title-<?= $id ?>">
            <div class="reservation-dialog-heading"><h2 id="issue-title-<?= $id ?>"><?= authEscape($guest['has_active_token']?'Replace '.$codeLabel:'Issue '.$codeLabel) ?></h2><form method="dialog"><button class="reservation-secondary">Close</button></form></div>
            <p><strong><?= authEscape($guest['first_Name'].' '.$guest['last_Name']) ?></strong> (#<?= $id ?>)</p><p><?= authEscape($guest['email_Address']) ?></p>
            <p class="activation-guidance">Independently verify the guest using appropriate identification and hotel records. Share the one-time code privately with the verified recipient only.<?= $guest['has_active_token']?' Replacing a code invalidates the previous unused code.':'' ?></p>
            <form method="POST" action="<?= authEscape($pageUrl) ?>" class="activation-issue" novalidate>
                <input type="hidden" name="action" value="issue"><input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>"><input type="hidden" name="guest_id" value="<?= $id ?>"><input type="hidden" name="search_email" value="<?= authEscape($search) ?>">
                <label><input type="checkbox" name="identity_verified" value="1"> Identity independently verified</label>
                <label>Delivery method<select name="delivery"><option value="email">Email (local Mailpit)</option><option value="manual">Private manual delivery</option></select></label>
                <button class="reservation-button" type="submit"><?= $guest['has_active_token']?'Replace code':'Issue code' ?></button>
            </form>
        </dialog>
    <?php endforeach; ?>
    <?php if ($feedback): ?>
        <dialog id="activationFeedback" class="admin-feedback-modal" aria-labelledby="activation-feedback-title" aria-describedby="activation-feedback-message" data-reopen-dialog="<?= isset($feedback['retry_guest_id'])?'issue-guest-'.(int)$feedback['retry_guest_id']:'' ?>">
            <h2 id="activation-feedback-title"><?= authEscape(isset($feedback['code']) ? $codeLabel . ' issued' : $pageTitle) ?></h2>
            <p id="activation-feedback-message"><?= authEscape($feedback['message']) ?></p>
            <?php if (isset($feedback['code'])): ?><label for="issued-code">One-time code</label><input id="issued-code" class="activation-code" type="text" readonly value="<?= authEscape($feedback['code']) ?>" autocomplete="off" spellcheck="false"><?php endif; ?>
            <form method="dialog"><button type="submit">Okay</button></form>
        </dialog>
    <?php endif; ?>
</body>
</html>
