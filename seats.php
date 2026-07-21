<?php
require_once __DIR__ . '/config.php';
require_login();

$sid  = (int)($_GET['sid'] ?? $_POST['sid'] ?? 0);
$date = trim($_GET['date'] ?? $_POST['date'] ?? '');

$trip = $sid ? get_trip($sid) : null;
if (!$trip || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    flash('error', 'That trip could not be found.');
    redirect('index.php');
}
$weekday = date('D', strtotime($date));
if ($date < date('Y-m-d')
    || $trip['status'] !== 'active'
    || !in_array($weekday, explode(',', $trip['operating_days']), true)) {
    flash('error', 'This coach does not run on the selected date.');
    redirect('index.php');
}
if ($date === date('Y-m-d') && trip_departure_ts($trip, $date) <= time()) {
    flash('error', 'This coach has already departed.');
    redirect('search.php?source=' . urlencode($trip['source']) . '&destination=' . urlencode($trip['destination']) . '&date=' . $date);
}

release_expired_locks();
$maxSeats = (int)setting('max_seats_per_booking', 6);
$layout   = seat_rows($trip['seat_layout'], (int)$trip['total_seats']);
$allSeats = [];
foreach ($layout['rows'] as $r) { foreach ($r as $s) { $allSeats[] = $s; } }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $chosen = array_values(array_unique((array)($_POST['seats'] ?? [])));
    $sold   = booked_seats($sid, $date);
    $held   = locked_seats($sid, $date);

    $err = null;
    if (count($chosen) < 1) {
        $err = 'Please tap at least one seat.';
    } elseif (count($chosen) > $maxSeats) {
        $err = 'You can book at most ' . $maxSeats . ' seats in one booking.';
    } else {
        foreach ($chosen as $s) {
            if (!in_array($s, $allSeats, true)) { $err = 'Invalid seat selected.'; break; }
            if (in_array($s, $sold, true) || in_array($s, $held, true)) {
                $err = 'Seat ' . $s . ' was just taken by another traveller. Please pick again.';
                break;
            }
        }
    }
    if (!$err) {
        $lock = lock_seats($sid, $date, $chosen);
        if ($lock !== true) {
            $err = 'Seat ' . $lock . ' was just taken. Please pick a different one.';
        } else {
            $_SESSION['pb'] = [
                'sid'   => $sid,
                'date'  => $date,
                'seats' => $chosen,
                'fare'  => (float)$trip['fare'],
            ];
            redirect('passenger.php');
        }
    }
    flash('error', $err);
    redirect('seats.php?sid=' . $sid . '&date=' . $date);
}

$sold = booked_seats($sid, $date);
$held = locked_seats($sid, $date);

$pageTitle = 'Select seats';
require __DIR__ . '/includes/header.php';
?>
<div class="container mt">
  <div class="steps"><span class="on">1 · Seats</span><span>2 · Passengers</span><span>3 · Payment</span></div>

  <div class="form-grid" style="grid-template-columns: 1.1fr .9fr; align-items:start">
    <form method="post" class="card">
      <?= csrf_field() ?>
      <input type="hidden" name="sid" value="<?= $sid ?>">
      <input type="hidden" name="date" value="<?= e($date) ?>">
      <h2>Choose your seats</h2>
      <div class="legend">
        <span class="k"><span class="sw"></span> Available</span>
        <span class="k"><span class="sw sel"></span> Selected</span>
        <span class="k"><span class="sw bkd"></span> Sold</span>
        <span class="k"><span class="sw lkd"></span> On hold</span>
      </div>

      <div class="coach">
        <div class="cab"><span class="wheel" title="Driver"></span></div>
        <?php foreach ($layout['rows'] as $row): ?>
          <div class="seat-row">
            <?php foreach ($row as $i => $seat):
                if ($i === $layout['aisle_after']) echo '<span class="aisle"></span>';
                $isSold = in_array($seat, $sold, true);
                $isHeld = in_array($seat, $held, true);
            ?>
              <?php if ($isSold): ?>
                <span class="seat booked"><span><?= e($seat) ?></span></span>
              <?php elseif ($isHeld): ?>
                <span class="seat locked"><span><?= e($seat) ?></span></span>
              <?php else: ?>
                <label class="seat">
                  <input type="checkbox" name="seats[]" value="<?= e($seat) ?>">
                  <span><?= e($seat) ?></span>
                </label>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
        <?php endforeach; ?>
      </div>

      <p class="small muted mt">Up to <?= $maxSeats ?> seats per booking. Your seats are held for
        <?= e(setting('seat_lock_minutes', 10)) ?> minutes once you continue.</p>
      <button class="btn amber" type="submit">Continue to passengers &rarr;</button>
    </form>

    <div class="card">
      <h3><?= e($trip['bus_name']) ?> <span class="badge gray"><?= e($trip['bus_type']) ?></span></h3>
      <div class="sum"><span>Route</span><strong><?= e($trip['source']) ?> &rarr; <?= e($trip['destination']) ?></strong></div>
      <div class="sum"><span>Date</span><strong><?= fmt_date($date) ?></strong></div>
      <div class="sum"><span>Departs</span><strong><?= fmt_time($trip['departure_time']) ?></strong></div>
      <div class="sum"><span>Arrives</span><strong><?= fmt_time($trip['arrival_time']) ?></strong></div>
      <div class="sum"><span>Coach no.</span><strong><?= e($trip['bus_number']) ?></strong></div>
      <div class="sum total"><span>Fare per seat</span><span><?= money($trip['fare']) ?></span></div>
      <?php if ($trip['amenities']): ?><p class="small muted mt"><?= e($trip['amenities']) ?></p><?php endif; ?>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
