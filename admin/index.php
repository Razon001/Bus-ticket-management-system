<?php
require_once __DIR__ . '/../config.php';
$pageTitle = 'Dashboard';
require __DIR__ . '/../includes/admin_header.php';

$q = function (string $sql, array $p = []) {
    $st = db()->prepare($sql);
    $st->execute($p);
    return $st->fetch();
};

$customers   = (int)$q("SELECT COUNT(*) c FROM users WHERE role = 'customer'")['c'];
$buses       = (int)$q("SELECT COUNT(*) c FROM buses WHERE status = 'active'")['c'];
$schedules   = (int)$q("SELECT COUNT(*) c FROM schedules WHERE status = 'active'")['c'];
$unread      = (int)$q('SELECT COUNT(*) c FROM contact_messages WHERE is_read = 0')['c'];
$todayCount  = (int)$q("SELECT COUNT(*) c FROM bookings WHERE DATE(created_at) = CURDATE()")['c'];
$todayRev    = (float)($q("SELECT COALESCE(SUM(total),0) s FROM bookings WHERE status = 'confirmed' AND DATE(created_at) = CURDATE()")['s']);
$monthRev    = (float)($q("SELECT COALESCE(SUM(total),0) s FROM bookings WHERE status = 'confirmed' AND created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')")['s']);
$allRev      = (float)($q("SELECT COALESCE(SUM(total),0) s FROM bookings WHERE status = 'confirmed'")['s']);

// Last 7 days revenue for the chart
$days = [];
$max  = 1;
for ($i = 6; $i >= 0; $i--) {
    $d   = date('Y-m-d', strtotime('-' . $i . ' days'));
    $rev = (float)($q("SELECT COALESCE(SUM(total),0) s FROM bookings WHERE status = 'confirmed' AND DATE(created_at) = ?", [$d])['s']);
    $days[] = ['label' => date('D', strtotime($d)), 'rev' => $rev];
    if ($rev > $max) $max = $rev;
}

$latest = db()->query(
    "SELECT b.pnr, b.journey_date, b.seats_count, b.total, b.status, b.created_at,
            u.name AS customer, r.source, r.destination
       FROM bookings b
       JOIN users u     ON u.id = b.user_id
       JOIN schedules s ON s.id = b.schedule_id
       JOIN routes r    ON r.id = s.route_id
      ORDER BY b.created_at DESC
      LIMIT 8"
)->fetchAll();
?>
<div class="flex between mb">
  <h1 style="margin:0">Dashboard</h1>
  <span class="muted small"><?= date('l, d M Y') ?></span>
</div>

<div class="stats">
  <div class="stat accent"><div class="num"><?= money($todayRev) ?></div><div class="lbl">Revenue today · <?= $todayCount ?> bookings</div></div>
  <div class="stat"><div class="num"><?= money($monthRev) ?></div><div class="lbl">Revenue this month</div></div>
  <div class="stat"><div class="num"><?= money($allRev) ?></div><div class="lbl">Lifetime revenue</div></div>
  <div class="stat"><div class="num"><?= $customers ?></div><div class="lbl">Customers</div></div>
  <div class="stat"><div class="num"><?= $buses ?></div><div class="lbl">Active buses</div></div>
  <div class="stat"><div class="num"><?= $schedules ?></div><div class="lbl">Active schedules</div></div>
  <div class="stat"><div class="num"><?= $unread ?></div><div class="lbl"><a href="messages.php">Unread messages</a></div></div>
  <div class="stat"><div class="num"><a href="reports.php" style="font-size:18px">Open reports &rarr;</a></div><div class="lbl">Sales &amp; CSV export</div></div>
</div>

<div class="card">
  <h3>Revenue — last 7 days</h3>
  <div class="chart">
    <?php foreach ($days as $d): $h = max(2, round($d['rev'] / $max * 100)); ?>
      <div class="col">
        <span class="cap"><?= money($d['rev']) ?></span>
        <div class="bar-v" style="height:<?= $h ?>%"></div>
        <span class="cap"><?= e($d['label']) ?></span>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="card">
  <div class="flex between"><h3 style="margin:0">Latest bookings</h3><a class="btn sm ghost" href="bookings.php">View all</a></div>
  <div class="table-wrap mt">
    <table class="data">
      <tr><th>PNR</th><th>Customer</th><th>Route</th><th>Journey</th><th>Seats</th><th>Total</th><th>Status</th></tr>
      <?php foreach ($latest as $b):
          $badge = ['confirmed' => 'green', 'cancelled' => 'red', 'pending' => 'amber'][$b['status']] ?? 'gray'; ?>
        <tr>
          <td><strong><?= e($b['pnr']) ?></strong></td>
          <td><?= e($b['customer']) ?></td>
          <td><?= e($b['source']) ?> &rarr; <?= e($b['destination']) ?></td>
          <td><?= fmt_date($b['journey_date']) ?></td>
          <td><?= (int)$b['seats_count'] ?></td>
          <td><?= money($b['total']) ?></td>
          <td><span class="badge <?= $badge ?>"><?= ucfirst($b['status']) ?></span></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$latest): ?><tr><td colspan="7" class="muted center">No bookings yet.</td></tr><?php endif; ?>
    </table>
  </div>
</div>

<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
