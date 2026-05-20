<?php
// Front controller. Serves the verbatim HTML/CSS/JS snapshots of the React app
// and routes form POSTs into the PHP backend.

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Static asset passthrough — let the webserver handle if configured;
// fallback for `php -S`:
if (preg_match('#^/(assets|favicon\.ico|robots\.txt)#', $path)) {
  $file = __DIR__ . $path;
  if (is_file($file)) {
    $mime = [
      'css' => 'text/css', 'js' => 'application/javascript',
      'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
      'svg' => 'image/svg+xml', 'ico' => 'image/x-icon', 'webp' => 'image/webp',
      'txt' => 'text/plain', 'woff' => 'font/woff', 'woff2' => 'font/woff2',
    ];
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    if (isset($mime[$ext])) header('Content-Type: ' . $mime[$ext]);
    readfile($file);
    return true;
  }
  http_response_code(404); return true;
}

// TanStack `_serverFn/<sha256>` RPC calls from the bundled React app.
if (preg_match('#^/_serverFn/#', $path)) {
  include __DIR__ . '/_serverfn.php';
  return true;
}

switch ($path) {
  case '/':
  case '/index.php':
    include __DIR__ . '/home.php';
    break;

  case '/auth':
    // The captured /auth React page calls Supabase Auth directly from the
    // browser — those requests go to Supabase's hosted URL and can't be
    // answered by this PHP backend. Send users to the PHP-backed flow.
    header('Location: /login.php'); exit;
    break;

  case '/account.php':
  case '/booking.php':
  case '/book.php':
  case '/login.php':
  case '/signup.php':
  case '/logout.php':
  case '/forgot_password.php':
  case '/reset_password.php':
    // These PHP pages already exist alongside the static snapshots —
    // PHP's built-in router will dispatch them directly when they exist on disk.
    $f = __DIR__ . $path;
    if (is_file($f)) { include $f; break; }
    http_response_code(404); echo 'Not found';
    break;

  default:
    http_response_code(404);
    echo '<h1>404</h1><p>This route was not part of the public snapshot. Add the page or sign in via <a href="/auth">/auth</a>.</p>';
}
