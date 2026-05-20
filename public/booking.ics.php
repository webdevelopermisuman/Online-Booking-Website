<?php
// Serves a single booking's .ics file.
// Auth: either signed token (HMAC of booking id + ics_secret), or session
// user who owns the booking, or admin.
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/ics.php';

$bid = (string)($_GET['id'] ?? '');
$tok = (string)($_GET['token'] ?? '');
if ($bid === '') { http_response_code(404); exit('Not found'); }

$pdo = db();
$st = $pdo->prepare('SELECT * FROM bookings WHERE id = ?');
$st->execute([$bid]);
$booking = $st->fetch();
if (!$booking) { http_response_code(404); exit('Not found'); }

$authorised = false;
if ($tok !== '' && ics_token_valid($bid, $tok)) {
  $authorised = true;
} else {
  $u = current_user();
  if ($u && ($u['id'] === $booking['user_id'] || has_role($u['id'], 'admin'))) {
    $authorised = true;
  }
}
if (!$authorised) { http_response_code(403); exit('Forbidden'); }

$ics = build_booking_ics($booking);
header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="garden-spot-' . $bid . '.ics"');
header('Content-Length: ' . strlen($ics));
echo $ics;
