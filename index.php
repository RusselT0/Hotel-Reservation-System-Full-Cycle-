<?php

require_once __DIR__ . '/includes/database.php';
require_once __DIR__ . '/includes/auth_session.php';
require_once __DIR__ . '/includes/online_booking_dates.php';
$currentUser = authCurrentUser($pdo);

try {

    // Retrieve active room/facility types
    $sql = "SELECT room_Type_ID, room_Type, max_Guests
            FROM Room_Type
            WHERE deleted_At IS NULL
            ORDER BY room_Type ASC";

    // Execute the query
    $stmt = $pdo->query($sql);

    // Store the results in an array
    $roomTypes = $stmt->fetchAll();

} catch (PDOException $e) {

    error_log($e->getMessage());
    $roomTypes = [];

}

require_once __DIR__ . '/includes/room_catalog.php';
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Bella Vista Hotel & Events Place</title>

    <link rel="stylesheet" href="assets/css/global_style.css?v=11">
    <link rel="stylesheet" href="assets/css/landing.css?v=18">
    <link rel="stylesheet" href="assets/css/public_footer.css?v=1">
    <link rel="stylesheet" href="assets/css/availability_form.css?v=11">
    <link rel="stylesheet" href="assets/css/photo_gallery.css?v=11">
    <link rel="stylesheet" href="assets/css/rooms_facilities.css?v=16">
    <link rel="stylesheet" href="assets/css/hotel_location.css?v=1">
    <link rel="stylesheet" href="assets/css/responsive_landing.css?v=30">

    <?php include __DIR__."/includes/theme_head.php"; ?>
</head>

<body class="landing-page">
    <a class="landing-skip" href="#main-content">Skip to main content</a>

