<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/admin_walkin.php';
$user=authRequireRoles($pdo,['Admin'],'../pages/login.php','../pages/auth_account.php');
header('Cache-Control: no-store');
$adminSection='walkin';
$today=new DateTimeImmutable('today',new DateTimeZone('Asia/Manila'));
$feedback=$_SESSION['walkin_feedback']??''; unset($_SESSION['walkin_feedback']);
$draft=$_SESSION['walkin_draft']??[];
unset($_SESSION['walkin_draft']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $committed=false;
    try {
        if (authPost('action')==='find_guest') {
            header('Content-Type: application/json; charset=utf-8');
            try {
                if (!validAuthToken()) throw new RuntimeException('Refresh the page and try again.');
                echo json_encode(['guest'=>findWalkinGuest($pdo,trim(authPost('email')))],JSON_THROW_ON_ERROR);
            } catch(Throwable $e) {
                http_response_code(400);
                echo json_encode(['message'=>$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Unable to find guest.']);
            }
            exit;
        }
        $room=filter_input(INPUT_POST,'room_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $guests=filter_input(INPUT_POST,'guests',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $method=filter_input(INPUT_POST,'method_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!validAuthToken() || !$room || !$guests || !$method || authPost('confirmed')!=='1') throw new RuntimeException('Confirm guest identity and the full simulated payment.');
        if (authPost('adult')!=='1') throw new RuntimeException('Confirm the guest is at least 18 years old (valid ID checked).');
        if (authPost('terms')!=='1') throw new RuntimeException('Confirm the guest agreed to the Terms and Conditions.');
        $guest=[]; foreach(['first','last','email','phone'] as $field) $guest[$field]=authPost($field);
        $guest['update_phone']=authPost('update_phone')==='1';
        $pdo->beginTransaction();
        $selectedAddons=$_POST['addons']??[];
        if (!is_array($selectedAddons)) throw new RuntimeException('Select valid add-ons.');
        $result=createWalkin($pdo,(int)$user['user_id'],$room,$guests,authPost('checkout'),$guest,$method,authPost('amount'),authPost('reference'),authPost('day'),$selectedAddons);
        $pdo->commit();
        $committed=true;
        require_once __DIR__.'/../includes/reservation_mailer.php';
        $sent=notifyReservation($pdo,$result['id'],'confirmed',accessKey:$result['key']);
        $_SESSION['admin_reservation_feedback']='Walk-in confirmed. Reference: '.$result['reference'].($sent?' Email sent.':(' Email unavailable.'.($result['key']?' Private access key (share privately with guest): '.$result['key']:''))).' Use Check-in when the guest arrives during the scheduled stay.';
        header('Location: reservations.php?detail='.$result['id'],true,303); exit;
    } catch(Throwable $e) {
        if($pdo->inTransaction())$pdo->rollBack();
        if ($committed) {
            $_SESSION['admin_reservation_feedback']='Walk-in confirmed. Email unavailable. Reference: '.$result['reference'].($result['key']?' Private access key (share privately with guest): '.$result['key']:'');
            header('Location: reservations.php?detail='.$result['id'],true,303); exit;
        }
        if (validAuthToken()) {
            $draft=[];
            foreach (['first'=>80,'last'=>80,'email'=>190,'phone'=>25,'room_id'=>20,'checkout'=>10,'guests'=>10,'method_id'=>20,'amount'=>13,'reference'=>40,'day'=>10] as $field=>$limit) {
                $draft[$field]=mb_substr(authPost($field),0,$limit);
            }
            foreach (['adult','terms','confirmed','update_phone'] as $field) $draft[$field]=authPost($field)==='1';
            $draft['addons']=[];
            if (is_array($_POST['addons']??null)) {
                foreach (array_slice($_POST['addons'],0,500,true) as $id=>$quantity) {
                    if (is_int($id) && is_string($quantity)) $draft['addons'][$id]=substr($quantity,0,10);
                }
            }
            $_SESSION['walkin_draft']=$draft;
        }
        $_SESSION['walkin_feedback']=$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Unable to create walk-in reservation.';
        header('Location: walkin.php',true,303); exit;
    }
}
$rooms=$pdo->query('SELECT r.room_ID,r.room_Code,rt.room_Type_ID,rt.room_Type,rt.base_Price,rt.included_Guests,rt.max_Guests,rt.extra_Person_Fee FROM room r JOIN room_type rt USING(room_Type_ID) JOIN room_status rs USING(room_Status_ID) WHERE r.deleted_At IS NULL AND rt.deleted_At IS NULL AND '.roomReadySql().' ORDER BY r.room_Code')->fetchAll();
$addons=$pdo->query("SELECT a.addon_ID,a.addon_Name,a.addon_Price,GROUP_CONCAT(rta.room_Type_ID) AS types FROM addon a JOIN room_type_addon rta USING(addon_ID) JOIN room_type rt ON rt.room_Type_ID=rta.room_Type_ID WHERE a.deleted_At IS NULL AND rta.deleted_At IS NULL AND rt.deleted_At IS NULL AND a.facility_Scope IN ('Both',rt.facility_Category) GROUP BY a.addon_ID,a.addon_Name,a.addon_Price ORDER BY a.addon_Name")->fetchAll();
$methods=reservationPaymentMethods($pdo);
if ($draft && (($draft['day']??'')!==$today->format('Y-m-d') || !in_array((int)($draft['room_id']??0),array_map('intval',array_column($rooms,'room_ID')),true) || !in_array((int)($draft['method_id']??0),array_map('intval',array_column($methods,'payment_Method_ID')),true))) {
    $draft['confirmed']=false;
    $draft['terms']=false;
}
?>
<!doctype html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Walk-in Reservations | Bella Vista</title><link rel="stylesheet" href="../assets/css/global_style.css?v=11"><link rel="stylesheet" href="../assets/css/admin_dashboard.css?v=12"><link rel="stylesheet" href="../assets/css/admin_reservations.css?v=14"><link rel="stylesheet" href="../assets/css/admin_housekeeping.css?v=8"><link rel="stylesheet" href="../assets/css/admin_room_inventory.css?v=8"><link rel="stylesheet" href="../assets/css/admin_walkin.css?v=7"><script src="../assets/js/admin_reservations.js?v=2" defer></script><script src="../assets/js/admin_walkin.js?v=5" defer></script><?php include __DIR__."/../includes/theme_head.php"; ?>
</head>
<body class="admin-page"><a class="admin-skip" href="#admin-main">Skip to main content</a><?php require __DIR__.'/../includes/admin_sidebar.php'; ?><div class="admin-workspace"><header class="admin-topbar"><div><p class="admin-breadcrumb">Management / Reservations / Walk-in</p><p class="admin-topbar-title">Administration</p></div><?php require __DIR__.'/../includes/admin_account_menu.php'; ?></header><main class="admin-main" id="admin-main"><section class="admin-welcome"><div><h1>Walk-in reservation</h1><p>Same-day reception bookings. Simulate the full payment before confirming. Standard check-in time applies.</p></div></section><form class="walkin-form admin-section" method="POST" novalidate id="walkin-form"><input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>"><input type="hidden" name="day" value="<?= $today->format('Y-m-d') ?>">
<div class="walkin-layout">
<div class="walkin-sections">
<p class="walkin-required-note">All fields are required unless marked optional.</p>
<fieldset class="walkin-section"><legend><span class="walkin-step" aria-hidden="true">1</span>Guest</legend>
<div class="walkin-grid">
<label class="walkin-field walkin-span">Email<input name="email" value="<?= authEscape($draft['email']??'') ?>" type="email" maxlength="190" autocomplete="off" inputmode="email" required></label>
<div class="walkin-span"><button type="button" class="reservation-secondary" id="walkin-find-guest">Find Guest</button> <span class="walkin-hint">Look up a returning guest by email.</span></div>
<label class="walkin-field">First name<input name="first" value="<?= authEscape($draft['first']??'') ?>" maxlength="80" autocomplete="off" required></label>
<label class="walkin-field">Last name<input name="last" value="<?= authEscape($draft['last']??'') ?>" maxlength="80" autocomplete="off" required></label>
<label class="walkin-field">Phone<input name="phone" value="<?= authEscape($draft['phone']??'') ?>" type="tel" maxlength="25" autocomplete="off" inputmode="tel" placeholder="e.g. 0917 123 4567" required><span class="walkin-hint">Use 09xxxxxxxxx or an international number with +country code.</span></label>
<label class="housekeeping-confirm walkin-span"><input type="checkbox" name="update_phone" value="1" <?= !empty($draft['update_phone'])?'checked':'' ?>> <span>Confirm updating the returning guest's phone number if changed.</span></label>
</div>
</fieldset>
<fieldset class="walkin-section"><legend><span class="walkin-step" aria-hidden="true">2</span>Stay</legend>
<div class="walkin-grid walkin-grid-stay">
<label class="walkin-field walkin-span">Room<select name="room_id" id="walkin-room" required><option value="">Choose a ready room</option><?php foreach($rooms as $room): ?><option value="<?= (int)$room['room_ID'] ?>" <?= (string)$room['room_ID']===(string)($draft['room_id']??'')?'selected':'' ?> data-type="<?= (int)$room['room_Type_ID'] ?>" data-rate="<?= authEscape($room['base_Price']) ?>" data-included="<?= (int)$room['included_Guests'] ?>" data-max="<?= (int)$room['max_Guests'] ?>" data-fee="<?= authEscape($room['extra_Person_Fee']) ?>" <?php $roomName=$room['room_Code']===$room['room_Type']?$room['room_Type']:$room['room_Code'].' — '.$room['room_Type']; ?> data-label="<?= authEscape($roomName) ?>"><?= authEscape($roomName.' (PHP '.$room['base_Price'].'/night, up to '.$room['max_Guests'].')') ?></option><?php endforeach; ?></select><?php if(!$rooms): ?><span class="walkin-hint">No rooms are ready for booking right now. Check the cleaning queue.</span><?php endif; ?></label>
<div class="walkin-field walkin-static"><span>Check-in</span><p><time datetime="<?= $today->format('Y-m-d') ?>">Today, <?= $today->format('D j M Y') ?></time></p></div>
<label class="walkin-field">Checkout<input type="date" name="checkout" min="<?= $today->modify('+1 day')->format('Y-m-d') ?>" value="<?= authEscape($draft['checkout']??$today->modify('+1 day')->format('Y-m-d')) ?>" required></label>
<label class="walkin-field">Guests<input type="number" name="guests" min="1" value="<?= authEscape($draft['guests']??'1') ?>" inputmode="numeric" required aria-describedby="walkin-guest-hint"><span class="walkin-hint" id="walkin-guest-hint">Choose a room to see its capacity.</span></label>
</div>
</fieldset>
<fieldset class="walkin-section"><legend><span class="walkin-step" aria-hidden="true">3</span>Add-ons <span class="walkin-optional">optional</span></legend>
<p class="walkin-hint" id="walkin-addons-empty">Choose a room to see eligible add-ons.</p>
<div class="walkin-addons"><?php foreach($addons as $addon): ?><label class="walkin-addon" data-addon-types="<?= authEscape($addon['types']) ?>"><span><?= authEscape($addon['addon_Name']) ?><small>PHP <?= authEscape($addon['addon_Price']) ?> each</small></span><input type="number" name="addons[<?= (int)$addon['addon_ID'] ?>]" data-addon-price="<?= authEscape($addon['addon_Price']) ?>" data-addon-name="<?= authEscape($addon['addon_Name']) ?>" min="0" max="10" value="<?= authEscape($draft['addons'][(int)$addon['addon_ID']]??'0') ?>" inputmode="numeric" aria-label="<?= authEscape($addon['addon_Name']) ?> quantity"></label><?php endforeach; ?></div>
</fieldset>
<fieldset class="walkin-section"><legend><span class="walkin-step" aria-hidden="true">4</span>Classroom payment</legend>
<div class="walkin-grid">
<label class="walkin-field">Payment method<select name="method_id" id="walkin-method" required><option value="">Choose method</option><?php foreach($methods as $method): ?><option value="<?= (int)$method['payment_Method_ID'] ?>" <?= (string)$method['payment_Method_ID']===(string)($draft['method_id']??'')?'selected':'' ?> data-method="<?= authEscape($method['payment_Method_Name']) ?>"><?= authEscape($method['payment_Method_Name']) ?></option><?php endforeach; ?></select></label>
<div class="walkin-field"><label for="walkin-amount">Exact full simulated amount</label><div class="walkin-amount"><span aria-hidden="true">PHP</span><input id="walkin-amount" name="amount" value="<?= authEscape($draft['amount']??'') ?>" inputmode="decimal" maxlength="13" autocomplete="off" required placeholder="0.00"><button type="button" class="reservation-secondary" id="walkin-use-estimate" disabled>Use total</button></div></div>
<label class="walkin-field walkin-span" id="walkin-reference-field">Transaction reference<input name="reference" value="<?= authEscape($draft['reference']??'') ?>" maxlength="40" autocomplete="off" aria-describedby="walkin-reference-hint"><span class="walkin-hint" id="walkin-reference-hint">Use a fictional digital transaction reference. Leave empty for cash.</span></label>
</div>
<div class="walkin-checks"><label class="housekeeping-confirm walkin-confirm"><input type="checkbox" name="adult" value="1" <?= !empty($draft['adult'])?'checked':'' ?>> <span>The guest showed a valid ID and is at least 18 years old.</span></label>
<label class="housekeeping-confirm walkin-confirm"><input type="checkbox" name="terms" value="1" <?= !empty($draft['terms'])?'checked':'' ?>> <span>The guest read and agreed to the <a href="../pages/terms.php" target="_blank" rel="noopener" data-terms-open>Terms and Conditions</a>.</span></label>
<label class="housekeeping-confirm walkin-confirm"><input type="checkbox" name="confirmed" value="1" <?= !empty($draft['confirmed'])?'checked':'' ?>> <span>I verified the guest's identity, confirmed the stay and cancellation terms, and verified the full simulated payment.</span></label></div>
</fieldset>
</div>
<aside class="walkin-summary" aria-labelledby="walkin-summary-title">
<h2 id="walkin-summary-title">Payment summary</h2>
<dl class="walkin-summary-lines" id="walkin-lines" hidden></dl>
<p id="walkin-estimate" class="walkin-estimate" aria-live="polite">Select a room and checkout date to estimate the total.</p>
<div class="reservation-form-actions"><button class="reservation-button walkin-submit" type="submit">Confirm walk-in</button>
<a class="reservation-secondary" href="walkin.php">Clear form</a></div>
<p class="walkin-hint">The server re-checks availability and the total before saving.</p>
</aside>
</div>
</form></main><footer class="admin-footer">Bella Vista Hotel</footer></div>
<dialog id="walkin-lookup-feedback" class="admin-feedback-modal" aria-labelledby="walkin-lookup-title"><h2 id="walkin-lookup-title">Guest lookup</h2><p></p><form method="dialog"><button>Okay</button></form></dialog>
<?php if($feedback): ?><dialog id="reservationFeedback" class="admin-feedback-modal"><h2>Walk-in reservation</h2><p><?= authEscape($feedback) ?></p><form method="dialog"><button>Okay</button></form></dialog><?php endif; ?><?php require_once __DIR__ . '/../includes/hotel_terms.php'; renderHotelTermsDialog(hotelTermsDays($pdo)); ?>
<script src="../assets/js/bv_terms.js?v=1" defer></script>
</body></html>
