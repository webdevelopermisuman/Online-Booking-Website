<?php
// Email helpers used by the booking flow. Pure mail() with a hand-built
// multipart/mixed body so we can attach a .ics without external libraries.
//
// Hook points (for testing):
//   $GLOBALS['gs_mailer']      — callable receiving compact('to','subject','body','headers')
//                                bypasses mail() but DOES still log delivery
//   $GLOBALS['gs_mail_logger'] — callable receiving log payload (see mail_log.php)

require_once __DIR__ . '/ics.php';
require_once __DIR__ . '/services.php';
require_once __DIR__ . '/mail_log.php';

function gs_send_mail(string $to, string $subject, string $body, array $headers = [],
                      string $template = 'generic', ?string $bookingId = null): bool {
  $msgId = mail_log_new_message_id($template, $bookingId);
  mail_log_record($msgId, $template, $to, $bookingId, 'pending', $subject);

  $delivered = false; $err = null;
  try {
    if (isset($GLOBALS['gs_mailer']) && is_callable($GLOBALS['gs_mailer'])) {
      ($GLOBALS['gs_mailer'])(compact('to', 'subject', 'body', 'headers') + ['messageId' => $msgId]);
      $delivered = true;
    } else {
      $h = '';
      foreach ($headers as $k => $v) $h .= "$k: $v\r\n";
      $delivered = @mail($to, $subject, $body, $h);
      if (!$delivered) $err = (error_get_last()['message'] ?? 'mail() returned false');
    }
  } catch (Throwable $e) {
    $err = $e->getMessage();
  }

  mail_log_record($msgId, $template, $to, $bookingId,
    $delivered ? 'sent' : 'failed', $subject, $err);
  return $delivered;
}

function mail_from(): string {
  $cfg = require __DIR__ . '/config.php';
  return $cfg['mail_from'];
}

function admin_email(): ?string {
  $cfg = require __DIR__ . '/config.php';
  return $cfg['admin_email'] ?? null;
}

function describe_services(array $services): string {
  $out = [];
  foreach ($services as $s) {
    if (!is_array($s) || empty($s['id'])) continue;
    $svc = service_by_id((string)$s['id']);
    $label = $svc['label'] ?? $s['id'];
    $freq = $s['frequency'] ?? 'one-off';
    $line = "  • $label";
    if ($freq && $freq !== 'one-off') $line .= " ($freq)";
    if (!empty($s['addons']) && is_array($s['addons'])) {
      $bits = [];
      foreach ($s['addons'] as $k => $v) $bits[] = "$k: $v";
      if ($bits) $line .= " — " . implode(', ', $bits);
    }
    $out[] = $line;
  }
  return implode("\n", $out);
}

function status_page_url(string $bookingId): string {
  return ics_app_url() . '/status.php?id=' . urlencode($bookingId) . '&token=' . ics_token($bookingId);
}

function build_mail_with_ics(string $to, string $subject, string $textBody, array $booking, ?string $bcc = null): array {
  $services = is_string($booking['services']) ? (json_decode($booking['services'], true) ?: []) : ($booking['services'] ?? []);
  $bookingForIcs = $booking + ['services' => $services];
  $ics = build_booking_ics($bookingForIcs);
  $boundary = 'gs-' . bin2hex(random_bytes(8));

  $headers = [
    'From'         => mail_from(),
    'MIME-Version' => '1.0',
    'Content-Type' => "multipart/mixed; boundary=\"$boundary\"",
  ];
  if ($bcc) $headers['Bcc'] = $bcc;

  $body  = "--$boundary\r\n"
         . "Content-Type: text/plain; charset=UTF-8\r\n"
         . "Content-Transfer-Encoding: 8bit\r\n\r\n"
         . $textBody . "\r\n\r\n"
         . "--$boundary\r\n"
         . "Content-Type: text/calendar; charset=UTF-8; method=PUBLISH; name=\"garden-spot-booking.ics\"\r\n"
         . "Content-Transfer-Encoding: 8bit\r\n"
         . "Content-Disposition: attachment; filename=\"garden-spot-booking.ics\"\r\n\r\n"
         . $ics . "\r\n"
         . "--$boundary--\r\n";

  return [$to, $subject, $body, $headers];
}

function send_booking_confirmation(array $booking): bool {
  $url = ics_app_url();
  $services = is_string($booking['services']) ? (json_decode($booking['services'], true) ?: []) : ($booking['services'] ?? []);
  $svcText = describe_services($services);
  $name = $booking['contact_name'] ?: 'there';

  $text = "Hi $name,\n\n"
        . "Thanks for booking with Garden Spot — we've received your request.\n\n"
        . "Services:\n$svcText\n\n"
        . "When:    {$booking['preferred_date']} · {$booking['preferred_time']}\n"
        . "Where:   {$booking['address']}\n"
        . "Booking ID: {$booking['id']}\n\n"
        . "Track status: " . status_page_url($booking['id']) . "\n"
        . "Add to calendar: " . ics_booking_url($booking['id']) . "\n"
        . "Manage / sign in: $url/booking.php?id={$booking['id']}\n\n"
        . "We'll email you again as soon as your booking is confirmed.\n\n"
        . "— Garden Spot";

  [$to, $subj, $body, $headers] = build_mail_with_ics(
    $booking['contact_email'],
    'Your Garden Spot booking is received',
    $text,
    $booking,
    admin_email()
  );
  return gs_send_mail($to, $subj, $body, $headers, 'booking-confirmation', $booking['id']);
}

function send_booking_status_email(array $booking, ?string $from, string $to, ?string $note = null): bool {
  $url = ics_app_url();
  $name = $booking['contact_name'] ?: 'there';

  $subjMap = [
    'confirmed'   => "Your booking is confirmed",
    'rescheduled' => "Your booking has been rescheduled",
    'completed'   => "Thanks — your job is complete",
    'cancelled'   => "Your booking was cancelled",
    'pending'     => "Your booking is back to pending",
  ];
  $subject = $subjMap[$to] ?? "Booking update: $to";

  $text = "Hi $name,\n\n";
  switch ($to) {
    case 'confirmed':
      $text .= "Great news — your booking is now confirmed.\n";
      break;
    case 'rescheduled':
      $text .= "Your booking has been rescheduled. Please check the new date/time below.\n";
      break;
    case 'completed':
      $text .= "Your job is complete. Thanks for choosing Garden Spot!\n";
      break;
    case 'cancelled':
      $text .= "Your booking has been cancelled. If this is unexpected, get in touch.\n";
      break;
    default:
      $text .= "Your booking status changed from " . ($from ?: 'new') . " to $to.\n";
  }
  $text .= "\nWhen:    {$booking['preferred_date']} · {$booking['preferred_time']}\n"
         . "Where:   {$booking['address']}\n"
         . "Track status: " . status_page_url($booking['id']) . "\n"
         . "Booking: $url/booking.php?id={$booking['id']}\n";
  if ($note) $text .= "Note:    $note\n";
  $text .= "Add to calendar: " . ics_booking_url($booking['id']) . "\n";
  if (in_array($to, ['confirmed','completed'], true)) {
    $text .= "Receipt: $url/booking.php?id={$booking['id']}&receipt=1\n"
           . "Printable PDF: $url/booking.php?id={$booking['id']}&print=1\n";
  }
  $text .= "\n— Garden Spot";

  [$rcpt, $subj, $body, $headers] = build_mail_with_ics(
    $booking['contact_email'], $subject, $text, $booking, admin_email()
  );
  return gs_send_mail($rcpt, $subj, $body, $headers, "booking-status-$to", $booking['id']);
}
