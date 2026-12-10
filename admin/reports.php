<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/admin_reports.php';
$user = authRequireRoles($pdo, ['Admin'], '../pages/login.php', '../pages/auth_account.php');
header('Cache-Control: no-store');
$adminSection = 'reports';
$today = new DateTimeImmutable('today', new DateTimeZone('Asia/Manila'));
$from = $_GET['from'] ?? $today->format('Y-m-01');
$to = $_GET['to'] ?? $today->format('Y-m-d');
$report = null;
$feedback = '';
try {
    [$start, $end] = reportDateRange($from, $to);
    $pdo->beginTransaction();
    $report = adminReport($pdo, $start, $end);
    $pdo->commit();
    if (($_GET['export']??null)==='excel') {
        require_once __DIR__.'/../includes/report_excel.php';
        $workbook=createReportExcel(reportExcelSheets($report,$start,$end));
        try {
            $filename='BellaVista_Report_'.$start->format('Y-m-d').'_to_'.$end->modify('-1 day')->format('Y-m-d').'.xlsx';
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="'.$filename.'"');
            header('X-Content-Type-Options: nosniff');
            header('Content-Length: '.filesize($workbook));
            readfile($workbook);
        } finally {
            unlink($workbook);
        }
        exit;
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $report = null;
    error_log('Admin reports: '.$e->getMessage());
    $feedback = $e instanceof RuntimeException && !($e instanceof PDOException) ? $e->getMessage() : 'Unable to load reports. Please try again.';
}
function reportMoney(int $cents): string {
    return '₱'.number_format($cents / 100, 2);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports | Bella Vista Hotel</title>
    <link rel="stylesheet" href="../assets/css/global_style.css?v=11">
    <link rel="stylesheet" href="../assets/css/admin_dashboard.css?v=12">
    <link rel="stylesheet" href="../assets/css/admin_reservations.css?v=13">
    <link rel="stylesheet" href="../assets/css/admin_reports.css?v=10">
    <script src="../assets/js/admin_reservations.js?v=2" defer></script>
    <script src="../assets/js/chart.umd.min.js" defer></script>
    <script src="../assets/js/admin_reports.js?v=3" defer></script>
    <script src="../assets/js/report_pagination.js?v=1" defer></script>
<?php include __DIR__."/../includes/theme_head.php"; ?>
</head>
<body class="admin-page">
<a class="admin-skip" href="#admin-main">Skip to main content</a>
<?php require __DIR__.'/../includes/admin_sidebar.php'; ?>
<div class="admin-workspace">
    <header class="admin-topbar"><div><p class="admin-breadcrumb">Management / Reports</p><p class="admin-topbar-title">Administration</p></div><?php require __DIR__.'/../includes/admin_account_menu.php'; ?></header>
    <main class="admin-main" id="admin-main">
        <section class="admin-welcome"><div><h1>Reports &amp; Analytics</h1><p>Review reservations, scheduled occupancy, simulated receipts and refunds for a selected period.</p></div><?php if ($report !== null): ?><div class="report-export-actions"><button type="button" class="reservation-secondary report-print-button" id="printReport">Print / Save PDF</button><a class="reservation-button" href="<?= authEscape('reports.php?'.http_build_query(['from'=>$start->format('Y-m-d'),'to'=>$end->modify('-1 day')->format('Y-m-d'),'export'=>'excel'])) ?>">Download Excel</a></div><?php endif; ?></section>
        <section class="reservation-panel admin-section report-filter">
            <form class="reservation-filter" method="GET" novalidate>
                <label>From<input type="date" name="from" value="<?= authEscape(is_string($from)?$from:'') ?>"></label>
                <label>To<input type="date" name="to" value="<?= authEscape(is_string($to)?$to:'') ?>"></label>
                <button class="reservation-button">Filter</button><a class="reservation-secondary" href="reports.php">Reset</a>
            </form>
            <p class="admin-subtle">Dates are inclusive and use Philippine time. Maximum range: 366 days.</p>
        </section>
        <?php if ($report !== null): ?>
        <header class="report-print-header">
            <h1>Bella Vista Hotel &amp; Events Place</h1>
            <p>Reservation and financial report</p>
            <p>Period: <?= authEscape($start->format('M j, Y')) ?> to <?= authEscape($end->modify('-1 day')->format('M j, Y')) ?> (inclusive, PHT)</p>
            <p>Generated: <?= authEscape((new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('M j, Y g:i A')) ?> (PHT). Classroom simulation only.</p>
        </header>
        <div class="bv-view-switch report-view-switch" id="reportViews" role="group" aria-label="Report view" hidden>
            <button type="button" data-report-view="summary" aria-controls="report-summary" aria-pressed="true">Summary</button>
            <button type="button" data-report-view="charts" aria-controls="report-charts" aria-pressed="false">Charts</button>
            <button type="button" data-report-view="records" aria-controls="report-records" aria-pressed="false">Detailed Records</button>
        </div>
        <div id="report-summary" data-report-panel="summary">
        <?php $rate = $report['capacity'] ? number_format(100*$report['occupied']/$report['capacity'],1).'%' : 'N/A'; ?>
        <section class="admin-section">
            <div class="admin-section-heading"><h2>Reservation and occupancy summary</h2></div>
            <div class="admin-metric-grid">
                <article class="admin-metric"><h3>Reservations created</h3><p class="admin-metric-value"><?= array_sum(array_column($report['bookings'],'total')) ?></p><p>By booking creation date</p></article>
                <article class="admin-metric"><h3>Scheduled occupancy</h3><p class="admin-metric-value"><?= $rate ?></p><p><?= $report['occupied'] ?> / <?= $report['capacity'] ?> room-nights</p></article>
                <article class="admin-metric"><h3>Current inventory</h3><p class="admin-metric-value"><?= $report['inventory'] ?></p><p>Rooms used for capacity estimate</p></article>
                <article class="admin-metric"><h3>Currently occupied rooms</h3><p class="admin-metric-value"><?= $report['currently_occupied'] ?> / <?= $report['inventory'] ?></p><p>Recorded arrivals without checkout (including demo stays), independent of date filter</p></article>
                <article class="admin-metric"><h3>Approved cancellations</h3><p class="admin-metric-value"><?= array_sum(array_column($report['cancellations'],'total')) ?></p><p>By cancellation approval date</p></article>
            </div>
        </section>
        <section class="admin-section">
            <div class="admin-section-heading"><h2>Verified payment summary</h2></div>
            <p class="admin-subtle">Classroom simulation only. Only verified recorded credits and refunds are included. Net receipts equal verified credits minus recorded refunds.</p>
            <?php if ($report['undated_payments']): ?><p class="admin-subtle"><?= (int)$report['undated_payments'] ?> verified transaction(s) have no payment date and are excluded from date-filtered financial totals. Review the payment records.</p><?php endif; ?>
            <div class="admin-metric-grid">
                <?php foreach (['received'=>'Verified simulated receipts','refunded'=>'Simulated refunds','net'=>'Net simulated receipts'] as $field=>$label): ?>
                    <article class="admin-metric"><h3><?= $label ?></h3><p class="admin-metric-value"><?= reportMoney($field==='net'?$report['totals']['received']-$report['totals']['refunded']:$report['totals'][$field]) ?></p><p>By recorded payment date</p></article>
                <?php endforeach; ?>
            </div>
        </section>
        </div>
        <div id="report-charts" data-report-panel="charts">
        <section class="admin-section">
            <div class="admin-section-heading"><h2>Charts</h2></div>
            <div class="report-chart-grid">
                <?php foreach (['status'=>'Reservation statuses','methods'=>'Simulated receipts by payment method','cancellations'=>'Cancellation origins','occupancy'=>'Scheduled occupancy by night','cashflow'=>'Simulated receipts and refunds by day'] as $id=>$label): ?>
                    <article class="reservation-panel report-chart<?= in_array($id,['occupancy','cashflow'],true)?' report-chart-wide':'' ?>">
                        <h3><?= authEscape($label) ?></h3>
                        <div class="report-chart-canvas"><canvas id="report-<?= $id ?>" role="img" aria-label="<?= authEscape($label) ?>. Exact values are available in the report tables."></canvas><p class="report-chart-empty" hidden>No data in this period.</p></div>
                    </article>
                <?php endforeach; ?>
            </div>
            <script type="application/json" id="report-chart-data"><?= json_encode($report, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
        </section>
        </div>
        <div id="report-records" data-report-panel="records">
        <section class="reservation-panel admin-section">
            <div class="admin-section-heading"><h2>Reservations by current status</h2></div>
            <div class="reservation-table-wrap" tabindex="0" role="region" aria-label="Reservations by status"><table class="reservation-table report-table"><thead><tr><th scope="col">Status</th><th scope="col">Reservations</th></tr></thead><tbody>
                <?php foreach ($report['bookings'] as $row): ?><tr><td><?= authEscape($row['status']) ?></td><td><?= (int)$row['total'] ?></td></tr><?php endforeach; ?>
                <?php if (!$report['bookings']): ?><tr><td colspan="2" class="reservation-empty">No reservations created in this period.</td></tr><?php endif; ?>
            </tbody></table></div>
        </section>
        <section class="reservation-panel admin-section" data-report-pagination="14" aria-labelledby="report-occupancy-heading">
            <div class="admin-section-heading"><h2 id="report-occupancy-heading">Scheduled room occupancy by night</h2></div>
            <p class="admin-subtle">Confirmed stays, arrivals and completed stays are counted by scheduled nights, including classroom bookings. Pending cancellation requests count if the reservation was confirmed. Checkout day is excluded. The denominator uses current inventory, so historical rates are estimates.</p>
            <div class="reservation-table-wrap" tabindex="0" role="region" aria-label="Scheduled occupancy"><table class="reservation-table report-table"><thead><tr><th scope="col">Night</th><th scope="col">Reserved rooms</th><th scope="col">Occupancy</th></tr></thead><tbody>
                <?php foreach ($report['daily'] as $date=>$count): ?><tr><td><?= authEscape($date) ?></td><td><?= $count ?> / <?= $report['inventory'] ?></td><td><?= $report['inventory'] ? number_format(100*$count/$report['inventory'],1).'%' : 'N/A' ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
            <nav class="report-pagination" aria-label="Scheduled room occupancy by night pages" hidden>
                <button type="button" class="reservation-secondary" data-page-prev>Previous</button>
                <span role="status" aria-atomic="true" data-page-status></span>
                <button type="button" class="reservation-secondary" data-page-next>Next</button>
            </nav>
        </section>
        <section class="reservation-panel admin-section" data-report-pagination="14" aria-labelledby="report-transactions-heading">
            <div class="admin-section-heading"><h2 id="report-transactions-heading">Daily verified transactions</h2></div>
            <details><summary>View daily receipt and refund amounts</summary>
                <div class="reservation-table-wrap" tabindex="0" role="region" aria-label="Daily transactions"><table class="reservation-table report-table"><thead><tr><th scope="col">Payment date</th><th scope="col">Received</th><th scope="col">Refunded</th><th scope="col">Net</th></tr></thead><tbody>
                <?php foreach ($report['payment_daily'] as $date=>$row): ?><tr><td><?= authEscape($date) ?></td><td><?= reportMoney($row['received']) ?></td><td><?= reportMoney($row['refunded']) ?></td><td><?= reportMoney($row['received']-$row['refunded']) ?></td></tr><?php endforeach; ?>
                </tbody></table></div>
                <nav class="report-pagination" aria-label="Daily verified transactions pages" hidden>
                    <button type="button" class="reservation-secondary" data-page-prev>Previous</button>
                    <span role="status" aria-atomic="true" data-page-status></span>
                    <button type="button" class="reservation-secondary" data-page-next>Next</button>
                </nav>
            </details>
        </section>
        <section class="reservation-panel admin-section">
            <div class="admin-section-heading"><h2>Payments by method</h2></div>
            <div class="reservation-table-wrap" tabindex="0" role="region" aria-label="Payments by method"><table class="reservation-table report-table"><thead><tr><th scope="col">Method</th><th scope="col">Received</th><th scope="col">Refunded</th><th scope="col">Net</th></tr></thead><tbody>
                <?php foreach ($report['payments'] as $row): $received=$row['received']; $refunded=$row['refunded']; ?><tr><td><?= authEscape($row['method']) ?></td><td><?= reportMoney($received) ?></td><td><?= reportMoney($refunded) ?></td><td><?= reportMoney($received-$refunded) ?></td></tr><?php endforeach; ?>
                <?php if (!$report['payments']): ?><tr><td colspan="4" class="reservation-empty">No verified payment transactions in this period.</td></tr><?php endif; ?>
            </tbody></table></div>
        </section>
        <section class="reservation-panel admin-section">
            <div class="admin-section-heading"><h2>Approved cancellations and refund obligations</h2></div>
            <p class="admin-subtle">Grouped by cancellation approval date. Outstanding amounts reflect all recorded payouts as of now, including payouts after the selected period.</p>
            <div class="reservation-table-wrap" tabindex="0" role="region" aria-label="Cancellations and refunds"><table class="reservation-table report-table"><thead><tr><th scope="col">Origin</th><th scope="col">Count</th><th scope="col">Approved refund</th><th scope="col">Retained</th><th scope="col">Outstanding</th></tr></thead><tbody>
                <?php foreach ($report['cancellations'] as $row): ?><tr><td><?= authEscape($row['origin']) ?></td><td><?= (int)$row['total'] ?></td><td><?= reportMoney(paymentAmountCents($row['approved'])) ?></td><td><?= reportMoney(paymentAmountCents($row['retained'])) ?></td><td><?= reportMoney(paymentAmountCents($row['due'])) ?></td></tr><?php endforeach; ?>
                <?php if (!$report['cancellations']): ?><tr><td colspan="5" class="reservation-empty">No approved cancellations in this period.</td></tr><?php endif; ?>
            </tbody></table></div>
        </section>
        </div>
        <?php endif; ?>
    </main>
    <footer class="admin-footer">Bella Vista Hotel &amp; Events Place &middot; Administration</footer>
</div>
<?php if ($feedback): ?><dialog id="reservationFeedback" class="admin-feedback-modal" aria-labelledby="feedback-title"><h2 id="feedback-title">Reports unavailable</h2><p><?= authEscape($feedback) ?></p><form method="dialog"><button type="submit">Okay</button></form></dialog><?php endif; ?>
</body>
</html>
