<?php

require_once __DIR__ . '/../includes/auth_session.php';

$bookingSaveError = $_SESSION['booking_save_error'] ?? null;
unset($_SESSION['booking_save_error']);

require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/room_availability.php';
require_once __DIR__ . '/../includes/online_booking_dates.php';
header('Cache-Control: no-store');
$currentUser = authCurrentUser($pdo);

// Receive booking information from URL
$roomID = filter_input(
    INPUT_GET,
    'room_id',
    FILTER_VALIDATE_INT
);

$checkin = $_GET['checkin'] ?? '';
$checkout = $_GET['checkout'] ?? '';

$guests = filter_input(
    INPUT_GET,
    'guests',
    FILTER_VALIDATE_INT
);

$error = null;
$room = null;
$nights = 0;
$roomBeds = [];
$roomFeatures = [];
$roomMetadataError = null;

$timezone = new DateTimeZone('Asia/Manila');

// Validate parameters
if (
    !$roomID ||
    !$guests ||
    $guests < 1 ||
    !is_string($checkin) ||
    !is_string($checkout)
) {

    $error = "Invalid booking information.";

} else {

    // Validate the selected dates
    $checkinDate = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $checkin,
        $timezone
    );

    $checkoutDate = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $checkout,
        $timezone
    );

    if (
        !$checkinDate ||
        !$checkoutDate ||
        $checkinDate->format('Y-m-d') !== $checkin ||
        $checkoutDate->format('Y-m-d') !== $checkout ||
        $checkinDate < earliestOnlineCheckin() ||
        $checkoutDate <= $checkinDate
    ) {

        $error = "Select valid dates. Online check-in must be tomorrow or later. Contact reception for same-day stays.";

    } else {

        $nights = (int) $checkinDate
            ->diff($checkoutDate)->days;

        // Retrieve actual room information
        $sql = "
            SELECT
                r.room_ID,
                r.room_Code,
                rt.room_Type_ID,
                f.floor_Number,
                rt.room_Type, rt.image_Path,
                rt.base_Price,
                rt.included_Guests,
                rt.max_Guests,
                rt.extra_Person_Fee,
                arrival_setting.setting_Value AS checkin_time

            FROM Room r

            INNER JOIN Room_Type rt
                ON r.room_Type_ID = rt.room_Type_ID

            INNER JOIN room_status rs ON rs.room_Status_ID=r.room_Status_ID
            INNER JOIN hotel_setting arrival_setting ON arrival_setting.setting_Key='checkin_time'
            INNER JOIN hotel_setting departure_setting ON departure_setting.setting_Key='checkout_time'

            LEFT JOIN floor f
                ON f.floor_ID = r.floor_ID
                AND f.deleted_At IS NULL

            WHERE r.room_ID = :room_id
              AND r.deleted_At IS NULL
              AND rt.deleted_At IS NULL
              AND arrival_setting.setting_Value REGEXP '^[0-9]{2}:[0-9]{2}:[0-9]{2}$'
              AND departure_setting.setting_Value REGEXP '^[0-9]{2}:[0-9]{2}:[0-9]{2}$'
              AND " . roomBookableInAdvanceSql() . "
              AND NOT EXISTS (SELECT 1 FROM booking_room br
                  JOIN booking b ON b.booking_ID=br.booking_ID
                  JOIN booking_status bs ON bs.booking_Status_ID=b.booking_Status_ID
                  WHERE br.room_ID=r.room_ID AND " . roomBlockingReservationSql() . "
                  AND b.checkin_Date < CONCAT(:checkout_date, ' ', departure_setting.setting_Value)
                  AND " . roomBlockingCheckoutSql() . " > CONCAT(:checkin_date, ' ', arrival_setting.setting_Value))
        ";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            'room_id' => $roomID,
            'checkin_date' => $checkin,
            'checkout_date' => $checkout
        ]);

        $room = $stmt->fetch();

        if (!$room) {

            $error = "The selected room is no longer available for these dates. Please check availability again.";

        } elseif ($guests > (int)$room['max_Guests']) {

            $error = "The selected room cannot accommodate "
                   . $guests . " guests.";

        }
    }
}

