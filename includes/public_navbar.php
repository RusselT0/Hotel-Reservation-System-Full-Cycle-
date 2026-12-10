<?php
// Shared customer-facing hotel navigation. The landing page uses local section links.
require_once __DIR__.'/profile_photo.php';
$navRoot = $publicNavIsHome ? '' : '../';
$navHome = $publicNavIsHome ? '' : '../index.php';
?>
<nav class="navbar public-navbar<?= $publicNavIsHome ? ' public-navbar-home' : ' public-navbar-inner' ?>" aria-label="Main navigation">
    <a href="<?= authEscape($navHome.'#home') ?>" class="logo">
        <img src="<?= authEscape($navRoot.'assets/images/logo-removebg.png') ?>" alt="" class="hotel-logo">
        <span class="logo-text">
            Bella Vista Hotel
            <small>&amp; Events Place</small>
        </span>
    </a>
    <div class="nav-links">
        <a href="<?= authEscape($navHome.'#about') ?>">About Us</a>
        <a href="<?= authEscape($navHome.'#gallery') ?>">Gallery</a>
        <a href="<?= authEscape($navHome.'#rooms') ?>">Rooms &amp; Facilities</a>
        <a href="<?= authEscape($navRoot.'pages/track_reservation.php') ?>">Track Reservation</a>
        <?php if ($currentUser): ?>
            <a href="<?= authEscape($navRoot.authDashboardPath($currentUser['role'])) ?>" class="nav-account-link" title="Your dashboard" aria-label="<?= authEscape($currentUser['first_name'].' - your dashboard') ?>"><?php renderAccountAvatar($currentUser,'',$navRoot); ?><span class="nav-account-name"><?= authEscape($currentUser['first_name']) ?></span></a>
        <?php else: ?>
            <a href="<?= authEscape($navRoot.'pages/login.php') ?>">Sign In / Register</a>
        <?php endif; ?>
        <?php $themeToggleClass = 'nav-theme-toggle'; include __DIR__.'/theme_toggle.php'; ?>
    </div>
</nav>
