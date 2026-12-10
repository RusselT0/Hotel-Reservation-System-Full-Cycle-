<?php
// CLI-only migration; back up the database and pause booking submissions first.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/database.php';

try {
    $column = $pdo->query("SHOW COLUMNS FROM booking LIKE 'reservation_Reference'")->fetch();
    if (!$column) {
        $pdo->exec('ALTER TABLE booking ADD reservation_Reference VARCHAR(35) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER required_Downpayment, ADD UNIQUE KEY uq_booking_reference (reservation_Reference)');
    }
    // MariaDB 10.4 lacks RANDOM_BYTES(); generate references using PHP's CSPRNG.
    $pdo->beginTransaction();
    $ids = $pdo->query('SELECT booking_ID FROM booking WHERE reservation_Reference IS NULL ORDER BY booking_ID FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN);
    $update = $pdo->prepare('UPDATE booking SET reservation_Reference = ? WHERE booking_ID = ? AND reservation_Reference IS NULL');
    foreach ($ids as $id) {
        $update->execute(['BR-' . strtoupper(bin2hex(random_bytes(16))), $id]);
        if ($update->rowCount() !== 1) throw new RuntimeException('Reference backfill changed unexpectedly.');
    }
    $pdo->commit();
    $pdo->exec('ALTER TABLE booking MODIFY reservation_Reference VARCHAR(35) CHARACTER SET ascii COLLATE ascii_bin NOT NULL');
    echo 'Reservation reference migration complete. Backfilled: ' . count($ids) . PHP_EOL;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, 'Migration incomplete. Inspect schema and retry after resolving the error.' . PHP_EOL);
    exit(1);
}
