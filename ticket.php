<?php
require_once __DIR__ . '/config.php';
require_login();

$pnr = trim($_GET['pnr'] ?? '');
$st  = db()->prepare('SELECT * FROM bookings WHERE pnr = ?');
$st->execute([$pnr]);
$booking = $st->fetch();

if (!$booking) {
    flash('error', 'No booking found for that PNR.');
    redirect('my_bookings.php');
}
$me = user();
if ((int)$booking['user_id'] !== (int)$me['id'] && !is_admin()) {
    flash('error', 'You can only view your own tickets.');
    redirect('my_bookings.php');
}

$trip = get_trip((int)$booking['schedule_id']);
$st = db()->prepare('SELECT * FROM booking_seats WHERE booking_id = ? ORDER BY id');
$st->execute([$booking['id']]);
$seats = $st->fetchAll();

$st = db()->prepare('SELECT * FROM payments WHERE booking_id = ? ORDER BY id DESC LIMIT 1');
$st->execute([$booking['id']]);
$payment = $st->fetch();

$status = booking_display_status($booking, $trip);
$badge  = ['confirmed' => 'green', 'completed' => 'blue', 'cancelled' => 'red', 'pending' => 'amber'][$status] ?? 'gray';

$pageTitle = 'E-ticket ' . $booking['pnr'];
require __DIR__ . '/includes/header.php';
?>
<div class="container mt">
  <div class="flex between no-print mb">
    <a class="btn ghost" href="my_bookings.php">&larr; My bookings</a>
    <button class="btn" onclick="window.print()">Print / save PDF</button>
  </div>

  <div class="ticket">
    <div class="ticket-head">
      <span class="brand"><?= e(setting('site_name', 'BusGo')) ?><span class="dot">.</span> <span class="small" style="font-weight:600">E-TICKET</span></span>
      <span class="badge <?= $badge ?>" style="background:#fff"><?= strtoupper($status) ?></span>
    </div>

    <div class="ticket-body">
      <div class="ticket-grid">
        <div><div class="tk-label">Route</div>
          <div class="tk-value"><?= e($trip['source']) ?> <span class="route-arrow">&rarr;</span> <?= e($trip['destination']) ?></div></div>
        <div><div class="tk-label">Journey date</div><div class="tk-value"><?= fmt_date($booking['journey_date']) ?></div></div>
        <div><div class="tk-label">Departure</div><div class="tk-value"><?= fmt_time($trip['departure_time']) ?></div></div>
        <div><div class="tk-label">Coach</div><div class="tk-value"><?= e($trip['bus_name']) ?> (<?= e($trip['bus_type']) ?>)</div></div>
        <div><div class="tk-label">Coach no.</div><div class="tk-value"><?= e($trip['bus_number']) ?></div></div>
        <div><div class="tk-label">Arrival (est.)</div><div class="tk-value"><?= fmt_time($trip['arrival_time']) ?></div></div>
        <div><div class="tk-label">Boarding</div><div class="tk-value"><?= e($booking['boarding_point']) ?></div></div>
        <div><div class="tk-label">Dropping</div><div class="tk-value"><?= e($booking['dropping_point']) ?></div></div>
        <div><div class="tk-label">Seats</div><div class="tk-value"><?= e(implode(', ', array_column($seats, 'seat_number'))) ?></div></div>
      </div>

      <div class="table-wrap mt">
        <table class="data">
          <tr><th>Seat</th><th>Passenger</th><th>Age</th><th>Gender</th></tr>
          <?php foreach ($seats as $s): ?>
            <tr><td><strong><?= e($s['seat_number']) ?></strong></td><td><?= e($s['passenger_name']) ?></td>
                <td><?= (int)$s['passenger_age'] ?></td><td><?= e($s['passenger_gender']) ?></td></tr>
          <?php endforeach; ?>
        </table>
      </div>

      <div class="ticket-grid mt">
        <div><div class="tk-label">Fare</div><div class="tk-value"><?= money($booking['amount']) ?></div></div>
        <div><div class="tk-label">Discount</div><div class="tk-value">−<?= money($booking['discount']) ?></div></div>
        <div><div class="tk-label">Paid</div><div class="tk-value"><?= money($booking['total']) ?></div></div>
        <?php if ($payment): ?>
          <div><div class="tk-label">Payment</div><div class="tk-value"><?= e(str_replace('_', ' ', $payment['method'])) ?></div></div>
          <div><div class="tk-label">Transaction</div><div class="tk-value"><?= e($payment['txn_id']) ?></div></div>
        <?php endif; ?>
        <?php if ($booking['status'] === 'cancelled'): ?>
          <div><div class="tk-label">Refunded</div><div class="tk-value"><?= money($booking['refund_amount']) ?></div></div>
        <?php endif; ?>
      </div>

      <div class="perforation"></div>

      <div class="flex between" style="align-items:flex-end">
        <div>
          <div class="tk-label">PNR / Booking reference</div>
          <div class="pnr-big"><?= e($booking['pnr']) ?></div>
          <?= barcode39($booking['pnr']) ?>
        </div>
        <div class="right small muted">
          Booked <?= date('d M Y, h:i A', strtotime($booking['created_at'])) ?><br>
          Show this ticket and a photo ID at the counter.<br>
          Report 30 minutes before departure.
        </div>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
