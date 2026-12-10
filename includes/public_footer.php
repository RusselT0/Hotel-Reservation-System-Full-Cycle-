<?php
$footerRoot = !empty($publicFooterIsHome) ? '' : '../';
$footerHome = !empty($publicFooterIsHome) ? '' : '../index.php';
?>
<footer class="footer hotel-footer">
    <div class="hotel-footer-content">
        <div class="hotel-footer-brand">
            <h2>Bella Vista Hotel &amp; Events Place</h2>
            <p>Your peaceful eco-chic sanctuary in the foothills.</p>
            <?php require __DIR__.'/public_social_links.php'; ?>
        </div>
        <nav class="hotel-footer-nav" aria-label="Footer navigation">
            <a href="<?= $footerHome ?>#about">About us</a>
            <a href="<?= $footerHome ?>#gallery">Photo gallery</a>
            <a href="<?= $footerHome ?>#rooms">Rooms &amp; facilities</a>
            <a href="<?= $footerHome ?>#location">Location &amp; directions</a>
        </nav>
        <div class="hotel-footer-actions">
            <a href="<?= $footerHome ?>#availabilityForm">Check availability</a>
            <a href="<?= $footerRoot ?>pages/track_reservation.php">Track reservation</a>
            <a href="<?= $footerRoot ?>pages/terms.php">Terms and conditions</a>
        </div>
    </div>
    <p class="hotel-footer-copyright">&copy; 2026 Bella Vista Hotel &amp; Events Place. All rights reserved.</p>
</footer>
