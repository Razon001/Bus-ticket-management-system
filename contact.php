<?php
require_once __DIR__ . '/config.php';
$me = user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name    = trim($_POST['name'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if (mb_strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || mb_strlen($subject) < 3 || mb_strlen($message) < 10) {
        flash('error', 'Please fill in every field (message at least 10 characters).');
    } else {
        db()->prepare('INSERT INTO contact_messages (name, email, subject, message) VALUES (?,?,?,?)')
            ->execute([$name, $email, $subject, $message]);
        flash('success', 'Thanks — your message has been received. Our team will reply by email.');
        redirect('contact.php');
    }
}

$pageTitle = 'Contact us';
require __DIR__ . '/includes/header.php';
?>
<div class="container mt">
  <h1>Contact us</h1>
  <div class="form-grid" style="grid-template-columns:1.2fr .8fr;align-items:start">
    <form method="post" class="card">
      <?= csrf_field() ?>
      <div class="form-grid">
        <div class="field"><label>Your name</label>
          <input type="text" name="name" required value="<?= e($me['name'] ?? '') ?>"></div>
        <div class="field"><label>Email</label>
          <input type="email" name="email" required value="<?= e($me['email'] ?? '') ?>"></div>
      </div>
      <div class="field"><label>Subject</label>
        <input type="text" name="subject" required maxlength="150" placeholder="e.g. Question about PNR BG…"></div>
      <div class="field"><label>Message</label>
        <textarea name="message" required maxlength="2000"></textarea></div>
      <button class="btn amber" type="submit">Send message</button>
    </form>
    <div class="card">
      <h3>Reach us directly</h3>
      <div class="sum"><span>Hotline (24/7)</span><strong><?= e(setting('support_phone')) ?></strong></div>
      <div class="sum"><span>Email</span><strong><?= e(setting('support_email')) ?></strong></div>
      <p class="small muted mt">For urgent changes on the day of travel, please call the hotline with your PNR ready.</p>
    </div>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
