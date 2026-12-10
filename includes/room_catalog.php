
<?php

$catalogRooms = [];
$roomCatalogError = '';

require_once __DIR__.'/room_type_image.php';

try {

    require_once __DIR__ . '/database.php';

    // ========================================
    // RETRIEVE ROOM TYPES
    // ========================================

    $stmt = $pdo->query("
        SELECT
            room_Type_ID,
            room_Type,
            base_Price,
            included_Guests,
            max_Guests,
            extra_Person_Fee, image_Path
        FROM room_type
        WHERE deleted_At IS NULL
        ORDER BY room_Type_ID
    ");

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $roomType) {

        $id = (int)$roomType['room_Type_ID'];

        $roomType['image'] =
            roomTypeImagePath($roomType['image_Path']);

        $roomType['features'] = [];
        $roomType['beds'] = [];
        $roomType['floors'] = [];
        $roomType['floor_label'] = '';

        $catalogRooms[$id] = $roomType;

    }

    // ========================================
    // RETRIEVE FLOOR LOCATIONS FOR EACH ROOM TYPE (not date availability)
    // ========================================

    $stmt = $pdo->query("SELECT DISTINCT r.room_Type_ID,f.floor_Number FROM room r
        JOIN floor f ON f.floor_ID=r.floor_ID AND f.deleted_At IS NULL
        WHERE r.deleted_At IS NULL ORDER BY r.room_Type_ID,f.floor_Number");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $location) {
        $id = (int)$location['room_Type_ID'];
        if (isset($catalogRooms[$id])) $catalogRooms[$id]['floors'][] = (int)$location['floor_Number'];
    }
    foreach ($catalogRooms as &$type) {
        if ($type['floors']) $type['floor_label'] = (count($type['floors'])===1 ? 'Floor ' : 'Floors ').implode(', ',$type['floors']);
    }
    unset($type);

    // ========================================
    // RETRIEVE ROOM FEATURES
    // ========================================

    $stmt = $pdo->query("
        SELECT
            rtf.room_Type_ID,
            f.feature_Name
        FROM room_type_feature rtf

        JOIN feature f
            ON rtf.feature_ID = f.feature_ID

        WHERE rtf.deleted_At IS NULL
        AND f.deleted_At IS NULL

        ORDER BY f.feature_ID
    ");

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $feature) {

        $id = (int)$feature['room_Type_ID'];

        if (isset($catalogRooms[$id])) {

            $catalogRooms[$id]['features'][] =
                $feature['feature_Name'];

        }

    }

    // ========================================
    // RETRIEVE BED CONFIGURATIONS
    // ========================================

    $stmt = $pdo->query("
        SELECT
            rtb.room_Type_ID,
            bt.bed_Type_Name,
            rtb.num_Beds
        FROM room_type_bed_type rtb

        JOIN bed_type bt
            ON rtb.bed_Type_ID = bt.bed_Type_ID

        WHERE rtb.deleted_At IS NULL
        AND bt.deleted_At IS NULL

        ORDER BY bt.bed_Type_ID
    ");

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $bed) {

        $id = (int)$bed['room_Type_ID'];

        if (isset($catalogRooms[$id])) {

            $catalogRooms[$id]['beds'][] = [
                'type' => $bed['bed_Type_Name'],
                'quantity' => (int)$bed['num_Beds']
            ];

        }

    }

} catch (Throwable $e) {

    error_log('Room catalog error: ' . $e->getMessage());

    $catalogRooms = [];

    $roomCatalogError =
        'Unable to retrieve room information. Please try again later.';

}

// Safely display database values
function catalogEscape($value): string {

    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );

}
