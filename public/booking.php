<?php
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/ics.php';
$user = require_login();
$pdo = db();

$bid = (string)($_GET['id'] ?? '');
$isAdmin = has_role($user['id'], 'admin');
if ($isAdmin) {
  $st = $pdo->prepare('SELECT * FROM bookings WHERE id = ?');
  $st->execute([$bid]);
} else {
  $st = $pdo->prepare('SELECT * FROM bookings WHERE id = ? AND user_id = ?');
  $st->execute([$bid, $user['id']]);
}
$b = $st->fetch();
if (!$b) { http_response_code(404); echo 'Booking not found.'; exit; }

$printMode = !empty($_GET['print']);
$receiptMode = !empty($_GET['receipt']);

$ev = $pdo->prepare('SELECT e.*, u.email AS actor_email, p.full_name AS actor_name
  FROM booking_status_events e
  LEFT JOIN users u ON u.id = e.user_id
  LEFT JOIN profiles p ON p.id = e.user_id
  WHERE e.booking_id = ? ORDER BY e.created_at ASC');
$ev->execute([$bid]);
$events = $ev->fetchAll();

$cr = $pdo->prepare('SELECT * FROM booking_change_requests WHERE booking_id = ? ORDER BY created_at DESC');
$cr->execute([$bid]);
$changes = $cr->fetchAll();

$svcs = json_decode($b['services'], true) ?: [];
$icsUrl = '/booking.ics.php?id=' . urlencode($b['id']) . '&token=' . ics_token($b['id']);
$title = $receiptMode ? 'Receipt' : ($printMode ? 'Booking summary' : 'Booking');
?><!doctype html><html><head><meta charset="utf-8"><title><?= e($title) ?> · Garden Spot</title>
<link rel="stylesheet" href="/assets/app.css">
<?php if ($printMode || $receiptMode): ?>
<link rel="stylesheet" href="/assets/site/booking-print.css">
<?php endif; ?>
</head><body>
<?php if (!$printMode && !$receiptMode) include __DIR__ . '/../includes/nav.php'; ?>
<div class="container">
<?php if (!$printMode && !$receiptMode): ?>
  <p><a href="<?= $isAdmin ? '/admin/booking.php?id=' . e($b['id']) : '/account.php' ?>">← Back</a></p>
<?php endif; ?>

<?php if ($receiptMode): ?>
  <h1>Receipt — booking <?= e($b['id']) ?></h1>
  <p>Status: <strong><?= e($b['status']) ?></strong></p>
<?php elseif ($printMode): ?>
  <h1>Booking <?= e($b['id']) ?></h1>
<?php endif; ?>

<div class="card">
  <span class="badge <?= e($b['status']) ?>"><?= e($b['status']) ?></span>
  <h1 style="margin:.3em 0"><?= e($b['preferred_date']) ?> · <?= e($b['preferred_time']) ?></h1>
  <p class="muted"><?= e(implode(', ', array_map(fn($s)=>$s['id'],$svcs))) ?></p>
  <p><strong>Address:</strong> <?= e($b['address']) ?></p>
  <p><strong>Contact:</strong> <?= e($b['contact_name']) ?> · <?= e($b['contact_email']) ?> · <?= e($b['contact_phone']) ?></p>
  <?php if (!empty($b['additional_notes'])): ?><p><strong>Notes:</strong> <?= nl2br(e($b['additional_notes'])) ?></p><?php endif; ?>
  <p class="muted">Created <?= e($b['created_at']) ?> · Updated <?= e($b['updated_at']) ?></p>
  <?php if (!$printMode && !$receiptMode): ?>
    <p><a class="btn" href="<?= e($icsUrl) ?>">📅 Add to calendar (.ics)</a></p>
  <?php endif; ?>
</div>

<?php if (!$receiptMode): ?>
<h2>Status timeline</h2>
<?php if (!$events): ?><p class="muted">No events yet.</p><?php endif; ?>
<ol class="timeline">
<?php foreach ($events as $e): ?>
  <li class="card" style="margin-bottom:10px">
    <div>
      <?php if ($e['from_status'] && $e['from_status'] !== $e['to_status']): ?>
        <span class="badge <?= e($e['from_status']) ?>"><?= e($e['from_status']) ?></span>
        → <span class="badge <?= e($e['to_status']) ?>"><?= e($e['to_status']) ?></span>
      <?php else: ?>
        <span class="badge <?= e($e['to_status']) ?>"><?= e($e['to_status']) ?></span>
      <?php endif; ?>
    </div>
    <div class="muted" style="margin-top:4px"><?= e($e['created_at']) ?> · <?= e($e['actor_name'] ?: $e['actor_email'] ?: 'system') ?></div>
    <?php if ($e['note']): ?><div style="margin-top:6px"><?= nl2br(e($e['note'])) ?></div><?php endif; ?>
  </li>
<?php endforeach; ?>
</ol>
<?php endif; ?>

<?php if ($changes && !$receiptMode): ?>
<h2>Change requests</h2>
<?php foreach ($changes as $c): ?>
  <div class="card" style="margin-bottom:10px">
    <span class="badge <?= e($c['review_status']) ?>"><?= e($c['review_status']) ?></span>
    <p class="muted" style="margin:.4em 0"><?= e($c['created_at']) ?></p>
    <?php if ($c['proposed_date'] || $c['proposed_time']): ?>
      <p><strong>Proposed:</strong> <?= e($c['proposed_date'] ?: '—') ?> · <?= e($c['proposed_time'] ?: '—') ?></p>
    <?php endif; ?>
    <?php if ($c['proposed_notes']): ?><p><strong>Notes:</strong> <?= nl2br(e($c['proposed_notes'])) ?></p><?php endif; ?>
    <?php if ($c['reason']): ?><p><strong>Reason:</strong> <?= nl2br(e($c['reason'])) ?></p><?php endif; ?>
  </div>
<?php endforeach; ?>
<?php endif; ?>

<?php if ($printMode || $receiptMode): ?>
  <p class="no-print" style="margin-top:24px"><button class="btn" onclick="window.print()">Print</button></p>
<?php endif; ?>
</div></body></html>
