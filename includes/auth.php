<?php
require_once __DIR__ . '/db.php';

function session_start_once(): void {
  if (session_status() === PHP_SESSION_NONE) {
    $cfg = require __DIR__ . '/config.php';
    session_name($cfg['session_name']);
    session_set_cookie_params([
      'httponly' => true, 'samesite' => 'Lax', 'path' => '/',
    ]);
    session_start();
  }
}

function current_user(): ?array {
  session_start_once();
  if (empty($_SESSION['uid'])) return null;
  $stmt = db()->prepare('SELECT u.id, u.email, p.full_name, p.phone FROM users u LEFT JOIN profiles p ON p.id = u.id WHERE u.id = ?');
  $stmt->execute([$_SESSION['uid']]);
  return $stmt->fetch() ?: null;
}

function require_login(): array {
  $u = current_user();
  if (!$u) { header('Location: /login.php?next=' . urlencode($_SERVER['REQUEST_URI'])); exit; }
  return $u;
}

function has_role(string $userId, string $role): bool {
  $stmt = db()->prepare('SELECT 1 FROM user_roles WHERE user_id = ? AND role = ?');
  $stmt->execute([$userId, $role]);
  return (bool) $stmt->fetchColumn();
}

function require_admin(): array {
  $u = require_login();
  if (!has_role($u['id'], 'admin')) { http_response_code(403); exit('Forbidden'); }
  return $u;
}

function login(string $email, string $password): bool {
  $stmt = db()->prepare('SELECT id, password_hash FROM users WHERE email = ?');
  $stmt->execute([strtolower(trim($email))]);
  $row = $stmt->fetch();
  if (!$row || !password_verify($password, $row['password_hash'])) return false;
  session_start_once();
  session_regenerate_id(true);
  $_SESSION['uid'] = $row['id'];
  return true;
}

function signup(string $email, string $password, string $fullName, string $phone): array {
  $email = strtolower(trim($email));
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return ['error' => 'Invalid email'];
  if (strlen($password) < 8) return ['error' => 'Password must be at least 8 characters'];
  $pdo = db();
  $exists = $pdo->prepare('SELECT 1 FROM users WHERE email = ?');
  $exists->execute([$email]);
  if ($exists->fetchColumn()) return ['error' => 'An account with that email already exists'];
  $id = uuid();
  $pdo->beginTransaction();
  try {
    $pdo->prepare('INSERT INTO users (id, email, password_hash) VALUES (?, ?, ?)')
        ->execute([$id, $email, password_hash($password, PASSWORD_DEFAULT)]);
    $pdo->prepare('INSERT INTO profiles (id, full_name, phone) VALUES (?, ?, ?)')
        ->execute([$id, $fullName, $phone]);
    $pdo->prepare('INSERT INTO user_roles (id, user_id, role) VALUES (?, ?, "user")')
        ->execute([uuid(), $id]);
    $pdo->commit();
  } catch (Throwable $e) { $pdo->rollBack(); return ['error' => 'Could not create account']; }
  session_start_once();
  session_regenerate_id(true);
  $_SESSION['uid'] = $id;
  return ['id' => $id];
}

function logout(): void {
  session_start_once();
  $_SESSION = [];
  session_destroy();
}

function csrf_token(): string {
  session_start_once();
  if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
  return $_SESSION['csrf'];
}

function csrf_check(): void {
  session_start_once();
  $t = $_POST['csrf'] ?? '';
  if (!hash_equals($_SESSION['csrf'] ?? '', $t)) { http_response_code(400); exit('Bad CSRF'); }
}

// ---------------------------------------------------------------
// Password reset (email token) — hash-stored, single-use, 1h TTL
// ---------------------------------------------------------------
const PASSWORD_RESET_TTL_MINUTES = 60;

function hash_reset_token(string $raw): string {
  return hash('sha256', $raw);
}