// Retrieve display-only metadata for the selected room type.
if ($room && $error === null) {
    try {
        $stmt = $pdo->prepare(
            "SELECT bt.bed_Type_Name, rtb.num_Beds
             FROM room_type_bed_type rtb
             JOIN bed_type bt ON bt.bed_Type_ID = rtb.bed_Type_ID
             WHERE rtb.room_Type_ID = :type_id
             AND rtb.deleted_At IS NULL AND bt.deleted_At IS NULL
             ORDER BY bt.bed_Type_ID"
        );
        $stmt->execute(['type_id' => (int)$room['room_Type_ID']]);
        $roomBeds = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $pdo->prepare(
            "SELECT f.feature_Name
             FROM room_type_feature rtf
             JOIN feature f ON f.feature_ID = rtf.feature_ID
             WHERE rtf.room_Type_ID = :type_id
             AND rtf.deleted_At IS NULL AND f.deleted_At IS NULL
             ORDER BY f.feature_ID"
        );
        $stmt->execute(['type_id' => (int)$room['room_Type_ID']]);
        $roomFeatures = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {
        error_log('Booking room metadata: ' . $e->getMessage());
        $roomMetadataError = 'Some room details could not be loaded. You can still continue your reservation.';
    }
}

// Safely display text in HTML
function escapeHTML($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// ========================================
// RETRIEVE AVAILABLE ADD-ONS
// ========================================

$addons = [];
$addonLookup = [];

// Stores guest selections
$selectedAddons = [];

// Stores calculated amounts and display rows
$addonLines = [];
$bookingBreakdown = null;

// Required downpayment percentage
$downpaymentPercentage = null;
$holdMinutes = null;
$cancellationDays = null;
$refundDeadline = null;
$fullRefundEligible = false;

try {
    $stmt = $pdo->query("
        SELECT setting_Key, setting_Value
        FROM Hotel_Setting
        WHERE setting_Key IN (
            'downpayment_percent',
            'pending_hold_minutes'
        )
    ");

    $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    $percentageValue = $settings['downpayment_percent'] ?? null;
    $holdValue = $settings['pending_hold_minutes'] ?? null;

    if (
        !is_numeric($percentageValue) ||
        (float)$percentageValue <= 0 ||
        (float)$percentageValue > 100 ||
        !is_string($holdValue) ||
        !ctype_digit($holdValue) ||
        (int)$holdValue < 1
    ) {
        throw new RuntimeException(
            "Invalid booking configuration."
        );
    }

    $downpaymentPercentage = (float)$percentageValue;
    $holdMinutes = (int)$holdValue;
    require_once __DIR__.'/../includes/cancellation_policy.php';
    $cancellationDays = cancellationPolicyDays($pdo);
    if ($room && $error===null) {
        $refundDeadline=cancellationDeadline($checkin.' '.$room['checkin_time'],$cancellationDays);
        $fullRefundEligible=(new DateTimeImmutable('now',$timezone))->format('Y-m-d H:i:s')<=$refundDeadline;
    }

} catch (Throwable $e) {
    error_log($e->getMessage());
    $error = "Booking settings are not configured correctly.";
}

if ($error === null) {

    try {
        $stmt = $pdo->prepare(
            "SELECT a.addon_ID, a.addon_Name, a.addon_Price, a.addon_Description
             FROM addon a
             JOIN room_type_addon rta ON rta.addon_ID = a.addon_ID
             JOIN room_type rt ON rt.room_Type_ID = rta.room_Type_ID
             WHERE rta.room_Type_ID = :type_id
               AND rta.deleted_At IS NULL
               AND a.deleted_At IS NULL
               AND a.facility_Scope IN ('Both',rt.facility_Category)
             ORDER BY a.addon_Name ASC"
        );
        $stmt->execute(['type_id' => (int)$room['room_Type_ID']]);

        $addons = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($addons as $addon) {
            $addonLookup[(int)$addon['addon_ID']] = $addon;
        }

    } catch (PDOException $e) {
        error_log($e->getMessage());
        $error = "Unable to load add-ons right now.";
    }
}


/* ========================================
   GUEST INFORMATION PROCESSING
======================================== */

// Prefill only from a verified, signed-in Guest account.
$authenticatedGuest = $currentUser && $currentUser['role'] === 'Guest'
    ? $currentUser
    : null;

// Default form values (anonymous guests retain empty fields).
$guestData = [
    'first_Name' => $authenticatedGuest['first_name'] ?? '',
    'last_Name' => $authenticatedGuest['last_name'] ?? '',
    'email_Address' => $authenticatedGuest['email'] ?? '',
    'phone_Number' => $authenticatedGuest['phone_number'] ?? ''
];

$guestError = null;
$guestReviewed = false;
$termsAccepted = false;
$ageConfirmed = false;

// Process the guest information form
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === null) {

    // Check whether the guest accepted the booking terms
    $termsAccepted = ($_POST['accept_terms'] ?? null) === '1';
    $ageConfirmed = ($_POST['confirm_adult'] ?? null) === '1';

    // Retrieve submitted values
    foreach ($guestData as $field => $default) {

        // Account identity comes from the database, not submitted form values.
        if ($authenticatedGuest) {
            continue;
        }

        $value = $_POST[$field] ?? '';

        $guestData[$field] = is_string($value)
            ? trim($value)
            : '';
    }

    // Check required fields
    if (in_array('', $guestData, true)) {

        $guestError = "Please complete all guest information.";

    } elseif (
        strlen($guestData['first_Name']) > 80 ||
        strlen($guestData['last_Name']) > 80
    ) {

        $guestError = "Guest names are too long.";

    } elseif (
        strlen($guestData['email_Address']) > 190 ||
        !filter_var(
            $guestData['email_Address'],
            FILTER_VALIDATE_EMAIL
        )
    ) {

        $guestError = "Please enter a valid email address.";

    } elseif (
        !validHotelPhone($guestData['phone_Number'])
    ) {

        $guestError = $authenticatedGuest ? "Your saved phone number is invalid. Contact reception to correct it before booking." : "Enter a valid phone number, such as 09171234567 or +639171234567.";

    } elseif (!$ageConfirmed) {

        $guestError = "The guest making the reservation must be at least 18 years old.";

    } elseif (!$termsAccepted) {

        $guestError = "Please accept the booking terms and conditions.";

    } else {

        // ========================================
        // VALIDATE SELECTED ADD-ONS
        // ========================================

        $submittedAddons = $_POST['addons'] ?? [];

        if (!is_array($submittedAddons)) {

            $guestError = "Invalid add-on selection.";

        } else {

            foreach ($submittedAddons as $addonID => $quantity) {

                $addonID = (string)$addonID;

                // Only accept active add-ons applicable to the selected room type.
                if (
                    !ctype_digit($addonID) ||
                    !isset($addonLookup[(int)$addonID]) ||
                    !is_scalar($quantity)
                ) {
                    $guestError = "Invalid add-on selection.";
                    break;
                }

                $quantity = filter_var(
                    (string)$quantity,
                    FILTER_VALIDATE_INT,
                    [
                        'options' => [
                            'min_range' => 0,
                            'max_range' => 10
                        ]
                    ]
                );

                if ($quantity === false) {
                    $guestError = "Add-on quantity must be between 0 and 10.";
                    break;
                }

                $selectedAddons[(int)$addonID] = $quantity;
            }

            // ========================================
            // CALCULATE BOOKING SUBTOTAL
            // ========================================

            if ($guestError === null) {

                // Work in centavos to avoid floating-point
                // errors when adding currency amounts.
                $nightlyRateCents = (int)round(
                    (float)$room['base_Price'] * 100
                );

                // Room subtotal = nightly rate x nights
                $roomSubtotalCents =
                    $nightlyRateCents * $nights;

                $addonSubtotalCents = 0;

                // Calculate selected add-ons
                foreach ($addons as $addon) {

                    $id = (int)$addon['addon_ID'];

                    $quantity = $selectedAddons[$id] ?? 0;

                    if ($quantity === 0) {
                        continue;
                    }

                    $unitPriceCents = (int)round(
                        (float)$addon['addon_Price'] * 100
                    );

                    $lineTotalCents =
                        $unitPriceCents * $quantity;

                    $addonSubtotalCents += $lineTotalCents;

                    $addonLines[] = [
                        'name' => $addon['addon_Name'],
                        'quantity' => $quantity,
                        'line_total_cents' => $lineTotalCents
                    ];
                }

                // ========================================
                // EXTRA-PERSON FEE CALCULATION
                // ========================================

                // Number of guests exceeding included capacity
                $extraGuests = max(
                    0,
                    (int)$guests - (int)$room['included_Guests']
                );

                // Check whether the required fee is configured
                $extraFeeMissing = (
                    $room['extra_Person_Fee'] === null ||
                    $room['extra_Person_Fee'] === ''
                );

                if ($extraGuests > 0 && $extraFeeMissing) {

                    $guestError =
                        "The extra-person fee for this room has not been configured.";

                } else {

                    // Fixed rate per additional person
                    $extraGuestRateCents = $extraFeeMissing
                        ? 0
                        : (int)round(
                            (float)$room['extra_Person_Fee'] * 100
                        );

                    // Charged ONCE per person, not per night
                    $extraGuestChargeCents =
                        $extraGuests * $extraGuestRateCents;

                    // ========================================
                    // FINAL BOOKING TOTAL
                    // ========================================

                    $bookingTotalCents =
                        $roomSubtotalCents +
                        $extraGuestChargeCents +
                        $addonSubtotalCents;

                    // ========================================
                    // REQUIRED DOWNPAYMENT
                    // ========================================

                    $downpaymentCents = null;
                    $remainingBalanceCents = null;

                    if (
                        $downpaymentPercentage !== null &&
                        (
                            $downpaymentPercentage <= 0 ||
                            $downpaymentPercentage > 100
                        )
                    ) {

                        $guestError =
                            "Invalid downpayment configuration.";

                    } else {

                        if ($downpaymentPercentage !== null) {

                            $downpaymentCents = (int)round(
                                $bookingTotalCents *
                                ($downpaymentPercentage / 100)
                            );

                            $remainingBalanceCents =
                                $bookingTotalCents - $downpaymentCents;
                        }

                        // ========================================
                        // STORE CALCULATED BREAKDOWN
                        // ========================================

                        $bookingBreakdown = [
                            'room_subtotal_cents' => $roomSubtotalCents,
                            'addon_subtotal_cents' => $addonSubtotalCents,

                            'extra_guests' => $extraGuests,
                            'extra_guest_rate_cents' => $extraGuestRateCents,
                            'extra_guest_charge_cents' => $extraGuestChargeCents,

                            'total_cents' => $bookingTotalCents,
                            'downpayment_cents' => $downpaymentCents,
                            'remaining_balance_cents' => $remainingBalanceCents
                        ];

                        $guestReviewed = true;

                        $_SESSION['booking_review'] = [
                            'token' => bin2hex(random_bytes(32)),
                            'created_at' => time(),

                            'room_id' => (int)$roomID,
                            'checkin' => $checkin,
                            'checkout' => $checkout,
                            'guests' => (int)$guests,
                            'total_cents' => $bookingTotalCents,
                            'downpayment_cents' => $downpaymentCents,
                            'deposit_percent' => $downpaymentPercentage,
                            'cancellation_days' => $cancellationDays,
                            'refund_deadline' => $refundDeadline,
                            'full_refund_eligible' => $fullRefundEligible,

                            'guest' => $guestData,
                            'auth_guest_id' => $authenticatedGuest['user_id'] ?? null,

                            'addons' => array_filter(
                                $selectedAddons,
                                static fn($quantity) => $quantity > 0
                            ),

                            'terms_accepted' => $termsAccepted,
                            'age_confirmed' => $ageConfirmed
                        ];

                    }
                }
            }
        }
    }
}
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Book a Room | Bella Vista Hotel</title>

    <link rel="stylesheet" href="../assets/css/global_style.css?v=11">
    <link rel="stylesheet" href="../assets/css/landing.css?v=18">
    <link rel="stylesheet" href="../assets/css/public_footer.css?v=1">
    <link rel="stylesheet" href="../assets/css/booking.css?v=17">
    <link rel="stylesheet" href="../assets/css/responsive_landing.css?v=30">
<?php include __DIR__."/../includes/theme_head.php"; ?>
</head>

<body>
<?php $publicNavIsHome = false; require __DIR__ . '/../includes/public_navbar.php'; ?>

<!-- ==========================================
     BOOKING PAGE MAIN CONTENT
========================================== -->

<main class="bk-page">

    <div class="bk-container">

        <!-- PAGE INTRODUCTION -->

        <div class="bk-page-heading">

            <p class="bk-eyebrow">
                BELLA VISTA HOTEL & EVENTS PLACE
            </p>

            <h1>Complete Your Reservation</h1>

            <p>
                Review your selected room, provide your guest
                information, and prepare your reservation.
            </p>

        </div>

        <?php if ($error): ?>

            <!-- INVALID BOOKING -->

            <section class="bk-panel">

                <h2>Unable to Continue</h2>

                <p class="bk-error">
                    <?= escapeHTML($error) ?>
                </p>

                <a href="../index.php" class="bk-back-link">
                    Return to Home
                </a>

            </section>

        <?php else: ?>

            <?php

            // ======================================
            // ROOM IMAGE BASED ON TYPE
            // ======================================


            require_once __DIR__ . '/../includes/room_type_image.php';
            $roomImage = '../'.roomTypeImagePath($room['image_Path']);

            // ======================================
            // INITIAL PRICE PREVIEW
            // ======================================

            $previewRoomCents = (int)round(
                (float)$room['base_Price'] * 100
            ) * $nights;

            $previewExtraGuests = max(
                0,
                (int)$guests -
                (int)$room['included_Guests']
            );

            $previewExtraRateCents = (int)round(
                (float)$room['extra_Person_Fee'] * 100
            );

            $previewExtraCents =
                $previewExtraGuests * $previewExtraRateCents;

            $previewFeeMissing = (
                $previewExtraGuests > 0 &&
                ($room['extra_Person_Fee'] === null || $room['extra_Person_Fee'] === '' || $previewExtraRateCents < 0)
            );

            ?>

            <div class="bk-layout">

                <!-- ==========================
                     LEFT: BOOKING FORM
                =========================== -->

                <div class="bk-main-column">

                    <?php if ($guestReviewed): ?>

                        <!-- REVIEWED GUEST DETAILS -->

                        <section class="bk-panel">

                            <div class="bk-panel-heading">
                                <span class="bk-step">01</span>

                                <div>
                                    <h2>Guest Information</h2>
                                    <p>Details successfully reviewed</p>
                                </div>
                            </div>

                            <div class="bk-review-grid">

                                <div>
                                    <span>Full Name</span>

                                    <strong>
                                        <?= escapeHTML(
                                            $guestData['first_Name']
                                        ) ?>
                                        <?= escapeHTML(
                                            $guestData['last_Name']
                                        ) ?>
                                    </strong>
                                </div>

                                <div>
                                    <span>Email Address</span>

                                    <strong>
                                        <?= escapeHTML(
                                            $guestData['email_Address']
                                        ) ?>
                                    </strong>
                                </div>

                                <div>
                                    <span>Phone Number</span>

                                    <strong>
                                        <?= escapeHTML(
                                            $guestData['phone_Number']
                                        ) ?>
                                    </strong>
                                </div>

                            </div>

                        </section>

                        <!-- REVIEWED ADD-ONS -->

                        <section class="bk-panel">

                            <div class="bk-panel-heading">
                                <span class="bk-step">02</span>

                                <div>
                                    <h2>Selected Add-ons</h2>
                                    <p>Additional services for your stay</p>
                                </div>
                            </div>

                            <?php if (empty($addonLines)): ?>

                                <p class="bk-muted">
                                    No optional add-ons selected.
                                </p>

                            <?php else: ?>

                                <?php foreach ($addonLines as $addon): ?>

                                    <div class="bk-price-row">

                                        <span>
                                            <?= escapeHTML($addon['name']) ?>
                                            × <?= (int)$addon['quantity'] ?>
                                        </span>

                                        <strong>
                                            ₱<?= number_format(
                                                $addon['line_total_cents'] / 100,
                                                2
                                            ) ?>
                                        </strong>

                                    </div>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </section>

                        <!-- TERMS ACCEPTED -->

                        <section class="bk-panel">

                            <div class="bk-panel-heading">
                                <span class="bk-step">03</span>

                                <div>
                                    <h2>Terms & Conditions</h2>
                                    <p>Hotel booking policies</p>
                                </div>
                            </div>

                            <p class="bk-accepted">
                                Terms and Conditions Accepted
                            </p>
                            <p>Full refund deadline (PHT): <?= escapeHTML(date('M j, Y, g:i A',strtotime($refundDeadline))) ?>.</p>
                            <?php if (!$fullRefundEligible): ?><p class="bk-accepted">The full refund deadline has passed. Your verified downpayment will be non-refundable if you request cancellation.</p><?php endif; ?>

                        </section>

                        <!-- FINAL SUBMISSION -->

                        <section class="bk-panel bk-submit-panel">

                            <h2>Ready to Submit?</h2>

                            <p>
                                Please verify the complete booking
                                summary before submitting your
                                reservation request.
                            </p>

                            <?php if (
                                !empty(
                                    $_SESSION['booking_review']['token']
                                ) &&
                                $bookingBreakdown['downpayment_cents'] !== null
                            ): ?>

                                <form
                                    method="POST"
                                    action="../actions/save_pending_booking.php"
                                >

                                    <input
                                        type="hidden"
                                        name="review_token"
                                        value="<?= escapeHTML(
                                            $_SESSION['booking_review']['token']
                                        ) ?>"
                                    >

                                    <button
                                        type="submit"
                                        class="bk-primary-btn"
                                    >
                                        Submit Reservation
                                    </button>

                                </form>

                                <p class="bk-small-note">
                                    Your selected room will be
                                    temporarily held for
                                    <?= (int)$holdMinutes ?> minutes
                                    after submission.
                                </p>

                            <?php else: ?>

                                <p class="bk-error">
                                    Submission is unavailable.
                                    Please review the booking
                                    details again.
                                </p>

                            <?php endif; ?>

                        </section>

                    <?php else: ?>

                        <!-- ==========================
                             GUEST BOOKING FORM
                        =========================== -->

                        <form
                            method="POST"
                            class="bk-form" data-base-cents="<?= $previewFeeMissing ? '' : $previewRoomCents + $previewExtraCents ?>" data-deposit-percent="<?= escapeHTML((string)$downpaymentPercentage) ?>"
                            action="booking.php?<?= escapeHTML(
                                http_build_query([
                                    'room_id' => $roomID,
                                    'checkin' => $checkin,
                                    'checkout' => $checkout,
                                    'guests' => $guests
                                ])
                            ) ?>"
                        >

                            <nav class="bk-progress" aria-label="Booking form sections">
                                <a href="#bkGuest" aria-current="location">1. Guest information</a>
                                <a href="#bkAddons">2. Add-ons</a>
                                <a href="#bkTerms">3. Terms</a>
                            </nav>
                            <!-- GUEST INFORMATION -->

                            <section class="bk-panel" id="bkGuest" tabindex="-1">

                                <div class="bk-panel-heading">

                                    <span class="bk-step">01</span>

                                    <div>
                                        <h2>Guest Information</h2>

                                        <p>
                                            <?php if ($authenticatedGuest): ?>
                                                Your account details have been filled in automatically.
                                                Review your account's contact information.
                                            <?php else: ?>
                                                Enter your personal details
                                                to continue your reservation.
                                            <?php endif; ?>
                                        </p>
                                    </div>

                                </div>

                                <div class="bk-fields-grid">

                                    <div class="bk-field">

                                        <label for="first_Name">
                                            First Name
                                        </label>

                                        <input
                                            type="text"
                                            id="first_Name"
                                            name="first_Name"
                                            maxlength="80"
                                            autocomplete="given-name"
                                            placeholder="Enter first name"
                                            value="<?= escapeHTML(
                                                $guestData['first_Name']
                                            ) ?>"
                                            <?= $authenticatedGuest ? 'readonly' : '' ?>
                                            required
                                        >

                                    </div>

                                    <div class="bk-field">

                                        <label for="last_Name">
                                            Last Name
                                        </label>

                                        <input
                                            type="text"
                                            id="last_Name"
                                            name="last_Name"
                                            maxlength="80"
                                            autocomplete="family-name"
                                            placeholder="Enter last name"
                                            value="<?= escapeHTML(
                                                $guestData['last_Name']
                                            ) ?>"
                                            <?= $authenticatedGuest ? 'readonly' : '' ?>
                                            required
                                        >

                                    </div>

                                    <div class="bk-field">

                                        <label for="email_Address">
                                            Email Address
                                        </label>

                                        <input
                                            type="email"
                                            id="email_Address"
                                            name="email_Address"
                                            maxlength="190"
                                            autocomplete="email"
                                            placeholder="example@email.com"
                                            value="<?= escapeHTML(
                                                $guestData['email_Address']
                                            ) ?>"
                                            <?= $authenticatedGuest ? 'readonly' : '' ?>
                                            required
                                        >

                                    </div>

                                    <div class="bk-field">

                                        <label for="phone_Number">
                                            Phone Number
                                        </label>

                                        <input
                                            type="tel"
                                            id="phone_Number"
                                            name="phone_Number"
                                            maxlength="25"
                                            autocomplete="tel"
                                            placeholder="09XXXXXXXXX"
                                            value="<?= escapeHTML(
                                                $guestData['phone_Number']
                                            ) ?>"
                                            <?= $authenticatedGuest ? 'readonly' : '' ?>
                                            required
                                        >

                                    </div>

                                </div>

                                <p class="bk-small-note">
                                    <?php if ($authenticatedGuest): ?>
                                        Your contact details come from your signed-in account.
                                    <?php else: ?>
                                        You can book as a guest without
                                        creating an account.
                                    <?php endif; ?>
                                </p>

                            </section>

                            <!-- OPTIONAL ADD-ONS -->

                            <section class="bk-panel" id="bkAddons" tabindex="-1">

                                <details class="bk-addons-disclosure"<?= array_sum($selectedAddons) > 0 || ($guestError && stripos($guestError, 'add-on') !== false) ? ' open' : '' ?>>
                                    <summary class="bk-panel-heading">
                                        <h2 class="bk-addon-disclosure-title">
                                            <span class="bk-step" aria-hidden="true">02</span>
                                            <span>Optional Add-ons
                                                <?php if ($addons): ?>
                                                    <small id="bkAddonCount"><?= (int)array_sum($selectedAddons) ?> item(s) selected</small>
                                                <?php else: ?>
                                                    <small>No add-ons available</small>
                                                <?php endif; ?>
                                            </span>
                                        </h2>
                                    </summary>
                                    <p class="bk-addons-description">Select additional services to enhance your stay.</p>

                                <?php if (empty($addons)): ?>

                                    <p class="bk-muted">
                                        No add-ons are currently available.
                                    </p>

                                <?php else: ?>

                                    <?php foreach ($addons as $addon): ?>

                                        <?php
                                            $addonID = (int)$addon['addon_ID'];
                                            $quantity =
                                                $selectedAddons[$addonID] ?? 0;
                                        ?>

                                        <div class="bk-addon-row">

                                            <div class="bk-addon-info">

                                                <strong>
                                                    <?= escapeHTML(
                                                        $addon['addon_Name']
                                                    ) ?>
                                                </strong>

                                                <span>
                                                    ₱<?= number_format(
                                                        (float)$addon['addon_Price'],
                                                        2
                                                    ) ?> each
                                                </span>

                                                <details class="bk-addon-details">
                                                    <summary>View description</summary>
                                                    <p><?= nl2br(escapeHTML(trim($addon['addon_Description'] ?? '') ?: 'Description not yet provided. Contact reception for details, including ingredients and allergens for food items.')) ?></p>
                                                </details>

                                            </div>

                                            <div class="bk-addon-qty">

                                                <label
                                                    for="addon_<?= $addonID ?>"
                                                >
                                                    Quantity
                                                </label>

                                                <input
                                                    type="number"
                                                    id="addon_<?= $addonID ?>"
                                                    name="addons[<?= $addonID ?>]" data-price-cents="<?= (int)round((float)$addon['addon_Price'] * 100) ?>" data-addon-name="<?= escapeHTML($addon['addon_Name']) ?>"
                                                    min="0"
                                                    max="10"
                                                    value="<?= (int)$quantity ?>"
                                                >

                                            </div>

                                        </div>

                                    <?php endforeach; ?>

                                <?php endif; ?>

                                </details>
                            </section>

                            <!-- BOOKING TERMS -->

                            <section class="bk-panel" id="bkTerms" tabindex="-1">

                                <div class="bk-panel-heading">

                                    <span class="bk-step">03</span>

                                    <div>
                                        <h2>Terms & Conditions</h2>

                                        <p>
                                            Please read the booking
                                            policies before continuing.
                                        </p>
                                    </div>

                                </div>

                                <div class="bk-terms">

                                    <p><strong>Full refund deadline (PHT)</strong><br><?= escapeHTML(date('M j, Y, g:i A',strtotime($refundDeadline))) ?></p>
                                    <?php if (!$fullRefundEligible): ?><p><strong>The refund deadline has passed. Your downpayment will be non-refundable if you request cancellation after booking.</strong></p><?php endif; ?>
                                    <p>Classroom simulation only. No money transfer is needed.</p>

                                </div>

                                <label class="bk-agreement">

                                    <input
                                        type="checkbox"
                                        name="confirm_adult"
                                        value="1"
                                        <?= !empty($ageConfirmed) ? 'checked' : '' ?>
                                        required
                                    >

                                    <span>
                                        I confirm the guest making this reservation
                                        is at least 18 years old. Valid ID is checked at check-in.
                                    </span>

                                </label>

                                <label class="bk-agreement">

                                    <input
                                        type="checkbox"
                                        name="accept_terms"
                                        value="1"
                                        <?= !empty($termsAccepted)
                                            ? 'checked'
                                            : '' ?>
                                        required
                                    >

                                    <span>
                                        I have read and agree to the
                                        <a href="terms.php" target="_blank" rel="noopener" data-terms-open>Terms and Conditions</a>.
                                    </span>

                                </label>

                            </section>

                            <button
                                type="submit"
                                class="bk-primary-btn"
                            >
                                Review Booking Details
                            </button>

                        </form>

                    <?php endif; ?>

                </div>

                <!-- ==========================
                     RIGHT: BOOKING SUMMARY
                =========================== -->

                <aside class="bk-summary-column">

                    <section class="bk-summary-card">

                        <img
                            class="bk-room-image"
                            src="<?= escapeHTML($roomImage) ?>"
                            alt="<?= escapeHTML(
                                $room['room_Type']
                            ) ?>"
                        >

                        <div class="bk-summary-content">

                            <span class="bk-summary-eyebrow">
                                YOUR SELECTED ACCOMMODATION
                            </span>

                            <h2>
                                <?= escapeHTML($room['room_Type']) ?>
                            </h2>

                            <p class="bk-room-code">
                                <?= escapeHTML($room['room_Code']) ?>
                                <?php if ($room['floor_Number'] !== null): ?>
                                    &bull; Floor <?= (int)$room['floor_Number'] ?>
                                <?php endif; ?>
                            </p>

                            <div class="bk-room-metadata">
                                <p><?= (int)$room['included_Guests'] ?> included guests &bull;
                                    Maximum <?= (int)$room['max_Guests'] ?> guests</p>
                                <?php if ($roomBeds): ?>
                                    <p>Beds: <?= escapeHTML(implode(', ', array_map(
                                        static fn($bed) => (int)$bed['num_Beds'] . ' × ' . $bed['bed_Type_Name'],
                                        $roomBeds
                                    ))) ?></p>
                                <?php endif; ?>
                                <?php if ($roomFeatures): ?>
                                    <details class="bk-room-amenities">
                                        <summary>Features &amp; Amenities (<?= count($roomFeatures) ?>)</summary>
                                        <ul>
                                            <?php foreach ($roomFeatures as $feature): ?>
                                                <li><?= escapeHTML($feature) ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </details>
                                <?php endif; ?>
                            </div>

                            <div class="bk-summary-divider"></div>

                            <h3>Reservation Details</h3>

                            <div class="bk-details-grid">

                                <div>
                                    <span>Check-in</span>
                                    <strong>
                                        <?= escapeHTML(
                                            date(
                                                'M j, Y',
                                                strtotime($checkin)
                                            )
                                        ) ?>
                                    </strong>
                                </div>

                                <div>
                                    <span>Check-out</span>
                                    <strong>
                                        <?= escapeHTML(
                                            date(
                                                'M j, Y',
                                                strtotime($checkout)
                                            )
                                        ) ?>
                                    </strong>
                                </div>

                                <div>
                                    <span>Duration</span>
                                    <strong>
                                        <?= (int)$nights ?>
                                        night(s)
                                    </strong>
                                </div>

                                <div>
                                    <span>Guests</span>
                                    <strong>
                                        <?= (int)$guests ?>
                                    </strong>
                                </div>

                            </div>

                            <div class="bk-summary-divider"></div>

                            <h3>Price Breakdown</h3>

                            <div class="bk-price-row">

                                <span>
                                    Room rate × <?= (int)$nights ?>
                                    night(s)
                                </span>

                                <strong>
                                    ₱<?= number_format(
                                        $guestReviewed
                                            ? $bookingBreakdown['room_subtotal_cents'] / 100
                                            : $previewRoomCents / 100,
                                        2
                                    ) ?>
                                </strong>

                            </div>

                            <div class="bk-price-row">

                                <span>
                                    Additional guest fee
                                </span>

                                <strong>
                                    ₱<?= number_format(
                                        $guestReviewed
                                            ? $bookingBreakdown['extra_guest_charge_cents'] / 100
                                            : $previewExtraCents / 100,
                                        2
                                    ) ?>
                                </strong>

                            </div>

                            <?php if ($guestReviewed): ?>

                                <div class="bk-price-row">

                                    <span>Optional add-ons</span>

                                    <strong>
                                        ₱<?= number_format(
                                            $bookingBreakdown['addon_subtotal_cents'] / 100,
                                            2
                                        ) ?>
                                    </strong>

                                </div>

                                <div class="bk-summary-divider"></div>

                                <div class="bk-price-row bk-total-row">

                                    <span>Total Booking Amount</span>

                                    <strong>
                                        ₱<?= number_format(
                                            $bookingBreakdown['total_cents'] / 100,
                                            2
                                        ) ?>
                                    </strong>

                                </div>

                                <?php if (
                                    $bookingBreakdown['downpayment_cents'] !== null
                                ): ?>

                                    <div class="bk-payment-breakdown">

                                        <div class="bk-price-row">

                                            <span>
                                                Required Downpayment
                                                (<?= escapeHTML(
                                                    $downpaymentPercentage
                                                ) ?>%)
                                            </span>

                                            <strong>
                                                ₱<?= number_format(
                                                    $bookingBreakdown['downpayment_cents'] / 100,
                                                    2
                                                ) ?>
                                            </strong>

                                        </div>

                                        <div class="bk-price-row">

                                            <span>Remaining Balance</span>

                                            <strong>
                                                ₱<?= number_format(
                                                    $bookingBreakdown['remaining_balance_cents'] / 100,
                                                    2
                                                ) ?>
                                            </strong>

                                        </div>

                                    </div>

                                <?php endif; ?>

                            <?php else: ?>

                                <div class="bk-summary-divider"></div>

                                <?php if ($previewFeeMissing): ?>

                                    <p class="bk-error">
                                        The additional guest fee needs
                                        to be configured.
                                    </p>

                                <?php else: ?>

                                    <div class="bk-price-row bk-total-row">

                                        <span>
                                            Amount Before Add-ons
                                        </span>

                                        <strong>
                                            ₱<?= number_format(
                                                ($previewRoomCents + $previewExtraCents) / 100,
                                                2
                                            ) ?>
                                        </strong>

                                    </div>

                                <?php endif; ?>

                                <div class="bk-live-preview" id="bkLivePreview" hidden>
                                    <div class="bk-price-row"><span>Optional add-ons</span><strong data-preview-addons></strong></div>
                                    <div class="bk-price-row bk-total-row"><span>Estimated total</span><strong data-preview-total></strong></div>
                                    <div class="bk-price-row" data-preview-deposit-row hidden><span>Estimated downpayment</span><strong data-preview-deposit></strong></div>
                                    <p class="bk-small-note">The final amount is confirmed when you review your reservation.</p>
                                    <span class="bk-preview-announcement" role="status" aria-atomic="true"></span>
                                </div>
                                <p class="bk-small-note" id="bkPreviewFallback">The final total, add-ons, and required downpayment will be shown after reviewing your details.</p>

                            <?php endif; ?>

                        </div>

                    </section>

                </aside>

            </div>

        <?php endif; ?>

    </div>

