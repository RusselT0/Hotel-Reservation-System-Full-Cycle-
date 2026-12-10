<?php
// Related public links, with the current action omitted. Password recovery is
// already next to the login password field, so do not repeat that link there.
if (!isset($authLinkPage) || !in_array($authLinkPage,['login','register','activate','reset','tracking'],true)) { http_response_code(404); exit; }
$accountLinks=[
    'login'=>['login.php','Sign in'],
    'register'=>['register.php','Create an account'],
    'activate'=>['activate.php','Activate account from previous booking'],
    'reset'=>['reset_password.php','Recover password'],
];
?>
<details class="auth-help">
    <summary>Other account options</summary>
    <nav class="auth-related" aria-label="Related guest services">
    <div class="auth-related-group">
        <h2>Account access</h2>
        <ul>
            <?php foreach($accountLinks as $mode=>$link): ?>
                <?php if ($mode===$authLinkPage || ($authLinkPage==='login' && $mode==='reset')) continue; ?>
                <li><a class="auth-text-btn" href="<?= authEscape($link[0]) ?>"><?= authEscape($link[1]) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php if ($authLinkPage!=='tracking'): ?>
        <div class="auth-related-group"><h2>Existing reservation</h2><a class="auth-text-btn" href="track_reservation.php">Track reservation or open receipt</a><p>No account required for public tracking.</p></div>
    <?php endif; ?>
    </nav>
</details>