/**
 * Always returns true (no user enumeration). If the email matches a user,
 * a token row is created and an email is dispatched.
 */
function request_password_reset(string $email): bool {
  $email = strtolower(trim($email));
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return true;
  $pdo = db();
  $st = $pdo->prepare('SELECT id FROM users WHERE email = ?');
  $st->execute([$email]);
  $uid = $st->fetchColumn();
  if (!$uid) return true;

  // Invalidate prior unused tokens for this user
  $pdo->prepare('UPDATE password_reset_tokens SET used_at = NOW()
                 WHERE user_id = ? AND used_at IS NULL')->execute([$uid]);

  $raw   = bin2hex(random_bytes(32)); // 64 chars, ~256 bits
  $hash  = hash_reset_token($raw);
  $exp   = (new DateTime('+' . PASSWORD_RESET_TTL_MINUTES . ' minutes'))->format('Y-m-d H:i:s');
  $ip    = $_SERVER['REMOTE_ADDR'] ?? null;

  $pdo->prepare('INSERT INTO password_reset_tokens
                 (id, user_id, token_hash, expires_at, created_ip)
                 VALUES (?,?,?,?,?)')
      ->execute([uuid(), $uid, $hash, $exp, $ip]);

  send_password_reset_email($email, $raw);
  return true;
}

function send_password_reset_email(string $email, string $rawToken): void {
  $cfg = require __DIR__ . '/config.php';
  $url = rtrim($cfg['app_url'], '/') . '/reset_password.php?token=' . urlencode($rawToken);
  $subject = 'Reset your Garden Spot password';
  $body = "Hi,\n\nWe received a request to reset your password.\n"
        . "Click the link below within " . PASSWORD_RESET_TTL_MINUTES . " minutes:\n\n"
        . $url . "\n\n"
        . "If you didn't request this, you can safely ignore this email.\n\n"
        . "— Garden Spot";
  @mail($email, $subject, $body, "From: {$cfg['mail_from']}\r\n");
}

/** Returns ['user_id' => ..., 'token_id' => ...] or null if invalid/expired/used. */
function find_valid_reset_token(string $rawToken): ?array {
  if ($rawToken === '') return null;
  $hash = hash_reset_token($rawToken);
  $st = db()->prepare('SELECT id, user_id FROM password_reset_tokens
                       WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()');
  $st->execute([$hash]);
  $row = $st->fetch();
  return $row ? ['token_id' => $row['id'], 'user_id' => $row['user_id']] : null;
}

function consume_reset_token(string $rawToken, string $newPassword): ?string {
  if (strlen($newPassword) < 8) return 'Password must be at least 8 characters';
  $row = find_valid_reset_token($rawToken);
  if (!$row) return 'This reset link is invalid or has expired';
  $pdo = db();
  $pdo->beginTransaction();
  try {
    $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
        ->execute([password_hash($newPassword, PASSWORD_DEFAULT), $row['user_id']]);
    $pdo->prepare('UPDATE password_reset_tokens SET used_at = NOW() WHERE id = ?')
        ->execute([$row['token_id']]);
    // Invalidate any other outstanding tokens for this user
    $pdo->prepare('UPDATE password_reset_tokens SET used_at = NOW()
                   WHERE user_id = ? AND used_at IS NULL')
        ->execute([$row['user_id']]);
    $pdo->commit();
  } catch (Throwable $e) {
    $pdo->rollBack();
    return 'Could not reset password, please try again';
  }
  return null;
}

// CSRF helpers (in case not already defined elsewhere)
if (!function_exists('csrf_token')) {
  function csrf_token(): string {
    session_start_once();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
  }
  function csrf_check(): void {
    session_start_once();
    $t = $_POST['csrf'] ?? '';
    if (!is_string($t) || !hash_equals($_SESSION['csrf'] ?? '', $t)) {
      http_response_code(400); exit('Invalid CSRF token');
    }
  }
}
