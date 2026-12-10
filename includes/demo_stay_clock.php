<?php

// Local classroom feature, scoped to a single selected reservation.
function demoStayClockAvailable(): bool {
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
}

function parseDemoStayClock(string $input): ?string {
    $tz = new DateTimeZone('Asia/Manila');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $input, $tz);
    if (!$date || $date->format('Y-m-d\TH:i') !== $input || $date->format('Y') < '2000' || $date->format('Y') > '2099') return null;
    return $date->format('Y-m-d H:i:s');
}

function bookingDemoStayClock(int $bookingID, bool $isDemo): ?string {
    if (!$isDemo || !demoStayClockAvailable()) return null;
    $clock = $_SESSION['demo_stay_clock'] ?? null;
    if (!is_array($clock) || ($clock['booking_id'] ?? null) !== $bookingID) return null;
    return is_string($clock['time'] ?? null) ? $clock['time'] : null;
}