<!-- NAVIGATION -->
            <?php $publicNavIsHome = true; require __DIR__ . '/includes/public_navbar.php'; ?>

    <!-- HERO SECTION -->
    <header class="hero" id="home">

        <div class="hero-visual">

            <!-- HERO IMAGE -->
            <img
                src="assets/images/hero.webp"
                alt="Bella Vista Hotel exterior with mountain scenery"
                class="hero-image"
            >

            <!-- HERO CONTENT -->
            <div class="hero-content">

                <h1>
                    Your Peaceful Eco-Chic
                    <br>
                    Sanctuary in the Foothills
                </h1>

                <p>
                    Experience warm Filipino hospitality,
                    serene mountain views, and
                    unforgettable intimate events.
                </p>

                <p class="hero-detail">
                    <span>Established 2021</span>
                    <span>Boutique hotel &amp; events place</span>
                </p>
            </div>

    </div>

        <!-- BOOKING AVAILABILITY FORM -->
        <form class="availability-form"
            id="availabilityForm"
            action="pages/availability.php"
            method="GET"
            novalidate>

            <div class="form-group">
                <label for="checkin">Check-in Date</label>
                <span id="checkin-date-hint" class="landing-visually-hidden">Online check-in starts tomorrow or later.</span>
                <input type="date"
                       id="checkin" aria-describedby="checkin-date-hint"
                       name="checkin"
                       min="<?= earliestOnlineCheckin()->format('Y-m-d') ?>"
                       required>
            </div>

            <div class="form-group">
                <label for="checkout">Check-out Date</label>
                <input type="date"
                       id="checkout"
                       name="checkout"
                       min="<?= earliestOnlineCheckin()->modify('+1 day')->format('Y-m-d') ?>"
                       required>
            </div>

            <div class="form-group">
                <label for="facility">Room/Facility Type</label>
                <select id="facility" name="facility" required>
                    <option value="">Select Type</option>
                    <?php foreach ($roomTypes as $type): ?>
                        <option value="<?= (int) $type['room_Type_ID']; ?>" data-max-guests="<?= (int)$type['max_Guests'] ?>">
                            <?= htmlspecialchars(
                                $type['room_Type'],
                                ENT_QUOTES,
                                'UTF-8'
                            ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="guests">Guests</label>
                <input type="number"
                       id="guests"
                       name="guests"
                       min="1"
                       placeholder="# of guests"
                       required>
            </div>

            <button type="submit" class="availability-btn">
                <span class="search-icon" aria-hidden="true">
                    &#9906;
                </span>
                Check Availability
            </button>

        </form>


        <!-- AVAILABILITY VALIDATION MODAL -->
        <dialog id="availabilityErrorModal" class="availability-error-modal" aria-labelledby="availabilityErrorTitle" aria-describedby="availabilityErrorMessage">

            <div class="availability-error-content">

                <span class="availability-error-icon" aria-hidden="true">
                    !
                </span>

                <h2 id="availabilityErrorTitle">Unable to Check Availability</h2>

                <p id="availabilityErrorMessage"></p>

                <button type="button"
                        id="closeAvailabilityError" autofocus
                        class="availability-error-close">
                    OK, Got It
                </button>

            </div>

        </dialog>

    </header>


    <main id="main-content" tabindex="-1">

        <!-- ABOUT US & HISTORY -->
        <section class="about-section" id="about">

            <div class="container about-layout">

                <figure class="about-figure" data-reveal>
                    <img src="assets/images/hotel4exterior.webp" alt="Bella Vista's timber facade beneath a mountain peak" loading="lazy">
                </figure>

                <div class="about-copy">

                <h2 class="section-title bv-ornament">
                    About Us & History
                </h2>

                <div class="about-grid">

                    <div class="about-content">
                        <p>
                            Bella Vista Hotel & Events Place
                            is a premier eco-chic boutique hotel
                            and events destination nestled at
                            the scenic foothills of the mountains.
                        </p>

                        <p>
                            It offers a tranquil, elegant,
                            and exclusive retreat for families,
                            tourists, and corporate clients
                            looking for a peaceful sanctuary
                            away from the hustle and bustle
                            of city life.
                        </p>
                    </div>

                    <div class="history-content">
                        <p>
                            Established in 2021, Bella Vista
                            began as an exclusive family-owned
                            resthouse. Due to growing demand
                            for intimate celebrations and
                            restful getaways, it was expanded
                            and transformed into a boutique
                            hotel and events venue.
                        </p>

                        <p>
                            Today, it is celebrated for its
                            warm Filipino hospitality,
                            picturesque views, and top-tier
                            service for accommodations and
                            special events.
                        </p>
                    </div>

                </div>

                </div>

            </div>

        </section>


        
        <!-- PHOTO GALLERY -->
        <section class="bv-gallery" id="gallery">

            <div class="bv-gallery__panel">

                <div class="bv-gallery__header">
                    <h2 class="bv-ornament">Photo Gallery</h2>
                </div>

                <p class="bv-gallery__description">
                    Explore the beauty and comfort of
                    Bella Vista Hotel & Events Place.
                </p>

                <div class="bv-carousel"
                    role="region"
                    aria-roledescription="carousel"
                    aria-label="Hotel Photo Gallery"
                    tabindex="0">

                    <div class="bv-carousel__stage">

                        <!-- STANDARD ROOM -->
                        <figure class="bv-carousel__slide is-active">
                            <img src="assets/images/standard room.jfif"
                                alt="Bella Vista Standard Room interior">

                            <figcaption>Standard Room</figcaption>
                        </figure>

                        <!-- FAMILY ROOM -->
                        <figure class="bv-carousel__slide is-next">
                            <img src="assets/images/family room.webp"
                                alt="Bella Vista Family Room interior">

                            <figcaption>Family Room</figcaption>
                        </figure>

                        <!-- EVENT HALL -->
                        <figure class="bv-carousel__slide">
                            <img src="assets/images/event hall.jfif"
                                alt="Bella Vista Event Hall interior">

                            <figcaption>Event Hall</figcaption>
                        </figure>

                        <figure class="bv-carousel__slide">
                            <img src="assets/images/hotel3exterior.webp"
                                alt="Timber hotel building on a snowy mountainside" loading="lazy">

                            <figcaption>Mountain Exterior</figcaption>
                        </figure>

                        <figure class="bv-carousel__slide">
                            <img src="assets/images/hotelinterior.webp"
                                alt="Rustic lounge with a timber ceiling and panoramic forest windows" loading="lazy">

                            <figcaption>Mountain View Lounge</figcaption>
                        </figure>

                        <figure class="bv-carousel__slide">
                            <img src="assets/images/hotelinterior2.webp"
                                alt="Cozy seating area opening onto a terrace overlooking the mountains" loading="lazy">

                            <figcaption>Terrace View</figcaption>
                        </figure>

                        <figure class="bv-carousel__slide">
                            <img src="assets/images/hotelinterior3.webp"
                                alt="Wooden balcony with woven chairs and a mountain view" loading="lazy">

                            <figcaption>Balcony</figcaption>
                        </figure>

                        <figure class="bv-carousel__slide">
                            <img src="assets/images/hotelinterior4.webp"
                                alt="Wooden cabinet with a record player, speaker and coffee cups" loading="lazy">

                            <figcaption>Interior Details</figcaption>
                        </figure>

                        <figure class="bv-carousel__slide">
                            <img src="assets/images/hotelinterior5.webp"
                                alt="Telescope beside panoramic windows overlooking forested mountains" loading="lazy">

                            <figcaption>Panoramic View</figcaption>
                        </figure>

                        <figure class="bv-carousel__slide">
                            <img src="assets/images/hotelinterior6.jpg"
                                alt="Indoor bathing area with wooden beams and mountain views" loading="lazy">

                            <figcaption>Bathing Area</figcaption>
                        </figure>

                        <figure class="bv-carousel__slide">
                            <img src="assets/images/hotelinterior7.webp"
                                alt="Window-side seating with a view of green hills and pine trees" loading="lazy">

                            <figcaption>Scenic Sitting Area</figcaption>
                        </figure>

                        <!-- HOTEL EXTERIOR -->
                        <figure class="bv-carousel__slide is-prev">
                            <img src="assets/images/hotel2exterior.webp"
                                alt="Bella Vista Hotel illuminated at dusk beneath the mountains" loading="lazy">

                            <figcaption>Hotel Exterior</figcaption>
                        </figure>

                    </div>

                    <button type="button"
                            class="bv-carousel__arrow prev"
                            aria-label="Previous photo">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M15 5l-7 7 7 7"/></svg>
                    </button>

                    <button type="button"
                            class="bv-carousel__arrow next"
                            aria-label="Next photo">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M9 5l7 7-7 7"/></svg>
                    </button>

                </div>

                <p class="bv-carousel__counter landing-visually-hidden" aria-live="polite" aria-atomic="true">1 of 12: Standard Room</p>
                <div class="bv-carousel__dots"
                    aria-label="Gallery slide navigation">
                </div>

            </div>

        </section>
  
        <!-- ROOMS AND FACILITIES -->
        <section class="rooms-section" id="rooms">

            <div class="container">

                <div class="rooms-header">

                    <div>

                        <h2 class="bv-ornament">Rooms & Facilities</h2>

                        <p class="rooms-description">
                            Discover your perfect stay or event space.
                        </p>
                    </div>

                </div>

                <div class="room-grid" id="roomCatalog" data-reveal-group>

                    <?php foreach ($catalogRooms as $room): ?>

                        <?php

                            $included = (int)$room['included_Guests'];
                            $maximum = (int)$room['max_Guests'];

                            $capacity = $included === $maximum
                                ? $maximum . ' Guests'
                                : $included . '–' . $maximum . ' Guests';

                            $roomDetails = json_encode(
                                $room,
                                JSON_INVALID_UTF8_SUBSTITUTE
                            );

                        ?>

                        <article class="room-card">

                            <button
                                type="button"
                                class="room-card-open"
                                data-room="<?= (int)$room['room_Type_ID'] ?>"
                                data-room-details="<?= catalogEscape($roomDetails) ?>"
                                aria-haspopup="dialog"
                            >

                                <span class="room-card-media"><img
                                    src="<?= catalogEscape($room['image']) ?>"
                                    alt="" loading="lazy"
                                ></span>

                                <div class="room-card-content">

                                    <h3>
                                        <?= catalogEscape($room['room_Type']) ?>
                                    </h3>

                                    <p class="room-card-meta">
                                        <svg class="room-card-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.2a6.5 6.5 0 0 1 3.5 5.8"/></svg>
                                        <?= catalogEscape($capacity) ?>
                                        <?php if ($room['floor_label'] !== ''): ?>
                                            &bull; <?= catalogEscape($room['floor_label']) ?>
                                        <?php endif; ?>
                                    </p>

                                    <strong class="room-card-price">
                                        ₱<?= number_format(
                                            (float)$room['base_Price'],
                                            floor((float)$room['base_Price']) === (float)$room['base_Price'] ? 0 : 2
                                        ) ?> <span>/ night</span>
                                    </strong>
                                    <span class="room-view">View room</span>

                                </div>

                            </button>

                        </article>

                    <?php endforeach; ?>

                </div>

            </div>

        </section>

        <!-- LOCATION & DIRECTIONS -->
        <?php $hotelLocation = rawurlencode('13.9735625,121.2266875'); ?>
        <section class="hotel-location-section" id="location" aria-labelledby="hotelLocationTitle">
            <div class="container hotel-location-layout">
                <div class="hotel-location-copy" data-reveal>
                    <h2 class="bv-ornament" id="hotelLocationTitle">Location &amp; Directions</h2>
                    <p class="hotel-location-address">Biak na Bundok, Lipa City, Batangas</p>
                    <p class="hotel-location-detail">Plus code: X6FG+CM, Lipa City</p>
                    <a class="hotel-location-directions" href="https://www.google.com/maps/dir/?api=1&amp;destination=<?= $hotelLocation ?>" target="_blank" rel="noopener noreferrer" aria-label="Get directions in Google Maps (opens in a new tab)">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m3 11 18-8-8 18-2-8-8-2Z"/></svg>
                        Get directions
                    </a>
                    <p class="hotel-location-note">The interactive map requires an internet connection.</p>
                </div>
                <iframe class="hotel-location-map"
                        title="Google Maps showing the selected location in Biak na Bundok, Lipa City"
                        src="https://www.google.com/maps?q=<?= $hotelLocation ?>&amp;z=15&amp;output=embed"
                        width="600" height="400" loading="lazy"
                        referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
            </div>
        </section>

        <!-- ROOM DETAILS MODAL -->
        <dialog
            id="roomDetailsModal"
            class="room-modal"
            aria-labelledby="roomModalTitle"
            data-catalog-error="<?= catalogEscape($roomCatalogError) ?>"
        >

            <button
                type="button"
                class="room-modal-close" autofocus
                aria-label="Close room details"
            >
                &times;
            </button>

            <h2 id="roomModalTitle">Room Details</h2>

            <div id="roomModalDetails">

                <p id="roomModalCapacity"></p>

                <p id="roomModalPrice"></p>

                <p id="roomModalFee"></p>

                <!-- BED CONFIGURATION -->

                <div class="room-modal-section" id="roomModalBedSection">

                    <h3>Bed Configuration</h3>

                    <ul id="roomModalBeds"></ul>

                </div>

                <!-- ROOM FEATURES -->

                <div class="room-modal-section" id="roomModalFeatureSection">

                    <h3>Features & Amenities</h3>

                    <ul id="roomModalFeatures"></ul>

                </div>

            </div>

            <button
                type="button"
                class="room-book-btn"
            >
                Check Availability
            </button>

            <p class="room-modal-note"></p>

        </dialog>

    </main>

    <!-- FOOTER -->
    <?php $publicFooterIsHome = true; require __DIR__.'/includes/public_footer.php'; ?>

    
    <script src="assets/js/gallery.js?v=7" defer></script>
    <script src="assets/js/rooms_facilities.js?v=6" defer></script>
    <script src="assets/js/navbar.js?v=8" defer></script>
    <script src="assets/js/bv_reveal.js?v=4" defer></script>
    <script src="assets/js/availability_validation.js?v=5" defer></script>
</body>
</html>
