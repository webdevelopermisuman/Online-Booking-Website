<?php
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/helpers.php';
$err = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  if (login($_POST['email'] ?? '', $_POST['password'] ?? '')) {
    redirect($_GET['next'] ?? '/account.php');
  }
  $err = 'Invalid email or password';
}
?><!doctype html><html><head><meta charset="utf-8"><title>Sign in · Garden Spot</title>
<link rel="stylesheet" href="/assets/app.css"></head><body>
<?php include __DIR__ . '/../includes/nav.php'; ?>
<div class="container"><h1>Sign in</h1>
<?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>
<form method="post" class="form">
  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
  <div><label>Email</label><input type="email" name="email" required></div>
  <div><label>Password</label><input type="password" name="password" required></div>
  <button class="btn">Sign in</button>
  <p class="muted"><a href="/forgot_password.php">Forgot your password?</a></p>
  <p class="muted">No account? <a href="/signup.php">Sign up</a>.</p>
</form></div></body></html>
