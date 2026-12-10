<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/admin_room_availability.php';
$user=authRequireRoles($pdo,['Admin'],'../pages/login.php','../pages/auth_account.php');
header('Cache-Control: no-store');
$adminSection='rooms';
$tz=new DateTimeZone('Asia/Manila'); $today=new DateTimeImmutable('today',$tz);
$checkin=is_string($_GET['checkin']??null)?$_GET['checkin']:$today->format('Y-m-d');
$checkout=is_string($_GET['checkout']??null)?$_GET['checkout']:$today->modify('+1 day')->format('Y-m-d');
$rows=null; $feedback='';
try {
    $start=DateTimeImmutable::createFromFormat('!Y-m-d',$checkin,$tz); $end=DateTimeImmutable::createFromFormat('!Y-m-d',$checkout,$tz);
    if (!$start || !$end || $start->format('Y-m-d')!==$checkin || $end->format('Y-m-d')!==$checkout || $start<$today || $end<=$start) throw new RuntimeException('Select valid dates: check-in must be today or later and checkout must follow check-in.');
    $rows=adminRoomAvailability($pdo,$checkin,$checkout);
} catch(Throwable $e) { error_log('Room availability monitor: '.$e->getMessage()); $feedback=$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Unable to load room availability.'; }
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Rooms &amp; Facilities | Bella Vista Hotel</title>
<link rel="stylesheet" href="../assets/css/global_style.css?v=11"><link rel="stylesheet" href="../assets/css/admin_dashboard.css?v=12"><link rel="stylesheet" href="../assets/css/admin_reservations.css?v=13">
<script src="../assets/js/admin_reservations.js?v=2" defer></script><?php include __DIR__."/../includes/theme_head.php"; ?>
</head>
<body class="admin-page"><a class="admin-skip" href="#admin-main">Skip to main content</a>
<?php require __DIR__.'/../includes/admin_sidebar.php'; ?>
<div class="admin-workspace"><header class="admin-topbar"><div><p class="admin-breadcrumb">Management / Rooms &amp; Facilities</p><p class="admin-topbar-title">Administration</p></div><?php require __DIR__.'/../includes/admin_account_menu.php'; ?></header>
<main class="admin-main" id="admin-main"><section class="admin-welcome"><div><p class="admin-eyebrow">Inventory</p><h1>Rooms &amp; Facilities</h1><p>Same-day stays require a physically ready room. Future bookings also require completed cleaning and no date conflict.</p></div><span class="admin-workspace-badge">Availability monitor</span></section>
<section class="reservation-panel admin-section"><div class="admin-section-heading"><h2>Room availability</h2><?php if ($rows!==null): ?><span class="admin-subtle"><?= count(array_filter($rows,fn($r)=>$r['bookable']&&!$r['date_conflict'])) ?> of <?= count($rows) ?> available</span><?php endif; ?></div>
<form class="reservation-filter" method="GET" novalidate><label>Check-in<input type="date" name="checkin" value="<?= authEscape($checkin) ?>"></label><label>Checkout<input type="date" name="checkout" value="<?= authEscape($checkout) ?>"></label><button class="reservation-button">Check availability</button><a class="reservation-secondary" href="rooms.php">Reset</a></form>
<?php if ($rows!==null): ?><div class="reservation-table-wrap" tabindex="0" aria-label="Room availability"><table class="reservation-table"><thead><tr><th>Room / floor</th><th>Type</th><th>Room status</th><th>Open cleaning task</th><th>Date conflict</th><th>Availability</th></tr></thead><tbody>
<?php foreach ($rows as $row): ?><tr><td><strong><?= authEscape($row['room_Code']) ?></strong><small><?= $row['floor_Number']===null?'Floor not assigned':'Floor '.authEscape($row['floor_Number']) ?></small></td><td><?= authEscape($row['room_Type']) ?></td><td><?= authEscape($row['room_Status_Name']) ?><small><?= $row['physically_ready']?'Physically ready':'Not physically ready' ?></small></td><td><?= authEscape($row['cleaning_status']??'None') ?></td><td><?= $row['date_conflict']?'Reserved / held':'No conflict' ?></td><td><span class="reservation-status" data-status="<?= $row['bookable']&&!$row['date_conflict']?'Available':'Unavailable' ?>"><?= $row['bookable']&&!$row['date_conflict']?'Available':'Unavailable' ?></span></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="6" class="reservation-empty">No rooms found.</td></tr><?php endif; ?></tbody></table></div><?php endif; ?></section></main><footer class="admin-footer">Bella Vista Hotel &amp; Events Place &middot; Administration</footer></div>
<?php if ($feedback): ?><dialog id="reservationFeedback" class="admin-feedback-modal" aria-labelledby="feedback-title"><h2 id="feedback-title">Room availability</h2><p><?= authEscape($feedback) ?></p><form method="dialog"><button type="submit">Okay</button></form></dialog><?php endif; ?></body></html>
