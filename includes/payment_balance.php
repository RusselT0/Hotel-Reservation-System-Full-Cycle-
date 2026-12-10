<?php

// Stored DECIMAL amounts are converted to integer centavos before subtraction.
function paymentAmountCents($amount): int {
    if (!preg_match('/\A(-?)([0-9]+)(?:\.([0-9]{1,2}))?\z/', (string)$amount, $parts)) {
        throw new RuntimeException('Invalid recorded payment amount.');
    }
    $cents = (int)$parts[2] * 100 + (int)str_pad($parts[3] ?? '', 2, '0');
    return $parts[1] === '-' ? -$cents : $cents;
}

function paymentBalanceCents($total, $verifiedNet): int {
    return max(0, paymentAmountCents($total) - paymentAmountCents($verifiedNet));
}

function paymentDecimal(int $cents): string {
    return ($cents < 0 ? '-' : '') . intdiv(abs($cents),100) . '.' . str_pad((string)(abs($cents)%100),2,'0',STR_PAD_LEFT);
}

// All reservations use classroom credits, including cash and bookings without evidence.
function bookingPaymentSummary(PDO $pdo, int $bookingID): array {
    $stmt=$pdo->prepare('SELECT COALESCE(SUM(CASE WHEN p.deleted_At IS NULL AND ps.counts_As_Paid=1 THEN p.amount*pt.balance_Effect ELSE 0 END),0) AS verified_paid,
        1 AS demo_booking
        FROM payment p JOIN payment_status ps ON ps.payment_Status_ID=p.payment_Status_ID
        JOIN payment_type pt ON pt.payment_Type_ID=p.payment_Type_ID
        WHERE p.booking_ID=?');
    $stmt->execute([$bookingID]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// Evaluate only active payment rows. Pending payments still require review.
function checkinPaymentBlockReason($bookingAmount, array $payments): ?string {
    $net = 0;
    foreach ($payments as $payment) {
        if ($payment['payment_Status_Name'] === 'Pending') {
            return 'Resolve pending payments before check-in.';
        }
        if ((int)$payment['counts_As_Paid'] === 1) {
            $net += paymentAmountCents($payment['amount']) * (int)$payment['balance_Effect'];
        }
    }
    if (paymentAmountCents($bookingAmount) <= 0) return 'The booking amount must be reviewed before check-in.';
    if ($net < paymentAmountCents($bookingAmount)) {
        return 'Settle the outstanding balance before check-in.';
    }
    return null;
}
