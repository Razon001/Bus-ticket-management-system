<?php
require_once __DIR__ . '/config.php';
if (is_logged_in()) redirect('index.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name    = trim($_POST['name'] ?? '');
    $email   = strtolower(trim($_POST['email'] ?? ''));
    $phone   = trim($_POST['phone'] ?? '');
    $pass    = $_POST['password'] ?? '';
    $confirm = $_POST['confirm'] ?? '';

    $err = null;
    if (mb_strlen($name) < 2)                          $err = 'Please enter your full name.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Please enter a valid email address.';
    elseif (!preg_match('/^[0-9+\-\s]{6,20}$/', $phone)) $err = 'Please enter a valid phone number.';
    elseif (strlen($pass) < 6)                          $err = 'Password needs at least 6 characters.';
    elseif ($pass !== $confirm)                         $err = 'Passwords do not match.';
    else {
        $st = db()->prepare('SELECT id FROM users WHERE email = ?');
        $st->execute([$email]);
        if ($st->fetch()) $err = 'An account with this email already exists. Try logging in.';
    }

    if ($err) {
        flash('error', $err);
    } else {
        db()->prepare("INSERT INTO users (name, email, phone, password, role) VALUES (?,?,?,?,'customer')")
            ->execute([$name, $email, $phone, password_hash($pass, PASSWORD_DEFAULT)]);
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)db()->lastInsertId();
        flash('success', 'Welcome aboard, ' . $name . '! Your account is ready.');
        redirect('index.php');
    }
    redirect('register.php');
}

$pageTitle = 'Create account';
require __DIR__ . '/includes/header.php';
?>
<div class="container">
  <form method="post" class="card auth-card">
    <?= csrf_field() ?>
    <h2>Create your account</h2>
    <div class="field"><label>Full name</label>
      <input type="text" name="name" required autofocus></div>
    <div class="field"><label>Email</label>
      <input type="email" name="email" required></div>
    <div class="field"><label>Phone</label>
      <input type="tel" name="phone" required placeholder="01XXXXXXXXX"></div>
    <div class="form-grid">
      <div class="field"><label>Password</label>
        <input type="password" name="password" required minlength="6"></div>
      <div class="field"><label>Confirm password</label>
        <input type="password" name="confirm" required minlength="6"></div>
    </div>
    <button class="btn amber block" type="submit">Register</button>
    <p class="small center mt">Already have an account? <a href="login.php">Log in</a></p>
  </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
