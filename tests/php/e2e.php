<?php
// End-to-end exercise of the booking confirmation email:
//   1. Build a booking with a known date + time slot.
//   2. Send via send_booking_confirmation() through a capturing mailer.
//   3. Parse the multipart MIME body, extract the .ics attachment.
//   4. Assert DTSTART / DTEND match the booking's preferred_time slot.
//   5. Assert the email_send_log captured pending → sent for the message.
//
// This runs without a DB: $GLOBALS['gs_mail_logger'] short-circuits mail_log.

$root = dirname(__DIR__, 2);
require $root . '/includes/services.php';
require $root . '/includes/ics.php';
require $root . '/includes/mail.php';

$pass = 0; $fail = 0;
function ok(bool $c, string $l): void {
  global $pass,$fail; if ($c){$pass++;echo "  ✓ $l\n";} else {$fail++;echo "  ✗ $l\n";}
}

$booking = [
  'id'             => '99999999-1111-2222-3333-444444444444',
  'preferred_date' => '2026-07-22',
  'preferred_time' => '14:00 – 16:00',
  'address'        => '7 Hawthorn Rd, London',
  'status'         => 'pending',
  'contact_name'   => 'Sam Booker',
  'contact_email'  => 'sam@example.com',
  'contact_phone'  => '0700 000 000',
  'services'       => [['id' => 'window-clean', 'frequency' => 'one-off', 'addons' => []]],
];

$sent = []; $log = [];
$GLOBALS['gs_mailer']      = function ($m) use (&$sent) { $sent[] = $m; };
$GLOBALS['gs_mail_logger'] = function ($r) use (&$log)  { $log[]  = $r; };

echo "End-to-end booking confirmation\n";
$delivered = send_booking_confirmation($booking);
ok($delivered === true,                         'confirmation send returns true');
ok(count($sent) === 1,                          'exactly one email captured');

$mail = $sent[0];
ok($mail['to']      === 'sam@example.com',     'sent to customer');
ok($mail['headers']['Bcc'] === 'hello@gs.local','admin BCCed');
ok(str_contains($mail['subject'], 'received'), 'subject mentions received');
ok(str_contains($mail['body'], 'status.php?id=99999999'), 'body links to status page');

// Parse multipart and extract the .ics part body.
preg_match('/boundary="([^"]+)"/', $mail['headers']['Content-Type'], $bm);
$boundary = $bm[1] ?? '';
ok($boundary !== '', 'has MIME boundary');
$parts = explode("--$boundary", $mail['body']);
$icsBody = null;
foreach ($parts as $p) {
  if (str_contains($p, 'text/calendar')) {
    $segments = preg_split("/\r\n\r\n/", $p, 2);
    $icsBody = trim($segments[1] ?? '');
    break;
  }
}
ok($icsBody !== null && str_contains($icsBody, 'BEGIN:VCALENDAR'), 'ics attachment is a VCALENDAR');

// Assert DTSTART / DTEND derived from preferred_date + preferred_time slot.
preg_match('/DTSTART;TZID=[^:]+:(\d{8}T\d{6})/', $icsBody, $ds);
preg_match('/DTEND;TZID=[^:]+:(\d{8}T\d{6})/',   $icsBody, $de);
ok(($ds[1] ?? '') === '20260722T140000', 'DTSTART = 2026-07-22 14:00 (start of slot)');
ok(($de[1] ?? '') === '20260722T160000', 'DTEND   = 2026-07-22 16:00 (end of slot)');

// Verify delivery log captured pending then sent for the same message id.
$pending = array_values(array_filter($log, fn($r) => $r['status'] === 'pending'));
$final   = array_values(array_filter($log, fn($r) => $r['status'] !== 'pending'));
ok(count($pending) === 1 && count($final) === 1,        'log has one pending + one final row');
ok($pending[0]['messageId'] === $final[0]['messageId'], 'message id correlates the two rows');
ok($final[0]['status'] === 'sent',                      'final status is sent');
ok($final[0]['template'] === 'booking-confirmation',    'template recorded as booking-confirmation');
ok($final[0]['bookingId'] === $booking['id'],           'booking id recorded on log row');
ok($final[0]['recipient'] === 'sam@example.com',        'recipient recorded on log row');

// Failure path: simulate a mailer throw, assert log captures 'failed' + error.
$sent = []; $log = [];
$GLOBALS['gs_mailer'] = function () { throw new RuntimeException('SMTP down'); };
$delivered = send_booking_confirmation($booking);
ok($delivered === false,                                'send returns false on failure');
$final = array_values(array_filter($log, fn($r) => $r['status'] !== 'pending'));
ok($final && $final[0]['status'] === 'failed',          'failed status logged');
ok($final && str_contains($final[0]['error'] ?? '', 'SMTP down'), 'error message captured');

echo "\nResult: $pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
