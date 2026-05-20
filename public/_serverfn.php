<?php
// Router for TanStack `_serverFn/<id>` calls produced by the bundled React app.
// IDs are SHA-256 hashes the TSS Vite plugin assigns to each createServerFn —
// extracted from public/assets/index-*.js and booking.functions-*.js.
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/services.php';
require __DIR__ . '/../includes/seroval.php';
require __DIR__ . '/../includes/mail.php';
require __DIR__ . '/../includes/preview_audit.php';

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (!preg_match('#^/_serverFn/([a-f0-9]{64})$#', $path, $m)) {
  serverfn_error('Not a server function URL', 404);
}
$id = $m[1];

// id -> [method, handler, requires_admin]
$map = [
  // booking.functions.ts
  'd5d1516df3b15f9b01e23ed40cda22b58728aafe46e1ea4dd526f9df75ede78c' => ['POST','fn_create_booking',         false],
  '9c074d156c208e10ef22277a9a6d902b9735e8cd83a2b8d77003ed33c5bd7cf9' => ['POST','fn_get_booking_pdf_url',    false],
  '002f2d9672b0a3b55f058c33da206387ef726f18ea9077e576fbbc84304ba36d' => ['POST','fn_get_booking_receipt_url',false],
  // admin.functions.ts
  '580016288dfebc01a7fcef2adc8a992bda2cf72a0b82855829bc8df91918caf4' => ['GET', 'fn_get_current_role',       false],
  '3532c04fff09cf0934d86177e6a48e1c73ede2fae632fe8530d64f0840e21236' => ['GET', 'fn_get_dashboard_stats',    true ],
  'c9a9a52b5fc63be3d469bba72091278aa72096a847ce75d9e200e278f3d5cea4' => ['POST','fn_admin_list_bookings',    true ],
  '9cbfa2c3e56ce0ab376f5bf86d85d227ea84ee05c6795ac4ec1b829b7ea1f189' => ['POST','fn_admin_get_booking',      true ],
  'af5ce6f1fce4cc635e39d9007bda2b619998387de6be9383de7670a89d34a6a0' => ['POST','fn_admin_update_booking',   true ],
  'fa7cde71d4144d82d4c3408d2b583e0f2fada941503de8cfbd7a477e39b3de46' => ['POST','fn_admin_list_customers',   true ],
  'd0726e0392c38907efd88444621b2f2291442a19761d085290f70f0850320c06' => ['POST','fn_admin_get_customer',     true ],
  '156f66d3bfcb3d160a494dcd8786844de221bf5b652876fc103c7c4d263306bc' => ['POST','fn_admin_update_customer',  true ],
];

if (!isset($map[$id])) serverfn_error('Unknown server function', 404);
[$method, $fn, $needsAdmin] = $map[$id];
if ($_SERVER['REQUEST_METHOD'] !== $method) serverfn_error('Method not allowed', 405);

if ($needsAdmin) {
  $u = current_user();
  if (!$u) serverfn_error('Sign in required.', 401);
  if (!has_role($u['id'], 'admin')) serverfn_error('Forbidden: admin role required.', 403);
}

$data = $method === 'POST' ? serverfn_input() : serverfn_input_get();
$fn($data);

// ---------------- helpers ----------------

function is_uuid(string $s): bool {
  return (bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $s);
}
function decode_services_col($v): array {
  if (is_array($v)) return $v;
  if (is_string($v) && $v !== '') { $d = json_decode($v, true); return is_array($d) ? $d : []; }
  return [];
}
function like_escape(string $s): string {
  return str_replace(['%', '_'], ['\\%', '\\_'], $s);
}
function clean_search(string $s): string {
  return str_replace([',', '%'], '', $s);
}

// ---------------- booking handlers ----------------

function fn_get_current_role(array $_data): void {
  $u = current_user();
  if (!$u) { serverfn_respond(['isAdmin' => false, 'roles' => []]); }
  $st = db()->prepare('SELECT role FROM user_roles WHERE user_id = ?');
  $st->execute([$u['id']]);
  $roles = array_map(fn($r) => (string)$r['role'], $st->fetchAll());
  serverfn_respond(['isAdmin' => in_array('admin', $roles, true), 'roles' => $roles]);
}

