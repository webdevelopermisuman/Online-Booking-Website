<?php
// Public booking status page. Read-only, accessed via signed token
// (HMAC of booking id + ics_secret). No login required — link is included
// in every confirmation/status email so customers can check progress.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/ics.php';

$bid = (string)($_GET['id'] ?? '');
$tok = (string)($_GET['token'] ?? '');
if ($bid === '' || $tok === '' || !ics_token_valid($bid, $tok)) {
  http_response_code(404);
  echo "Booking not found. The link may have expired — please use the most recent one from your email.";
  exit;
}

$st = db()->prepare(
  'SELECT id, status, preferred_date, preferred_time, address,
          contact_name, contact_email, services, updated_at
   FROM bookings WHERE id = ?'
);
$st->execute([$bid]);
$b = $st->fetch();
if (!$b) { http_response_code(404); echo 'Not found'; exit; }

$events = db()->prepare(
  'SELECT from_status, to_status, note, created_at
   FROM booking_status_events WHERE booking_id = ? ORDER BY created_at ASC'
);
$events->execute([$bid]);
$timeline = $events->fetchAll();

$copy = [
  'pending'     => ['title' => 'Booking received',  'sub' => "We've got your request — you'll hear back as soon as we've reviewed it."],
  'confirmed'   => ['title' => 'Confirmed',         'sub' => 'Your booking is locked in. See you on the day.'],
  'rescheduled' => ['title' => 'Rescheduled',       'sub' => 'Your booking has moved — check the new date and time below.'],
  'completed'   => ['title' => 'Completed',         'sub' => 'Job done. Thanks for choosing Garden Spot.'],
  'cancelled'   => ['title' => 'Cancelled',         'sub' => 'This booking has been cancelled.'],
];
$state = $copy[$b['status']] ?? ['title' => ucfirst($b['status']), 'sub' => ''];
$showReceipt = in_array($b['status'], ['confirmed','completed'], true);
?><!doctype html>
<html><head><meta charset="utf-8"><title>Booking status · Garden Spot</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/assets/site/status.css">
</head><body>
<h1><?= htmlspecialchars($state['title']) ?> <span class="badge <?= htmlspecialchars($b['status']) ?>"><?= htmlspecialchars($b['status']) ?></span></h1>
<p class="sub"><?= htmlspecialchars($state['sub']) ?></p>

<div class="card">
  <strong>Your appointment</strong>
  <dl>
    <dt>When</dt><dd><?= htmlspecialchars($b['preferred_date']) ?> · <?= htmlspecialchars($b['preferred_time']) ?></dd>
    <dt>Where</dt><dd><?= nl2br(htmlspecialchars($b['address'])) ?></dd>
    <dt>For</dt><dd><?= htmlspecialchars($b['contact_name']) ?></dd>
    <dt>Booking</dt><dd><code style="font-size:12px"><?= htmlspecialchars($b['id']) ?></code></dd>
  </dl>
  <div class="actions">
    <a class="btn primary" href="/booking.ics.php?id=<?= urlencode($bid) ?>&token=<?= urlencode($tok) ?>">Add to calendar</a>
    <?php if ($showReceipt): ?>
      <a class="btn secondary" href="/booking.php?id=<?= urlencode($bid) ?>&receipt=1">View receipt</a>
    <?php endif; ?>
  </div>
</div>

<?php if ($timeline): ?>
<div class="card">
  <strong>Timeline</strong>
  <ul class="timeline">
    <?php $i=0; $n=count($timeline); foreach ($timeline as $ev): $i++; ?>
      <li class="<?= $i===$n?'last':'' ?>">
        <div><?= htmlspecialchars($ev['from_status'] ?? 'new') ?> → <strong><?= htmlspecialchars($ev['to_status']) ?></strong></div>
        <?php if (!empty($ev['note'])): ?><div style="font-size:13px;margin-top:2px"><?= htmlspecialchars($ev['note']) ?></div><?php endif; ?>
        <div class="t"><?= htmlspecialchars($ev['created_at']) ?></div>
      </li>
    <?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>

<footer>This page is private to you — keep the link safe. Last updated <?= htmlspecialchars($b['updated_at']) ?>.</footer>
</body></html>
