<?php

// Classroom evidence documents a fictional transaction. The ledger amount is the calculated simulated credit.
const RECEIPT_MAX_BYTES = 524288;
const PAYMENT_REFERENCE_MAX_LENGTH = 40;

function normalizedPaymentReference(string $reference): string {
    if (strlen($reference) > PAYMENT_REFERENCE_MAX_LENGTH || !preg_match('/\A[A-Za-z0-9 -]+\z/', $reference)) {
        throw new RuntimeException('Enter a transaction reference of up to 40 characters using letters, numbers, spaces or hyphens.');
    }
    $normalized = strtoupper(str_replace([' ', '-'], '', trim($reference)));
    if (!preg_match('/\A[A-Z0-9]{6,40}\z/', $normalized)) {
        throw new RuntimeException('Enter a valid transaction reference containing at least six letters or digits.');
    }
    return $normalized;
}

// All digital payment writers acquire this shared lock before claiming a reference.
function lockDigitalPaymentReferences(PDO $pdo): void {
    $pdo->query("SELECT payment_Method_ID FROM payment_method WHERE payment_Method_Name IN ('GCash','Bank Transfer') ORDER BY payment_Method_ID FOR UPDATE")->fetchAll();
}

function requireUnusedPaymentReference(PDO $pdo, string $reference, ?int $exceptPaymentID=null): void {
    $stmt=$pdo->prepare("SELECT p.payment_ID FROM payment p WHERE p.reference_No IS NOT NULL AND UPPER(REPLACE(REPLACE(TRIM(p.reference_No),' ',''),'-',''))=? AND (? IS NULL OR p.payment_ID<>?) LIMIT 1 FOR UPDATE");
    $stmt->execute([$reference,$exceptPaymentID,$exceptPaymentID]);
    if ($stmt->fetchColumn()) throw new RuntimeException('This transaction reference is already recorded. Contact staff if it needs review.');
}

function validatePaymentReceipt(array $file): array {
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Upload a payment receipt screenshot.');
    }
    $path = $file['tmp_name'];
    $size = filesize($path);
    if ($size === false || $size < 1 || $size > RECEIPT_MAX_BYTES) {
        throw new RuntimeException('Receipt must be no larger than 512 KB.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    $info = @getimagesize($path);
    if (!in_array($mime, ['image/jpeg', 'image/png'], true) || !$info || $info['mime'] !== $mime || $info[0] < 1 || $info[1] < 1 || $info[0] > 6000 || $info[1] > 6000) {
        throw new RuntimeException('Upload a valid JPG or PNG screenshot (maximum 6000 pixels per side).');
    }
    $bytes = file_get_contents($path);
    if ($bytes === false || strlen($bytes) !== $size) throw new RuntimeException('Unable to read receipt screenshot.');
    return ['mime' => $mime, 'bytes' => $bytes];
}
