<?php

require_once __DIR__ . '/../includes/auth_session.php';
require_once __DIR__ . '/../includes/database.php';

$user = authRequireRoles($pdo, ['Admin'], '../pages/login.php', '../pages/auth_account.php');
require_once __DIR__ . '/../includes/admin_dashboard_stats.php';

$stats = null;
$attention = [];
$statsError = '';

try {
    $stats = adminDashboardStats($pdo);
    $attention = adminAttentionStats($pdo);
} catch (Throwable $e) {
    error_log('Admin overview: ' . $e->getMessage());
    $statsError = 'Unable to load dashboard statistics right now. Please refresh to try again.';
}

$adminMetrics = [
    ['label' => 'Total reservations', 'icon' => 'reservations', 'tone' => 'olive', 'value' => $stats ? number_format((int)$stats['total_reservations']) : null,
     'description' => 'All non-deleted bookings'],
    ['label' => 'Pending approval', 'icon' => 'users', 'tone' => ($stats && (int)$stats['pending_approval'] > 0 ? 'attention' : 'olive'), 'href' => 'reservations.php', 'link' => 'Review reservations', 'value' => $stats ? number_format((int)$stats['pending_approval']) : null,
     'description' => 'Awaiting admin review'],
    ['label' => 'Rooms & facilities ready', 'icon' => 'rooms', 'tone' => 'calm', 'href' => 'rooms.php', 'link' => 'Open room availability', 'value' => $stats ? number_format((int)$stats['ready_rooms']) : null,
     'description' => 'Unoccupied and ready, no unfinished cleaning; not date availability'],
    ['label' => 'Verified net simulated receipts', 'icon' => 'reports', 'tone' => 'gold', 'href' => 'reports.php', 'link' => 'Open reports', 'value' => $stats ? '₱' . number_format((float)$stats['verified_revenue'], 2) : null,
     'description' => 'Verified classroom receipts minus simulated refunds']
];

$adminSection = 'overview';

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | Bella Vista Hotel</title>
    <link rel="stylesheet" href="../assets/css/global_style.css?v=11">
    <link rel="stylesheet" href="../assets/css/admin_dashboard.css?v=13">
<?php include __DIR__."/../includes/theme_head.php"; ?>
</head>
<body class="admin-page">
    <a class="admin-skip" href="#admin-main">Skip to main content</a>

    <?php require __DIR__ . '/../includes/admin_sidebar.php'; ?>

    <div class="admin-workspace">
        <header class="admin-topbar">
            <div>
                <p class="admin-breadcrumb">Management / Overview</p>
                <p class="admin-topbar-title">Administration</p>
            </div>
            <?php require __DIR__.'/../includes/admin_account_menu.php'; ?>
        </header>

        <main class="admin-main" id="admin-main">
            <section class="admin-welcome" aria-labelledby="admin-title">
                <div>
                    <p class="admin-eyebrow">Bella Vista Hotel &amp; Events Place</p>
                    <h1 id="admin-title">Dashboard overview</h1>
                    <p>Welcome, <?= authEscape($user['first_name']) ?>. Manage your hotel operations from one workspace.</p>
                </div>
            </section>

            <section class="admin-section" aria-labelledby="overview-heading">
                <div class="admin-section-heading">
                    <h2 id="overview-heading">Operational overview</h2>
                    <span class="admin-subtle"><?= $stats ? 'Current database snapshot' : 'Statistics unavailable' ?></span>
                </div>
                <div class="admin-metric-grid" data-reveal-group>
                    <?php foreach ($adminMetrics as $metric): ?>
                        <article class="admin-metric" data-tone="<?= authEscape($metric['tone']) ?>">
                            <div class="admin-metric-head"><span class="admin-metric-icon"><?= adminIcon($metric['icon']) ?></span><h3><?= authEscape($metric['label']) ?></h3></div>
                            <p class="admin-metric-value" <?= $metric['value'] === null ? 'aria-label="Unavailable"' : 'data-count-up' ?>><?= authEscape($metric['value'] ?? '—') ?></p>
                            <p><?= authEscape($metric['description']) ?></p>
                            <?php if (isset($metric['href'])): ?>
                                <a class="admin-metric-link" href="<?= authEscape($metric['href']) ?>"><?= authEscape($metric['link']) ?></a>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="admin-section" aria-labelledby="attention-heading" id="adminAttention">
                <div class="admin-section-heading"><h2 id="attention-heading">Needs attention</h2><span class="admin-subtle" data-attention-status role="status">Current snapshot</span></div>
                <div class="admin-quick-actions" data-attention-items>
                    <?php foreach ($attention as $item): ?>
                        <a class="admin-quick-link" href="<?= authEscape($item['href']) ?>" data-attention-link><span data-attention-count><?= $item['count'] ?></span> <?= authEscape($item['label']) ?></a>
                    <?php endforeach; ?>
                </div>
                <button type="button" class="admin-metric-link" data-attention-refresh>Refresh counts</button>
            </section>

            <section class="admin-section" aria-labelledby="admin-quick-actions">
                <div class="admin-section-heading"><h2 id="admin-quick-actions">Reception and housekeeping</h2></div>
                <div class="admin-quick-actions">
                    <a class="admin-quick-link" href="walkin.php"><?= adminIcon('reservations') ?>Create a walk-in reservation</a>
                    <a class="admin-quick-link" href="housekeeping.php"><?= adminIcon('housekeeping') ?>Open cleaning queue</a>
                </div>
            </section>
        </main>

        <footer class="admin-footer">Bella Vista Hotel &amp; Events Place &middot; Administration</footer>
    </div>
    <?php if ($statsError): ?>
        <dialog id="adminOverviewFeedback" class="admin-feedback-modal"
                aria-labelledby="adminFeedbackTitle" aria-describedby="adminFeedbackMessage">
            <h2 id="adminFeedbackTitle">Overview unavailable</h2>
            <p id="adminFeedbackMessage"><?= authEscape($statsError) ?></p>
            <form method="dialog"><button type="submit">Okay</button></form>
        </dialog>
    <?php endif; ?>
    <script src="../assets/js/admin_dashboard.js?v=2" defer></script>
</body>
</html>
