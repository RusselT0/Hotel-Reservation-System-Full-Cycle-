<?php

// Active methods supported by the existing reservation payment workflow.
function reservationPaymentMethods(PDO $pdo): array {
    return $pdo->query("SELECT payment_Method_ID, payment_Method_Name
        FROM payment_method
        WHERE is_Active = 1 AND payment_Method_Name IN ('GCash', 'Bank Transfer', 'Cash')
        ORDER BY CASE payment_Method_Name WHEN 'GCash' THEN 1 WHEN 'Bank Transfer' THEN 2 ELSE 3 END")
        ->fetchAll(PDO::FETCH_ASSOC);
}

function isOnlineReservationPayment(string $method): bool {
    return in_array($method, ['GCash', 'Bank Transfer'], true);
}
