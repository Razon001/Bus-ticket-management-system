<?php
require_once __DIR__ . '/config.php';
if (is_logged_in()) redirect(is_admin() ? 'admin/index.php' : 'index.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';

    $st = db()->prepare('SELECT * FROM users WHERE email = ?');
    $st->execute([$email]);
    $u = $st->fetch();

    if (!$u || !password_verify($pass, $u['password'])) {
        flash('error', 'Email or password is incorrect.');
        redirect('login.php');
    }
    if ($u['status'] === 'blocked') {
        flash('error', 'This account has been blocked. Please contact support.');
        redirect('login.php');
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$u['id'];
    flash('success', 'Welcome back, ' . $u['name'] . '.');

    $after = $_SESSION['after_login'] ?? null;
    unset($_SESSION['after_login']);
    if ($after && is_string($after) && $after !== '' && $after[0] === '/') {
        redirect($after);
    }
    redirect($u['role'] === 'admin' ? 'admin/index.php' : 'index.php');
}

$pageTitle = 'Log in';
require __DIR__ . '/includes/header.php';
?>
<div class="container">
  <form method="post" class="card auth-card">
    <?= csrf_field() ?>
    <h2>Log in</h2>
    <div class="field"><label>Email</label>
      <input type="email" name="email" required autofocus value="<?= e($_POST['email'] ?? '') ?>"></div>
    <div class="field"><label>Password</label>
      <input type="password" name="password" required></div>
    <button class="btn amber block" type="submit">Log in</button>
    <p class="small center mt">
      <a href="forgot_password.php">Forgot password?</a> ·
      New here? <a href="register.php">Create an account</a>
    </p>
  </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
