<?php
require_once __DIR__ . '/config.php';
require_login();

$pb = $_SESSION['pb'] ?? null;
if (!$pb || empty($pb['pass'])) {
    flash('error', 'Your booking session has expired. Please start again.');
    redirect('index.php');
}
$trip = get_trip((int)$pb['sid']);
if (!$trip) { unset($_SESSION['pb']); redirect('index.php'); }

if (!my_locks_valid((int)$pb['sid'], $pb['date'], $pb['seats'])) {
    unset($_SESSION['pb']);
    flash('error', 'Your seat hold expired. Please select seats again.');
    redirect('seats.php?sid=' . (int)$trip['id'] . '&date=' . $pb['date']);
}

$subtotal = (float)$pb['fare'] * count($pb['seats']);

// ---- Coupon apply / remove ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['coupon_action'])) {
    verify_csrf();
    if ($_POST['coupon_action'] === 'apply') {
        $code = strtoupper(trim($_POST['code'] ?? ''));
        $c = $code !== '' ? find_valid_coupon($code) : null;
        if (!$c) {
            flash('error', 'That coupon code is not valid or has expired.');
        } else {
            $d = coupon_discount($c, $subtotal);
            if ($d <= 0) {
                flash('error', 'This coupon needs a minimum purchase of ' . money($c['min_amount']) . '.');
            } else {
                $pb['coupon'] = ['id' => (int)$c['id'], 'code' => $c['code']];
                $_SESSION['pb'] = $pb;
                flash('success', 'Coupon ' . $c['code'] . ' applied — you save ' . money($d) . '.');
            }
        }
    } else {
        unset($pb['coupon']);
        $_SESSION['pb'] = $pb;
        flash('info', 'Coupon removed.');
    }
    redirect('checkout.php');
}

// ---- Recompute discount from stored coupon (source of truth) ----
$discount = 0.0;
$couponCode = null;
if (!empty($pb['coupon']['id'])) {
    $st = db()->prepare('SELECT * FROM coupons WHERE id = ?');
    $st->execute([$pb['coupon']['id']]);
    $c = $st->fetch();
    if ($c) {
        $valid = find_valid_coupon($c['code']);
        if ($valid) {
            $discount   = coupon_discount($valid, $subtotal);
            $couponCode = $valid['code'];
        }
    }
    if ($discount <= 0) { unset($pb['coupon']); $_SESSION['pb'] = $pb; }
}
$total = max(0, $subtotal - $discount);
$me    = user();

$pageTitle = 'Checkout';
require __DIR__ . '/includes/header.php';
?>
<div class="container mt">
  <div class="steps"><span>1 · Seats</span><span>2 · Passengers</span><span class="on">3 · Payment</span></div>

  <div class="form-grid" style="grid-template-columns: 1.2fr .8fr; align-items:start">
    <div>
      <div class="card">
        <h2>Review your booking</h2>
        <div class="sum"><span>Coach</span><strong><?= e($trip['bus_name']) ?> (<?= e($trip['bus_type']) ?>)</strong></div>
        <div class="sum"><span>Route</span><strong><?= e($trip['source']) ?> &rarr; <?= e($trip['destination']) ?></strong></div>
        <div class="sum"><span>Journey</span><strong><?= fmt_date($pb['date']) ?> · <?= fmt_time($trip['departure_time']) ?></strong></div>
        <div class="sum"><span>Boarding</span><strong><?= e($pb['bp']) ?></strong></div>
        <div class="sum"><span>Dropping</span><strong><?= e($pb['dp']) ?></strong></div>
        <div class="table-wrap mt">
          <table class="data">
            <tr><th>Seat</th><th>Passenger</th><th>Age</th><th>Gender</th></tr>
            <?php foreach ($pb['pass'] as $p): ?>
              <tr><td><strong><?= e($p['seat']) ?></strong></td><td><?= e($p['name']) ?></td>
                  <td><?= (int)$p['age'] ?></td><td><?= e($p['gender']) ?></td></tr>
            <?php endforeach; ?>
          </table>
        </div>
      </div>

      <div class="card">
        <h3>Have a coupon?</h3>
        <?php if ($couponCode): ?>
          <form method="post" class="flex">
            <?= csrf_field() ?>
            <input type="hidden" name="coupon_action" value="remove">
            <span class="badge green"><?= e($couponCode) ?> applied (−<?= money($discount) ?>)</span>
            <button class="btn sm ghost" type="submit">Remove</button>
          </form>
        <?php else: ?>
          <form method="post" class="flex">
            <?= csrf_field() ?>
            <input type="hidden" name="coupon_action" value="apply">
            <input type="text" name="code" placeholder="e.g. WELCOME10" style="max-width:220px">
            <button class="btn sm" type="submit">Apply coupon</button>
          </form>
        <?php endif; ?>
      </div>
    </div>

    <div>
      <div class="card">
        <h3>Fare details</h3>
        <div class="sum"><span><?= count($pb['seats']) ?> × seat @ <?= money($pb['fare']) ?></span><span><?= money($subtotal) ?></span></div>
        <div class="sum"><span>Coupon discount</span><span><?= $discount > 0 ? '−' . money($discount) : money(0) ?></span></div>
        <div class="sum total"><span>Amount to pay</span><span><?= money($total) ?></span></div>
      </div>

      <form method="post" action="payment.php" class="card">
        <?= csrf_field() ?>
        <h3>Pay with</h3>
        <?php $walletOk = (float)$me['wallet_balance'] >= $total; ?>
        <label class="checks" style="margin-bottom:10px">
          <input type="radio" name="method" value="wallet" <?= $walletOk ? '' : 'disabled' ?> <?= $walletOk ? 'checked' : '' ?>>
          Wallet — balance <?= money($me['wallet_balance']) ?><?= $walletOk ? '' : ' (insufficient)' ?>
        </label>
        <label class="checks" style="margin-bottom:10px">
          <input type="radio" name="method" value="card" <?= $walletOk ? '' : 'checked' ?>> Debit / credit card
        </label>
        <label class="checks" style="margin-bottom:14px">
          <input type="radio" name="method" value="mobile_banking"> Mobile banking (bKash / Nagad / Rocket)
        </label>
        <button class="btn amber block" type="submit">Pay <?= money($total) ?> &rarr;</button>
        <p class="small muted center" style="margin-bottom:0">Demo gateway — no real charge is made.</p>
      </form>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
