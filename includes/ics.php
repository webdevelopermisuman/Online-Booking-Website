<?php
// RFC 5545 .ics generator + signed-token helpers for unauthenticated calendar
// downloads from email clients.
//
// IMPORTANT: DTSTART/DTEND are anchored to the configured business timezone
// (config['business_tz'], default Europe/London) using TZID + a VTIMEZONE
// block so Google Calendar / Apple Calendar / Outlook all render the same
// wall-clock time the customer picked, regardless of the viewer's device TZ.

require_once __DIR__ . '/services.php';

function ics_cfg(): array {
  static $cfg = null;
  if ($cfg === null) $cfg = require __DIR__ . '/config.php';
  if (empty($cfg['business_tz'])) $cfg['business_tz'] = 'Europe/London';
  return $cfg;
}

function ics_token(string $bookingId): string {
  $cfg = ics_cfg();
  return hash_hmac('sha256', $bookingId, $cfg['ics_secret']);
}
function ics_token_valid(string $bookingId, string $token): bool {
  return is_string($token) && hash_equals(ics_token($bookingId), $token);
}
function ics_app_url(): string { return rtrim(ics_cfg()['app_url'], '/'); }
function ics_booking_url(string $bookingId): string {
  return ics_app_url() . '/booking.ics.php?id=' . urlencode($bookingId) . '&token=' . ics_token($bookingId);
}

/** "08:00 – 10:00" or " - " → [start, end] */
function ics_split_slot(string $slot): array {
  $parts = preg_split('/\s*[\x{2013}\-]\s*/u', $slot);
  return [$parts[0] ?? '08:00', $parts[1] ?? '10:00'];
}

function ics_fmt_local(string $date, string $time): string {
  // YYYYMMDDTHHMMSS — local wall-clock (no Z), paired with TZID parameter.
  return preg_replace('/[^0-9]/', '', $date) . 'T' . str_replace(':', '', $time) . '00';
}

function ics_fold(string $line): string {
  if (strlen($line) <= 75) return $line;
  $out = '';
  while (strlen($line) > 75) { $out .= substr($line, 0, 75) . "\r\n "; $line = substr($line, 75); }
  return $out . $line;
}
function ics_escape(string $s): string {
  return str_replace(["\\", ";", ",", "\n", "\r"], ["\\\\", "\\;", "\\,", "\\n", ""], $s);
}

/** Build a VTIMEZONE block for $tzid covering the year of $year. */
function ics_vtimezone_block(string $tzid, int $year): string {
  try { $tz = new DateTimeZone($tzid); } catch (Exception $e) { return ''; }
  $from = (new DateTime("$year-01-01 00:00:00", new DateTimeZone('UTC')))->getTimestamp();
  $to   = (new DateTime(($year+1)."-01-01 00:00:00", new DateTimeZone('UTC')))->getTimestamp();
  $transitions = $tz->getTransitions($from, $to);
  if (!$transitions) return '';

  $fmtOff = function(int $secs): string {
    $sign = $secs < 0 ? '-' : '+'; $abs = abs($secs);
    return sprintf('%s%02d%02d', $sign, intdiv($abs,3600), intdiv($abs%3600,60));
  };

  $anchor = $transitions[0];
  $lines = ["BEGIN:VTIMEZONE", "TZID:$tzid"];
  $prevOffset = $anchor['offset'];
  $emitted = 0;
  for ($i = 1; $i < count($transitions); $i++) {
    $t = $transitions[$i];
    $compType  = $t['isdst'] ? 'DAYLIGHT' : 'STANDARD';
    $localTs   = $t['ts'] + $prevOffset;
    $localStr  = gmdate('Ymd\THis', $localTs);
    $lines[] = "BEGIN:$compType";
    $lines[] = "DTSTART:$localStr";
    $lines[] = "TZOFFSETFROM:" . $fmtOff($prevOffset);
    $lines[] = "TZOFFSETTO:"   . $fmtOff($t['offset']);
    $lines[] = "TZNAME:" . $t['abbr'];
    $lines[] = "END:$compType";
    $prevOffset = $t['offset']; $emitted++;
  }
  if ($emitted === 0) {
    $lines[] = "BEGIN:STANDARD";
    $lines[] = "DTSTART:{$year}0101T000000";
    $lines[] = "TZOFFSETFROM:" . $fmtOff($anchor['offset']);
    $lines[] = "TZOFFSETTO:"   . $fmtOff($anchor['offset']);
    $lines[] = "TZNAME:" . $anchor['abbr'];
    $lines[] = "END:STANDARD";
  }
  $lines[] = "END:VTIMEZONE";
  return implode("\r\n", $lines);
}

