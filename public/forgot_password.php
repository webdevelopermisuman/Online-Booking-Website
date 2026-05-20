<?php
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/helpers.php';
$sent = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  request_password_reset($_POST['email'] ?? '');
  $sent = true;
}
?><!doctype html><html><head><meta charset="utf-8"><title>Forgot password · Garden Spot</title>
<link rel="stylesheet" href="/assets/app.css"></head><body>
<?php include __DIR__ . '/../includes/nav.php'; ?>
<div class="container"><h1>Forgot your password?</h1>
<?php if ($sent): ?>
  <p>If an account exists for that email, we've sent a reset link.
     It expires in <?= PASSWORD_RESET_TTL_MINUTES ?> minutes. Check your inbox (and spam folder).</p>
  <p><a href="/login.php">Back to sign in</a></p>
<?php else: ?>
  <p class="muted">Enter the email on your account and we'll send you a reset link.</p>
  <form method="post" class="form">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <div><label>Email</label><input type="email" name="email" required autofocus></div>
    <button class="btn">Send reset link</button>
    <p class="muted"><a href="/login.php">Back to sign in</a></p>
  </form>
<?php endif; ?>
</div></body></html>
