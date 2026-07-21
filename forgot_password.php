<?php
require_once __DIR__ . '/config.php';
if (is_logged_in()) redirect('index.php');

$token     = trim($_GET['token'] ?? $_POST['token'] ?? '');
$demoLink  = null;
$resetUser = null;

if ($token !== '') {
    $st = db()->prepare('SELECT * FROM users WHERE reset_token = ? AND reset_expires > NOW()');
    $st->execute([$token]);
    $resetUser = $st->fetch();
    if (!$resetUser) {
        flash('error', 'This reset link is invalid or has expired. Request a new one.');
        redirect('forgot_password.php');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if ($resetUser) {
        // ---- Step 2: set the new password ----
        $new = $_POST['password'] ?? '';
        $cnf = $_POST['confirm'] ?? '';
        if (strlen($new) < 6) {
            flash('error', 'Password needs at least 6 characters.');
            redirect('forgot_password.php?token=' . urlencode($token));
        }
        if ($new !== $cnf) {
            flash('error', 'Passwords do not match.');
            redirect('forgot_password.php?token=' . urlencode($token));
        }
        db()->prepare('UPDATE users SET password = ?, reset_token = NULL, reset_expires = NULL WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), $resetUser['id']]);
        flash('success', 'Password updated — you can log in now.');
        redirect('login.php');
    }

    // ---- Step 1: request a reset link ----
    $email = strtolower(trim($_POST['email'] ?? ''));
    $st = db()->prepare('SELECT * FROM users WHERE email = ?');
    $st->execute([$email]);
    $u = $st->fetch();
    if ($u) {
        $tok = bin2hex(random_bytes(32));
        db()->prepare('UPDATE users SET reset_token = ?, reset_expires = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = ?')
            ->execute([$tok, $u['id']]);
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $link = $scheme . '://' . $_SERVER['HTTP_HOST']
              . strtok($_SERVER['REQUEST_URI'], '?') . '?token=' . $tok;
        send_mail($u['email'], 'Reset your ' . setting('site_name', 'BusGo') . ' password',
            '<p>Click to reset your password (valid 1 hour):</p><p><a href="' . e($link) . '">' . e($link) . '</a></p>');
        $demoLink = $link; // shown on-page because mail() is rarely configured on local servers
    }
    flash('info', 'If that email is registered, a reset link has been sent.');
}

$pageTitle = 'Forgot password';
require __DIR__ . '/includes/header.php';
?>
<div class="container">
  <?php if ($resetUser): ?>
    <form method="post" class="card auth-card">
      <?= csrf_field() ?>
      <input type="hidden" name="token" value="<?= e($token) ?>">
      <h2>Set a new password</h2>
      <p class="muted small">for <?= e($resetUser['email']) ?></p>
      <div class="field"><label>New password</label>
        <input type="password" name="password" required minlength="6" autofocus></div>
      <div class="field"><label>Confirm password</label>
        <input type="password" name="confirm" required minlength="6"></div>
      <button class="btn amber block" type="submit">Save password</button>
    </form>
  <?php else: ?>
    <form method="post" class="card auth-card">
      <?= csrf_field() ?>
      <h2>Forgot your password?</h2>
      <p class="muted small">Enter your account email and we will send a reset link.</p>
      <div class="field"><label>Email</label>
        <input type="email" name="email" required autofocus></div>
      <button class="btn amber block" type="submit">Send reset link</button>
      <?php if ($demoLink): ?>
        <div class="flash info mt" style="word-break:break-all">
          <strong>Local demo:</strong> mail() may not be configured on this server, so here is your link:<br>
          <a href="<?= e($demoLink) ?>"><?= e($demoLink) ?></a>
        </div>
      <?php endif; ?>
      <p class="small center mt"><a href="login.php">&larr; Back to log in</a></p>
    </form>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
