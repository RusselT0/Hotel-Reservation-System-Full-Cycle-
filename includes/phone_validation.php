<?php

// Validates contact-number format; reachability requires separate verification.
function validHotelPhone(string $phone): bool {
    $phone = trim($phone);
    if (strlen($phone)>25 || !preg_match('/\A\+?[0-9]+(?:[ -][0-9]+)*\z/', $phone)) return false;
    $digits = str_replace([' ', '-'], '', $phone);
    if (str_starts_with($digits, '+63')) $digits = '0'.substr($digits, 3);
    if (str_starts_with($digits, '0')) {
        return (bool)preg_match('/\A(?:09[0-9]{9}|02[0-9]{8}|0[3-8][0-9]{8})\z/', $digits);
    }
    return (bool)preg_match('/\A\+[1-9][0-9]{7,14}\z/', $digits);
}
