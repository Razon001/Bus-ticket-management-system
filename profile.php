<?php
require_once __DIR__ . '/config.php';
require_login();
$me  = user();
$tab = in_array($_GET['tab'] ?? 'info', ['info', 'password', 'wallet'], true) ? ($_GET['tab'] ?? 'info') : 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'info') {
        $name  = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        if (mb_strlen($name) < 2) {
            flash('error', 'Please enter your name.');
        } elseif (!preg_match('/^[0-9+\-\s]{6,20}$/', $phone)) {
            flash('error', 'Please enter a valid phone number.');
        } else {
            db()->prepare('UPDATE users SET name = ?, phone = ? WHERE id = ?')->execute([$name, $phone, $me['id']]);
            flash('success', 'Profile updated.');
        }
        redirect('profile.php');
    }

    if ($action === 'password') {
        $cur = $_POST['current'] ?? '';
        $new = $_POST['new'] ?? '';
        $cnf = $_POST['confirm'] ?? '';
        if (!password_verify($cur, $me['password'])) {
            flash('error', 'Your current password is incorrect.');
        } elseif (strlen($new) < 6) {
            flash('error', 'The new password needs at least 6 characters.');
        } elseif ($new !== $cnf) {
            flash('error', 'The new passwords do not match.');
        } else {
            db()->prepare('UPDATE users SET password = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $me['id']]);
            flash('success', 'Password changed.');
        }
        redirect('profile.php?tab=password');
    }
}

$txns = [];
if ($tab === 'wallet') {
    $st = db()->prepare('SELECT * FROM wallet_transactions WHERE user_id = ? ORDER BY id DESC LIMIT 25');
    $st->execute([$me['id']]);
    $txns = $st->fetchAll();
}

$pageTitle = 'My profile';
require __DIR__ . '/includes/header.php';
?>
<div class="container mt">
  <h1>My profile</h1>
  <div class="steps">
    <a href="profile.php"><span class="<?= $tab === 'info' ? 'on' : '' ?>">Personal info</span></a>
    <a href="profile.php?tab=password"><span class="<?= $tab === 'password' ? 'on' : '' ?>">Password</span></a>
    <a href="profile.php?tab=wallet"><span class="<?= $tab === 'wallet' ? 'on' : '' ?>">Wallet · <?= money($me['wallet_balance']) ?></span></a>
  </div>

  <?php if ($tab === 'info'): ?>
    <form method="post" class="card" style="max-width:520px">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="info">
      <div class="field"><label>Full name</label>
        <input type="text" name="name" required value="<?= e($me['name']) ?>"></div>
      <div class="field"><label>Email (login)</label>
        <input type="email" value="<?= e($me['email']) ?>" disabled></div>
      <div class="field"><label>Phone</label>
        <input type="tel" name="phone" required value="<?= e($me['phone']) ?>"></div>
      <button class="btn amber" type="submit">Save changes</button>
    </form>

  <?php elseif ($tab === 'password'): ?>
    <form method="post" class="card" style="max-width:520px">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="password">
      <div class="field"><label>Current password</label>
        <input type="password" name="current" required></div>
      <div class="field"><label>New password</label>
        <input type="password" name="new" required minlength="6"></div>
      <div class="field"><label>Confirm new password</label>
        <input type="password" name="confirm" required minlength="6"></div>
      <button class="btn amber" type="submit">Change password</button>
    </form>

  <?php else: ?>
    <div class="card" style="max-width:640px">
      <div class="sum total"><span>Wallet balance</span><span><?= money($me['wallet_balance']) ?></span></div>
      <p class="small muted">Refunds from cancelled tickets are credited here instantly. You can pay for new
        tickets with your wallet at checkout.</p>
    </div>
    <?php if ($txns): ?>
      <div class="table-wrap" style="max-width:640px">
        <table class="data">
          <tr><th>Date</th><th>Description</th><th class="right">Amount</th></tr>
          <?php foreach ($txns as $t): ?>
            <tr>
              <td class="small"><?= date('d M Y, h:i A', strtotime($t['created_at'])) ?></td>
              <td><?= e($t['description']) ?></td>
              <td class="right" style="color:<?= $t['type'] === 'credit' ? 'var(--green)' : 'var(--red)' ?>">
                <?= $t['type'] === 'credit' ? '+' : '−' ?><?= money($t['amount']) ?></td>
            </tr>
          <?php endforeach; ?>
        </table>
      </div>
    <?php else: ?>
      <p class="muted">No wallet activity yet.</p>
    <?php endif; ?>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