function fn_create_booking(array $data): void {
  $services     = $data['services']        ?? [];
  $notes        = trim((string)($data['additionalNotes'] ?? ''));
  $date         = (string)($data['preferredDate']  ?? '');
  $time         = (string)($data['preferredTime']  ?? '');
  $contactName  = trim((string)($data['contactName']  ?? ''));
  $contactEmail = trim((string)($data['contactEmail'] ?? ''));
  $contactPhone = trim((string)($data['contactPhone'] ?? ''));
  $address      = trim((string)($data['address']      ?? ''));

  if (!is_array($services) || count($services) < 1 || count($services) > 20)
    serverfn_respond(['ok' => false, 'error' => 'Choose at least one service.']);
  if ($e = validate_slot($date, $time))
    serverfn_respond(['ok' => false, 'error' => $e]);
  $previewPost = [
    'preview_tz'        => (string)($data['previewTz']        ?? ''),
    'preview_start_iso' => (string)($data['previewStartIso']  ?? ''),
    'preview_end_iso'   => (string)($data['previewEndIso']    ?? ''),
  ];
  $previewAuditId = null;
  if ($e = ics_validate_preview($date, $time, $previewPost)) {
    // Log the mismatch but do not block — booking_id is backfilled
    // after successful insert so admins can trace the mismatch.
    $previewAuditId = preview_audit_log_mismatch([
      'source'            => 'serverfn',
      'error'             => $e,
      'preferred_date'    => $date,
      'preferred_time'    => $time,
      'preview_tz'        => $previewPost['preview_tz'],
      'preview_start_iso' => $previewPost['preview_start_iso'],
      'preview_end_iso'   => $previewPost['preview_end_iso'],
      'contact_email'     => $contactEmail,
    ]);
  }
  if (!filter_var($contactEmail, FILTER_VALIDATE_EMAIL))
    serverfn_respond(['ok' => false, 'error' => 'Invalid email address.']);
  if (mb_strlen($contactName) < 2 || mb_strlen($contactName) > 120)
    serverfn_respond(['ok' => false, 'error' => 'Please give us your name.']);
  if (!preg_match('/^[+\d][\d\s().-]{6,}$/', $contactPhone))
    serverfn_respond(['ok' => false, 'error' => 'Invalid phone number.']);
  if (mb_strlen($address) < 5 || mb_strlen($address) > 500)
    serverfn_respond(['ok' => false, 'error' => 'Please give us your address.']);
  if (mb_strlen($notes) > 2000)
    serverfn_respond(['ok' => false, 'error' => 'Keep notes under 2000 characters.']);

  $clean = [];
  foreach ($services as $s) {
    if (!is_array($s) || empty($s['id'])) continue;
    $svc = service_by_id((string)$s['id']);
    if (!$svc) continue;
    $freq = $s['frequency'] ?? 'one-off';
    if (!array_key_exists($freq, FREQUENCIES)) $freq = 'one-off';
    $entry = ['id' => $svc['id'], 'frequency' => $freq, 'addons' => (object)[]];
    if (!empty($s['addons']) && is_array($s['addons'])) {
      $addons = [];
      foreach ($s['addons'] as $k => $v) {
        if (is_string($v) || is_numeric($v)) $addons[(string)$k] = $v;
      }
      if ($addons) $entry['addons'] = $addons;
    }
    $clean[] = $entry;
  }
  if (!$clean) serverfn_respond(['ok' => false, 'error' => 'No valid services in selection.']);

  $pdo = db();
  if (slot_taken($pdo, $date, $time))
    serverfn_respond(['ok' => false, 'error' => 'That slot is no longer available — pick another.']);

  $user = current_user();
  $id = uuid();
  $pdo->prepare('INSERT INTO bookings
      (id,user_id,services,additional_notes,preferred_date,preferred_time,
       contact_name,contact_email,contact_phone,address)
      VALUES (?,?,?,?,?,?,?,?,?,?)')
      ->execute([
        $id, $user['id'] ?? null, json_encode($clean),
        $notes !== '' ? $notes : null,
        $date, $time,
        $contactName, $contactEmail, $contactPhone, $address,
      ]);

  if ($previewAuditId) preview_audit_attach_booking($previewAuditId, $id);

  send_booking_confirmation([
    'id' => $id, 'user_id' => $user['id'] ?? null, 'services' => $clean,
    'preferred_date' => $date, 'preferred_time' => $time,
    'contact_name' => $contactName, 'contact_email' => $contactEmail,
    'contact_phone' => $contactPhone, 'address' => $address,
    'status' => 'pending', 'additional_notes' => $notes,
  ]);

  serverfn_respond(['ok' => true, 'id' => $id, 'pdfUrl' => null]);
}

function fn_get_booking_pdf_url(array $data): void {
  $u = current_user();
  if (!$u) serverfn_respond(['ok' => false, 'error' => 'Sign in required.'], 401);
  $bid = (string)($data['bookingId'] ?? '');
  if ($bid === '') serverfn_respond(['ok' => false, 'error' => 'Missing bookingId.']);
  $st = db()->prepare('SELECT user_id FROM bookings WHERE id = ?');
  $st->execute([$bid]);
  $row = $st->fetch();
  if (!$row) serverfn_respond(['ok' => false, 'error' => 'Booking not found.']);
  if (!has_role($u['id'], 'admin') && $row['user_id'] !== $u['id'])
    serverfn_respond(['ok' => false, 'error' => 'Forbidden.'], 403);
  serverfn_respond(['ok' => true, 'url' => "/booking.php?id=" . urlencode($bid) . "&print=1"]);
}

function fn_get_booking_receipt_url(array $data): void {
  $u = current_user();
  if (!$u) serverfn_respond(['ok' => false, 'error' => 'Sign in required.'], 401);
  $bid = (string)($data['bookingId'] ?? '');
  if ($bid === '') serverfn_respond(['ok' => false, 'error' => 'Missing bookingId.']);
  $st = db()->prepare('SELECT user_id,status FROM bookings WHERE id = ?');
  $st->execute([$bid]);
  $row = $st->fetch();
  if (!$row) serverfn_respond(['ok' => false, 'error' => 'Booking not found.']);
  if (!has_role($u['id'], 'admin') && $row['user_id'] !== $u['id'])
    serverfn_respond(['ok' => false, 'error' => 'Forbidden.'], 403);
  if (!in_array($row['status'], ['confirmed','completed'], true))
    serverfn_respond(['ok' => false, 'error' => 'Receipt is available once the booking is confirmed.']);
  serverfn_respond(['ok' => true, 'url' => "/booking.php?id=" . urlencode($bid) . "&receipt=1"]);
}

// ---------------- admin handlers ----------------

function fn_get_dashboard_stats(array $_data): void {
  $pdo = db();
  $today = date('Y-m-d');
  $weekEnd = date('Y-m-d', strtotime('+7 days'));

  $count = function (string $where = '', array $args = []) use ($pdo): int {
    $sql = 'SELECT COUNT(*) FROM bookings' . ($where ? " WHERE $where" : '');
    $st = $pdo->prepare($sql); $st->execute($args);
    return (int)$st->fetchColumn();
  };

  $total     = $count();
  $pending   = $count('status = ?', ['pending']);
  $confirmed = $count('status = ?', ['confirmed']);
  $cancelled = $count('status = ?', ['cancelled']);
  $todayCount= $count('preferred_date = ?', [$today]);
  $upcoming  = $count('preferred_date >= ? AND preferred_date <= ? AND status IN (?,?,?)',
                      [$today, $weekEnd, 'pending','confirmed','rescheduled']);

  $st = $pdo->query('SELECT id,contact_name,preferred_date,preferred_time,status,services,created_at
                     FROM bookings ORDER BY created_at DESC LIMIT 8');
  $recent = [];
  foreach ($st->fetchAll() as $r) {
    $r['services'] = decode_services_col($r['services']);
    $recent[] = $r;
  }

  serverfn_respond([
    'total' => $total, 'pending' => $pending, 'confirmed' => $confirmed,
    'cancelled' => $cancelled, 'today' => $todayCount,
    'upcomingWeek' => $upcoming, 'recent' => $recent,
  ]);
}

function fn_admin_list_bookings(array $data): void {
  $search = trim((string)($data['search'] ?? ''));
  $status = (string)($data['status'] ?? 'all');
  $from   = (string)($data['from'] ?? '');
  $to     = (string)($data['to'] ?? '');
  $limit  = (int)($data['limit'] ?? 100);
  if ($limit < 1) $limit = 1;
  if ($limit > 200) $limit = 200;

  $allowedStatus = ['all','pending','confirmed','rescheduled','completed','cancelled'];
  if (!in_array($status, $allowedStatus, true)) $status = 'all';

  $where = []; $args = [];
  if ($status !== 'all') { $where[] = 'status = ?'; $args[] = $status; }
  if ($from && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $where[] = 'preferred_date >= ?'; $args[] = $from; }
  if ($to   && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   { $where[] = 'preferred_date <= ?'; $args[] = $to; }
  if ($search !== '') {
    $s = '%' . like_escape(clean_search($search)) . '%';
    $where[] = '(contact_name LIKE ? OR contact_email LIKE ? OR address LIKE ?)';
    array_push($args, $s, $s, $s);
  }

  $sql = 'SELECT id,user_id,contact_name,contact_email,contact_phone,address,
                 preferred_date,preferred_time,status,services,created_at,updated_at
          FROM bookings'
       . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
       . ' ORDER BY preferred_date DESC LIMIT ' . $limit;

  try {
    $st = db()->prepare($sql); $st->execute($args);
    $rows = $st->fetchAll();
    foreach ($rows as &$r) $r['services'] = decode_services_col($r['services']);
    unset($r);
    serverfn_respond(['ok' => true, 'bookings' => $rows]);
  } catch (Throwable $e) {
    error_log('adminListBookings: ' . $e->getMessage());
    serverfn_respond(['ok' => false, 'error' => 'Could not load bookings']);
  }
}

function fn_admin_get_booking(array $data): void {
  $id = (string)($data['id'] ?? '');
  if (!is_uuid($id)) serverfn_respond(['ok' => false, 'error' => 'Booking not found']);
  $pdo = db();
  $st = $pdo->prepare('SELECT * FROM bookings WHERE id = ?');
  $st->execute([$id]);
  $booking = $st->fetch();
  if (!$booking) serverfn_respond(['ok' => false, 'error' => 'Booking not found']);
  $booking['services'] = decode_services_col($booking['services']);

  $st = $pdo->prepare('SELECT * FROM booking_status_events WHERE booking_id = ? ORDER BY created_at DESC');
  $st->execute([$id]);
  $events = $st->fetchAll();

  $st = $pdo->prepare('SELECT * FROM booking_change_requests WHERE booking_id = ? ORDER BY created_at DESC');
  $st->execute([$id]);
  $changeRequests = $st->fetchAll();

  serverfn_respond(['ok' => true, 'booking' => $booking, 'events' => $events, 'changeRequests' => $changeRequests]);
}

function fn_admin_update_booking(array $data): void {
  $id = (string)($data['id'] ?? '');
  if (!is_uuid($id)) serverfn_respond(['ok' => false, 'error' => 'Booking not found']);

  $statuses = ['pending','confirmed','rescheduled','completed','cancelled'];
  $patch = []; $args = [];

  $maybeStr = function (string $key, ?int $min = null, ?int $max = null, ?string $regex = null) use ($data, &$patch, &$args) {
    if (!array_key_exists($key, $data)) return null;
    $v = $data[$key];
    if ($v === null) return null;
    $v = trim((string)$v);
    if ($min !== null && mb_strlen($v) < $min) return "Invalid $key";
    if ($max !== null && mb_strlen($v) > $max) return "Invalid $key";
    if ($regex && !preg_match($regex, $v))     return "Invalid $key";
    return $v;
  };

  if (array_key_exists('status', $data)) {
    if (!in_array($data['status'], $statuses, true)) serverfn_respond(['ok' => false, 'error' => 'Invalid status']);
    $patch[] = 'status = ?'; $args[] = $data['status'];
  }
  if (array_key_exists('preferredDate', $data)) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$data['preferredDate'])) serverfn_respond(['ok'=>false,'error'=>'Invalid date']);
    $patch[] = 'preferred_date = ?'; $args[] = $data['preferredDate'];
  }
  if (array_key_exists('preferredTime', $data)) {
    if (!in_array($data['preferredTime'], ALLOWED_TIMES, true)) serverfn_respond(['ok'=>false,'error'=>'Invalid time slot']);
    $patch[] = 'preferred_time = ?'; $args[] = $data['preferredTime'];
  }
  foreach ([
    ['contactName',  'contact_name',  2, 120, null],
    ['contactEmail', 'contact_email', null, 255, '/^[^\s@]+@[^\s@]+\.[^\s@]+$/'],
    ['contactPhone', 'contact_phone', null, 40,  '/^[+\d][\d\s().-]{6,}$/'],
    ['address',      'address',       5, 500, null],
  ] as [$inKey, $col, $min, $max, $regex]) {
    if (!array_key_exists($inKey, $data)) continue;
    $r = $maybeStr($inKey, $min, $max, $regex);
    if (is_string($r) && str_starts_with($r, 'Invalid ')) serverfn_respond(['ok'=>false,'error'=>$r]);
    $patch[] = "$col = ?"; $args[] = $r;
  }
  foreach ([['additionalNotes','additional_notes',2000],['adminNotes','admin_notes',4000]] as [$inKey,$col,$max]) {
    if (!array_key_exists($inKey, $data)) continue;
    $v = $data[$inKey];
    if ($v !== null) {
      $v = (string)$v;
      if (mb_strlen($v) > $max) serverfn_respond(['ok'=>false,'error'=>"$inKey too long"]);
    }
    $patch[] = "$col = ?"; $args[] = $v;
  }

  if (!$patch) serverfn_respond(['ok' => false, 'error' => 'No changes to save']);

  $pdo = db();
  $st = $pdo->prepare('SELECT status,user_id FROM bookings WHERE id = ?');
  $st->execute([$id]);
  $existing = $st->fetch();
  if (!$existing) serverfn_respond(['ok' => false, 'error' => 'Booking not found']);

  $patch[] = 'updated_at = NOW()';
  $args[] = $id;
  try {
    $pdo->prepare('UPDATE bookings SET ' . implode(', ', $patch) . ' WHERE id = ?')->execute($args);
  } catch (Throwable $e) {
    error_log('adminUpdateBooking: ' . $e->getMessage());
    serverfn_respond(['ok' => false, 'error' => 'Could not save changes']);
  }

  // Audit log for non-status edits
  $fieldChanges = [];
  if (array_key_exists('preferredDate', $data)) $fieldChanges[] = "date → {$data['preferredDate']}";
  if (array_key_exists('preferredTime', $data)) $fieldChanges[] = "time → {$data['preferredTime']}";
  if (array_key_exists('contactName',  $data))  $fieldChanges[] = 'contact name';
  if (array_key_exists('contactEmail', $data))  $fieldChanges[] = 'email';
  if (array_key_exists('contactPhone', $data))  $fieldChanges[] = 'phone';
  if (array_key_exists('address',      $data))  $fieldChanges[] = 'address';
  if (array_key_exists('adminNotes',   $data))  $fieldChanges[] = 'internal notes';
  if ($fieldChanges) {
    $newStatus = $data['status'] ?? $existing['status'];
    $actor = current_user();
    log_status_event(
      $pdo, $id,
      $existing['user_id'] ?? ($actor['id'] ?? ''),
      $existing['status'], $newStatus,
      'Admin edit: ' . implode(', ', $fieldChanges)
    );
  }

  // Email customer on status change
  if (array_key_exists('status', $data) && $data['status'] !== $existing['status']) {
    $rst = $pdo->prepare('SELECT * FROM bookings WHERE id = ?');
    $rst->execute([$id]);
    if ($row = $rst->fetch()) {
      send_booking_status_email($row, $existing['status'], $data['status'], $data['adminNotes'] ?? null);
    }
  }

  serverfn_respond(['ok' => true]);
}

