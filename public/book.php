<?php
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/services.php';
require __DIR__ . '/../includes/mail.php';
require __DIR__ . '/../includes/ics.php';
require __DIR__ . '/../includes/preview_audit.php';

session_start_once();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !current_user()) {
  $_SESSION['pending_booking'] = $_POST;
  flash('Please sign in or create an account to confirm your booking.');
  redirect('/login.php?next=/book.php');
}
$user = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_SESSION['pending_booking'])) {
  $_POST = $_SESSION['pending_booking'];
  unset($_SESSION['pending_booking']);
  $_SERVER['REQUEST_METHOD'] = 'POST';
}

$err = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $picked = $_POST['service'] ?? [];
  if (!$picked) $err = 'Choose at least one service';
  $date = $_POST['preferred_date'] ?? '';
  $time = $_POST['preferred_time'] ?? '';
  if (!$err) $err = validate_slot($date, $time);
  $previewAuditId = null;
  if (!$err) {
    $previewErr = ics_validate_preview($date, $time, $_POST);
    if ($previewErr) {
      // Log the mismatch but do not block the booking — we backfill
      // booking_id below so admins can trace it to a specific record.
      $previewAuditId = preview_audit_log_mismatch([
        'source'            => 'book.php',
        'error'             => $previewErr,
        'preferred_date'    => $date,
        'preferred_time'    => $time,
        'preview_tz'        => $_POST['preview_tz']        ?? '',
        'preview_start_iso' => $_POST['preview_start_iso'] ?? '',
        'preview_end_iso'   => $_POST['preview_end_iso']   ?? '',
        'contact_email'     => trim((string)($_POST['contact_email'] ?? '')),
      ]);
    }
  }
  $pdo = db();
  if (!$err && slot_taken($pdo, $date, $time)) $err = 'That slot is no longer available — pick another.';
  if (!$err) {
    $services = [];
    foreach ($picked as $sid) {
      $svc = service_by_id($sid); if (!$svc) continue;
      $entry = ['id'=>$sid, 'frequency'=>$_POST['frequency'][$sid] ?? 'one-off', 'addons'=>(object)[]];
      if (!empty($svc['addons'])) {
        $addons = [];
        foreach ($svc['addons'] as $a) {
          $v = $_POST['addons'][$sid][$a['id']] ?? null;
          if ($v !== null && $v !== '') $addons[$a['id']] = $v;
        }
        if ($addons) $entry['addons'] = $addons;
      }
      $services[] = $entry;
    }
    $id = uuid();
    $contactName  = trim($_POST['contact_name']);
    $contactEmail = trim($_POST['contact_email']);
    $contactPhone = trim($_POST['contact_phone']);
    $address      = trim($_POST['address']);
    $notes        = trim($_POST['additional_notes'] ?? '');
    $pdo->prepare('INSERT INTO bookings
        (id,user_id,services,additional_notes,preferred_date,preferred_time,
         contact_name,contact_email,contact_phone,address)
        VALUES (?,?,?,?,?,?,?,?,?,?)')
        ->execute([
          $id, $user['id'], json_encode($services),
          $notes !== '' ? $notes : null,
          $date, $time, $contactName, $contactEmail, $contactPhone, $address,
        ]);

    if ($previewAuditId) preview_audit_attach_booking($previewAuditId, $id);

    $booking = [
      'id' => $id, 'user_id' => $user['id'], 'services' => $services,
      'preferred_date' => $date, 'preferred_time' => $time,
      'contact_name' => $contactName, 'contact_email' => $contactEmail,
      'contact_phone' => $contactPhone, 'address' => $address,
      'status' => 'pending', 'additional_notes' => $notes,
    ];
    send_booking_confirmation($booking);

    flash('Booking received! Check your email — we will confirm shortly.');
    redirect('/account.php');
  }
}
?><!doctype html><html><head><meta charset="utf-8"><title>Book a service · Garden Spot</title>
<link rel="stylesheet" href="/assets/app.css"></head><body>
<?php include __DIR__ . '/../includes/nav.php'; ?>
<div class="container"><h1>Book a service</h1>
<?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>
<form method="post" class="form wide">
  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

  <h2>Pick your services</h2>
  <div class="grid cards">
  <?php foreach (services_catalog() as $s): $sid=$s['id']; $checked = in_array($sid, $_POST['service'] ?? [], true); ?>
    <label class="service">
      <input type="checkbox" name="service[]" value="<?= e($sid) ?>" <?= $checked?'checked':'' ?>>
      <div style="flex:1">
        <strong><?= e($s['label']) ?></strong>
        <div class="meta"><?= e($s['category']) ?></div>
        <div class="addons">
          <?php if (!empty($s['frequency'])): ?>
            <label>Frequency</label>
            <select name="frequency[<?= e($sid) ?>]">
              <?php foreach (FREQUENCIES as $fk=>$fl): ?>
                <option value="<?= e($fk) ?>"><?= e($fl) ?></option>
              <?php endforeach; ?>
            </select>
          <?php endif; ?>
          <?php foreach (($s['addons'] ?? []) as $a): ?>
            <label><?= e($a['label']) ?></label>
            <?php if ($a['type']==='select'): ?>
              <select name="addons[<?= e($sid) ?>][<?= e($a['id']) ?>]">
                <option value="">— select —</option>
                <?php foreach ($a['options'] as $o): ?>
                  <option value="<?= e($o['value']) ?>"><?= e($o['label']) ?></option>
                <?php endforeach; ?>
              </select>
            <?php elseif ($a['type']==='number'): ?>
              <input type="number" name="addons[<?= e($sid) ?>][<?= e($a['id']) ?>]"
                min="<?= e($a['min'] ?? 0) ?>" max="<?= e($a['max'] ?? 9999) ?>">
            <?php else: ?>
              <textarea name="addons[<?= e($sid) ?>][<?= e($a['id']) ?>]"></textarea>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
      </div>
    </label>
  <?php endforeach; ?>
  </div>

  <h2>When?</h2>
  <div class="row">
    <div><label>Preferred date (Mon–Sat, within 6 months)</label>
      <input type="date" name="preferred_date" required min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+6 months')) ?>"></div>
    <div><label>Preferred time</label>
      <select name="preferred_time" required>
        <option value="">— select —</option>
        <?php foreach (ALLOWED_TIMES as $t): ?><option><?= e($t) ?></option><?php endforeach; ?>
      </select></div>
  </div>

  <h2>Contact & address</h2>
  <div class="row">
    <div><label>Full name</label><input name="contact_name" required value="<?= e($user['full_name'] ?? '') ?>"></div>
    <div><label>Email</label><input type="email" name="contact_email" required value="<?= e($user['email']) ?>"></div>
  </div>
  <div class="row">
    <div><label>Phone</label><input name="contact_phone" required value="<?= e($user['phone'] ?? '') ?>"></div>
    <div><label>Address</label><input name="address" required></div>
  </div>
  <div><label>Anything else?</label><textarea name="additional_notes"></textarea></div>
  <button class="btn">Submit booking</button>
</form></div>
<script src="/assets/app.js"></script>
</body></html>
