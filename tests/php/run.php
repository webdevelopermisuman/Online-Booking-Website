<?php
// Lightweight test runner for the pure logic that doesn't need a DB:
// .ics generation, signed-token round-trip, email builder + mailer hook.
// For end-to-end booking/event/audit assertions against a real DB, run the
// live SQL audit shipped with this release (see README "Verification").

$root = dirname(__DIR__, 2);
require $root . '/includes/services.php';
require $root . '/includes/ics.php';
require $root . '/includes/mail.php';

$pass = 0; $fail = 0;
function ok(bool $cond, string $label): void {
  global $pass, $fail;
  if ($cond) { $pass++; echo "  ✓ $label\n"; }
  else       { $fail++; echo "  ✗ $label\n"; }
}

// Stub the DB-backed mail logger so unit tests don't hit a live PDO.
$GLOBALS['gs_mail_logger'] = function () {};

echo "ICS generation\n";
$booking = [
  'id' => '11111111-2222-3333-4444-555555555555',
  'preferred_date' => '2026-06-15',
  'preferred_time' => '10:00 – 12:00',
  'address' => '12 Oak Lane, Brixton',
  'status' => 'confirmed',
  'contact_name' => 'Jane Doe',
  'contact_email' => 'jane@example.com',
  'services' => [['id' => 'window-clean', 'frequency' => 'one-off', 'addons' => []]],
];
$ics = build_booking_ics($booking);
ok(str_contains($ics, 'BEGIN:VCALENDAR'),                 'has VCALENDAR header');
ok(str_contains($ics, 'BEGIN:VEVENT'),                    'has VEVENT block');
ok(str_contains($ics, 'DTSTART;TZID=Europe/London:20260615T100000'),         'DTSTART parsed from slot');
ok(str_contains($ics, 'DTEND;TZID=Europe/London:20260615T120000'),           'DTEND parsed from slot');
ok(str_contains($ics, 'STATUS:CONFIRMED'),                'status maps confirmed');
ok(str_contains($ics, 'Window cleaning'),                 'service label in SUMMARY');
ok(str_contains($ics, '12 Oak Lane'),                     'address in LOCATION');
ok(str_contains($ics, 'UID:11111111-2222-3333-4444-555555555555@garden-spot'), 'UID format');

echo "\nSigned tokens\n";
$tok = ics_token($booking['id']);
ok(strlen($tok) === 64,                                   'token is 64-char hex');
ok(ics_token_valid($booking['id'], $tok),                 'valid token accepted');
ok(!ics_token_valid($booking['id'], $tok . 'x'),          'tampered token rejected');
ok(!ics_token_valid('other-id', $tok),                    'token only valid for its booking');

echo "\nMail builder + mailer hook\n";
$captured = [];
$GLOBALS['gs_mailer'] = function ($call) use (&$captured) { $captured[] = $call; };

send_booking_confirmation($booking);
ok(count($captured) === 1,                                'confirmation queued');
$c = $captured[0];
ok($c['to'] === 'jane@example.com',                       'sent to customer');
ok(str_contains($c['subject'], 'received'),               'subject mentions received');
ok(str_contains($c['body'], 'BEGIN:VCALENDAR'),           'multipart includes .ics attachment');
ok(str_contains($c['body'], 'Booking ID: ' . $booking['id']), 'body references booking id');
ok(isset($c['headers']['Bcc']),                           'BCCs admin email');

send_booking_status_email($booking, 'pending', 'confirmed', 'Plumber confirmed');
ok(count($captured) === 2,                                'status email queued');
$s = $captured[1];
ok(str_contains($s['subject'], 'confirmed'),              'subject reflects new status');
ok(str_contains($s['body'], 'Receipt:'),                  'confirmed email includes receipt url');
ok(str_contains($s['body'], 'Add to calendar'),           'status email includes ics link');

send_booking_status_email($booking + ['status'=>'cancelled'], 'confirmed', 'cancelled', null);
$x = $captured[2];
ok(str_contains($x['subject'], 'cancelled'),              'cancelled subject');
ok(!str_contains($x['body'], 'Receipt:'),                 'cancelled does not include receipt');

echo "\nResult: $pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
