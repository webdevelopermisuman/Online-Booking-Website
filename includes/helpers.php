<?php
function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function flash(?string $msg = null): ?string {
  session_start_once();
  if ($msg !== null) { $_SESSION['flash'] = $msg; return null; }
  $m = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $m;
}
function redirect(string $to): void { header("Location: $to"); exit; }

const ALLOWED_TIMES = [
  '08:00 – 10:00','10:00 – 12:00','12:00 – 14:00','14:00 – 16:00','16:00 – 18:00',
];

function validate_slot(string $date, string $time): ?string {
  $d = DateTime::createFromFormat('Y-m-d', $date);
  if (!$d) return 'Invalid date';
  $today = new DateTime('today');
  $max = (clone $today)->modify('+6 months');
  if ($d < $today) return 'Date cannot be in the past';
  if ($d > $max)   return 'Date must be within the next 6 months';
  if ((int)$d->format('w') === 0) return 'We do not work on Sundays';
  if (!in_array($time, ALLOWED_TIMES, true)) return 'Invalid time slot';
  return null;
}

function slot_taken(PDO $pdo, string $date, string $time, ?string $exceptBookingId = null): bool {
  $sql = "SELECT 1 FROM bookings WHERE preferred_date = ? AND preferred_time = ?
          AND status IN ('pending','confirmed','rescheduled')";
  $args = [$date, $time];
  if ($exceptBookingId) { $sql .= ' AND id <> ?'; $args[] = $exceptBookingId; }
  $st = $pdo->prepare($sql);
  $st->execute($args);
  return (bool) $st->fetchColumn();
}

function log_status_event(PDO $pdo, string $bookingId, string $actorId, ?string $from, string $to, ?string $note = null): void {
  $pdo->prepare('INSERT INTO booking_status_events (id, booking_id, user_id, from_status, to_status, note) VALUES (?, ?, ?, ?, ?, ?)')
      ->execute([uuid(), $bookingId, $actorId, $from, $to, $note]);
}

function send_status_email(array $booking, string $from, string $to, ?string $note): void {
  $cfg = require __DIR__ . '/config.php';
  $subject = "Your booking is now: $to";
  $body = "Hi {$booking['contact_name']},\n\n"
        . "Your booking status changed from {$from} to {$to}.\n"
        . "Date: {$booking['preferred_date']}\nTime: {$booking['preferred_time']}\n"
        . ($note ? "Note: $note\n" : '')
        . "\nThanks,\nGarden Spot";
  @mail($booking['contact_email'], $subject, $body, "From: {$cfg['mail_from']}\r\n");
}
