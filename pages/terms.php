<?php
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/auth_session.php';
require_once __DIR__ . '/../includes/hotel_terms.php';

$currentUser = authCurrentUser($pdo);
$termsDays = hotelTermsDays($pdo);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Terms and Conditions | Bella Vista Hotel</title>
    <link rel="stylesheet" href="../assets/css/global_style.css?v=11">
    <link rel="stylesheet" href="../assets/css/landing.css?v=18">
    <link rel="stylesheet" href="../assets/css/public_footer.css?v=1">
    <link rel="stylesheet" href="../assets/css/responsive_landing.css?v=30">
    <style>
        .terms-page { background: var(--cream); min-height: 100vh; }
        .terms-main { width: min(760px, calc(100% - 32px)); margin: 0 auto; padding: 48px 0 64px; }
        .terms-card { padding: clamp(20px, 4vw, 40px); border: 1px solid var(--border); border-radius: var(--radius-panel); background: var(--white); animation: bv-enter var(--motion-standard) var(--motion-ease) backwards; }
        .terms-card h1 { color: var(--ink-strong); font-family: var(--font-display); font-size: clamp(2rem, 5vw, 2.75rem); line-height: 1.1; }
        .terms-intro { margin: 8px 0 28px; color: var(--muted-text); }
        .terms-note { margin-top: 28px; padding-top: 20px; border-top: 1px solid var(--border); color: var(--muted-text); font-size: var(--font-small); }
        .terms-note a { color: var(--ink-strong); font-weight: 600; text-decoration: underline; }
        @media (prefers-reduced-motion: reduce) { .terms-card { animation: none; } }
    </style>
<?php include __DIR__."/../includes/theme_head.php"; ?>
</head>
<body class="terms-page">
<?php $publicNavIsHome = false; require __DIR__ . '/../includes/public_navbar.php'; ?>
<main class="terms-main" id="main">
    <article class="terms-card">
        <h1>Terms and Conditions</h1>
        <p class="terms-intro">These policies apply to every reservation at Bella Vista Hotel &amp; Events Place, whether booked online or at reception.</p>
        <?php renderHotelTerms($termsDays); ?>
        <p class="terms-note">All times are Philippine time. Your reservation receipt shows its exact full refund deadline. Questions about a reservation? <a href="track_reservation.php">Track your reservation</a> or contact the front desk.</p>
    </article>
</main>
<?php require __DIR__.'/../includes/public_footer.php'; ?>
<script src="../assets/js/navbar.js?v=8" defer></script>
</body>
</html>
