# Bella Vista Hotel Reservation System

A PHP and MariaDB course project for reservations, classroom payment and refund simulations, housekeeping, and reporting.

## Run locally

1. Put this folder under XAMPP's htdocs, then start Apache and MySQL.
2. Run composer install from the project root with PHP 8.2 or newer. Enable PHP cURL for reCAPTCHA and Zip for Excel exports.
3. Create hotel_reservation_system in phpMyAdmin. Import a clean Bella Vista SQL export with the schema, reference data and demo inventory, then check your local database settings in includes/database.php. Obtain a demo Admin account from whoever supplied the database. The CLI utility tools/reset_admin_password.php resets an existing single active Admin account.
4. Copy includes/recaptcha_local.example.php to includes/recaptcha_local.php. Set your own reCAPTCHA v2 checkbox site key and secret key and a hostname that matches the local URL, such as localhost. The local file is ignored by Git. Leave the tracked example blank. Forms that require reCAPTCHA need valid local keys.
5. Start Mailpit with SMTP on 127.0.0.1:1025 and the inbox on http://localhost:8025/. Open the app at http://localhost/Hotel_Reservation_System/, using your actual folder name.

Keep local keys, populated SQL dumps, private images and payment evidence out of shared copies. Supply an approved demo QR at assets/images/gcash_qr.jpg for QR demonstrations. Credit the original contributors when sharing a separate snapshot.
