<?php
require_once __DIR__ . '/config.php';
require_login();
$me = user();

/* ---------- Cancel a booking (with tiered refund to wallet) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    verify_csrf();
    $pnr = trim($_POST['pnr'] ?? '');
    $st  = db()->prepare('SELECT * FROM bookings WHERE pnr = ? AND user_id = ?');
    $st->execute([$pnr, $me['id']]);
    $b = $st->fetch();

    if (!$b || $b['status'] !== 'confirmed') {
        flash('error', 'This booking cannot be cancelled.');
        redirect('my_bookings.php');
    }
    $trip = get_trip((int)$b['schedule_id']);
    $hoursLeft = (trip_departure_ts($trip, $b['journey_date']) - time()) / 3600;
    if ($hoursLeft <= 0) {
        flash('error', 'The coach has already departed — this ticket cannot be cancelled.');
        redirect('my_bookings.php');
    }
    $percent = refund_percent($hoursLeft);
    $refund  = round((float)$b['total'] * $percent / 100, 2);

    try {
        db()->beginTransaction();
        db()->prepare("UPDATE bookings SET status = 'cancelled', refund_amount = ?, cancelled_at = NOW() WHERE id = ?")
            ->execute([$refund, $b['id']]);
        db()->prepare("UPDATE payments SET status = 'refunded' WHERE booking_id = ? AND status = 'success'")
            ->execute([$b['id']]);
        if ($refund > 0) {
            wallet_adjust((int)$me['id'], $refund, 'credit', 'Refund for ticket ' . $b['pnr'] . ' (' . $percent . '%)');
        }
        db()->commit();
    } catch (Exception $ex) {
        if (db()->inTransaction()) db()->rollBack();
        flash('error', 'Cancellation failed: ' . $ex->getMessage());
        redirect('my_bookings.php');
    }

    send_mail($me['email'], 'Booking ' . $b['pnr'] . ' cancelled',
        '<p>Your booking ' . e($b['pnr']) . ' was cancelled. Refund of ' . e(money($refund))
        . ' (' . $percent . '%) has been added to your wallet.</p>');

    flash('success', 'Booking cancelled. ' . ($refund > 0
        ? money($refund) . ' (' . $percent . '%) was refunded to your wallet.'
        : 'No refund applies this close to departure.'));
    redirect('my_bookings.php');
}

/* ---------- List ---------- */
$st = db()->prepare(
    "SELECT b.*, s.departure_time, s.arrival_time, r.source, r.destination, bu.bus_name,
            rv.id AS review_id
       FROM bookings b
       JOIN schedules s ON s.id = b.schedule_id
       JOIN routes r    ON r.id = s.route_id
       JOIN buses bu    ON bu.id = s.bus_id
       LEFT JOIN reviews rv ON rv.booking_id = b.id
      WHERE b.user_id = ?
      ORDER BY b.created_at DESC"
);
$st->execute([$me['id']]);
$rows = $st->fetchAll();

$pageTitle = 'My bookings';
require __DIR__ . '/includes/header.php';
?>
<div class="container mt">
  <h1>My bookings</h1>

  <?php if (!$rows): ?>
    <div class="card center">
      <h3>No trips yet</h3>
      <p class="muted">When you book a ticket it will appear here.</p>
      <a class="btn amber" href="index.php">Find a bus</a>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data">
        <tr><th>PNR</th><th>Route</th><th>Journey</th><th>Seats</th><th>Paid</th><th>Status</th><th></th></tr>
        <?php foreach ($rows as $b):
            $status = booking_display_status($b, $b);
            $badge  = ['confirmed' => 'green', 'completed' => 'blue', 'cancelled' => 'red', 'pending' => 'amber'][$status] ?? 'gray';
            $depTs  = strtotime($b['journey_date'] . ' ' . $b['departure_time']);
            $hours  = ($depTs - time()) / 3600;
            $canCancel = $b['status'] === 'confirmed' && $hours > 0;
            $canReview = $status === 'completed' && !$b['review_id'];
        ?>
          <tr>
            <td><strong><?= e($b['pnr']) ?></strong></td>
            <td><?= e($b['source']) ?> &rarr; <?= e($b['destination']) ?><br>
                <span class="small muted"><?= e($b['bus_name']) ?></span></td>
            <td><?= fmt_date($b['journey_date']) ?><br>
                <span class="small muted"><?= fmt_time($b['departure_time']) ?></span></td>
            <td><?= (int)$b['seats_count'] ?></td>
            <td><?= money($b['total']) ?><?php if ((float)$b['refund_amount'] > 0): ?><br>
                <span class="small muted">refunded <?= money($b['refund_amount']) ?></span><?php endif; ?></td>
            <td><span class="badge <?= $badge ?>"><?= ucfirst($status) ?></span></td>
            <td class="right" style="white-space:nowrap">
              <a class="btn sm ghost" href="ticket.php?pnr=<?= e($b['pnr']) ?>">Ticket</a>
              <?php if ($canReview): ?>
                <a class="btn sm" href="review.php?pnr=<?= e($b['pnr']) ?>">Review</a>
              <?php endif; ?>
              <?php if ($canCancel): $pc = refund_percent($hours); ?>
                <form class="inline" method="post"
                      onsubmit="return confirm('Cancel <?= e($b['pnr']) ?>? Refund: <?= $pc ?>% to your wallet.')">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="cancel">
                  <input type="hidden" name="pnr" value="<?= e($b['pnr']) ?>">
                  <button class="btn sm danger" type="submit">Cancel (<?= $pc ?>%)</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
    <p class="small muted">Refund policy: <?= e(setting('refund_full_percent')) ?>% back if cancelled
      ≥<?= e(setting('refund_full_hours')) ?>h before departure, <?= e(setting('refund_partial_percent')) ?>%
      if ≥<?= e(setting('refund_partial_hours')) ?>h, otherwise no refund. Refunds go to your wallet instantly.</p>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
