<?php
require_once __DIR__ . '/../includes/auth_session.php';
require_once __DIR__ . '/../includes/database.php';
authRequireRoles($pdo, ['Admin'], '../pages/login.php', '../pages/auth_account.php');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) { http_response_code(404); exit; }
$historyID=filter_input(INPUT_GET,'history',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if ($historyID===false || ($historyID!==null && ($_GET['refund']??null)==='1')) { http_response_code(404); exit; }
if (($_GET['refund']??null)==='1') {
    $receiptType='Refund_Receipt';
    $stmt=$pdo->prepare('SELECT rr.receipt_Mime,rr.receipt_Data,b.reservation_Reference,u.first_Name,u.last_Name FROM refund_record rr JOIN payment p USING(payment_ID) JOIN booking b USING(booking_ID) JOIN users u ON u.user_ID=b.user_ID WHERE rr.payment_ID=? AND p.deleted_At IS NULL AND b.deleted_At IS NULL');
    $stmt->execute([$id]);
} elseif ($historyID) {
    $receiptType='Archived_Receipt_H'.$historyID;
    $stmt=$pdo->prepare('SELECT h.receipt_Mime,h.receipt_Data,b.reservation_Reference,u.first_Name,u.last_Name FROM payment_evidence_history h JOIN payment p ON p.payment_ID=h.payment_ID JOIN booking b ON b.booking_ID=p.booking_ID JOIN users u ON u.user_ID=b.user_ID WHERE h.history_ID=? AND h.payment_ID=? AND p.deleted_At IS NULL AND b.deleted_At IS NULL');
    $stmt->execute([$historyID,$id]);
} else {
    $receiptType='Receipt';
    $stmt = $pdo->prepare('SELECT pe.receipt_Mime,pe.receipt_Data,b.reservation_Reference,u.first_Name,u.last_Name,EXISTS(SELECT 1 FROM stay_extension_request er WHERE er.payment_ID=p.payment_ID) AS extension_receipt FROM payment_evidence pe JOIN payment p ON p.payment_ID = pe.payment_ID JOIN booking b ON b.booking_ID = p.booking_ID JOIN users u ON u.user_ID=b.user_ID WHERE pe.payment_ID = ? AND p.deleted_At IS NULL AND b.deleted_At IS NULL');
    $stmt->execute([$id]);
}
$receipt = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$receipt || !in_array($receipt['receipt_Mime'], ['image/jpeg', 'image/png'], true) || !is_string($receipt['receipt_Data']) || $receipt['receipt_Data']==='') { http_response_code(404); exit; }
$ext = $receipt['receipt_Mime'] === 'image/png' ? 'png' : 'jpg';
if (!empty($receipt['extension_receipt'])) $receiptType='Extension_Receipt';
$name = trim(preg_replace('/[^\p{L}\p{N}]+/u', '_', $receipt['first_Name'].' '.$receipt['last_Name']) ?? '', '_');
$name = rtrim(mb_strcut($name, 0, 80, 'UTF-8'), '_') ?: 'Guest';
$reference = substr(preg_replace('/[^A-Za-z0-9-]/', '', $receipt['reservation_Reference']), 0, 35);
$suffix = '_'.$receiptType.'_'.$reference.'_P'.$id.'.'.$ext;
$filename = $name.$suffix;
$asciiName = trim(preg_replace('/[^A-Za-z0-9]+/', '_', $name), '_') ?: 'Guest';
$asciiFilename = $asciiName.$suffix;
$inline = ($_GET['inline']??null)==='1';
if ($inline) {
    $info = @getimagesizefromstring($receipt['receipt_Data']);
    if (!$info || $info['mime']!==$receipt['receipt_Mime']) { http_response_code(404); exit; }
    header("Content-Security-Policy: default-src 'none'; sandbox");
}
header('Content-Type: ' . ($inline ? $receipt['receipt_Mime'] : 'application/octet-stream'));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $asciiFilename . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
header('Content-Length: ' . strlen($receipt['receipt_Data']));
echo $receipt['receipt_Data'];
