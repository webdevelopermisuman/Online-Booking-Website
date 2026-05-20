<?php
require __DIR__ . '/../../includes/admin_layout.php';
require_admin();
$pdo = db();
$uid = (string)($_GET['id'] ?? '');
$st = $pdo->prepare('SELECT p.*, u.email FROM profiles p LEFT JOIN users u ON u.id = p.id WHERE p.id = ?');
$st->execute([$uid]);
$cust = $st->fetch();
if (!$cust) { http_response_code(404); admin_header('Not found'); echo '<h1>Customer not found</h1>'; admin_footer(); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $full = trim($_POST['full_name'] ?? '');
  $phone = trim($_POST['phone'] ?? '');
  $err = null;
  if ($full !== '' && (strlen($full) < 1 || strlen($full) > 120)) $err = 'Invalid name';
  if ($phone !== '' && !preg_match('/^[+\d][\d\s().-]{6,}$/', $phone)) $err = 'Invalid phone';
  if ($err) { flash($err); }
  else {
    $pdo->prepare('UPDATE profiles SET full_name = ?, phone = ?, updated_at = NOW() WHERE id = ?')
        ->execute([$full ?: null, $phone ?: null, $uid]);
    flash('Customer updated.');
  }
  redirect('/admin/customer.php?id=' . urlencode($uid));
}

$bs = $pdo->prepare('SELECT id,preferred_date,preferred_time,status,services,created_at FROM bookings WHERE user_id = ? ORDER BY created_at DESC');
$bs->execute([$uid]);
$bookings = $bs->fetchAll();

admin_header('Customer ' . ($cust['full_name'] ?: $cust['email']));
?>
<p><a href="/admin/customers.php">← All customers</a></p>
<h1><?= e($cust['full_name'] ?: $cust['email']) ?></h1>
<p class="muted"><?= e($cust['email']) ?> · ID <?= e($cust['id']) ?></p>

<form method="post" class="card" style="background:#fff;padding:18px;border-radius:8px;box-shadow:0 1px 3px rgba(0,0,0,.06);max-width:600px">
  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
  <div class="row">
    <div><label>Full name</label><input name="full_name" value="<?= e($cust['full_name'] ?? '') ?>"></div>
    <div><label>Phone</label><input name="phone" value="<?= e($cust['phone'] ?? '') ?>"></div>
  </div>
  <button class="btn">Save</button>
</form>

<h2 style="margin-top:30px">Bookings (<?= count($bookings) ?>)</h2>
<table class="adm">
  <thead><tr><th>When</th><th>Status</th><th>Services</th><th>Created</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($bookings as $b): $svcs = json_decode($b['services'], true) ?: []; ?>
    <tr>
      <td><?= e($b['preferred_date']) ?> · <?= e($b['preferred_time']) ?></td>
      <td><span class="badge <?= e($b['status']) ?>"><?= e($b['status']) ?></span></td>
      <td><?= e(implode(', ', array_map(fn($s)=>$s['id'],$svcs))) ?></td>
      <td class="muted"><?= e($b['created_at']) ?></td>
      <td><a href="/admin/booking.php?id=<?= e($b['id']) ?>">View →</a></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$bookings): ?><tr><td colspan="5" class="muted" style="text-align:center;padding:30px">No bookings yet.</td></tr><?php endif; ?>
  </tbody>
</table>
<?php admin_footer();
