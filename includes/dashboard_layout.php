<?php
require_once __DIR__ . '/profile_photo.php';
// This template is only rendered by a guarded dashboard entry page.
if (!isset($user, $dashboardTitle, $dashboardDescription, $dashboardSections)) {
    http_response_code(404);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= authEscape($dashboardTitle) ?> | Bella Vista Hotel</title>
    <link rel="stylesheet" href="../assets/css/global_style.css?v=11">
    <link rel="stylesheet" href="../assets/css/dashboard.css?v=11">
    <?php if ($user['role'] === 'Guest'): ?>
        <link rel="stylesheet" href="../assets/css/guest_dashboard.css?v=11">
        <link rel="stylesheet" href="../assets/css/reservation_copy.css?v=1">
        <link rel="stylesheet" href="../assets/css/guest_extension_comparison.css?v=6">
        <script src="../assets/js/guest_reservation_refresh.js?v=2" defer></script>
        <script src="../assets/js/view_switch.js?v=1" defer></script>
        <script src="../assets/js/guest_dashboard.js?v=1" defer></script>
        <script src="../assets/js/reservation_copy.js?v=1" defer></script>
        <script src="../assets/js/bv_reveal.js?v=4" defer></script>
    <?php elseif ($user['role'] === 'Housekeeping'): ?>
        <link rel="stylesheet" href="../assets/css/housekeeping_dashboard.css?v=13">
        <script src="../assets/js/bv_reveal.js?v=4" defer></script>
        <script src="../assets/js/admin_reservations.js?v=2" defer></script>
    <?php endif; ?>
<?php include __DIR__."/theme_head.php"; ?>
</head>
<body class="dashboard-page">
    <header class="dashboard-header">
        <a href="../index.php" class="dashboard-brand">
            <img src="../assets/images/logo-removebg.png" alt="Bella Vista Hotel logo">
            <span>Bella Vista Hotel <small>&amp; Events Place</small></span>
        </a>
        <nav class="dashboard-nav" aria-label="Dashboard navigation">
            <a href="../index.php">Home</a>
            <?php if ($user['role'] === 'Guest'): ?>
                <a href="dashboard.php#my-reservations">My Reservations</a>
            <?php elseif ($user['role'] === 'Housekeeping'): ?>
                <a href="dashboard.php#my-tasks">My Tasks</a>
                <a href="dashboard.php#task-history">Task History</a>
            <?php endif; ?>
            <a class="bv-avatar-link" href="../pages/auth_account.php"><?php renderAccountAvatar($user); ?> Account</a>
            <?php $themeToggleClass = 'dashboard-theme-toggle'; include __DIR__.'/theme_toggle.php'; ?>
            <form method="POST" action="../pages/auth_account.php">
                <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
                <button type="submit" class="dashboard-signout">Sign out</button>
            </form>
        </nav>
    </header>

    <main class="dashboard-main">
        <section class="dashboard-intro">
            <h1>Welcome back, <?= authEscape($user['first_name']) ?></h1>
            <p><?= authEscape($dashboardDescription) ?></p>
        </section>

        <?php if ($user['role'] === 'Guest'): ?>
            <?php require __DIR__ . '/guest_reservation_history.php'; ?>
        <?php elseif ($user['role'] === 'Housekeeping'): ?>
            <?php require __DIR__.'/housekeeping_dashboard_tasks.php'; ?>
        <?php else: ?>
        <section aria-labelledby="dashboard-sections-heading">
            <h2 id="dashboard-sections-heading">Planned sections</h2>
            <div class="dashboard-grid">
                <?php foreach ($dashboardSections as $section): ?>
                    <article class="dashboard-card">
                        <h3><?= authEscape($section) ?></h3>
                        <p>Not implemented yet</p>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>
    </main>
    <footer class="dashboard-footer">Bella Vista Hotel &amp; Events Place</footer>
</body>
</html>
