<?php
require __DIR__ . '/../../includes/admin_layout.php';
require __DIR__ . '/../../includes/mail.php';
require __DIR__ . '/../../includes/ics.php';

$admin = require_admin();
$pdo = db();
$bid = (string)($_GET['id'] ?? '');
$st = $pdo->prepare('SELECT * FROM bookings WHERE id = ?');
$st->execute([$bid]);
$b = $st->fetch();
if (!$b) { http_response_code(404); admin_header('Not found'); echo '<h1>Booking not found</h1>'; admin_footer(); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = $_POST['action'] ?? 'update';

  if ($action === 'review_cr') {
    $crId = $_POST['cr_id'];
    $decision = $_POST['decision'] === 'accepted' ? 'accepted' : 'declined';
    $pdo->prepare('UPDATE booking_change_requests SET review_status = ? WHERE id = ? AND booking_id = ?')
        ->execute([$decision, $crId, $bid]);
    flash("Change request $decision.");
    redirect('/admin/booking.php?id=' . urlencode($bid));
  }

  $patch = []; $args = []; $fieldChanges = [];
  $statuses = ['pending','confirmed','rescheduled','completed','cancelled'];
  $newStatus = $_POST['status'] ?? $b['status'];
  if (!in_array($newStatus, $statuses, true)) $newStatus = $b['status'];
  if ($newStatus !== $b['status']) { $patch[] = 'status = ?'; $args[] = $newStatus; }

  $cmp = [
    'preferred_date' => 'preferred_date', 'preferred_time' => 'preferred_time',
    'contact_name' => 'contact_name', 'contact_email' => 'contact_email',
    'contact_phone' => 'contact_phone', 'address' => 'address',
    'additional_notes' => 'additional_notes', 'admin_notes' => 'admin_notes',
  ];
  foreach ($cmp as $field => $col) {
    if (!array_key_exists($field, $_POST)) continue;
    $v = trim((string)$_POST[$field]);
    if ($v === '' && in_array($field, ['additional_notes','admin_notes'], true)) $v = null;
    if ((string)($b[$col] ?? '') !== (string)($v ?? '')) {
      $patch[] = "$col = ?"; $args[] = $v;
      if ($field === 'preferred_date') $fieldChanges[] = "date → $v";
      elseif ($field === 'preferred_time') $fieldChanges[] = "time → $v";
      elseif ($field === 'admin_notes') $fieldChanges[] = 'internal notes';
      else $fieldChanges[] = str_replace('_',' ',$field);
    }
  }
  if (!$patch) { flash('No changes to save.'); redirect('/admin/booking.php?id=' . urlencode($bid)); }

  $patch[] = 'updated_at = NOW()'; $args[] = $bid;
  $pdo->prepare('UPDATE bookings SET ' . implode(', ', $patch) . ' WHERE id = ?')->execute($args);

  if ($fieldChanges && $newStatus === $b['status']) {
    log_status_event($pdo, $bid, $b['user_id'] ?? $admin['id'], $b['status'], $newStatus,
      'Admin edit: ' . implode(', ', $fieldChanges));
  }

  if ($newStatus !== $b['status']) {
    $rst = $pdo->prepare('SELECT * FROM bookings WHERE id = ?'); $rst->execute([$bid]);
    if ($row = $rst->fetch()) send_booking_status_email($row, $b['status'], $newStatus, $_POST['admin_notes'] ?? null);
  }

  flash('Booking updated.');
  redirect('/admin/booking.php?id=' . urlencode($bid));
}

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

admin_header('Booking ' . substr($b['id'], 0, 8));
?>
<p><a href="/admin/bookings.php">← All bookings</a></p>
<h1>Booking <span class="muted"><?= e(substr($b['id'],0,8)) ?>…</span> <span class="badge <?= e($b['status']) ?>"><?= e($b['status']) ?></span></h1>
<p>
  <a class="btn secondary" href="/booking.php?id=<?= e($b['id']) ?>" target="_blank">Customer view</a>
  <a class="btn secondary" href="<?= e($icsUrl) ?>">📅 .ics</a>
  <a class="btn secondary" href="/booking.php?id=<?= e($b['id']) ?>&print=1" target="_blank">Print</a>
