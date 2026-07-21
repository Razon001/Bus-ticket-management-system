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
    flash('error', 'Your seat hold expired before payment. Please select seats again.');
    redirect('seats.php?sid=' . (int)$trip['id'] . '&date=' . $pb['date']);
}

$me       = user();
$subtotal = (float)$pb['fare'] * count($pb['seats']);

// Recompute coupon discount server-side.
$discount = 0.0;
$couponId = null;
if (!empty($pb['coupon']['id'])) {
    $st = db()->prepare('SELECT code FROM coupons WHERE id = ?');
    $st->execute([$pb['coupon']['id']]);
    $row = $st->fetch();
    if ($row) {
        $valid = find_valid_coupon($row['code']);
        if ($valid) {
            $discount = coupon_discount($valid, $subtotal);
            if ($discount > 0) $couponId = (int)$valid['id'];
        }
    }
}
$total = max(0, $subtotal - $discount);

/* ---------- Choose method (POST from checkout) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['method'])) {
    verify_csrf();
    $m = $_POST['method'];
    if (!in_array($m, ['wallet', 'card', 'mobile_banking'], true)) {
        flash('error', 'Please choose a payment method.');
        redirect('checkout.php');
    }
    if ($m === 'wallet' && (float)$me['wallet_balance'] < $total) {
        flash('error', 'Your wallet balance is not enough for this booking.');
        redirect('checkout.php');
    }
    $pb['method'] = $m;
    $_SESSION['pb'] = $pb;
    redirect('payment.php');
}

$method = $pb['method'] ?? null;
if (!$method) redirect('checkout.php');

/* ---------- Process payment (POST action=pay) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'pay') {
    verify_csrf();
    $err = null;

    if ($method === 'card') {
        $cname  = trim($_POST['card_name'] ?? '');
        $cnum   = preg_replace('/[\s\-]/', '', $_POST['card_number'] ?? '');
        $expiry = trim($_POST['expiry'] ?? '');
        $cvv    = trim($_POST['cvv'] ?? '');
        if (mb_strlen($cname) < 2)                    $err = 'Enter the cardholder name.';
        elseif (!preg_match('/^\d{13,19}$/', $cnum))  $err = 'Card number should be 13–19 digits.';
        elseif (!preg_match('#^(0[1-9]|1[0-2])/\d{2}$#', $expiry)) $err = 'Expiry must be in MM/YY format.';
        elseif (!preg_match('/^\d{3,4}$/', $cvv))     $err = 'CVV should be 3 or 4 digits.';
    } elseif ($method === 'mobile_banking') {
        $provider = $_POST['provider'] ?? '';
        $mnum     = trim($_POST['mobile'] ?? '');
        $pin      = trim($_POST['pin'] ?? '');
        if (!in_array($provider, ['bKash', 'Nagad', 'Rocket'], true)) $err = 'Choose a mobile banking provider.';
        elseif (!preg_match('/^01\d{9}$/', $mnum))    $err = 'Enter an 11-digit mobile number (starts with 01).';
        elseif (!preg_match('/^\d{4,5}$/', $pin))     $err = 'PIN should be 4 or 5 digits.';
    } elseif ($method === 'wallet') {
        if ((float)$me['wallet_balance'] < $total)    $err = 'Your wallet balance is not enough.';
    }

    if ($err) {
        flash('error', $err);
        redirect('payment.php');
    }

    // ---------- Create the booking ----------
    try {
        db()->beginTransaction();

        $pnr = pnr_new();
        $st = db()->prepare(
            'INSERT INTO bookings
               (pnr, user_id, schedule_id, journey_date, boarding_point, dropping_point,
                seats_count, amount, discount, total, coupon_id, status)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,\'confirmed\')'
        );
        $st->execute([
            $pnr, $me['id'], (int)$pb['sid'], $pb['date'], $pb['bp'], $pb['dp'],
            count($pb['seats']), $subtotal, $discount, $total, $couponId,
        ]);
        $bookingId = (int)db()->lastInsertId();

        $ins = db()->prepare(
            'INSERT INTO booking_seats (booking_id, seat_number, passenger_name, passenger_age, passenger_gender)
             VALUES (?,?,?,?,?)'
        );
        foreach ($pb['pass'] as $p) {
            $ins->execute([$bookingId, $p['seat'], $p['name'], $p['age'], $p['gender']]);
        }

        $txn = txn_new();
        $st = db()->prepare(
            "INSERT INTO payments (booking_id, method, amount, txn_id, status) VALUES (?,?,?,?,'success')"
        );
        $st->execute([$bookingId, $method, $total, $txn]);

        if ($couponId) {
            db()->prepare('UPDATE coupons SET used_count = used_count + 1 WHERE id = ?')->execute([$couponId]);
        }
        if ($method === 'wallet' && $total > 0) {
            wallet_adjust((int)$me['id'], $total, 'debit', 'Ticket ' . $pnr . ' (' . $trip['source'] . ' → ' . $trip['destination'] . ')');
        }

        $st = db()->prepare('DELETE FROM seat_locks WHERE schedule_id = ? AND journey_date = ? AND session_id = ?');
        $st->execute([(int)$pb['sid'], $pb['date'], session_id()]);

        db()->commit();
    } catch (Exception $ex) {
        if (db()->inTransaction()) db()->rollBack();
        flash('error', 'Payment could not be completed: ' . $ex->getMessage());
        redirect('payment.php');
    }

    unset($_SESSION['pb']);

    // Best-effort confirmation email.
    $seatList = implode(', ', array_column($pb['pass'], 'seat'));
    send_mail(
        $me['email'],
        'Your ' . setting('site_name', 'BusGo') . ' e-ticket ' . $pnr,
        '<h2>Booking confirmed — ' . e($pnr) . '</h2>'
        . '<p>' . e($trip['source']) . ' → ' . e($trip['destination']) . ' on ' . e(fmt_date($pb['date']))
        . ' at ' . e(fmt_time($trip['departure_time'])) . '</p>'
        . '<p>Coach: ' . e($trip['bus_name']) . ' · Seats: ' . e($seatList) . '</p>'
        . '<p>Amount paid: ' . e(money($total)) . ' (' . e($method) . ', txn ' . e($txn) . ')</p>'
    );

    flash('success', 'Payment successful — your e-ticket is ready.');
    redirect('ticket.php?pnr=' . $pnr);
}

$pageTitle = 'Payment';
require __DIR__ . '/includes/header.php';
$labels = ['wallet' => 'Wallet', 'card' => 'Debit / credit card', 'mobile_banking' => 'Mobile banking'];
?>
<div class="container mt">
  <div class="steps"><span>1 · Seats</span><span>2 · Passengers</span><span class="on">3 · Payment</span></div>

  <div class="auth-card card" style="margin-top:24px">
    <h2><?= e($labels[$method]) ?></h2>
    <div class="sum"><span><?= e($trip['source']) ?> &rarr; <?= e($trip['destination']) ?> · <?= count($pb['seats']) ?> seat(s)</span>
      <strong><?= fmt_date($pb['date']) ?></strong></div>
    <div class="sum total"><span>Amount to pay</span><span><?= money($total) ?></span></div>

    <form method="post" class="mt">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="pay">

      <?php if ($method === 'card'): ?>
        <div class="field"><label>Cardholder name</label>
          <input type="text" name="card_name" required placeholder="Name on card"></div>
        <div class="field"><label>Card number</label>
          <input type="text" name="card_number" required placeholder="4242 4242 4242 4242" inputmode="numeric"></div>
        <div class="form-grid">
          <div class="field"><label>Expiry (MM/YY)</label>
            <input type="text" name="expiry" required placeholder="09/28" maxlength="5"></div>
          <div class="field"><label>CVV</label>
            <input type="password" name="cvv" required placeholder="123" maxlength="4" inputmode="numeric"></div>
        </div>
      <?php elseif ($method === 'mobile_banking'): ?>
        <div class="field"><label>Provider</label>
          <select name="provider" required>
            <option value="">Select provider</option>
            <option>bKash</option><option>Nagad</option><option>Rocket</option>
          </select></div>
        <div class="field"><label>Mobile number</label>
          <input type="tel" name="mobile" required placeholder="01XXXXXXXXX" maxlength="11" inputmode="numeric"></div>
        <div class="field"><label>PIN</label>
          <input type="password" name="pin" required placeholder="****" maxlength="5" inputmode="numeric"></div>
      <?php else: ?>
        <p>Pay <strong><?= money($total) ?></strong> from your wallet
           (balance <strong><?= money($me['wallet_balance']) ?></strong>)?</p>
      <?php endif; ?>

      <button class="btn amber block" type="submit">Confirm &amp; pay <?= money($total) ?></button>
    </form>

    <p class="small muted center mt">This is a demo gateway — any correctly formatted details are accepted
      and no real money moves. <a href="checkout.php">Change payment method</a></p>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
