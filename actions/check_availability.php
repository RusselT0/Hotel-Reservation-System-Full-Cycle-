<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../includes/room_availability.php';
require_once __DIR__ . '/../includes/online_booking_dates.php';
require_once __DIR__ . '/../includes/room_type_image.php';

date_default_timezone_set('Asia/Manila');

// Function for returning JSON responses
function sendResponse(int $statusCode, array $data): void
{
    http_response_code($statusCode);

    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(405, [
        'success' => false,
        'message' => 'Invalid request method.'
    ]);
}

// Retrieve form values
$checkin  = $_POST['checkin'] ?? '';
$checkout = $_POST['checkout'] ?? '';
$facility = $_POST['facility'] ?? '';
$guests   = $_POST['guests'] ?? '';
$includeOtherTypes = ($_POST['include_other_types'] ?? '') === '1';

// Check whether values are valid strings
foreach ([$checkin, $checkout, $facility, $guests] as $value) {
    if (!is_string($value) || trim($value) === '') {
        sendResponse(400, [
            'success' => false,
            'message' => 'Please complete all fields.'
        ]);
    }
}

// Validate room type ID and number of guests
if (!ctype_digit($facility) || (int)$facility < 1) {
    sendResponse(400, [
        'success' => false,
        'message' => 'Invalid room/facility type.'
    ]);
}

$guestCount = filter_var(
    $guests,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($guestCount === false) {
    sendResponse(400, [
        'success' => false,
        'message' => 'Enter a valid number of guests.'
    ]);
}

// Validate dates using Philippine time
$timezone = new DateTimeZone('Asia/Manila');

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
    $checkoutDate->format('Y-m-d') !== $checkout
) {
    sendResponse(400, [
        'success' => false,
        'message' => 'Invalid check-in or checkout date.'
    ]);
}

if ($checkinDate < earliestOnlineCheckin()) {
    sendResponse(400, [
        'success' => false,
        'message' => 'Online check-in dates must be tomorrow or later. For same-day stays, contact reception.'
    ]);
}

if ($checkoutDate <= $checkinDate) {
    sendResponse(400, [
        'success' => false,
        'message' => 'Checkout must be after check-in.'
    ]);
}

