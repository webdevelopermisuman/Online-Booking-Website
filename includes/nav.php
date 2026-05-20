<?php
require_once __DIR__ . '/auth.php';
$u = current_user();
$isAdmin = $u && has_role($u['id'], 'admin');
?>
<header class="nav">
  <a class="brand" href="/">🌿 Garden Spot</a>
  <nav>
    <a href="/#services">Services</a>
    <a href="/book.php">Book</a>
    <?php if ($u): ?>
      <a href="/account.php">Account</a>
      <?php if ($isAdmin): ?><a href="/admin/">Admin</a><?php endif; ?>
      <a href="/logout.php">Sign out</a>
    <?php else: ?>
      <a href="/login.php">Sign in</a>
    <?php endif; ?>
  </nav>
</header>
<?php if ($msg = flash()): ?><div class="flash"><?= e($msg) ?></div><?php endif; ?>
