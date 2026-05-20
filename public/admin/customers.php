<?php
require __DIR__ . '/../../includes/admin_layout.php';
admin_header('Customers');
$pdo = db();
$search = trim($_GET['q'] ?? '');
$where = ''; $args = [];
if ($search !== '') {
  $s = '%' . str_replace(['%','_'], ['\\%','\\_'], $search) . '%';
  $where = ' WHERE p.full_name LIKE ? OR p.phone LIKE ? OR u.email LIKE ?';
  array_push($args, $s, $s, $s);
}
$sql = 'SELECT p.id, p.full_name, p.phone, u.email, p.created_at,
        (SELECT COUNT(*) FROM bookings b WHERE b.user_id = p.id) AS bookings_count,
        (SELECT MAX(created_at) FROM bookings b WHERE b.user_id = p.id) AS last_booking_at
        FROM profiles p LEFT JOIN users u ON u.id = p.id'
     . $where . ' ORDER BY p.created_at DESC LIMIT 200';
$st = $pdo->prepare($sql); $st->execute($args);
$rows = $st->fetchAll();
?>
<h1>Customers <span class="muted">(<?= count($rows) ?>)</span></h1>
<form class="filters" method="get">
  <div><label>Search</label><input name="q" value="<?= e($search) ?>" placeholder="name, phone or email"></div>
  <div><button class="btn">Search</button></div>
  <div><a class="btn secondary" href="/admin/customers.php">Reset</a></div>
</form>
<table class="adm">
  <thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Bookings</th><th>Last booking</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= e($r['full_name'] ?: '—') ?></td>
      <td><?= e($r['email'] ?? '—') ?></td>
      <td><?= e($r['phone'] ?: '—') ?></td>
      <td><?= (int)$r['bookings_count'] ?></td>
      <td class="muted"><?= e($r['last_booking_at'] ?: '—') ?></td>
      <td><a href="/admin/customer.php?id=<?= e($r['id']) ?>">View →</a></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="6" class="muted" style="text-align:center;padding:30px">No customers found.</td></tr><?php endif; ?>
  </tbody>
</table>
<?php admin_footer();
