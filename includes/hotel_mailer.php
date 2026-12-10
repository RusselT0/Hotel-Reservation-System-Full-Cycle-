<?php

use PHPMailer\PHPMailer\PHPMailer;

// Render the existing message content consistently across all notification types.
function hotelEmailHtml(string $subject, string $body): string {
    $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $title = $escape(preg_replace('/ - Bella Vista Hotel$/', '', $subject));
    $content = '';
    foreach (preg_split('/\R/u', $body) as $line) {
        if (trim($line) === '' || $line === 'Bella Vista Hotel & Events Place') continue;
        $safe = $escape($line);
        if (preg_match('/\A(?:[a-f0-9]{32,64}|[0-9]{6,10})\z/i', $line)) {
            $content .= '<div style="margin:12px 0 20px;padding:18px;background:#f2efe7;border:1px solid #a18c64;border-radius:8px;text-align:center;font-family:Consolas,monospace;font-size:18px;font-weight:bold;overflow-wrap:anywhere;word-break:break-all;">'.$safe.'</div>';
        } elseif (str_starts_with($line, 'Classroom simulation:')) {
            $content .= '<p style="margin:20px 0;padding:14px;background:#fff1d5;border-left:4px solid #795f2d;font-size:14px;color:#624a20;">'.$safe.'</p>';
        } elseif (preg_match('/\A([A-Za-z][A-Za-z -]{1,45}): (.+)\z/u', $line, $parts)) {
            $content .= '<div style="padding:10px 12px;border-bottom:1px solid #e4e6df;background:#f7f7f2;"><div style="font-size:13px;color:#525c50;">'.$escape($parts[1]).'</div><div style="font-weight:bold;overflow-wrap:anywhere;word-break:break-word;">'.$escape($parts[2]).'</div></div>';
        } else {
            $content .= '<p style="margin:14px 0;line-height:1.6;">'.$safe.'</p>';
        }
    }
    return '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.$title.'</title></head>'
        .'<body style="margin:0;background:#f2efe7;color:#252b23;font-family:Arial,sans-serif;font-size:16px;line-height:1.5;">'
        .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center" style="padding:24px 12px;">'
        .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background:#ffffff;border:1px solid #e4e6df;border-radius:12px;overflow:hidden;">'
        .'<tr><td style="background:#353e2b;border-bottom:4px solid #a18c64;color:#ffffff;padding:24px;text-align:center;"><div style="font-family:Georgia,serif;font-size:26px;">Bella Vista Hotel</div><div style="font-size:14px;">&amp; Events Place</div></td></tr>'
        .'<tr><td style="padding:26px 24px;"><h1 style="font-family:Georgia,serif;font-size:26px;line-height:1.25;color:#353e2b;margin:0 0 20px;">'.$title.'</h1>'.$content.'</td></tr>'
        .'<tr><td style="padding:18px 24px;text-align:center;background:#f7f7f2;border-top:1px solid #e4e6df;font-size:13px;color:#525c50;">Bella Vista Hotel &amp; Events Place<br>Automated hotel notification</td></tr></table></td></tr></table></body></html>';
}

// Local classroom transport. Mailpit captures messages without external delivery.
function sendHotelEmail(string $recipient, string $subject, string $body): bool {
    if (!filter_var($recipient,FILTER_VALIDATE_EMAIL)) return false;
    $autoload=__DIR__.'/../vendor/autoload.php';
    if (!is_file($autoload)) {
        error_log('Hotel email unavailable: PHPMailer dependency not installed.');
        return false;
    }
    try {
        require_once $autoload;
        $mail=new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host='127.0.0.1';
        $mail->Port=1025;
        $mail->SMTPAuth=false;
        $mail->SMTPAutoTLS=false;
        $mail->Timeout=3;
        $mail->getSMTPInstance()->Timelimit=3;
        $mail->CharSet='UTF-8';
        $mail->setFrom('reservations@bellavista.test','Bella Vista Hotel');
        $mail->addAddress($recipient);
        $mail->Subject=$subject;
        $mail->isHTML(true);
        $mail->Body=hotelEmailHtml($subject,$body);
        $mail->AltBody=$body;
        return $mail->send();
    } catch (Throwable $e) {
        // Never log message contents, recipient addresses, or account codes.
        error_log('Hotel email could not be delivered to local SMTP.');
        return false;
    }
}