function build_booking_ics(array $booking): string {
  $cfg  = ics_cfg();
  $tzid = $cfg['business_tz'];

  $services = $booking['services'];
  if (is_string($services)) $services = json_decode($services, true) ?: [];
  $labels = [];
  foreach ($services as $s) {
    if (!is_array($s) || empty($s['id'])) continue;
    $svc = service_by_id((string)$s['id']);
    $labels[] = $svc['label'] ?? $s['id'];
  }
  $summary = 'Garden Spot — ' . ($labels ? implode(', ', $labels) : 'service appointment');

  [$start, $end] = ics_split_slot((string)$booking['preferred_time']);
  $dtStart = ics_fmt_local((string)$booking['preferred_date'], $start);
  $dtEnd   = ics_fmt_local((string)$booking['preferred_date'], $end);
  $stamp   = gmdate('Ymd\THis\Z');
  $uid     = $booking['id'] . '@garden-spot';
  $year    = (int)substr((string)$booking['preferred_date'], 0, 4);

  $statusMap = [
    'pending'=>'TENTATIVE','confirmed'=>'CONFIRMED','rescheduled'=>'TENTATIVE',
    'completed'=>'CONFIRMED','cancelled'=>'CANCELLED',
  ];
  $status = $statusMap[$booking['status'] ?? 'pending'] ?? 'TENTATIVE';

  $description = "Booking ID: {$booking['id']}\n"
               . "Status: {$booking['status']}\n"
               . "Contact: " . ($booking['contact_name'] ?? '') . "\n"
               . "Manage: " . ics_app_url() . "/booking.php?id={$booking['id']}";

  $vtz = ics_vtimezone_block($tzid, $year);

  $lines = ['BEGIN:VCALENDAR','VERSION:2.0','PRODID:-//Garden Spot//Booking//EN','CALSCALE:GREGORIAN','METHOD:PUBLISH'];
  if ($vtz !== '') foreach (explode("\r\n", $vtz) as $l) $lines[] = $l;
  $lines = array_merge($lines, [
    'BEGIN:VEVENT',
    'UID:' . $uid,
    'DTSTAMP:' . $stamp,
    "DTSTART;TZID={$tzid}:" . $dtStart,
    "DTEND;TZID={$tzid}:"   . $dtEnd,
    'SUMMARY:' . ics_escape($summary),
    'LOCATION:' . ics_escape((string)($booking['address'] ?? '')),
    'DESCRIPTION:' . ics_escape($description),
    'STATUS:' . $status,
    'SEQUENCE:0',
    'END:VEVENT',
    'END:VCALENDAR',
  ]);
  return implode("\r\n", array_map('ics_fold', $lines)) . "\r\n";
}

/**
 * Canonical UTC bounds for a booking's slot, anchored in the business
 * timezone. Used both by the .ics generator and by server-side validation
 * of any client-submitted calendar preview, so the wall-clock times shown
 * to the customer are guaranteed to match what the .ics will contain.
 */
function ics_compute_utc_bounds(string $date, string $slot): ?array {
  $cfg  = ics_cfg();
  $tzid = $cfg['business_tz'];
  [$start, $end] = ics_split_slot($slot);
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return null;
  if (!preg_match('/^\d{2}:\d{2}$/', $start) || !preg_match('/^\d{2}:\d{2}$/', $end)) return null;
  try {
    $tz = new DateTimeZone($tzid);
    $s = new DateTimeImmutable("$date $start:00", $tz);
    $e = new DateTimeImmutable("$date $end:00",   $tz);
  } catch (Exception $ex) { return null; }
  $utc = new DateTimeZone('UTC');
  return [
    'tzid'      => $tzid,
    'start_utc' => $s->setTimezone($utc),
    'end_utc'   => $e->setTimezone($utc),
    'start_iso' => $s->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
    'end_iso'   => $e->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
  ];
}

/** Normalize a client-submitted ISO 8601 instant to a UTC unix timestamp, or null. */
function ics_parse_iso_utc(?string $iso): ?int {
  if (!is_string($iso) || $iso === '') return null;
  if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+\-]\d{2}:?\d{2})$/', $iso)) return null;
  try { $dt = new DateTimeImmutable($iso); } catch (Exception $e) { return null; }
  return $dt->getTimestamp();
}

/**
 * Validate a client-submitted calendar preview against the canonical bounds.
 * Returns null on success, or an error message on mismatch. If the client
 * did not submit a preview, returns null (preview is optional).
 */
function ics_validate_preview(string $date, string $slot, array $post): ?string {
  $rawStart = $post['preview_start_iso'] ?? '';
  $rawEnd   = $post['preview_end_iso']   ?? '';
  $tz       = $post['preview_tz']        ?? '';
  if ($rawStart === '' && $rawEnd === '' && $tz === '') return null;
  $bounds = ics_compute_utc_bounds($date, $slot);
  if (!$bounds) return 'Invalid date or time slot.';
  $clientStart = ics_parse_iso_utc($rawStart);
  $clientEnd   = ics_parse_iso_utc($rawEnd);
  if ($clientStart === null || $clientEnd === null) {
    return 'Calendar preview is malformed — please reload and try again.';
  }
  if ($clientStart !== $bounds['start_utc']->getTimestamp()
   || $clientEnd   !== $bounds['end_utc']->getTimestamp()) {
    return 'Calendar preview does not match the selected slot — please reload and try again.';
  }
  if ($tz !== '' && $tz !== '__device__') {
    try { new DateTimeZone($tz); } catch (Exception $e) { return 'Unknown preview timezone.'; }
  }
  return null;
}
