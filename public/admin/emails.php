<?php
// Admin email delivery log. Deduplicates by message_id (latest row wins) so
// each logical email is one row. Filters: status, template, date range, q.
require __DIR__ . '/../../includes/admin_layout.php';
require __DIR__ . '/../../includes/db.php';

$pdo = db();

$status   = $_GET['status']   ?? '';
$template = $_GET['template'] ?? '';
$qs       = trim($_GET['q']   ?? '');
$from     = $_GET['from']     ?? date('Y-m-d', strtotime('-7 days'));
$to       = $_GET['to']       ?? date('Y-m-d');

// Deduplicated base: latest row per message_id.
$base = "SELECT esl.* FROM email_send_log esl
         INNER JOIN (
           SELECT message_id, MAX(created_at) AS mx
           FROM email_send_log GROUP BY message_id
         ) latest
           ON latest.message_id = esl.message_id
          AND latest.mx = esl.created_at";

$where = ["DATE(esl.created_at) BETWEEN ? AND ?"];
$args  = [$from, $to];
if ($status !== '')   { $where[] = "esl.status = ?";        $args[] = $status; }
if ($template !== '') { $where[] = "esl.template_name = ?"; $args[] = $template; }
if ($qs !== '')       { $where[] = "(esl.recipient_email LIKE ? OR esl.booking_id LIKE ?)";
                        $args[] = "%$qs%"; $args[] = "%$qs%"; }

$sql = "$base WHERE " . implode(' AND ', $where) . " ORDER BY esl.created_at DESC LIMIT 200";

try {
  $rows = $pdo->prepare($sql); $rows->execute($args); $rows = $rows->fetchAll();
  // Summary stats over the same filtered + deduped set.
  $sumSql = "SELECT status, COUNT(*) c FROM ($base WHERE " . implode(' AND ', $where) . ") t GROUP BY status";
  $sum = $pdo->prepare($sumSql); $sum->execute($args);
  $counts = ['pending'=>0,'sent'=>0,'failed'=>0];
  foreach ($sum->fetchAll() as $r) $counts[$r['status']] = (int)$r['c'];
  $tpls = $pdo->query("SELECT DISTINCT template_name FROM email_send_log ORDER BY template_name")->fetchAll();
  $missing = false;
} catch (PDOException $e) {
  $rows = []; $counts = ['pending'=>0,'sent'=>0,'failed'=>0]; $tpls = [];
  $missing = str_contains($e->getMessage(), "email_send_log");
}

admin_header('Email log');
?>
<h1>Email delivery log</h1>

<?php if ($missing): ?>
<div class="flash" style="background:#fee2e2;color:#991b1b">
  The <code>email_send_log</code> table is missing. Apply
  <code>migrations/003_email_send_log.sql</code>, then reload this page.
</div>
<?php endif; ?>

<div class="kpis">
  <div class="kpi"><div class="n"><?= array_sum($counts) ?></div><div class="l">Unique emails</div></div>
  <div class="kpi"><div class="n" style="color:#166534"><?= $counts['sent'] ?></div><div class="l">Sent</div></div>
  <div class="kpi"><div class="n" style="color:#991b1b"><?= $counts['failed'] ?></div><div class="l">Failed</div></div>
  <div class="kpi"><div class="n" style="color:#92400e"><?= $counts['pending'] ?></div><div class="l">Pending</div></div>
</div>

<form class="filters" method="get">
  <div><label>From</label><input type="date" name="from" value="<?= e($from) ?>"></div>
  <div><label>To</label><input type="date" name="to" value="<?= e($to) ?>"></div>
  <div><label>Status</label><select name="status">
    <option value="">All</option>
    <?php foreach (['sent','failed','pending'] as $s): ?>
      <option <?= $status===$s?'selected':'' ?>><?= $s ?></option>
    <?php endforeach; ?>
  </select></div>
  <div><label>Template</label><select name="template">
    <option value="">All</option>
    <?php foreach ($tpls as $t): ?>
      <option <?= $template===$t['template_name']?'selected':'' ?>><?= e($t['template_name']) ?></option>
    <?php endforeach; ?>
  </select></div>
  <div><label>Search</label><input name="q" value="<?= e($qs) ?>" placeholder="email or booking id"></div>
  <div><button class="btn">Apply</button>
       <a class="btn secondary" href="/admin/emails.php">Reset</a></div>
</form>

<table class="adm">
  <thead><tr>
    <th>Time</th><th>Template</th><th>Recipient</th><th>Booking</th>
    <th>Status</th><th>Subject / error</th>
  </tr></thead>
  <tbody>
    <?php if (!$rows): ?>
      <tr><td colspan="6" style="text-align:center;color:#64748b;padding:24px">No emails match.</td></tr>
    <?php else: foreach ($rows as $r): ?>
      <tr>
        <td style="white-space:nowrap"><?= e($r['created_at']) ?></td>
        <td><?= e($r['template_name']) ?></td>
        <td><?= e($r['recipient_email']) ?></td>
        <td><?php if ($r['booking_id']): ?>
              <a href="/admin/booking.php?id=<?= urlencode($r['booking_id']) ?>"><?= e(substr($r['booking_id'],0,8)) ?>…</a>
            <?php endif; ?></td>
        <td>
          <?php $color = ['sent'=>'confirmed','failed'=>'cancelled','pending'=>'pending'][$r['status']] ?? 'pending'; ?>
          <span class="badge <?= e($color) ?>"><?= e($r['status']) ?></span>
        </td>
        <td>
          <?php if ($r['status']==='failed' && $r['error_message']): ?>
            <span style="color:#991b1b" title="<?= e($r['error_message']) ?>"><?= e(mb_strimwidth($r['error_message'],0,80,'…')) ?></span>
          <?php else: ?>
            <span class="muted"><?= e($r['subject'] ?? '') ?></span>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; endif; ?>
  </tbody>
</table>
<p class="muted" style="margin-top:10px">Showing latest <?= count($rows) ?> deduplicated emails. Each row is the most recent status for one message.</p>
<?php admin_footer(); ?>
