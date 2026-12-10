<?php
// CLI only. A synthetic message checks the local transport without touching bookings.
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/hotel_mailer.php';
if (!is_file(__DIR__.'/../vendor/autoload.php')) {
    fwrite(STDERR,"PHPMailer is missing. Run composer install in the project folder.\n");
    exit(1);
}
if (!sendHotelEmail('guest@example.test','Bella Vista - Local email test',"This is a synthetic classroom email.\nNo actual reservation or payment is involved.")) {
    fwrite(STDERR,"Mail submission failed. Check that Mailpit is running on 127.0.0.1:1025.\n");
    exit(1);
}
echo "Message accepted by local SMTP. Open http://127.0.0.1:8025 to verify capture.\n";
