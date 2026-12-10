<?php

require_once __DIR__ . '/../includes/auth_session.php';

require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/payment_methods.php';
require_once __DIR__ . '/../includes/payment_evidence.php';
require_once __DIR__ . '/../includes/reservation_access.php';

// ========================================
// 1. ALLOW POST REQUESTS ONLY
// ========================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

// ========================================
// 2. VERIFY BOOKING SESSION
// ========================================

$booking = $_SESSION['booking_success'] ?? null;

if (
    !is_array($booking) ||
    empty($booking['booking_id'])
) {
    http_response_code(403);
    exit('Booking session not found.');
}

// ========================================
// 3. VERIFY FORM SECURITY TOKEN
// ========================================

$sessionToken = $_SESSION['payment_token'] ?? null;
$postedToken = $_POST['payment_token'] ?? null;

if (
    !is_string($sessionToken) ||
    !is_string($postedToken) ||
    !hash_equals($sessionToken, $postedToken)
) {
    http_response_code(403);
    exit('Invalid payment submission token.');
}

// ========================================
// 4. READ AND VALIDATE FORM INPUTS
// ========================================

$bookingID = (int)$booking['booking_id'];
if (filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT) !== $bookingID) {
    $_SESSION['payment_error'] = 'The selected reservation changed. Review the reservation and try again.';
    header('Location: ../pages/booking_created.php', true, 303);
    exit;
}

$paymentMethodID = filter_var(
    $_POST['payment_method_id'] ?? null,
    FILTER_VALIDATE_INT
);

$referenceInput = $_POST['reference_no'] ?? '';

$referenceNo = is_string($referenceInput)
    ? trim($referenceInput)
    : '';

if (
    !$paymentMethodID ||
    !is_string($referenceInput)
) {
    $_SESSION['payment_error'] =
        'Please select a valid payment method and ' .
        'enter a valid transaction reference.';

    header('Location: ../pages/booking_created.php', true, 303);
    exit;
}

