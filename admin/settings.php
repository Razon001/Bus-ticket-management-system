<?php
require_once __DIR__ . '/../config.php';
$pageTitle = 'Settings';
require __DIR__ . '/../includes/admin_header.php';

$fields = [
    'site_name'              => ['Site name', 'text'],
    'currency'               => ['Currency symbol', 'text'],
    'support_email'          => ['Support email', 'email'],
    'support_phone'          => ['Support phone / hotline', 'text'],
    'max_seats_per_booking'  => ['Max seats per booking', 'number'],
    'seat_lock_minutes'      => ['Seat hold time (minutes)', 'number'],
    'refund_full_hours'      => ['Full refund window (hours before departure)', 'number'],
    'refund_full_percent'    => ['Full refund percent', 'number'],
    'refund_partial_hours'   => ['Partial refund window (hours)', 'number'],
    'refund_partial_percent' => ['Partial refund percent', 'number'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $up = db()->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    foreach ($fields as $key => [$label, $type]) {
        $val = trim($_POST[$key] ?? '');
        if ($type === 'number') $val = (string)max(0, (int)$val);
        if ($val === '') continue;
        $up->execute([$key, $val]);
    }
    flash('success', 'Settings saved.');
    redirect('settings.php');
}

$current = [];
foreach (db()->query('SELECT setting_key, setting_value FROM settings') as $row) {
    $current[$row['setting_key']] = $row['setting_value'];
}
?>
<h1>Settings</h1>
<form method="post" class="card" style="max-width:640px">
  <?= csrf_field() ?>
  <?php foreach ($fields as $key => [$label, $type]): ?>
    <div class="field">
      <label><?= e($label) ?></label>
      <input type="<?= $type ?>" name="<?= e($key) ?>" value="<?= e($current[$key] ?? '') ?>"
             <?= $type === 'number' ? 'min="0"' : '' ?>>
    </div>
  <?php endforeach; ?>
  <button class="btn amber" type="submit">Save settings</button>
</form>
<p class="small muted">These values control fare display, seat-hold duration, per-booking seat limits and the
  refund tiers used across the site.</p>

<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
