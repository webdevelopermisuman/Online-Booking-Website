<?php
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/helpers.php';
$err = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $r = signup($_POST['email'] ?? '', $_POST['password'] ?? '', trim($_POST['full_name'] ?? ''), trim($_POST['phone'] ?? ''));
  if (!empty($r['error'])) $err = $r['error'];
  else { flash('Welcome to Garden Spot!'); redirect('/account.php'); }
}
?><!doctype html><html><head><meta charset="utf-8"><title>Sign up · Garden Spot</title>
<link rel="stylesheet" href="/assets/app.css"></head><body>
<?php include __DIR__ . '/../includes/nav.php'; ?>
<div class="container"><h1>Create an account</h1>
<?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>
<form method="post" class="form">
  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
  <div><label>Full name</label><input name="full_name" required></div>
  <div><label>Email</label><input type="email" name="email" required></div>
  <div><label>Phone</label><input name="phone" required></div>
  <div><label>Password (8+ chars)</label><input type="password" name="password" minlength="8" required></div>
  <button class="btn">Create account</button>
  <p class="muted">Already have one? <a href="/login.php">Sign in</a>.</p>
</form></div></body></html>
