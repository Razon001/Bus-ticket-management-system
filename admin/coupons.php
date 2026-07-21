<?php
require_once __DIR__ . '/../config.php';
$pageTitle = 'Coupons';
require __DIR__ . '/../includes/admin_header.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        try {
            db()->prepare('DELETE FROM coupons WHERE id = ?')->execute([(int)$_POST['id']]);
            flash('success', 'Coupon deleted.');
        } catch (PDOException $ex) {
            flash('error', 'This coupon has been used on bookings — set it inactive instead.');
        }
        redirect('coupons.php');
    }

    if ($action === 'save') {
        $id    = (int)($_POST['id'] ?? 0);
        $code  = strtoupper(preg_replace('/\s+/', '', $_POST['code'] ?? ''));
        $type  = ($_POST['type'] ?? '') === 'percent' ? 'percent' : 'flat';
        $value = (float)($_POST['value'] ?? 0);
        $min   = (float)($_POST['min_amount'] ?? 0);
        $maxd  = $_POST['max_discount'] === '' ? null : (float)$_POST['max_discount'];
        $vfrom = $_POST['valid_from'] ?? '';
        $vto   = $_POST['valid_to'] ?? '';
        $limit = max(1, (int)($_POST['usage_limit'] ?? 1));
        $stat  = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

        if (mb_strlen($code) < 3 || $value <= 0
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $vfrom) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $vto)
            || $vto < $vfrom || ($type === 'percent' && $value > 100)) {
            flash('error', 'Check the coupon fields (percent ≤ 100, valid-to ≥ valid-from).');
            redirect('coupons.php' . ($id ? '?edit=' . $id : ''));
        }
        try {
            if ($id) {
                db()->prepare('UPDATE coupons SET code=?, type=?, value=?, min_amount=?, max_discount=?, valid_from=?, valid_to=?, usage_limit=?, status=? WHERE id=?')
                    ->execute([$code, $type, $value, $min, $maxd, $vfrom, $vto, $limit, $stat, $id]);
                flash('success', 'Coupon updated.');
            } else {
                db()->prepare('INSERT INTO coupons (code, type, value, min_amount, max_discount, valid_from, valid_to, usage_limit, status) VALUES (?,?,?,?,?,?,?,?,?)')
                    ->execute([$code, $type, $value, $min, $maxd, $vfrom, $vto, $limit, $stat]);
                flash('success', 'Coupon created.');
            }
        } catch (PDOException $ex) {
            flash('error', 'That coupon code already exists.');
        }
        redirect('coupons.php');
    }
}

$edit = null;
if (!empty($_GET['edit'])) {
    $st = db()->prepare('SELECT * FROM coupons WHERE id = ?');
    $st->execute([(int)$_GET['edit']]);
    $edit = $st->fetch();
}
$coupons = db()->query('SELECT * FROM coupons ORDER BY valid_to DESC')->fetchAll();
?>
<h1>Coupons</h1>

<div class="form-grid" style="grid-template-columns:.9fr 1.1fr;align-items:start">
  <form method="post" class="card">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <h3><?= $edit ? 'Edit coupon' : 'Add a coupon' ?></h3>
    <div class="field"><label>Code</label>
      <input type="text" name="code" required value="<?= e($edit['code'] ?? '') ?>" placeholder="WELCOME10" style="text-transform:uppercase"></div>
    <div class="form-grid">
      <div class="field"><label>Type</label>
        <select name="type">
          <option value="flat" <?= (($edit['type'] ?? '') === 'flat') ? 'selected' : '' ?>>Flat amount</option>
          <option value="percent" <?= (($edit['type'] ?? '') === 'percent') ? 'selected' : '' ?>>Percent</option>
        </select></div>
      <div class="field"><label>Value</label>
        <input type="number" name="value" step="0.01" min="0" required value="<?= e($edit['value'] ?? '') ?>"></div>
    </div>
    <div class="form-grid">
      <div class="field"><label>Min purchase</label>
        <input type="number" name="min_amount" step="1" min="0" value="<?= e($edit['min_amount'] ?? 0) ?>"></div>
      <div class="field"><label>Max discount (percent only)</label>
        <input type="number" name="max_discount" step="1" min="0" value="<?= e($edit['max_discount'] ?? '') ?>" placeholder="blank = none"></div>
    </div>
    <div class="form-grid">
      <div class="field"><label>Valid from</label>
        <input type="date" name="valid_from" required value="<?= e($edit['valid_from'] ?? date('Y-m-d')) ?>"></div>
      <div class="field"><label>Valid to</label>
        <input type="date" name="valid_to" required value="<?= e($edit['valid_to'] ?? date('Y-m-d', strtotime('+30 days'))) ?>"></div>
    </div>
    <div class="form-grid">
      <div class="field"><label>Usage limit</label>
        <input type="number" name="usage_limit" min="1" required value="<?= (int)($edit['usage_limit'] ?? 100) ?>"></div>
      <div class="field"><label>Status</label>
        <select name="status">
          <option value="active" <?= (($edit['status'] ?? 'active') === 'active') ? 'selected' : '' ?>>active</option>
          <option value="inactive" <?= (($edit['status'] ?? '') === 'inactive') ? 'selected' : '' ?>>inactive</option>
        </select></div>
    </div>
    <div class="flex">
      <button class="btn amber" type="submit"><?= $edit ? 'Save changes' : 'Add coupon' ?></button>
      <?php if ($edit): ?><a class="btn ghost" href="coupons.php">Cancel</a><?php endif; ?>
    </div>
  </form>

  <div class="table-wrap">
    <table class="data">
      <tr><th>Code</th><th>Discount</th><th>Min</th><th>Validity</th><th>Used</th><th>Status</th><th></th></tr>
      <?php foreach ($coupons as $c):
          $disc = $c['type'] === 'flat' ? money($c['value']) : (int)$c['value'] . '%';
          $expired = $c['valid_to'] < date('Y-m-d'); ?>
        <tr>
          <td><strong><?= e($c['code']) ?></strong></td>
          <td><?= $disc ?><?= ($c['type'] === 'percent' && $c['max_discount']) ? ' (max ' . money($c['max_discount']) . ')' : '' ?></td>
          <td><?= money($c['min_amount']) ?></td>
          <td class="small"><?= date('d M', strtotime($c['valid_from'])) ?> – <?= date('d M Y', strtotime($c['valid_to'])) ?></td>
          <td><?= (int)$c['used_count'] ?>/<?= (int)$c['usage_limit'] ?></td>
          <td><span class="badge <?= ($c['status'] === 'active' && !$expired) ? 'green' : 'gray' ?>"><?= $expired ? 'expired' : e($c['status']) ?></span></td>
          <td class="right" style="white-space:nowrap">
            <a class="btn sm ghost" href="coupons.php?edit=<?= (int)$c['id'] ?>">Edit</a>
            <form class="inline" method="post" onsubmit="return confirm('Delete <?= e($c['code']) ?>?')">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
              <button class="btn sm danger" type="submit">Delete</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
</div>

<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