</main>

    <!-- FOOTER -->
        <?php require __DIR__.'/../includes/public_footer.php'; ?>

        <!-- ========================================
            BOOKING FEEDBACK MODAL
        ======================================== -->

        <?php

        $modalTitle = '';
        $modalMessage = '';

        // Determine which server message to display
        if (!empty($error)) {

            $modalTitle = 'Booking Error';
            $modalMessage = $error;

        } elseif (!empty($bookingSaveError)) {

            $modalTitle = 'Reservation Error';
            $modalMessage = $bookingSaveError;

        } elseif (!empty($guestError)) {

            $modalTitle = 'Validation Error';
            $modalMessage = $guestError;

        } elseif (!empty($roomMetadataError)) {

            $modalTitle = 'Room Information';
            $modalMessage = $roomMetadataError;

        }

        ?>

        <dialog
            id="bookingFeedbackModal"
            class="bk-feedback-modal"
            data-auto-open="<?= $modalMessage !== '' ? 'true' : 'false' ?>"
            aria-labelledby="bkModalTitle"
            aria-describedby="bkModalMessage"
        >

            <div class="bk-feedback-content">

                <div class="bk-feedback-icon">
                    !
                </div>

                <h2 id="bkModalTitle">
                    <?= escapeHTML($modalTitle) ?>
                </h2>

                <p id="bkModalMessage">
                    <?= escapeHTML($modalMessage) ?>
                </p>

                <form method="dialog">

                    <button
                        type="submit"
                        class="bk-modal-button"
                    >
                        Okay
                    </button>

                </form>

            </div>

        </dialog>

        <script src="../assets/js/booking_modal.js?v=4" defer></script>
        <script src="../assets/js/navbar.js?v=8" defer></script>
<?php require_once __DIR__ . '/../includes/hotel_terms.php'; renderHotelTermsDialog(!empty($cancellationDays) ? (int)$cancellationDays : 3); ?>
<script src="../assets/js/bv_terms.js?v=1" defer></script>
</body>
</html>