try {

    if (($_POST['demo_acknowledged'] ?? '') !== '1') {
        throw new RuntimeException('Confirm that the receipt is for a classroom simulated payment.');
    }
    $normalizedReference = normalizedPaymentReference($referenceInput);
    $receipt = validatePaymentReceipt($_FILES['receipt'] ?? []);

    // ========================================
    // 5. BEGIN DATABASE TRANSACTION
    // ========================================

    $pdo->beginTransaction();

    // Serialize hold confirmation with booking, cancellation and room changes.
    $roomLock = $pdo->prepare('SELECT r.room_ID FROM booking_room br JOIN room r USING(room_ID)
        WHERE br.booking_ID=? AND br.deleted_At IS NULL ORDER BY r.room_ID FOR UPDATE');
    $roomLock->execute([$bookingID]);
    if (!$roomLock->fetchAll(PDO::FETCH_COLUMN)) {
        throw new RuntimeException('Reservation rooms are unavailable.');
    }

    // ========================================
    // 6. LOCK AND RETRIEVE BOOKING
    // ========================================

    $stmt = $pdo->prepare("
        SELECT
            b.booking_ID,
            b.user_ID,
            b.required_Downpayment,
            b.hold_Expires_At,
            bs.booking_Status_Name,
            (
                b.hold_Expires_At IS NOT NULL
                AND b.hold_Expires_At > NOW()
            ) AS hold_active

        FROM Booking b

        JOIN Booking_Status bs
            ON b.booking_Status_ID = bs.booking_Status_ID

        WHERE b.booking_ID = ?
          AND b.deleted_At IS NULL

        FOR UPDATE
    ");

    $stmt->execute([$bookingID]);

    $currentBooking = $stmt->fetch(
        PDO::FETCH_ASSOC
    );

    if (!$currentBooking) {
        throw new RuntimeException(
            'Booking was not found.'
        );
    }
    $currentUser = authCurrentUser($pdo);
    if ((!empty($booking['requires_account']) && !$currentUser) || ($currentUser && ($currentUser['role'] !== 'Guest' || $currentUser['user_id'] !== (int)$currentBooking['user_ID'])) || (!$currentUser && !recoveredReservationAccessValid($pdo,$bookingID,$booking,true))) throw new RuntimeException('This reservation is not associated with your account or access has expired.');

    // ========================================
    // 7. VALIDATE BOOKING STATUS AND HOLD
    // ========================================

    if (
        $currentBooking['booking_Status_Name']
        !== 'Pending Payment'
    ) {
        throw new RuntimeException(
            'Payment details can no longer be submitted ' .
            'for this reservation.'
        );
    }

    if ((int)$currentBooking['hold_active'] !== 1) {
        throw new RuntimeException(
            'Your payment hold has expired.'
        );
    }

    if (
        (float)$currentBooking['required_Downpayment'] <= 0
    ) {
        throw new RuntimeException(
            'Invalid required downpayment.'
        );
    }

    // ========================================
    // 8. VALIDATE SELECTED PAYMENT METHOD
    // ========================================

    $methodStmt = $pdo->prepare("
        SELECT payment_Method_Name
        FROM Payment_Method

        WHERE payment_Method_ID = ?
          AND is_Active = 1
    ");

    $methodStmt->execute([$paymentMethodID]);

    $methodName = $methodStmt->fetchColumn();
    if (!is_string($methodName) || !isOnlineReservationPayment($methodName)) {
        throw new RuntimeException(
            'Invalid payment method.'
        );
    }

    // ========================================
    // 9. GET PAYMENT STATUS: PENDING
    // ========================================

    $paymentStatusID = $pdo->query("
        SELECT payment_Status_ID
        FROM Payment_Status

        WHERE payment_Status_Name = 'Pending'
          AND counts_As_Paid = 0
          AND is_Active = 1

        LIMIT 1
    ")->fetchColumn();

    // ========================================
    // 10. GET PAYMENT TYPE: DOWNPAYMENT
    // ========================================

    $paymentTypeID = $pdo->query("
        SELECT payment_Type_ID
        FROM Payment_Type

        WHERE payment_Type_Name = 'Downpayment'
          AND is_Active = 1

        LIMIT 1
    ")->fetchColumn();

    // ========================================
    // 11. GET BOOKING STATUS: PENDING APPROVAL
    // ========================================

    $approvalStatusID = $pdo->query("
        SELECT booking_Status_ID
        FROM Booking_Status

        WHERE booking_Status_Name = 'Pending Approval'
          AND blocks_Availability = 1
          AND requires_Hold_Expiry_Check = 0
          AND is_Active = 1

        LIMIT 1
    ")->fetchColumn();

    if (
        !$paymentStatusID ||
        !$paymentTypeID ||
        !$approvalStatusID
    ) {
        throw new RuntimeException(
            'Required payment statuses are not configured.'
        );
    }

    // ========================================
    // 12. PREVENT DUPLICATE DOWNPAYMENTS
    // ========================================

    $duplicateStmt = $pdo->prepare("
        SELECT p.payment_ID

        FROM Payment p

        JOIN Payment_Type pt
            ON p.payment_Type_ID = pt.payment_Type_ID
        JOIN payment_status ps ON ps.payment_Status_ID = p.payment_Status_ID
        LEFT JOIN payment_evidence pe ON pe.payment_ID = p.payment_ID

        WHERE p.booking_ID = ?
          AND p.deleted_At IS NULL
          AND NOT (pt.payment_Type_Name = 'Downpayment' AND ps.payment_Status_Name = 'Failed' AND ps.counts_As_Paid=0 AND COALESCE(pe.is_Demo,0)=1)

        LIMIT 1
    ");

    $duplicateStmt->execute([$bookingID]);

    if ($duplicateStmt->fetch()) {
        throw new RuntimeException(
            'A downpayment submission already exists ' .
            'for this reservation.'
        );
    }

    // ========================================
    // 13. INSERT PAYMENT RECORD
    // ========================================

    // A reference is globally reserved to its original payment, even after failure.
    lockDigitalPaymentReferences($pdo);
    $existing = $pdo->prepare("SELECT p.payment_ID,p.booking_ID,p.payment_Method_ID,p.amount,p.deleted_At,
        ps.payment_Status_Name,ps.counts_As_Paid,pt.payment_Type_Name,pe.is_Demo
        FROM payment_evidence pe JOIN payment p ON p.payment_ID=pe.payment_ID
        JOIN payment_status ps ON ps.payment_Status_ID=p.payment_Status_ID
        JOIN payment_type pt ON pt.payment_Type_ID=p.payment_Type_ID
        WHERE pe.normalized_Reference=? FOR UPDATE");
    $existing->execute([$normalizedReference]);
    $prior=$existing->fetch(PDO::FETCH_ASSOC);
    requireUnusedPaymentReference($pdo,$normalizedReference,$prior ? (int)$prior['payment_ID'] : null);
    if ($prior) {
        if ((int)$prior['booking_ID'] !== $bookingID || $prior['deleted_At'] !== null || $prior['payment_Status_Name'] !== 'Failed' || (int)$prior['counts_As_Paid'] !== 0 || $prior['payment_Type_Name'] !== 'Downpayment' || (int)$prior['is_Demo'] !== 1 || (int)$prior['payment_Method_ID'] !== $paymentMethodID || $prior['amount'] !== $currentBooking['required_Downpayment']) {
            throw new RuntimeException('This reference cannot be reused. Only a failed payment for this reservation and original payment method can be corrected.');
        }
        $paymentID=(int)$prior['payment_ID'];
        $archive=$pdo->prepare('INSERT INTO payment_evidence_history (payment_ID,receipt_Mime,receipt_Data,submitted_At,rejected_By) SELECT pe.payment_ID,pe.receipt_Mime,pe.receipt_Data,pe.submitted_At,p.processed_By FROM payment_evidence pe JOIN payment p ON p.payment_ID=pe.payment_ID WHERE pe.payment_ID=?');
        $archive->execute([$paymentID]);
        if ($archive->rowCount()!==1) throw new RuntimeException('Unable to preserve the previous receipt.');
        $evidence=$pdo->prepare('UPDATE payment_evidence SET receipt_Mime=?,receipt_Data=?,submitted_At=NOW() WHERE payment_ID=?');
        $evidence->bindValue(1,$receipt['mime']);
        $evidence->bindValue(2,$receipt['bytes'],PDO::PARAM_LOB);
        $evidence->bindValue(3,$paymentID,PDO::PARAM_INT);
        $evidence->execute();
        $retry=$pdo->prepare('UPDATE payment SET payment_Status_ID=?,processed_By=NULL,payment_Date=NULL WHERE payment_ID=?');
        $retry->execute([$paymentStatusID,$paymentID]);
    } else {
    $paymentInsert = $pdo->prepare("
        INSERT INTO Payment (
            booking_ID,
            payment_Method_ID,
            processed_By,
            payment_Status_ID,
            payment_Type_ID,
            amount,
            reference_No,
            payment_Date
        )
        VALUES (?, ?, NULL, ?, ?, ?, ?, NULL)
    ");

    $paymentInsert->execute([
        $bookingID,
        $paymentMethodID,
        $paymentStatusID,
        $paymentTypeID,
        $currentBooking['required_Downpayment'],
        $referenceNo
    ]);

    $paymentID = (int)$pdo->lastInsertId();
    $evidence = $pdo->prepare('INSERT INTO payment_evidence (payment_ID, normalized_Reference, is_Demo, receipt_Mime, receipt_Data) VALUES (?, ?, 1, ?, ?)');
    $evidence->bindValue(1, $paymentID, PDO::PARAM_INT);
    $evidence->bindValue(2, $normalizedReference);
    $evidence->bindValue(3, $receipt['mime']);
    $evidence->bindValue(4, $receipt['bytes'], PDO::PARAM_LOB);
    $evidence->execute();
    }

    // ========================================
    // 14. UPDATE BOOKING STATUS
    // ========================================

    $updateBooking = $pdo->prepare("
        UPDATE Booking
        SET booking_Status_ID = ?
        WHERE booking_ID = ?
          AND hold_Expires_At > NOW()
    ");

    $updateBooking->execute([
        $approvalStatusID,
        $bookingID
    ]);
    if ($updateBooking->rowCount() !== 1) {
        throw new RuntimeException('Your payment hold has expired.');
    }

    // ========================================
    // 15. RECORD PAYMENT SUBMISSION IN LOG
    // ========================================

    $logInsert = $pdo->prepare("
        INSERT INTO Booking_Log (
            booking_ID,
            user_ID,
            booking_Status_ID,
            action_Type,
            remarks
        )
        VALUES (?, ?, ?, ?, ?)
    ");

    $logInsert->execute([
        $bookingID,
        (int)$currentBooking['user_ID'],
        $approvalStatusID,
        $prior ? 'Downpayment Resubmitted' : 'Downpayment Submitted',
        $prior ? 'Corrected receipt for existing failed payment submitted; previous receipt archived.' : 'Simulated downpayment and classroom receipt submitted; awaiting verification.'
    ]);

    // ========================================
    // 16. SAVE ALL DATABASE CHANGES
    // ========================================

    $pdo->commit();

    // Invalidate the submission token
    unset($_SESSION['payment_token']);

    $_SESSION['payment_message'] =
        'Payment details submitted successfully. ' .
        'Your reservation is awaiting admin verification.';
    require_once __DIR__.'/../includes/reservation_mailer.php';
    if (!notifyReservation($pdo,$bookingID,'submitted')) $_SESSION['payment_message'].=' Email notification unavailable; your submitted details are saved.';

    header('Location: ../pages/booking_created.php', true, 303);
    exit;

} catch (Throwable $e) {

    // ========================================
    // 17. ROLLBACK IF AN ERROR OCCURS
    // ========================================

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Payment submission error: ' . $e->getMessage()
    );

    $_SESSION['payment_error'] =
        $e instanceof PDOException && $e->getCode() === '23000'
            ? 'This payment reference has already been submitted or the reservation changed. Contact staff for assistance.'
            : ($e instanceof RuntimeException && !($e instanceof PDOException)
            ? $e->getMessage()
            : 'Unable to save payment details. ' .
              'Please check your reference and try again.');

    header('Location: ../pages/booking_created.php', true, 303);
    exit;
}