function fn_admin_list_customers(array $data): void {
  $search = trim((string)($data['search'] ?? ''));
  $limit  = (int)($data['limit'] ?? 100);
  if ($limit < 1) $limit = 1;
  if ($limit > 200) $limit = 200;

  $where = []; $args = [];
  if ($search !== '') {
    $s = '%' . like_escape(clean_search($search)) . '%';
    $where[] = '(full_name LIKE ? OR phone LIKE ?)';
    array_push($args, $s, $s);
  }
  $sql = 'SELECT id,full_name,phone,created_at FROM profiles'
       . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
       . ' ORDER BY created_at DESC LIMIT ' . $limit;

  try {
    $pdo = db();
    $st = $pdo->prepare($sql); $st->execute($args);
    $profiles = $st->fetchAll();

    $stats = [];
    if ($profiles) {
      $ids = array_column($profiles, 'id');
      $in = implode(',', array_fill(0, count($ids), '?'));
      $bst = $pdo->prepare("SELECT user_id,contact_email,created_at FROM bookings WHERE user_id IN ($in)");
      $bst->execute($ids);
      foreach ($bst->fetchAll() as $r) {
        $k = $r['user_id'];
        $entry = $stats[$k] ?? ['bookings' => 0, 'lastEmail' => null, 'lastBookingAt' => null];
        $entry['bookings']++;
        if (!$entry['lastBookingAt'] || ($r['created_at'] && $r['created_at'] > $entry['lastBookingAt'])) {
          $entry['lastBookingAt'] = $r['created_at'];
          $entry['lastEmail'] = $r['contact_email'] ?? $entry['lastEmail'];
        }
        $stats[$k] = $entry;
      }
    }

    $customers = array_map(function ($p) use ($stats) {
      $s = $stats[$p['id']] ?? ['bookings' => 0, 'lastEmail' => null, 'lastBookingAt' => null];
      return $p + [
        'bookings'      => $s['bookings'],
        'contactEmail'  => $s['lastEmail'],
        'lastBookingAt' => $s['lastBookingAt'],
      ];
    }, $profiles);

    serverfn_respond(['ok' => true, 'customers' => $customers]);
  } catch (Throwable $e) {
    error_log('adminListCustomers: ' . $e->getMessage());
    serverfn_respond(['ok' => false, 'error' => 'Could not load customers']);
  }
}

