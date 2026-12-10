<?php

// Shared navigation data for the sidebar, overview cards and module tabs.
$adminModules = [
    ['id'=>'reservations','label'=>'Reservations','href'=>'reservations.php','description'=>'Review reservations, payments and guest arrivals/departures.','children'=>[
        ['id'=>'reservations','label'=>'Reservation records','href'=>'reservations.php'],
        ['id'=>'walkin','label'=>'Walk-in reservation','href'=>'walkin.php'],
    ]],
    ['id'=>'rooms','label'=>'Rooms & Facilities','href'=>'rooms.php','description'=>'Monitor availability and manage physical inventory.','children'=>[
        ['id'=>'rooms','label'=>'Availability monitor','href'=>'rooms.php'],
        ['id'=>'room_inventory','label'=>'Room inventory','href'=>'room_inventory.php'],
        ['id'=>'room_types','label'=>'Room types','href'=>'room_types.php'],
        ['id'=>'addons','label'=>'Add-ons','href'=>'addons.php'],
        ['id'=>'floors','label'=>'Floors','href'=>'floors.php'],
        ['id'=>'amenities','label'=>'Amenities','href'=>'amenities.php'],
        ['id'=>'bed_types','label'=>'Bed types','href'=>'bed_types.php'],
    ]],
    ['id'=>'housekeeping','label'=>'Housekeeping','description'=>'Assign cleaning tasks, inspect rooms and review previous attempts.','children'=>[
        ['id'=>'housekeeping','label'=>'Cleaning queue','href'=>'housekeeping.php'],
        ['id'=>'housekeeping_history','label'=>'Cleaning history','href'=>'housekeeping_history.php'],
    ]],
    ['id'=>'users','label'=>'Users','description'=>'Manage account access for hotel guests and staff.','children'=>[
        ['id'=>'user_management','label'=>'Account management','href'=>'users.php'],
        ['id'=>'guest_activation','label'=>'Guest activation','href'=>'guest_activation.php'],
        ['id'=>'guest_password_recovery','label'=>'Password recovery','href'=>'guest_activation.php?mode=reset'],
    ]],
    ['id'=>'reports','label'=>'Reports','href'=>'reports.php','description'=>'Review booking activity, room occupancy, payments and refunds.'],
];

function adminModuleContains(array $module,string $section): bool {
    if ($module['id']===$section) return true;
    foreach ($module['children']??[] as $child) if ($child['id']===$section) return true;
    return false;
}
