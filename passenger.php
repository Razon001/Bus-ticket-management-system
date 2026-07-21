<?php
require_once __DIR__ . '/config.php';
require_login();

$pb = $_SESSION['pb'] ?? null;
if (!$pb || empty($pb['seats'])) {
    flash('error', 'Your seat selection has expired. Please pick seats again.');
    redirect('index.php');
}
$trip = get_trip((int)$pb['sid']);
if (!$trip) { unset($_SESSION['pb']); redirect('index.php'); }

if (!my_locks_valid((int)$pb['sid'], $pb['date'], $pb['seats'])) {
    unset($_SESSION['pb']);
    flash('error', 'Your seat hold expired. Please select seats again.');
    redirect('seats.php?sid=' . (int)$trip['id'] . '&date=' . $pb['date']);
}

$bp = db()->prepare("SELECT name FROM boarding_points WHERE route_id = ? AND type = 'boarding' ORDER BY id");
$bp->execute([$trip['route_id']]);
$boarding = array_column($bp->fetchAll(), 'name');

$dp = db()->prepare("SELECT name FROM boarding_points WHERE route_id = ? AND type = 'dropping' ORDER BY id");
$dp->execute([$trip['route_id']]);
$dropping = array_column($dp->fetchAll(), 'name');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $names   = $_POST['names']   ?? [];
    $ages    = $_POST['ages']    ?? [];
    $genders = $_POST['genders'] ?? [];
    $bpoint  = trim($_POST['boarding'] ?? '');
    $dpoint  = trim($_POST['dropping'] ?? '');

    $pass = [];
    $err  = null;
    foreach ($pb['seats'] as $i => $seat) {
        $n = trim($names[$i] ?? '');
        $a = (int)($ages[$i] ?? 0);
        $g = $genders[$i] ?? '';
        if (mb_strlen($n) < 2)                          { $err = 'Please enter the name for seat ' . e($seat) . '.'; break; }
        if ($a < 1 || $a > 120)                         { $err = 'Please enter a valid age for seat ' . e($seat) . '.'; break; }
        if (!in_array($g, ['Male', 'Female', 'Other'], true)) { $err = 'Please choose a gender for seat ' . e($seat) . '.'; break; }
        $pass[] = ['seat' => $seat, 'name' => $n, 'age' => $a, 'gender' => $g];
    }
    if (!$err && $boarding && !in_array($bpoint, $boarding, true)) $err = 'Please choose a boarding point.';
    if (!$err && $dropping && !in_array($dpoint, $dropping, true)) $err = 'Please choose a dropping point.';

    if ($err) {
        flash('error', $err);
    } else {
        $pb['pass'] = $pass;
        $pb['bp']   = $boarding ? $bpoint : '—';
        $pb['dp']   = $dropping ? $dpoint : '—';
        $_SESSION['pb'] = $pb;
        redirect('checkout.php');
    }
}

$pageTitle = 'Passenger details';
require __DIR__ . '/includes/header.php';
$prev = $pb['pass'] ?? [];
$me   = user();
?>
<div class="container mt">
  <div class="steps"><span>1 · Seats</span><span class="on">2 · Passengers</span><span>3 · Payment</span></div>

  <div class="form-grid" style="grid-template-columns: 1.2fr .8fr; align-items:start">
    <form method="post" class="card">
      <?= csrf_field() ?>
      <h2>Who is travelling?</h2>

      <?php foreach ($pb['seats'] as $i => $seat): $p = $prev[$i] ?? null; ?>
        <div class="card" style="box-shadow:none;border:1.5px solid var(--line);padding:16px">
          <div class="flex between"><strong>Seat <?= e($seat) ?></strong><span class="badge amber">Passenger <?= $i + 1 ?></span></div>
          <div class="form-grid" style="margin-top:10px">
            <div class="field"><label>Full name</label>
              <input type="text" name="names[]" required maxlength="100"
                     value="<?= e($p['name'] ?? ($i === 0 ? $me['name'] : '')) ?>"></div>
            <div class="form-grid">
              <div class="field"><label>Age</label>
                <input type="number" name="ages[]" min="1" max="120" required value="<?= e($p['age'] ?? '') ?>"></div>
              <div class="field"><label>Gender</label>
                <select name="genders[]" required>
                  <?php foreach (['Male', 'Female', 'Other'] as $g): ?>
                    <option value="<?= $g ?>" <?= (($p['gender'] ?? '') === $g) ? 'selected' : '' ?>><?= $g ?></option>
                  <?php endforeach; ?>
                </select></div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>

      <div class="form-grid">
        <?php if ($boarding): ?>
          <div class="field"><label>Boarding point</label>
            <select name="boarding" required>
              <option value="">Select counter</option>
              <?php foreach ($boarding as $b): ?>
                <option value="<?= e($b) ?>" <?= (($pb['bp'] ?? '') === $b) ? 'selected' : '' ?>><?= e($b) ?></option>
              <?php endforeach; ?>
            </select></div>
        <?php endif; ?>
        <?php if ($dropping): ?>
          <div class="field"><label>Dropping point</label>
            <select name="dropping" required>
              <option value="">Select point</option>
              <?php foreach ($dropping as $d): ?>
                <option value="<?= e($d) ?>" <?= (($pb['dp'] ?? '') === $d) ? 'selected' : '' ?>><?= e($d) ?></option>
              <?php endforeach; ?>
            </select></div>
        <?php endif; ?>
      </div>

      <div class="flex between mt">
        <a class="btn ghost" href="seats.php?sid=<?= (int)$trip['id'] ?>&amp;date=<?= e($pb['date']) ?>">&larr; Change seats</a>
        <button class="btn amber" type="submit">Continue to payment &rarr;</button>
      </div>
    </form>

    <div class="card">
      <h3>Trip summary</h3>
      <div class="sum"><span>Coach</span><strong><?= e($trip['bus_name']) ?></strong></div>
      <div class="sum"><span>Route</span><strong><?= e($trip['source']) ?> &rarr; <?= e($trip['destination']) ?></strong></div>
      <div class="sum"><span>Date</span><strong><?= fmt_date($pb['date']) ?></strong></div>
      <div class="sum"><span>Departs</span><strong><?= fmt_time($trip['departure_time']) ?></strong></div>
      <div class="sum"><span>Seats</span><strong><?= e(implode(', ', $pb['seats'])) ?></strong></div>
      <div class="sum total"><span>Subtotal</span><span><?= money($pb['fare'] * count($pb['seats'])) ?></span></div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
