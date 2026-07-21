<?php
require_once __DIR__ . '/config.php';

$sources      = db()->query('SELECT DISTINCT source FROM routes ORDER BY source')->fetchAll(PDO::FETCH_COLUMN);
$destinations = db()->query('SELECT DISTINCT destination FROM routes ORDER BY destination')->fetchAll(PDO::FETCH_COLUMN);

$popular = db()->query(
    "SELECT r.source, r.destination, MIN(s.fare) AS from_fare, COUNT(b.id) AS trips
       FROM routes r
       JOIN schedules s ON s.route_id = r.id AND s.status = 'active'
       LEFT JOIN bookings b ON b.schedule_id = s.id AND b.status = 'confirmed'
      GROUP BY r.id, r.source, r.destination
      ORDER BY trips DESC, r.id ASC
      LIMIT 4"
)->fetchAll();

$reviews = db()->query(
    "SELECT rv.rating, rv.comment, u.name, r.source, r.destination
       FROM reviews rv
       JOIN users u     ON u.id = rv.user_id
       JOIN bookings b  ON b.id = rv.booking_id
       JOIN schedules s ON s.id = b.schedule_id
       JOIN routes r    ON r.id = s.route_id
      WHERE rv.status = 'approved'
      ORDER BY rv.created_at DESC
      LIMIT 3"
)->fetchAll();

$pageTitle = 'Book bus tickets';
require __DIR__ . '/includes/header.php';
$today = date('Y-m-d');
?>
<section class="hero">
  <div class="container">
    <h1>Where is the road taking you?</h1>
    <p>Pick your seat on trusted intercity coaches, pay online and travel with an e-ticket — refunds go straight to your wallet.</p>
  </div>
</section>

<div class="container">
  <form class="search-card" method="get" action="search.php">
    <div class="search-grid">
      <div>
        <label for="source">From</label>
        <select id="source" name="source" required>
          <option value="">Select city</option>
          <?php foreach ($sources as $c): ?>
            <option value="<?= e($c) ?>" <?= (($_GET['source'] ?? '') === $c) ? 'selected' : '' ?>><?= e($c) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="destination">To</label>
        <select id="destination" name="destination" required>
          <option value="">Select city</option>
          <?php foreach ($destinations as $c): ?>
            <option value="<?= e($c) ?>" <?= (($_GET['destination'] ?? '') === $c) ? 'selected' : '' ?>><?= e($c) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="date">Journey date</label>
        <input type="date" id="date" name="date" min="<?= $today ?>" value="<?= e($_GET['date'] ?? $today) ?>" required>
      </div>
      <div>
        <button class="btn amber block" type="submit">Search buses</button>
      </div>
    </div>
  </form>

  <?php if ($popular): ?>
  <h2 class="mt">Popular routes</h2>
  <div class="features">
    <?php foreach ($popular as $p): ?>
      <a class="feature" href="search.php?source=<?= urlencode($p['source']) ?>&amp;destination=<?= urlencode($p['destination']) ?>&amp;date=<?= $today ?>">
        <h3><?= e($p['source']) ?> <span class="route-arrow">&rarr;</span> <?= e($p['destination']) ?></h3>
        <p>From <strong><?= money($p['from_fare']) ?></strong> · daily departures</p>
      </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <h2 class="mt">Why book with <?= e(setting('site_name', 'BusGo')) ?></h2>
  <div class="features">
    <div class="feature"><div class="ic">🪑</div><h3>Live seat map</h3><p>Pick your exact seat on the coach floor plan. Seats you select are held for <?= e(setting('seat_lock_minutes', 10)) ?> minutes while you pay.</p></div>
    <div class="feature"><div class="ic">🎫</div><h3>Instant e-ticket</h3><p>A printable ticket with your PNR and barcode is issued the moment payment succeeds.</p></div>
    <div class="feature"><div class="ic">👛</div><h3>Wallet refunds</h3><p>Cancel up to <?= e(setting('refund_full_hours', 24)) ?> hours before departure and get <?= e(setting('refund_full_percent', 90)) ?>% back to your wallet instantly.</p></div>
    <div class="feature"><div class="ic">🏷️</div><h3>Coupons</h3><p>Apply promo codes at checkout — try <strong>WELCOME10</strong> on your first trip.</p></div>
  </div>

  <?php if ($reviews): ?>
  <h2 class="mt">What travellers say</h2>
  <div class="features" style="grid-template-columns:repeat(3,1fr)">
    <?php foreach ($reviews as $rv): ?>
      <div class="feature">
        <div class="stars"><?= str_repeat('★', (int)$rv['rating']) . str_repeat('☆', 5 - (int)$rv['rating']) ?></div>
        <p style="color:var(--ink);font-size:14px">&ldquo;<?= e($rv['comment']) ?>&rdquo;</p>
        <p class="small"><strong><?= e($rv['name']) ?></strong> · <?= e($rv['source']) ?> &rarr; <?= e($rv['destination']) ?></p>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
