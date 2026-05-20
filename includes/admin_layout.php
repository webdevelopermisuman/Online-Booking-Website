<?php
// Usage:  admin_header('Bookings'); ...content...; admin_footer();
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/helpers.php';

function admin_header(string $title): void {
  $u = require_admin();
  $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '';
  $active = fn(string $p) => str_starts_with($path, $p) ? 'active' : '';
  ?><!doctype html><html><head><meta charset="utf-8"><title><?= e($title) ?> · Admin</title>
<link rel="stylesheet" href="/assets/app.css">
<link rel="stylesheet" href="/assets/site/admin.css">
</head><body>
<aside class="admin-side">
  <div class="brand">🌿 Garden Spot Admin</div>
  <a class="<?= $active('/admin/index') ?: $active('/admin/') ?>" href="/admin/">Dashboard</a>
  <a class="<?= $active('/admin/bookings') ?: $active('/admin/booking') ?>" href="/admin/bookings.php">Bookings</a>
  <a class="<?= $active('/admin/customers') ?: $active('/admin/customer') ?>" href="/admin/customers.php">Customers</a>
  <a class="<?= $active('/admin/emails') ?>" href="/admin/emails.php">Email log</a>
  <a class="<?= $active('/admin/preview-audit') ?>" href="/admin/preview-audit.php">Preview audit</a>
  <a href="/account.php" style="margin-top:20px">← Back to site</a>
  <a href="/logout.php">Sign out</a>
</aside>
<main class="admin-main">
<?php if ($msg = flash()): ?><div class="flash"><?= e($msg) ?></div><?php endif; ?>
<?php
}

function admin_footer(): void { echo "</main></body></html>"; }
