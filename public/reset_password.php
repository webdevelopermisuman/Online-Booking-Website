<?php
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/helpers.php';

$token = $_GET['token'] ?? $_POST['token'] ?? '';
$err = null;
$done = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $pw  = (string)($_POST['password'] ?? '');
  $pw2 = (string)($_POST['password2'] ?? '');
  if ($pw !== $pw2) {
    $err = 'Passwords do not match';
  } else {
    $err = consume_reset_token($token, $pw);
    if (!$err) $done = true;
  }
} else {
  // GET: validate token up-front so we can show a useful message
  if (!find_valid_reset_token($token)) {
    $err = 'This reset link is invalid or has expired. Please request a new one.';
  }
}
?><!doctype html><html><head><meta charset="utf-8"><title>Reset password · Garden Spot</title>
<link rel="stylesheet" href="/assets/app.css"></head><body>
<?php include __DIR__ . '/../includes/nav.php'; ?>
<div class="container"><h1>Choose a new password</h1>
<?php if ($done): ?>
  <p>Your password has been updated. You can now <a href="/login.php">sign in</a>.</p>
<?php elseif ($err && $_SERVER['REQUEST_METHOD'] === 'GET'): ?>
  <p class="error"><?= e($err) ?></p>
  <p><a class="btn" href="/forgot_password.php">Request a new link</a></p>
<?php else: ?>
  <?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>
  <form method="post" class="form">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <div><label>New password (8+ chars)</label>
      <input type="password" name="password" minlength="8" required autofocus></div>
    <div><label>Confirm new password</label>
      <input type="password" name="password2" minlength="8" required></div>
    <button class="btn">Update password</button>
  </form>
<?php endif; ?>
</div></body></html>
