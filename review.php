<?php
require_once __DIR__ . '/config.php';
require_login();
$me = user();

$pnr = trim($_GET['pnr'] ?? $_POST['pnr'] ?? '');
$st  = db()->prepare('SELECT * FROM bookings WHERE pnr = ? AND user_id = ?');
$st->execute([$pnr, $me['id']]);
$b = $st->fetch();

$ok = false;
$trip = null;
if ($b && $b['status'] === 'confirmed') {
    $trip = get_trip((int)$b['schedule_id']);
    $ok = trip_departure_ts($trip, $b['journey_date']) < time();
}
if ($ok) {
    $st = db()->prepare('SELECT id FROM reviews WHERE booking_id = ?');
    $st->execute([$b['id']]);
    if ($st->fetch()) $ok = false;
}
if (!$ok) {
    flash('error', 'You can only review completed journeys that have not been reviewed yet.');
    redirect('my_bookings.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $rating  = (int)($_POST['rating'] ?? 0);
    $comment = trim($_POST['comment'] ?? '');
    if ($rating < 1 || $rating > 5) {
        flash('error', 'Please choose a rating between 1 and 5 stars.');
    } elseif (mb_strlen($comment) < 5) {
        flash('error', 'Please write a few words about the journey.');
    } else {
        db()->prepare("INSERT INTO reviews (user_id, booking_id, rating, comment, status) VALUES (?,?,?,?,'approved')")
            ->execute([$me['id'], $b['id'], $rating, $comment]);
        flash('success', 'Thanks — your review has been published.');
        redirect('my_bookings.php');
    }
}

$pageTitle = 'Review your trip';
require __DIR__ . '/includes/header.php';
?>
<div class="container">
  <form method="post" class="card auth-card">
    <?= csrf_field() ?>
    <input type="hidden" name="pnr" value="<?= e($pnr) ?>">
    <h2>How was the trip?</h2>
    <p class="muted"><?= e($trip['source']) ?> &rarr; <?= e($trip['destination']) ?> ·
       <?= e($trip['bus_name']) ?> · <?= fmt_date($b['journey_date']) ?></p>
    <div class="field">
      <label>Rating</label>
      <select name="rating" required>
        <option value="">Choose stars</option>
        <?php for ($i = 5; $i >= 1; $i--): ?>
          <option value="<?= $i ?>"><?= str_repeat('★', $i) . str_repeat('☆', 5 - $i) ?> (<?= $i ?>)</option>
        <?php endfor; ?>
      </select>
    </div>
    <div class="field">
      <label>Your review</label>
      <textarea name="comment" required maxlength="600" placeholder="Punctuality, comfort, staff…"></textarea>
    </div>
    <button class="btn amber block" type="submit">Publish review</button>
  </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
