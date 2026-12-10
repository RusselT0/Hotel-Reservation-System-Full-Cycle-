<?php
if (!isset($user) || $user['role'] !== 'Guest') exit;
require_once __DIR__ . '/room_type_image.php';
?>
<section id="my-reservations" aria-labelledby="history-heading">
    <div class="dashboard-section-heading">
        <h2 id="history-heading">My reservations</h2>
        <div class="dashboard-action-group">
            <a class="dashboard-primary" href="../index.php#rooms">Find a room</a>
            <a class="dashboard-secondary" href="../pages/track_reservation.php">Track reservation</a>
        </div>
    </div>
    <?php if (isset($dashboardRevision)): ?>
        <button type="button" class="dashboard-secondary" hidden data-reservation-revision="<?= authEscape($dashboardRevision) ?>" data-revision-url="../actions/guest_reservation_revision.php?scope=dashboard">View updated reservations</button>
        <span class="bv-visually-hidden" role="status" data-reservation-update-status></span>
    <?php endif; ?>
    <?php if ($guestHistory !== null): ?>
        <?php if (!$guestHistory['rows']): ?>
            <article class="dashboard-card guest-reservation-empty">
                <h3>No reservations yet</h3>
                <p>Bookings made with this account will appear here.</p>
            </article>
        <?php else: ?>
            <div class="guest-history-tools">
                <p><?= (int)$guestHistory['total'] ?> <?= $guestHistory['total'] === 1 ? 'reservation' : 'reservations' ?></p>
                <div class="bv-view-switch" data-view-switch="guest-reservations" role="group" aria-label="Reservation layout" hidden>
                    <button type="button" data-view-choice="grid" aria-controls="guest-reservations" aria-pressed="true">Grid</button>
                    <button type="button" data-view-choice="list" aria-controls="guest-reservations" aria-pressed="false">List</button>
                </div>
            </div>
            <div class="guest-history-list" id="guest-reservations" data-view="grid" data-reveal-group>
                <?php foreach ($guestHistory['rows'] as $reservation): ?>
                    <?php
                    $rooms = $reservation['display_rooms'];
                    $title = $rooms ? implode(', ', array_unique(array_column($rooms, 'room_Type'))) : 'Reservation';
                    ?>
                    <article class="guest-reservation-card">
                        <div class="guest-reservation-photos">
                            <?php foreach ($rooms ?: [['image_Path' => null]] as $room): ?>
                                <img src="../<?= authEscape(roomTypeImagePath($room['image_Path'])) ?>" alt="" loading="lazy" width="640" height="400">
                            <?php endforeach; ?>
                        </div>
                        <div class="guest-reservation-content">
                            <span class="guest-status" data-status="<?= authEscape($reservation['booking_status']) ?>"><?= authEscape($reservation['booking_status']) ?></span>
                            <h3><?= authEscape($title) ?></h3>
                            <p><?= authEscape(date('M j, Y', strtotime($reservation['checkin_Date']))) ?> &ndash; <?= authEscape(date('M j, Y', strtotime($reservation['checkout_Date']))) ?></p>
                            <div class="bv-copy-value">
                                <p>Ref. <span id="guest-booking-reference-<?= (int)$reservation['booking_ID'] ?>"><?= authEscape($reservation['reservation_Reference']) ?></span></p>
                                <button type="button" class="bv-copy-button" data-copy-target="guest-booking-reference-<?= (int)$reservation['booking_ID'] ?>" aria-label="Copy booking reference" hidden>Copy</button><span class="bv-visually-hidden" role="status"></span>
                            </div>
                            <?php if ($reservation['extension_payment_submitted']): ?>
                                <p class="guest-reservation-note">Extension payment awaiting verification</p>
                            <?php elseif ($reservation['extension_payment_due']): ?>
                                <p class="guest-reservation-note">Extension payment due</p>
                            <?php endif; ?>
                            <form method="POST" action="dashboard.php" data-booking-resume>
                                <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
                                <input type="hidden" name="resume_booking_id" value="<?= (int)$reservation['booking_ID'] ?>">
                                <button type="submit" class="<?= $reservation['can_resume'] ? 'dashboard-primary' : 'dashboard-secondary' ?>"><?= $reservation['can_resume'] ? 'Continue payment' : 'View receipt' ?></button>
                            </form>
                            <a class="dashboard-secondary" href="../pages/reservation_receipt.php?booking_id=<?= (int)$reservation['booking_ID'] ?>&amp;download=1">Download receipt</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <dialog class="guest-receipt-dialog" id="guest-receipt-dialog" aria-labelledby="guest-receipt-title">
                <div class="guest-receipt-header">
                    <h2 id="guest-receipt-title">Reservation receipt</h2>
                    <form method="dialog"><button type="submit" class="dashboard-secondary" autofocus>Close</button></form>
                </div>
                <p class="guest-receipt-status" role="status"></p>
                <iframe name="guest-reservation-receipt" title="Reservation receipt and payment options" src="about:blank" hidden></iframe>
            </dialog>
        <?php endif; ?>
        <?php if ($guestHistory['pages'] > 1): ?>
            <nav class="guest-history-pagination" aria-label="Reservation history pages">
                <?php if ($guestHistory['page'] > 1): ?><a href="?page=<?= $guestHistory['page'] - 1 ?>#my-reservations">Previous</a><?php endif; ?>
                <span>Page <?= $guestHistory['page'] ?> of <?= $guestHistory['pages'] ?></span>
                <?php if ($guestHistory['page'] < $guestHistory['pages']): ?><a href="?page=<?= $guestHistory['page'] + 1 ?>#my-reservations">Next</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php if ($guestFeedback !== ''): ?>
    <dialog id="accountFeedbackModal" class="guest-feedback-modal" aria-labelledby="guest-feedback-title">
        <h2 id="guest-feedback-title">Reservation History</h2>
        <p><?= authEscape($guestFeedback) ?></p>
        <form method="dialog"><button class="dashboard-primary">Okay</button></form>
    </dialog>
    <script src="../assets/js/auth_guard_feedback.js?v=1" defer></script>
<?php endif; ?>
