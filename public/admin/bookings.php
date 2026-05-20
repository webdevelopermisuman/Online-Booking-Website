<?php
require __DIR__ . '/../../includes/admin_layout.php';
admin_header('Bookings');

$pdo = db();
$search = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? 'all';
$from = $_GET['from'] ?? '';
$to   = $_GET['to'] ?? '';

$where = []; $args = [];
$statuses = ['all','pending','confirmed','rescheduled','completed','cancelled'];
if (!in_array($status, $statuses, true)) $status = 'all';
if ($status !== 'all') { $where[] = 'status = ?'; $args[] = $status; }
if ($from && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $where[] = 'preferred_date >= ?'; $args[] = $from; }
if ($to   && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   { $where[] = 'preferred_date <= ?'; $args[] = $to; }
if ($search !== '') {
  $s = '%' . str_replace(['%','_'], ['\\%','\\_'], $search) . '%';
  $where[] = '(contact_name LIKE ? OR contact_email LIKE ? OR address LIKE ?)';
  array_push($args, $s, $s, $s);
}
$sql = 'SELECT id,contact_name,contact_email,preferred_date,preferred_time,status,address,created_at FROM bookings'
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
     . ' ORDER BY preferred_date DESC LIMIT 200';
$st = $pdo->prepare($sql); $st->execute($args);
$rows = $st->fetchAll();
?>
<h1>Bookings <span class="muted">(<?= count($rows) ?>)</span></h1>
<form class="filters" method="get">
  <div><label>Search</label><input name="q" value="<?= e($search) ?>" placeholder="name, email, address"></div>
  <div><label>Status</label>
    <select name="status">
      <?php foreach ($statuses as $s): ?>
        <option value="<?= e($s) ?>" <?= $s===$status?'selected':'' ?>><?= e(ucfirst($s)) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div><label>From</label><input type="date" name="from" value="<?= e($from) ?>"></div>
  <div><label>To</label><input type="date" name="to" value="<?= e($to) ?>"></div>
  <div><button class="btn">Filter</button></div>
  <div><a class="btn secondary" href="/admin/bookings.php">Reset</a></div>
</form>

<table class="adm">
  <thead><tr><th>Contact</th><th>When</th><th>Status</th><th>Address</th><th>Created</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $b): ?>
    <tr>
      <td><strong><?= e($b['contact_name']) ?></strong><br><span class="muted"><?= e($b['contact_email']) ?></span></td>
      <td><?= e($b['preferred_date']) ?><br><span class="muted"><?= e($b['preferred_time']) ?></span></td>
      <td><span class="badge <?= e($b['status']) ?>"><?= e($b['status']) ?></span></td>
      <td><?= e($b['address']) ?></td>
      <td class="muted"><?= e($b['created_at']) ?></td>
      <td><a href="/admin/booking.php?id=<?= e($b['id']) ?>">Manage →</a></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="6" class="muted" style="text-align:center;padding:30px">No bookings match your filters.</td></tr><?php endif; ?>
  </tbody>
</table>
<?php admin_footer();
