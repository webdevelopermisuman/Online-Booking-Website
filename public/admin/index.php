<?php
require __DIR__ . '/../../includes/admin_layout.php';
admin_header('Dashboard');

$pdo = db();
$today = date('Y-m-d');
$weekEnd = date('Y-m-d', strtotime('+7 days'));

$c = fn(string $sql, array $a = []) => (int)$pdo->prepare("SELECT COUNT(*) FROM bookings $sql")->execute($a) ? (int)$pdo->prepare("SELECT COUNT(*) FROM bookings $sql")->execute($a) : 0;
// simpler:
function ct(PDO $pdo, string $where = '', array $args = []): int {
  $st = $pdo->prepare('SELECT COUNT(*) FROM bookings' . ($where ? " WHERE $where" : ''));
  $st->execute($args);
  return (int)$st->fetchColumn();
}
$total     = ct($pdo);
$pending   = ct($pdo, 'status = ?', ['pending']);
$confirmed = ct($pdo, 'status = ?', ['confirmed']);
$cancelled = ct($pdo, 'status = ?', ['cancelled']);
$todayCt   = ct($pdo, 'preferred_date = ?', [$today]);
$weekCt    = ct($pdo, "preferred_date >= ? AND preferred_date <= ? AND status IN ('pending','confirmed','rescheduled')", [$today, $weekEnd]);

$recent = $pdo->query('SELECT id,contact_name,preferred_date,preferred_time,status,services,created_at FROM bookings ORDER BY created_at DESC LIMIT 8')->fetchAll();
?>
<h1>Dashboard</h1>
<div class="kpis">
  <div class="kpi"><div class="n"><?= $total ?></div><div class="l">Total bookings</div></div>
  <div class="kpi"><div class="n"><?= $todayCt ?></div><div class="l">Today</div></div>
  <div class="kpi"><div class="n"><?= $weekCt ?></div><div class="l">Next 7 days</div></div>
  <div class="kpi"><div class="n"><?= $pending ?></div><div class="l">Pending</div></div>
  <div class="kpi"><div class="n"><?= $confirmed ?></div><div class="l">Confirmed</div></div>
  <div class="kpi"><div class="n"><?= $cancelled ?></div><div class="l">Cancelled</div></div>
</div>

<h2>Recent bookings</h2>
<table class="adm">
  <thead><tr><th>Contact</th><th>When</th><th>Status</th><th>Services</th><th>Created</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($recent as $b): $svcs = json_decode($b['services'], true) ?: []; ?>
    <tr>
      <td><?= e($b['contact_name']) ?></td>
      <td><?= e($b['preferred_date']) ?> · <?= e($b['preferred_time']) ?></td>
      <td><span class="badge <?= e($b['status']) ?>"><?= e($b['status']) ?></span></td>
      <td><?= e(implode(', ', array_map(fn($s)=>$s['id'],$svcs))) ?></td>
      <td class="muted"><?= e($b['created_at']) ?></td>
      <td><a href="/admin/booking.php?id=<?= e($b['id']) ?>">View →</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php admin_footer();
