<?php
require_once __DIR__ . '/config.php';

$source      = trim($_GET['source'] ?? '');
$destination = trim($_GET['destination'] ?? '');
$date        = trim($_GET['date'] ?? '');
$type        = trim($_GET['type'] ?? '');

if ($source === '' || $destination === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    flash('error', 'Please choose a source, destination and journey date.');
    redirect('index.php');
}
if ($date < date('Y-m-d')) {
    flash('error', 'Journey date cannot be in the past.');
    redirect('index.php');
}
if ($source === $destination) {
    flash('error', 'Source and destination cannot be the same city.');
    redirect('index.php');
}

release_expired_locks();
$weekday = date('D', strtotime($date));

$sql = "SELECT s.id, s.departure_time, s.arrival_time, s.fare,
               b.bus_name, b.bus_number, b.bus_type, b.total_seats, b.amenities,
               r.source, r.destination, r.duration_minutes
          FROM schedules s
          JOIN buses  b ON b.id = s.bus_id AND b.status = 'active'
          JOIN routes r ON r.id = s.route_id
         WHERE r.source = ? AND r.destination = ?
           AND s.status = 'active'
           AND FIND_IN_SET(?, s.operating_days)";
$params = [$source, $destination, $weekday];
if (in_array($type, ['AC', 'Non-AC', 'Sleeper', 'Semi-Sleeper'], true)) {
    $sql .= ' AND b.bus_type = ?';
    $params[] = $type;
}
$sql .= ' ORDER BY s.departure_time ASC';
$st = db()->prepare($sql);
$st->execute($params);
$trips = $st->fetchAll();

$pageTitle = $source . ' to ' . $destination;
require __DIR__ . '/includes/header.php';
?>
<div class="container mt">
  <div class="flex between">
    <h1 style="margin:0"><?= e($source) ?> <span class="route-arrow">&rarr;</span> <?= e($destination) ?></h1>
    <span class="badge blue"><?= fmt_date($date) ?></span>
  </div>

  <form method="get" class="card mt" style="padding:14px 18px">
    <input type="hidden" name="source" value="<?= e($source) ?>">
    <input type="hidden" name="destination" value="<?= e($destination) ?>">
    <div class="flex">
      <div><label for="d2">Date</label>
        <input type="date" id="d2" name="date" min="<?= date('Y-m-d') ?>" value="<?= e($date) ?>"></div>
      <div><label for="t2">Coach type</label>
        <select id="t2" name="type">
          <option value="">All types</option>
          <?php foreach (['AC', 'Non-AC', 'Sleeper', 'Semi-Sleeper'] as $tp): ?>
            <option value="<?= $tp ?>" <?= $type === $tp ? 'selected' : '' ?>><?= $tp ?></option>
          <?php endforeach; ?>
        </select></div>
      <div style="align-self:flex-end"><button class="btn" type="submit">Update</button></div>
    </div>
  </form>

  <?php if (!$trips): ?>
    <div class="card center">
      <h3>No coaches on this route for <?= fmt_date($date) ?></h3>
      <p class="muted">Try another date or a nearby route.</p>
      <a class="btn ghost" href="index.php">New search</a>
    </div>
  <?php endif; ?>

  <?php foreach ($trips as $t):
      $sold      = booked_seats((int)$t['id'], $date);
      $held      = locked_seats((int)$t['id'], $date);
      $available = (int)$t['total_seats'] - count($sold) - count($held);
      $departed  = ($date === date('Y-m-d')) && (strtotime($date . ' ' . $t['departure_time']) <= time());
  ?>
    <div class="trip">
      <div>
        <div class="bus-name"><?= e($t['bus_name']) ?></div>
        <div class="small muted"><?= e($t['bus_number']) ?> · <span class="badge gray"><?= e($t['bus_type']) ?></span></div>
        <?php if ($t['amenities']): ?><div class="small muted mt" style="margin-top:6px"><?= e($t['amenities']) ?></div><?php endif; ?>
      </div>
      <div>
        <span class="time"><?= fmt_time($t['departure_time']) ?></span>
        <span class="route-arrow"> &rarr; </span>
        <span class="time"><?= fmt_time($t['arrival_time']) ?></span>
        <div class="small muted"><?= fmt_duration((int)$t['duration_minutes']) ?> journey</div>
      </div>
      <div>
        <div class="fare"><?= money($t['fare']) ?></div>
        <div class="small <?= $available <= 5 ? 'muted' : 'muted' ?>">
          <?php if ($available > 0): ?><?= $available ?> seat<?= $available === 1 ? '' : 's' ?> left<?php else: ?>Sold out<?php endif; ?>
        </div>
      </div>
      <div class="right">
        <?php if ($departed): ?>
          <span class="badge gray">Departed</span>
        <?php elseif ($available <= 0): ?>
          <span class="badge red">Sold out</span>
        <?php else: ?>
          <a class="btn amber" href="seats.php?sid=<?= (int)$t['id'] ?>&amp;date=<?= e($date) ?>">Select seats</a>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
