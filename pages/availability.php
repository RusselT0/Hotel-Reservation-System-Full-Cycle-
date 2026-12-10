<?php
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/auth_session.php';
require_once __DIR__ . '/../includes/online_booking_dates.php';
header('Cache-Control: no-store');
$currentUser = authCurrentUser($pdo);

// Retrieve room types from database
$stmt = $pdo->query("
    SELECT room_Type_ID, room_Type, max_Guests
    FROM Room_Type
    WHERE deleted_At IS NULL
    ORDER BY room_Type ASC
");

$roomTypes = $stmt->fetchAll(PDO::FETCH_ASSOC);
$filterFeatures = $pdo->query("SELECT DISTINCT f.feature_Name
    FROM feature f
    JOIN room_type_feature rtf ON rtf.feature_ID=f.feature_ID AND rtf.deleted_At IS NULL
    JOIN room_type rt ON rt.room_Type_ID=rtf.room_Type_ID AND rt.deleted_At IS NULL
    WHERE f.deleted_At IS NULL
    AND EXISTS (SELECT 1 FROM room r WHERE r.room_Type_ID=rt.room_Type_ID AND r.deleted_At IS NULL)
    ORDER BY f.feature_Name")->fetchAll(PDO::FETCH_COLUMN);
$filterLimits = $pdo->query("SELECT MIN(rt.base_Price) AS min_price,
    MAX(rt.base_Price) AS max_price, MIN(rt.max_Guests) AS min_capacity,
    MAX(rt.max_Guests) AS max_capacity
    FROM room_type rt WHERE rt.deleted_At IS NULL
    AND EXISTS (SELECT 1 FROM room r WHERE r.room_Type_ID=rt.room_Type_ID AND r.deleted_At IS NULL)")->fetch(PDO::FETCH_ASSOC);
$filterFloors = $pdo->query("SELECT DISTINCT floor_Number FROM floor
    WHERE deleted_At IS NULL ORDER BY floor_Number")->fetchAll(PDO::FETCH_COLUMN);

// Retrieve the selected search values
function searchValue(string $key): string {
    $value = $_GET[$key] ?? '';
    return is_string($value) ? $value : '';
}

$checkin = searchValue('checkin');
$checkout = searchValue('checkout');
$facility = searchValue('facility');
$guests = searchValue('guests');
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Room Availability | Bella Vista Hotel</title>
    <link rel="stylesheet" href="../assets/css/global_style.css?v=11">
    <link rel="stylesheet" href="../assets/css/landing.css?v=18">
    <link rel="stylesheet" href="../assets/css/public_footer.css?v=1">
    <link rel="stylesheet" href="../assets/css/availability_form.css?v=10">
    <link rel="stylesheet" href="../assets/css/availability_page.css?v=15">
    <link rel="stylesheet" href="../assets/css/responsive_landing.css?v=30">
<?php include __DIR__."/../includes/theme_head.php"; ?>
</head>


<body>

<!-- HEADER -->
<?php $publicNavIsHome = false; require __DIR__ . '/../includes/public_navbar.php'; ?>
<header class="avp-header">

    <!-- REUSED AVAILABILITY FORM -->
    <div class="avp-search-container">

        <form class="availability-form avp-search-form"
              id="availabilityForm"
              action="availability.php"
              method="GET"
              novalidate>

            <div class="form-group">
                <label for="checkin">Check-in Date (tomorrow or later)</label>
                <input type="date"
                       id="checkin"
                       name="checkin"
                       min="<?= earliestOnlineCheckin()->format('Y-m-d') ?>"
                       value="<?= htmlspecialchars($checkin, ENT_QUOTES, 'UTF-8') ?>"
                       required>
            </div>

            <div class="form-group">
                <label for="checkout">Check-out Date</label>
                <input type="date"
                       id="checkout"
                       name="checkout"
                       min="<?= earliestOnlineCheckin()->modify('+1 day')->format('Y-m-d') ?>"
                       value="<?= htmlspecialchars($checkout, ENT_QUOTES, 'UTF-8') ?>"
                       required>
            </div>

            <div class="form-group">
                <label for="facility">Room/Facility Type</label>

                <select id="facility" name="facility" required>
                    <option value="">Select Type</option>

                    <?php foreach ($roomTypes as $type): ?>
                        <option
                            value="<?= (int)$type['room_Type_ID'] ?>" data-max-guests="<?= (int)$type['max_Guests'] ?>"
                            <?= $facility === (string)$type['room_Type_ID'] ? 'selected' : '' ?>>

                            <?= htmlspecialchars($type['room_Type'], ENT_QUOTES, 'UTF-8') ?>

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
                       value="<?= htmlspecialchars($guests, ENT_QUOTES, 'UTF-8') ?>"
                       placeholder="# of guests"
                       required>
            </div>

            <button type="submit" class="availability-btn">
                Search
            </button>

        </form>
    </div>
</header>

<!-- MAIN CONTENT -->
<main class="avp-main">

    <!-- BREADCRUMB -->
    <div class="avp-breadcrumb">
        <a href="../index.php">Home</a>
        <span>/</span>
        <span>Availability Results</span>
    </div>

    <div class="avp-layout">

        <!-- LEFT SIDEBAR -->
        <aside class="avp-sidebar">

            <section class="avp-filter-panel" aria-labelledby="avpFilterHeading">
                <h2 id="avpFilterHeading">Filter by:</h2>
                <form id="availabilityFilters" novalidate>
                    <fieldset id="availabilityFilterFields" disabled>
                        <legend class="landing-visually-hidden">Filter available rooms</legend>
                        <div class="avp-filter-section">
                            <h3>Price per night</h3>
                            <p id="filterPriceBounds"><?php if ($filterLimits['min_price'] !== null): ?>Catalog range: &#8369;<?= number_format((float)$filterLimits['min_price'], 2) ?> to &#8369;<?= number_format((float)$filterLimits['max_price'], 2) ?><?php else: ?>No configured room prices.<?php endif; ?></p>
                            <label for="filterMinPrice">Minimum (PHP)</label>
                            <input id="filterMinPrice" name="min_price" type="number" min="<?= htmlspecialchars((string)$filterLimits['min_price'], ENT_QUOTES, 'UTF-8') ?>" max="<?= htmlspecialchars((string)$filterLimits['max_price'], ENT_QUOTES, 'UTF-8') ?>" step="0.01" placeholder="Any" aria-describedby="filterPriceBounds">
                            <label for="filterMaxPrice">Maximum (PHP)</label>
                            <input id="filterMaxPrice" name="max_price" type="number" min="<?= htmlspecialchars((string)$filterLimits['min_price'], ENT_QUOTES, 'UTF-8') ?>" max="<?= htmlspecialchars((string)$filterLimits['max_price'], ENT_QUOTES, 'UTF-8') ?>" step="0.01" placeholder="Any" aria-describedby="filterPriceBounds">
                        </div>
                        <details class="avp-filter-section avp-feature-disclosure">
                            <summary>Room Features <span id="filterFeatureCount"></span></summary>
                            <?php if ($filterFeatures): ?>
                                <?php foreach ($filterFeatures as $feature): ?>
                                    <label class="avp-filter-check">
                                        <input type="checkbox" name="features[]" value="<?= htmlspecialchars($feature, ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars($feature, ENT_QUOTES, 'UTF-8') ?>
                                    </label>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p>No configured amenities.</p>
                            <?php endif; ?>
                        </details>
                        <div class="avp-filter-section">
                            <h3>Guest Capacity</h3>
                            <label for="filterCapacity">Minimum guest capacity</label>
                            <input id="filterCapacity" name="capacity" type="number" min="<?= (int)$filterLimits['min_capacity'] ?>" max="<?= (int)$filterLimits['max_capacity'] ?>" step="1" placeholder="Any" aria-describedby="filterCapacityBounds">
                            <p id="filterCapacityBounds"><?php if ($filterLimits['min_capacity'] !== null): ?>Room capacity range: <?= (int)$filterLimits['min_capacity'] ?> to <?= (int)$filterLimits['max_capacity'] ?> guests.<?php else: ?>No configured room capacities.<?php endif; ?></p>
                        </div>
                        <div class="avp-filter-section" id="filterFloorSection">
                            <h3>Floor</h3>
                            <label for="filterFloor">Room floor</label>
                            <select id="filterFloor" name="floor">
                                <option value="">Any floor</option>
                                <?php foreach ($filterFloors as $floorNumber): ?>
                                    <option value="<?= (int)$floorNumber ?>">Floor <?= (int)$floorNumber ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p>Filters search all room types available for your dates and guest count.</p>
                        </div>
                        <div class="avp-filter-section avp-filter-actions">
                            <button type="submit" class="avp-book-btn">Apply filters</button>
                            <button type="reset" class="avp-filter-reset">Clear filters</button>
                        </div>
                    </fieldset>
                </form>
            </section>

        </aside>

        <!-- RIGHT CONTENT -->
        <section class="avp-results-section">

            <div class="avp-results-header">
                <div>
                    <h1>Available Rooms & Facilities</h1>
                    <p id="availabilityCount" role="status" aria-atomic="true">
                        Checking availability...
                    </p>
                </div>

                <div class="bv-view-switch" data-view-switch="availabilityResults" role="group" aria-label="Availability results layout" hidden>
                    <button type="button" data-view-choice="grid" aria-controls="availabilityResults" aria-pressed="true">Grid</button>
                    <button type="button" data-view-choice="list" aria-controls="availabilityResults" aria-pressed="false">List</button>
                </div>
            </div>

            <!-- DYNAMIC ROOM CARDS WILL APPEAR HERE -->
            <div id="availabilityResults"
                 class="avp-room-list" data-view="grid"
                 aria-busy="true">
            </div>

        </section>

    </div>
</main>

<!-- REUSED VALIDATION MODAL -->
<dialog id="availabilityErrorModal"
        class="availability-error-modal" aria-labelledby="availabilityErrorTitle" aria-describedby="availabilityErrorMessage">

    <div class="availability-error-content">

        <span class="availability-error-icon" aria-hidden="true">!</span>

        <h2 id="availabilityErrorTitle">Unable to Check Availability</h2>

        <p id="availabilityErrorMessage"></p>

        <button type="button"
                id="closeAvailabilityError" autofocus
                class="availability-error-close">
            OK, Got It
        </button>

    </div>
</dialog>

<script src="../assets/js/navbar.js?v=8" defer></script>
<script src="../assets/js/availability_validation.js?v=5" defer></script>
<script src="../assets/js/availability_results.js?v=12" defer></script>
<script src="../assets/js/view_switch.js?v=1" defer></script>

<!-- FOOTER -->
    <?php require __DIR__.'/../includes/public_footer.php'; ?>
</body>

</html>