// Connect to MySQL
try {

    require_once __DIR__ . '/../includes/database.php';

    // Get hotel check-in and checkout times
    $settings = $pdo->query(
        "SELECT setting_Key, setting_Value
         FROM Hotel_Setting
         WHERE setting_Key IN ('checkin_time', 'checkout_time')"
    )->fetchAll(PDO::FETCH_KEY_PAIR);

    if (
        empty($settings['checkin_time']) ||
        empty($settings['checkout_time'])
    ) {
        throw new RuntimeException('Hotel schedule is not configured.');
    }

    $requestedCheckin =
        $checkin . ' ' . $settings['checkin_time'];

    $requestedCheckout =
        $checkout . ' ' . $settings['checkout_time'];

    // STEP A: Retrieve selected room type
    $stmt = $pdo->prepare(
        "SELECT
            room_Type_ID,
            room_Type,
            base_Price,
            included_Guests,
            max_Guests,
            extra_Person_Fee, image_Path
        FROM Room_Type
        WHERE room_Type_ID = :type_id
        AND deleted_At IS NULL"
    );

    $stmt->execute([
        'type_id' => (int)$facility
    ]);

    $roomType = $stmt->fetch();

    if (!$roomType) {
        sendResponse(404, [
            'success' => false,
            'message' => 'Room type not found.'
        ]);
    }

    // STEP B: Check maximum guest capacity
    if ($guestCount > (int)$roomType['max_Guests']) {
        sendResponse(400, [
            'success' => false,
            'message' => 'Maximum capacity for ' .
                $roomType['room_Type'] . ' is ' .
                $roomType['max_Guests'] . ' guests.'
        ]);
    }

    // STEP C: Find rooms without overlapping bookings
    $sql = "
        SELECT
            r.room_ID,
            r.room_Code,
            r.room_Type_ID,
            f.floor_Number

        FROM Room r

        INNER JOIN Room_Type rt
            ON rt.room_Type_ID = r.room_Type_ID
            AND rt.deleted_At IS NULL

        INNER JOIN Room_Status rs
            ON r.room_Status_ID = rs.room_Status_ID

        LEFT JOIN floor f
            ON f.floor_ID = r.floor_ID
            AND f.deleted_At IS NULL

        WHERE r.deleted_At IS NULL
        AND rt.max_Guests >= :guests
        " . ($includeOtherTypes ? '' : 'AND r.room_Type_ID = :type_id') . "

        AND " . roomBookableInAdvanceSql() . "

        AND NOT EXISTS (
            SELECT 1

            FROM Booking_Room br

            INNER JOIN Booking b
                ON br.booking_ID = b.booking_ID

            INNER JOIN Booking_Status bs
                ON b.booking_Status_ID = bs.booking_Status_ID

            WHERE br.room_ID = r.room_ID

            AND " . roomBlockingReservationSql() . "

            AND b.checkin_Date < :checkout_date

            AND " . roomBlockingCheckoutSql() . " > :checkin_date
        )

        ORDER BY r.room_Code ASC
    ";

    $roomParameters = [
        'guests' => $guestCount,
        'checkin_date' => $requestedCheckin,
        'checkout_date' => $requestedCheckout
    ];
    if (!$includeOtherTypes) {
        $roomParameters['type_id'] = (int)$facility;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($roomParameters);
    $roomsByType = [];
    foreach ($stmt->fetchAll() as $room) {
        $typeId = (int)$room['room_Type_ID'];
        unset($room['room_Type_ID']);
        $room['floor_Number'] = $room['floor_Number'] === null
            ? null
            : (int)$room['floor_Number'];
        $roomsByType[$typeId][] = $room;
    }

    $roomTypes = [$roomType];
    if ($includeOtherTypes) {
        $stmt = $pdo->prepare(
            "SELECT room_Type_ID, room_Type, base_Price, included_Guests,
                    max_Guests, extra_Person_Fee, image_Path
             FROM Room_Type
             WHERE deleted_At IS NULL AND max_Guests >= :guests
             ORDER BY room_Type_ID"
        );
        $stmt->execute(['guests' => $guestCount]);
        $roomTypes = $stmt->fetchAll();
    }

    $featureQuery = $pdo->prepare(
        "SELECT f.feature_Name
         FROM room_type_feature rtf
         INNER JOIN feature f ON rtf.feature_ID = f.feature_ID
         WHERE rtf.room_Type_ID = :type_id
         AND rtf.deleted_At IS NULL
         AND f.deleted_At IS NULL
         ORDER BY f.feature_ID"
    );
    $bedQuery = $pdo->prepare(
        "SELECT bt.bed_Type_Name, rtb.num_Beds
         FROM room_type_bed_type rtb
         INNER JOIN bed_type bt ON rtb.bed_Type_ID = bt.bed_Type_ID
         WHERE rtb.room_Type_ID = :type_id
         AND rtb.deleted_At IS NULL
         AND bt.deleted_At IS NULL
         ORDER BY bt.bed_Type_ID"
    );
    $groups = [];
    foreach ($roomTypes as $type) {
        $typeId = (int)$type['room_Type_ID'];
        $availableRooms = $roomsByType[$typeId] ?? [];
        if ($includeOtherTypes && !$availableRooms) {
            continue;
        }

        $featureQuery->execute(['type_id' => $typeId]);
        $features = $featureQuery->fetchAll(PDO::FETCH_COLUMN);
        $bedQuery->execute(['type_id' => $typeId]);
        $beds = [];
        foreach ($bedQuery->fetchAll(PDO::FETCH_ASSOC) as $bed) {
            $beds[] = [
                'type' => $bed['bed_Type_Name'],
                'quantity' => (int)$bed['num_Beds']
            ];
        }

        $groups[] = [
            'room_type' => $type['room_Type'],
            'room_type_id' => $typeId,
            'image_path' => roomTypeImagePath($type['image_Path']),
            'nightly_rate' => $type['base_Price'],
            'included_guests' => (int)$type['included_Guests'],
            'max_guests' => (int)$type['max_Guests'],
            'extra_person_fee' => $type['extra_Person_Fee'],
            'available_count' => count($availableRooms),
            'rooms' => $availableRooms,
            'features' => $features,
            'beds' => $beds
        ];
    }

    $search = [
        'success' => true,
        'checkin' => $checkin,
        'checkout' => $checkout,
        'guests' => $guestCount
    ];
    sendResponse(200, $search + ($includeOtherTypes ? ['room_types' => $groups] : $groups[0]));

} catch (Throwable $e) {

    error_log($e->getMessage());

    sendResponse(500, [
        'success' => false,
        'message' => 'Unable to check availability right now.'
    ]);
}