function fn_admin_get_customer(array $data): void {
  $uid = (string)($data['userId'] ?? '');
  if (!is_uuid($uid)) serverfn_respond(['ok' => false, 'error' => 'Could not load customer']);
  $pdo = db();
  $st = $pdo->prepare('SELECT * FROM profiles WHERE id = ?');
  $st->execute([$uid]);
  $profile = $st->fetch() ?: null;

  $st = $pdo->prepare('SELECT id,preferred_date,preferred_time,status,services,contact_email,created_at
                       FROM bookings WHERE user_id = ? ORDER BY created_at DESC');
  $st->execute([$uid]);
  $bookings = $st->fetchAll();
  foreach ($bookings as &$b) $b['services'] = decode_services_col($b['services']);
  unset($b);

  serverfn_respond(['ok' => true, 'profile' => $profile, 'bookings' => $bookings]);
}

function fn_admin_update_customer(array $data): void {
  $uid = (string)($data['userId'] ?? '');
  if (!is_uuid($uid)) serverfn_respond(['ok' => false, 'error' => 'Could not save customer']);

  $cols = []; $args = [];
  if (array_key_exists('fullName', $data)) {
    $v = $data['fullName'];
    if ($v !== null) {
      $v = trim((string)$v);
      if (mb_strlen($v) < 1 || mb_strlen($v) > 120)
        serverfn_respond(['ok' => false, 'error' => 'Invalid full name']);
    }
    $cols['full_name'] = $v;
  }
  if (array_key_exists('phone', $data)) {
    $v = $data['phone'];
    if ($v !== null) {
      $v = trim((string)$v);
      if (!preg_match('/^[+\d][\d\s().-]{6,}$/', $v) || mb_strlen($v) > 40)
        serverfn_respond(['ok' => false, 'error' => 'Invalid phone']);
    }
    $cols['phone'] = $v;
  }
  if (!$cols) serverfn_respond(['ok' => true]);

  // Upsert profile
  $colNames = array_keys($cols);
  $colValues = array_values($cols);
  $placeholders = implode(',', array_fill(0, count($cols), '?'));
  $updates = implode(',', array_map(fn($c) => "$c = VALUES($c)", $colNames));

  $sql = 'INSERT INTO profiles (id,' . implode(',', $colNames) . ',updated_at) '
       . "VALUES (?, $placeholders, NOW()) "
       . "ON DUPLICATE KEY UPDATE $updates, updated_at = NOW()";
  try {
    db()->prepare($sql)->execute(array_merge([$uid], $colValues));
    serverfn_respond(['ok' => true]);
  } catch (Throwable $e) {
    error_log('adminUpdateCustomer: ' . $e->getMessage());
    serverfn_respond(['ok' => false, 'error' => 'Could not save customer']);
  }
}
