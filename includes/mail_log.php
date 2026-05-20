<?php
// Email delivery logger. Writes pending → sent/failed rows to email_send_log.
// Gracefully degrades to a no-op if the table is missing (e.g. before migration
// 003 has been applied) so production mail is never blocked by logging issues.
//
// Test hook: set $GLOBALS['gs_mail_logger'] to a callable to bypass the DB.

require_once __DIR__ . '/db.php';

function mail_log_record(string $messageId, string $template, string $recipient,
                         ?string $bookingId, string $status, ?string $subject = null,
                         ?string $error = null): void {
  if (isset($GLOBALS['gs_mail_logger']) && is_callable($GLOBALS['gs_mail_logger'])) {
    ($GLOBALS['gs_mail_logger'])(compact('messageId','template','recipient','bookingId','status','subject','error'));
    return;
  }
  try {
    db()->prepare(
      'INSERT INTO email_send_log
        (id, message_id, template_name, recipient_email, booking_id, status, subject, error_message)
       VALUES (?,?,?,?,?,?,?,?)'
    )->execute([
      uuid(), $messageId, $template, $recipient, $bookingId, $status, $subject, $error,
    ]);
  } catch (Throwable $e) {
    // Swallow — never break a real send because logging failed.
    error_log('mail_log_record failed: ' . $e->getMessage());
  }
}

function mail_log_new_message_id(string $template, ?string $bookingId): string {
  $suffix = bin2hex(random_bytes(6));
  return $bookingId
    ? "$template-$bookingId-$suffix"
    : "$template-$suffix";
}
