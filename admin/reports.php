<?php
require_once __DIR__ . '/../config.php';

$from = (isset($_GET['from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'])) ? $_GET['from'] : date('Y-m-01');
$to   = (isset($_GET['to'])   && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to']))   ? $_GET['to']   : date('Y-m-d');

/* ---------- CSV export (must run before any HTML) ---------- */
if (($_GET['export'] ?? '') === 'csv') {
    require_admin();
    $st = db()->prepare(
        "SELECT b.pnr, u.name AS customer, u.email, r.source, r.destination, bu.bus_name,
                b.journey_date, b.seats_count, b.amount, b.discount, b.total, b.status,
                b.refund_amount, b.created_at
           FROM bookings b
           JOIN users u     ON u.id = b.user_id
           JOIN schedules s ON s.id = b.schedule_id
           JOIN routes r    ON r.id = s.route_id
           JOIN buses bu    ON bu.id = s.bus_id
          WHERE DATE(b.created_at) BETWEEN ? AND ?
          ORDER BY b.created_at DESC"
    );
    $st->execute([$from, $to]);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="busgo_bookings_' . $from . '_to_' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['PNR', 'Customer', 'Email', 'From', 'To', 'Bus', 'Journey date',
                   'Seats', 'Fare', 'Discount', 'Total', 'Status', 'Refund', 'Booked at']);
    foreach ($st->fetchAll() as $r) {
        fputcsv($out, [
            $r['pnr'], $r['customer'], $r['email'], $r['source'], $r['destination'], $r['bus_name'],
            $r['journey_date'], $r['seats_count'], $r['amount'], $r['discount'], $r['total'],
            $r['status'], $r['refund_amount'], $r['created_at'],
        ]);
    }
    fclose($out);
    exit;
}

$pageTitle = 'Reports';
require __DIR__ . '/../includes/admin_header.php';

$one = function (string $sql, array $p) {
    $st = db()->prepare($sql);
    $st->execute($p);
    return $st->fetch();
};

$summary = $one(
    "SELECT COUNT(*) bookings,
            COALESCE(SUM(CASE WHEN status='confirmed' THEN total ELSE 0 END),0) revenue,
            COALESCE(SUM(CASE WHEN status='confirmed' THEN seats_count ELSE 0 END),0) seats,
            COALESCE(SUM(discount),0) discounts,
            COALESCE(SUM(refund_amount),0) refunds,
            SUM(status='cancelled') cancelled
       FROM bookings WHERE DATE(created_at) BETWEEN ? AND ?",
    [$from, $to]
);

$topRoutes = db()->prepare(
    "SELECT r.source, r.destination, COUNT(*) trips, COALESCE(SUM(b.total),0) revenue
       FROM bookings b
       JOIN schedules s ON s.id = b.schedule_id
       JOIN routes r    ON r.id = s.route_id
      WHERE b.status='confirmed' AND DATE(b.created_at) BETWEEN ? AND ?
      GROUP BY r.id, r.source, r.destination
      ORDER BY revenue DESC LIMIT 8"
);
$topRoutes->execute([$from, $to]);
$topRoutes = $topRoutes->fetchAll();

$byBus = db()->prepare(
    "SELECT bu.bus_name, bu.bus_number, COUNT(b.id) trips,
            COALESCE(SUM(b.seats_count),0) seats, COALESCE(SUM(b.total),0) revenue
       FROM buses bu
       LEFT JOIN schedules s ON s.bus_id = bu.id
       LEFT JOIN bookings b  ON b.schedule_id = s.id AND b.status='confirmed'
            AND DATE(b.created_at) BETWEEN ? AND ?
      GROUP BY bu.id, bu.bus_name, bu.bus_number
      ORDER BY revenue DESC"
);
$byBus->execute([$from, $to]);
$byBus = $byBus->fetchAll();

$methods = db()->prepare(
    "SELECT p.method, COUNT(*) c, COALESCE(SUM(p.amount),0) amt
       FROM payments p JOIN bookings b ON b.id = p.booking_id
      WHERE p.status='success' AND DATE(p.created_at) BETWEEN ? AND ?
      GROUP BY p.method"
);
$methods->execute([$from, $to]);
$methods = $methods->fetchAll();
?>
<h1>Reports</h1>

<form method="get" class="card" style="padding:14px 18px">
  <div class="flex">
    <div><label>From</label><input type="date" name="from" value="<?= e($from) ?>"></div>
    <div><label>To</label><input type="date" name="to" value="<?= e($to) ?>"></div>
    <div style="align-self:flex-end"><button class="btn" type="submit">Apply</button></div>
    <div style="align-self:flex-end"><a class="btn amber" href="reports.php?from=<?= e($from) ?>&amp;to=<?= e($to) ?>&amp;export=csv">Export CSV</a></div>
  </div>
</form>

<div class="stats">
  <div class="stat accent"><div class="num"><?= money($summary['revenue']) ?></div><div class="lbl">Revenue (confirmed)</div></div>
  <div class="stat"><div class="num"><?= (int)$summary['bookings'] ?></div><div class="lbl">Total bookings</div></div>
  <div class="stat"><div class="num"><?= (int)$summary['seats'] ?></div><div class="lbl">Seats sold</div></div>
  <div class="stat"><div class="num"><?= (int)$summary['cancelled'] ?></div><div class="lbl">Cancellations</div></div>
  <div class="stat"><div class="num"><?= money($summary['discounts']) ?></div><div class="lbl">Coupon discounts</div></div>
  <div class="stat"><div class="num"><?= money($summary['refunds']) ?></div><div class="lbl">Refunds paid</div></div>
</div>

<div class="form-grid" style="grid-template-columns:1fr 1fr;align-items:start">
  <div class="card">
    <h3>Top routes</h3>
    <table class="data">
      <tr><th>Route</th><th>Trips</th><th class="right">Revenue</th></tr>
      <?php foreach ($topRoutes as $r): ?>
        <tr><td><?= e($r['source']) ?> &rarr; <?= e($r['destination']) ?></td>
            <td><?= (int)$r['trips'] ?></td><td class="right"><?= money($r['revenue']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$topRoutes): ?><tr><td colspan="3" class="muted center">No sales in this range.</td></tr><?php endif; ?>
    </table>
  </div>

  <div class="card">
    <h3>Payment methods</h3>
    <table class="data">
      <tr><th>Method</th><th>Count</th><th class="right">Amount</th></tr>
      <?php foreach ($methods as $m): ?>
        <tr><td><?= e(str_replace('_', ' ', $m['method'])) ?></td>
            <td><?= (int)$m['c'] ?></td><td class="right"><?= money($m['amt']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$methods): ?><tr><td colspan="3" class="muted center">No payments in this range.</td></tr><?php endif; ?>
    </table>
  </div>
</div>

<div class="card">
  <h3>Performance by bus</h3>
  <table class="data">
    <tr><th>Bus</th><th>Trips</th><th>Seats sold</th><th class="right">Revenue</th></tr>
    <?php foreach ($byBus as $b): ?>
      <tr><td><strong><?= e($b['bus_name']) ?></strong> <span class="small muted"><?= e($b['bus_number']) ?></span></td>
          <td><?= (int)$b['trips'] ?></td><td><?= (int)$b['seats'] ?></td>
          <td class="right"><?= money($b['revenue']) ?></td></tr>
    <?php endforeach; ?>
  </table>
</div>

<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