</p>

<form method="post" class="card" style="background:#fff;padding:18px;border-radius:8px;box-shadow:0 1px 3px rgba(0,0,0,.06)">
  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
  <div class="row">
    <div><label>Status</label>
      <select name="status">
        <?php foreach (['pending','confirmed','rescheduled','completed','cancelled'] as $s): ?>
          <option value="<?= e($s) ?>" <?= $s===$b['status']?'selected':'' ?>><?= e($s) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div></div>
  </div>
  <div class="row">
    <div><label>Preferred date</label><input type="date" name="preferred_date" value="<?= e($b['preferred_date']) ?>"></div>
    <div><label>Preferred time</label>
      <select name="preferred_time">
        <?php foreach (ALLOWED_TIMES as $t): ?>
          <option <?= $t===$b['preferred_time']?'selected':'' ?>><?= e($t) ?></option>
        <?php endforeach; ?>
      </select></div>
  </div>
  <div class="row">
    <div><label>Contact name</label><input name="contact_name" value="<?= e($b['contact_name']) ?>"></div>
    <div><label>Contact email</label><input name="contact_email" value="<?= e($b['contact_email']) ?>"></div>
  </div>
  <div class="row">
    <div><label>Phone</label><input name="contact_phone" value="<?= e($b['contact_phone']) ?>"></div>
    <div><label>Address</label><input name="address" value="<?= e($b['address']) ?>"></div>
  </div>
  <div><label>Customer notes</label><textarea name="additional_notes" rows="3"><?= e($b['additional_notes'] ?? '') ?></textarea></div>
  <div><label>Internal admin notes (not visible to customer)</label>
    <textarea name="admin_notes" rows="3"><?= e($b['admin_notes'] ?? '') ?></textarea></div>
  <p class="muted">Services: <?= e(implode(', ', array_map(fn($s)=>$s['id'],$svcs))) ?></p>
  <button class="btn">Save changes</button>
</form>

<h2 style="margin-top:30px">Status timeline (<?= count($events) ?>)</h2>
<ol class="timeline">
<?php foreach ($events as $e): ?>
  <li>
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
<?php if (!$events): ?><li class="muted">No events yet.</li><?php endif; ?>
</ol>

<?php if ($changes): ?>
<h2>Change requests</h2>
<?php foreach ($changes as $c): ?>
  <div class="card" style="background:#fff;padding:14px;border-radius:8px;margin-bottom:10px;box-shadow:0 1px 3px rgba(0,0,0,.06)">
    <span class="badge <?= e($c['review_status']) ?>"><?= e($c['review_status']) ?></span>
    <span class="muted" style="margin-left:8px"><?= e($c['created_at']) ?></span>
    <?php if ($c['proposed_date'] || $c['proposed_time']): ?>
      <p><strong>Proposed:</strong> <?= e($c['proposed_date'] ?: '—') ?> · <?= e($c['proposed_time'] ?: '—') ?></p>
    <?php endif; ?>
    <?php if ($c['proposed_notes']): ?><p><strong>Notes:</strong> <?= nl2br(e($c['proposed_notes'])) ?></p><?php endif; ?>
    <?php if ($c['reason']): ?><p><strong>Reason:</strong> <?= nl2br(e($c['reason'])) ?></p><?php endif; ?>
    <?php if ($c['review_status'] === 'pending'): ?>
      <form method="post" style="display:inline">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="review_cr">
        <input type="hidden" name="cr_id" value="<?= e($c['id']) ?>">
        <button class="btn" name="decision" value="accepted">Accept</button>
        <button class="btn secondary" name="decision" value="declined">Decline</button>
      </form>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
<?php endif; ?>
<?php admin_footer();
