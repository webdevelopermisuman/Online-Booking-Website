<?php
// Minimal seroval JSON decoder for TanStack `_serverFn` payloads.
// Wire envelope: { "t": <node>, "f": <int>, "m": [] }
// Supported node tags: 0 number, 1 string, 2 constant, 9 array, 10 object,
// 5 date (s = ISO string).
// Constant enum (s): 0 = null, 1 = undefined (-> null), 2 = true, 3 = false.

function seroval_decode_raw(string $raw) {
  $json = json_decode($raw, true);
  if (!is_array($json) || !isset($json['t'])) return null;
  return seroval_walk($json['t']);
}

function seroval_walk($node) {
  if (!is_array($node) || !array_key_exists('t', $node)) return null;
  switch ((int)$node['t']) {
    case 0: // number
      return $node['s'] ?? 0;
    case 1: // string
      return (string)($node['s'] ?? '');
    case 2: // constant
      $c = (int)($node['s'] ?? 0);
      if ($c === 2) return true;
      if ($c === 3) return false;
      return null; // 0 = null, 1 = undefined
    case 5: // date
      return (string)($node['s'] ?? '');
    case 9: // array
      $out = [];
      foreach (($node['a'] ?? []) as $item) $out[] = seroval_walk($item);
      return $out;
    case 10: // object
      $p = $node['p'] ?? ['k' => [], 'v' => []];
      $keys = $p['k'] ?? [];
      $vals = $p['v'] ?? [];
      $out = [];
      foreach ($keys as $i => $k) $out[$k] = seroval_walk($vals[$i] ?? null);
      return $out;
    default:
      return null;
  }
}

// Read the POST body and return the decoded `data` payload (after the
// `{ data, context }` envelope produced by useServerFn).
function serverfn_input(): array {
  $raw = file_get_contents('php://input');
  if ($raw === '' || $raw === false) return [];
  $decoded = seroval_decode_raw($raw);
  if (!is_array($decoded)) return [];
  return $decoded['data'] ?? [];
}

// Read `?payload=<urlencoded seroval json>` for GET server functions.
function serverfn_input_get(): array {
  if (empty($_GET['payload'])) return [];
  $decoded = seroval_decode_raw((string)$_GET['payload']);
  if (!is_array($decoded)) return [];
  return $decoded['data'] ?? [];
}

// Respond with plain JSON — TanStack accepts this path when neither
// `x-tss-serialized` nor `x-tss-raw` is set.
function serverfn_respond($value, int $status = 200): void {
  http_response_code($status);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
  exit;
}

function serverfn_error(string $message, int $status = 400): void {
  serverfn_respond(['ok' => false, 'error' => $message], $status);
}
