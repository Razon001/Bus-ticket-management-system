<?php
require_once __DIR__ . '/../config.php';
$pageTitle = 'Bookings';
require __DIR__ . '/../includes/admin_header.php';

/* ---------- Admin cancellation (refunds to wallet) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    verify_csrf();
    $st = db()->prepare('SELECT * FROM bookings WHERE id = ?');
    $st->execute([(int)$_POST['id']]);
    $b = $st->fetch();
    if ($b && $b['status'] === 'confirmed') {
        $trip   = get_trip((int)$b['schedule_id']);
        $hours  = (trip_departure_ts($trip, $b['journey_date']) - time()) / 3600;
        $pc     = $hours > 0 ? refund_percent($hours) : 0;
        $refund = round((float)$b['total'] * $pc / 100, 2);
        try {
            db()->beginTransaction();
            db()->prepare("UPDATE bookings SET status='cancelled', refund_amount=?, cancelled_at=NOW() WHERE id=?")
                ->execute([$refund, $b['id']]);
            db()->prepare("UPDATE payments SET status='refunded' WHERE booking_id=? AND status='success'")
                ->execute([$b['id']]);
            if ($refund > 0) wallet_adjust((int)$b['user_id'], $refund, 'credit', 'Admin cancelled ticket ' . $b['pnr']);
            db()->commit();
            flash('success', 'Booking ' . $b['pnr'] . ' cancelled. Refunded ' . money($refund) . ' (' . $pc . '%).');
        } catch (Exception $ex) {
            if (db()->inTransaction()) db()->rollBack();
            flash('error', 'Cancellation failed: ' . $ex->getMessage());
        }
    } else {
        flash('error', 'This booking cannot be cancelled.');
    }
    redirect('bookings.php' . (empty($_GET) ? '' : '?' . http_build_query($_GET)));
}

/* ---------- Filters ---------- */
$status = $_GET['status'] ?? '';
$search = trim($_GET['q'] ?? '');
$from   = $_GET['from'] ?? '';
$to     = $_GET['to'] ?? '';

$where = [];
$args  = [];
if (in_array($status, ['confirmed', 'cancelled', 'pending'], true)) { $where[] = 'b.status = ?'; $args[] = $status; }
if ($search !== '') {
    $where[] = '(b.pnr LIKE ? OR u.name LIKE ? OR u.email LIKE ?)';
    array_push($args, "%$search%", "%$search%", "%$search%");
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $where[] = 'b.journey_date >= ?'; $args[] = $from; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   { $where[] = 'b.journey_date <= ?'; $args[] = $to; }
$wsql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$cnt = db()->prepare("SELECT COUNT(*) c FROM bookings b JOIN users u ON u.id = b.user_id $wsql");
$cnt->execute($args);
$pg = paginate((int)$cnt->fetch()['c'], 15);

$sql = "SELECT b.*, u.name AS customer, u.email, r.source, r.destination, bu.bus_name, s.departure_time
          FROM bookings b
          JOIN users u     ON u.id = b.user_id
          JOIN schedules s ON s.id = b.schedule_id
          JOIN routes r    ON r.id = s.route_id
          JOIN buses bu    ON bu.id = s.bus_id
          $wsql
         ORDER BY b.created_at DESC
         LIMIT {$pg['per']} OFFSET {$pg['offset']}";
$st = db()->prepare($sql);
$st->execute($args);
$rows = $st->fetchAll();

// Passengers for the expandable rows
$seatsByBooking = [];
if ($rows) {
    $ids = array_column($rows, 'id');
    $ph  = implode(',', array_fill(0, count($ids), '?'));
    $ps  = db()->prepare("SELECT * FROM booking_seats WHERE booking_id IN ($ph) ORDER BY id");
    $ps->execute($ids);
    foreach ($ps->fetchAll() as $s) { $seatsByBooking[$s['booking_id']][] = $s; }
}
$qs = $_GET;
?>
<h1>Bookings</h1>

<form method="get" class="card" style="padding:14px 18px">
  <div class="flex">
    <div><label>Search</label><input type="text" name="q" value="<?= e($search) ?>" placeholder="PNR, name or email"></div>
    <div><label>Status</label>
      <select name="status">
        <option value="">All</option>
        <?php foreach (['confirmed', 'cancelled', 'pending'] as $s): ?>
          <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div><label>Journey from</label><input type="date" name="from" value="<?= e($from) ?>"></div>
    <div><label>Journey to</label><input type="date" name="to" value="<?= e($to) ?>"></div>
    <div style="align-self:flex-end"><button class="btn" type="submit">Filter</button></div>
    <div style="align-self:flex-end"><a class="btn ghost" href="bookings.php">Reset</a></div>
  </div>
</form>

<div class="table-wrap">
  <table class="data">
    <tr><th>PNR</th><th>Customer</th><th>Route</th><th>Journey</th><th>Seats</th><th>Total</th><th>Status</th><th></th></tr>
    <?php foreach ($rows as $b):
        $badge = ['confirmed' => 'green', 'cancelled' => 'red', 'pending' => 'amber'][$b['status']] ?? 'gray';
        $hours = (strtotime($b['journey_date'] . ' ' . $b['departure_time']) - time()) / 3600;
        $canCancel = $b['status'] === 'confirmed' && $hours > 0;
    ?>
      <tr>
        <td><strong><?= e($b['pnr']) ?></strong></td>
        <td><?= e($b['customer']) ?><br><span class="small muted"><?= e($b['email']) ?></span></td>
        <td><?= e($b['source']) ?> &rarr; <?= e($b['destination']) ?><br><span class="small muted"><?= e($b['bus_name']) ?></span></td>
        <td><?= fmt_date($b['journey_date']) ?></td>
        <td>
          <?php foreach ($seatsByBooking[$b['id']] ?? [] as $s): ?>
            <span class="badge gray" title="<?= e($s['passenger_name']) ?>, <?= (int)$s['passenger_age'] ?>, <?= e($s['passenger_gender']) ?>"><?= e($s['seat_number']) ?></span>
          <?php endforeach; ?>
        </td>
        <td><?= money($b['total']) ?><?php if ((float)$b['refund_amount'] > 0): ?><br><span class="small muted">refunded <?= money($b['refund_amount']) ?></span><?php endif; ?></td>
        <td><span class="badge <?= $badge ?>"><?= ucfirst($b['status']) ?></span></td>
        <td class="right" style="white-space:nowrap">
          <a class="btn sm ghost" href="../ticket.php?pnr=<?= e($b['pnr']) ?>" target="_blank">Ticket</a>
          <?php if ($canCancel): $pc = refund_percent($hours); ?>
            <form class="inline" method="post" onsubmit="return confirm('Cancel <?= e($b['pnr']) ?>? Refund <?= $pc ?>% to the customer wallet.')">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="cancel">
              <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
              <button class="btn sm danger" type="submit">Cancel</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="muted center">No bookings match these filters.</td></tr><?php endif; ?>
  </table>
</div>
<?= pager_links($pg, $qs) ?>

<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
