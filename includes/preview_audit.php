<?php
// Preview validation audit logger. Records every rejected booking submission
// where the client-submitted .ics preview did not match the server-computed
// UTC bounds, so admins can investigate timezone drift / stale forms / etc.
//
// Gracefully degrades to a no-op if the table is missing (e.g. before
// migration 004 has been applied) so a real booking flow is never blocked
// by an audit failure.
//
// Test hook: set $GLOBALS['gs_preview_auditor'] to a callable to bypass DB.

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/ics.php';

function preview_audit_log_mismatch(array $ctx): ?string {
  // $ctx keys:
  //   source            (required) 'book.php' | 'serverfn'
  //   error             (required) string  -- the validator's error message
  //   preferred_date    string
  //   preferred_time    string
  //   preview_tz        string
  //   preview_start_iso string
  //   preview_end_iso   string
  //   contact_email     string?
  //   booking_id        string?  -- usually null at log time; attach later
  //                      via preview_audit_attach_booking()
  //   ip                string?
  //   user_agent        string?

  if (isset($GLOBALS['gs_preview_auditor']) && is_callable($GLOBALS['gs_preview_auditor'])) {
    $hookResult = ($GLOBALS['gs_preview_auditor'])($ctx);
    return is_string($hookResult) ? $hookResult : null;
  }

  // Compute the expected canonical bounds so the audit row carries both
  // sides of the comparison.
  $expectedTz = $expectedStart = $expectedEnd = null;
  $date = (string)($ctx['preferred_date'] ?? '');
  $slot = (string)($ctx['preferred_time'] ?? '');
  if ($date !== '' && $slot !== '') {
    $bounds = ics_compute_utc_bounds($date, $slot);
    if ($bounds) {
      $expectedTz    = $bounds['tzid'];
      $expectedStart = $bounds['start_iso'];
      $expectedEnd   = $bounds['end_iso'];
    }
  }

  $auditId = uuid();
  try {
    db()->prepare(
      'INSERT INTO preview_audit_log
        (id, booking_id, source, contact_email, preferred_date, preferred_time,
         preview_tz, preview_start_iso, preview_end_iso,
         expected_tz, expected_start_iso, expected_end_iso,
         error_message, ip_address, user_agent)
       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    )->execute([
      $auditId,
      $ctx['booking_id']        ?? null,
      (string)($ctx['source']   ?? 'unknown'),
      $ctx['contact_email']     ?? null,
      $date !== '' ? $date : null,
      $slot !== '' ? $slot : null,
      mb_substr((string)($ctx['preview_tz']        ?? ''), 0, 64),
      mb_substr((string)($ctx['preview_start_iso'] ?? ''), 0, 40),
      mb_substr((string)($ctx['preview_end_iso']   ?? ''), 0, 40),
      $expectedTz,
      $expectedStart,
      $expectedEnd,
      (string)($ctx['error']    ?? ''),
      mb_substr((string)($ctx['ip']         ?? ($_SERVER['REMOTE_ADDR']     ?? '')), 0, 64),
      mb_substr((string)($ctx['user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 255),
    ]);
    return $auditId;
  } catch (Throwable $e) {
    error_log('preview_audit_log_mismatch failed: ' . $e->getMessage());
    return null;
  }
}

// Backfill the booking_id on a previously-logged preview mismatch row.
// Called after a booking is successfully created so admins can trace the
// mismatch to the specific booking record it ended up associated with.
function preview_audit_attach_booking(?string $auditId, string $bookingId): void {
  if (!$auditId || $bookingId === '') return;

  if (isset($GLOBALS['gs_preview_auditor_attach']) && is_callable($GLOBALS['gs_preview_auditor_attach'])) {
    ($GLOBALS['gs_preview_auditor_attach'])($auditId, $bookingId);
    return;
  }

  try {
    db()->prepare('UPDATE preview_audit_log SET booking_id = ? WHERE id = ?')
        ->execute([$bookingId, $auditId]);
  } catch (Throwable $e) {
    error_log('preview_audit_attach_booking failed: ' . $e->getMessage());
  }
}
