<?php
require __DIR__ . '/../../includes/auth.php';
require __DIR__ . '/../../includes/helpers.php';
require __DIR__ . '/../../includes/admin_layout.php';

require_admin();
$pdo = db();

$q       = trim((string)($_GET['q']      ?? ''));
$source  = trim((string)($_GET['source'] ?? ''));
$limit   = 100;

$where = []; $params = [];
if ($q !== '') {
  $where[] = '(contact_email LIKE ? OR booking_id LIKE ? OR preview_tz LIKE ?)';
  $like = "%$q%"; array_push($params, $like, $like, $like);
}
if (in_array($source, ['book.php','serverfn'], true)) {
  $where[] = 'source = ?'; $params[] = $source;
}
$sql = 'SELECT * FROM preview_audit_log'
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
     . ' ORDER BY created_at DESC LIMIT ' . $limit;

try {
  $stmt = $pdo->prepare($sql); $stmt->execute($params);
  $rows = $stmt->fetchAll();
  $tableMissing = false;
} catch (Throwable $e) {
  $rows = []; $tableMissing = true;
}

admin_header('Preview audit log');
?>
<h1>Calendar preview audit</h1>
<p class="muted">
  Every rejected booking whose client-submitted calendar preview did not match
  the server-computed UTC bounds is logged here, with both the received and
  expected values so timezone drift can be investigated.
</p>

<?php if ($tableMissing): ?>
  <div class="flash">
    The <code>preview_audit_log</code> table is missing — apply migration
    <code>004_preview_audit_log.sql</code> to enable this view.
  </div>
<?php endif; ?>

<form class="filters" method="get">
  <div><label>Search</label>
    <input name="q" value="<?= e($q) ?>" placeholder="email, booking id, or tz">
  </div>
  <div><label>Source</label>
    <select name="source">
      <option value="">— any —</option>
      <option value="book.php" <?= $source==='book.php'?'selected':'' ?>>book.php</option>
      <option value="serverfn" <?= $source==='serverfn'?'selected':'' ?>>serverfn</option>
    </select>
  </div>
  <div><button type="submit">Filter</button></div>
</form>

<table>
  <thead><tr>
    <th>When</th><th>Source</th><th>Email / booking</th>
    <th>Slot</th>
    <th>Preview (received)</th>
    <th>Expected (server)</th>
    <th>Error</th>
    <th>Client</th>
  </tr></thead>
  <tbody>
  <?php if (!$rows): ?>
    <tr><td colspan="8" class="muted">No mismatches recorded.</td></tr>
  <?php else: foreach ($rows as $r): ?>
    <tr>
      <td><?= e($r['created_at']) ?></td>
      <td><code><?= e($r['source']) ?></code></td>
      <td>
        <?= e($r['contact_email'] ?? '—') ?>
        <?php if (!empty($r['booking_id'])): ?>
          <div class="muted"><?= e($r['booking_id']) ?></div>
        <?php endif; ?>
      </td>
      <td><?= e($r['preferred_date']) ?><div class="muted"><?= e($r['preferred_time']) ?></div></td>
      <td>
        <div class="muted">TZ: <?= e($r['preview_tz'] ?: '—') ?></div>
        <div><?= e($r['preview_start_iso'] ?: '—') ?></div>
        <div><?= e($r['preview_end_iso']   ?: '—') ?></div>
      </td>
      <td>
        <div class="muted">TZ: <?= e($r['expected_tz'] ?: '—') ?></div>
        <div><?= e($r['expected_start_iso'] ?: '—') ?></div>
        <div><?= e($r['expected_end_iso']   ?: '—') ?></div>
      </td>
      <td><?= e($r['error_message']) ?></td>
      <td class="muted">
        <?= e($r['ip_address'] ?: '—') ?>
        <?php if (!empty($r['user_agent'])): ?>
          <div title="<?= e($r['user_agent']) ?>"><?= e(mb_substr($r['user_agent'], 0, 40)) ?></div>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; endif; ?>
  </tbody>
</table>
<p class="muted">Showing latest <?= count($rows) ?> (max <?= $limit ?>).</p>
<?php admin_footer(); ?>
