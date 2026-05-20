<?php
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/services.php';
require __DIR__ . '/../includes/ics.php';
$user = require_login();
$pdo = db();

// Cancel own booking
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
  csrf_check();
  $bid = (string)$_POST['booking_id'];
  $st = $pdo->prepare('SELECT * FROM bookings WHERE id = ? AND user_id = ?');
  $st->execute([$bid, $user['id']]);
  $row = $st->fetch();
  if ($row && in_array($row['status'], ['pending','confirmed'], true)) {
    $pdo->prepare("UPDATE bookings SET status = 'cancelled' WHERE id = ?")->execute([$bid]);
    require_once __DIR__ . '/../includes/mail.php';
    $row['status'] = 'cancelled';
    send_booking_status_email($row, $row['status'], 'cancelled', 'Cancelled by customer');
    flash('Booking cancelled.');
  }
  redirect('/account.php');
}

// Submit change request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change') {
  csrf_check();
  $bid = (string)$_POST['booking_id'];
  $st = $pdo->prepare("SELECT * FROM bookings WHERE id = ? AND user_id = ? AND status IN ('pending','confirmed')");
  $st->execute([$bid, $user['id']]);
  $b = $st->fetch();
  if ($b) {
    $pd = $_POST['proposed_date'] ?: null;
    $pt = $_POST['proposed_time'] ?: null;
    $err = null;
    if ($pd || $pt) {
      $checkDate = $pd ?: $b['preferred_date'];
      $checkTime = $pt ?: $b['preferred_time'];
      $err = validate_slot($checkDate, $checkTime);
      if (!$err && slot_taken($pdo, $checkDate, $checkTime, $bid)) $err = 'Slot is no longer available.';
    }
    if ($err) { flash($err); }
    else {
      $pdo->prepare('INSERT INTO booking_change_requests (id,booking_id,user_id,proposed_date,proposed_time,proposed_notes,reason) VALUES (?,?,?,?,?,?,?)')
          ->execute([uuid(), $bid, $user['id'], $pd, $pt, $_POST['proposed_notes'] ?: null, $_POST['reason'] ?: null]);
      log_status_event($pdo, $bid, $user['id'], $b['status'], $b['status'], 'Change requested by customer');
      flash('Change request submitted.');
    }
  }
  redirect('/account.php');
}

$today = date('Y-m-d');

$up = $pdo->prepare("SELECT * FROM bookings
  WHERE user_id = ? AND preferred_date >= ? AND status IN ('pending','confirmed','rescheduled')
  ORDER BY preferred_date ASC, preferred_time ASC");
$up->execute([$user['id'], $today]);
$upcoming = $up->fetchAll();

$past = $pdo->prepare("SELECT * FROM bookings
  WHERE user_id = ? AND (preferred_date < ? OR status IN ('completed','cancelled'))
  ORDER BY preferred_date DESC LIMIT 50");
$past->execute([$user['id'], $today]);
$pastList = $past->fetchAll();

function svc_labels(array $svcs): string {
  $labels = [];
  foreach ($svcs as $s) {
    if (!is_array($s) || empty($s['id'])) continue;
    $svc = service_by_id((string)$s['id']);
    $labels[] = $svc['label'] ?? $s['id'];
  }
  return implode(', ', $labels);
}

function render_booking_card(array $b): void {
  $svcs = is_string($b['services']) ? (json_decode($b['services'], true) ?: []) : ($b['services'] ?? []);
  $icsUrl = '/booking.ics.php?id=' . urlencode($b['id']) . '&token=' . ics_token($b['id']);
  ?>
  <div class="card" style="margin-bottom:14px">
    <span class="badge <?= e($b['status']) ?>"><?= e($b['status']) ?></span>
    <h3 style="margin:.4em 0"><?= e($b['preferred_date']) ?> · <?= e($b['preferred_time']) ?></h3>
    <p class="muted"><?= e(svc_labels($svcs)) ?></p>
    <p><?= e($b['address']) ?></p>
    <p>
      <a href="/booking.php?id=<?= e($b['id']) ?>">View details & timeline →</a>
      &nbsp;·&nbsp;
      <a href="<?= e($icsUrl) ?>">📅 Add to calendar</a>
    </p>
    <?php if (in_array($b['status'], ['pending','confirmed'], true)): ?>
      <details><summary>Request change</summary>
        <form method="post" class="form" style="margin-top:10px">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="change">
          <input type="hidden" name="booking_id" value="<?= e($b['id']) ?>">
          <div class="row">
            <div><label>New date</label>
              <input type="date" name="proposed_date" min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+6 months')) ?>"></div>
            <div><label>New time</label>
              <select name="proposed_time">
                <option value="">— keep —</option>
                <?php foreach (ALLOWED_TIMES as $t): ?><option><?= e($t) ?></option><?php endforeach; ?>
              </select></div>
          </div>
          <div><label>Updated notes</label><textarea name="proposed_notes"></textarea></div>
          <div><label>Reason</label><input name="reason"></div>
          <button class="btn">Send request</button>
        </form>
      </details>
      <form method="post" style="display:inline;margin-top:8px" onsubmit="return confirm('Cancel this booking?')">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="cancel">
        <input type="hidden" name="booking_id" value="<?= e($b['id']) ?>">
        <button class="btn danger">Cancel booking</button>
      </form>
    <?php endif; ?>
  </div>
  <?php
}
?><!doctype html><html><head><meta charset="utf-8"><title>My account · Garden Spot</title>
<link rel="stylesheet" href="/assets/app.css"></head><body>
<?php include __DIR__ . '/../includes/nav.php'; ?>
<div class="container">
  <h1>Hi, <?= e($user['full_name'] ?: $user['email']) ?></h1>
  <p><a class="btn" href="/book.php">Book another service</a></p>

  <h2>Upcoming bookings</h2>
  <?php if (!$upcoming): ?>
    <p class="muted">Nothing booked yet — <a href="/book.php">book a service</a>.</p>
  <?php else: foreach ($upcoming as $b) render_booking_card($b); endif; ?>

  <h2 style="margin-top:32px">Past bookings</h2>
  <?php if (!$pastList): ?>
    <p class="muted">No past bookings yet.</p>
  <?php else: foreach ($pastList as $b) render_booking_card($b); endif; ?>
</div></body></html>
