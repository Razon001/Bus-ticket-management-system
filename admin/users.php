<?php
require_once __DIR__ . '/../config.php';
$pageTitle = 'Users';
require __DIR__ . '/../includes/admin_header.php';
$me = user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $uid    = (int)($_POST['id'] ?? 0);

    $st = db()->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$uid]);
    $target = $st->fetch();

    if (!$target) { flash('error', 'User not found.'); redirect('users.php'); }
    if ((int)$target['id'] === (int)$me['id']) { flash('error', 'You cannot modify your own account here.'); redirect('users.php'); }

    if ($action === 'toggle') {
        $new = $target['status'] === 'active' ? 'blocked' : 'active';
        db()->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$new, $uid]);
        flash('success', $target['name'] . ' is now ' . $new . '.');
    }

    if ($action === 'topup') {
        $amt = (float)($_POST['amount'] ?? 0);
        if ($amt <= 0 || $amt > 100000) {
            flash('error', 'Enter a top-up amount between 1 and 100000.');
        } else {
            wallet_adjust($uid, $amt, 'credit', 'Wallet top-up by admin');
            flash('success', money($amt) . ' added to ' . $target['name'] . '’s wallet.');
        }
    }
    redirect('users.php' . (empty($_GET) ? '' : '?' . http_build_query($_GET)));
}

$search = trim($_GET['q'] ?? '');
$where  = "WHERE role = 'customer'";
$args   = [];
if ($search !== '') {
    $where .= ' AND (name LIKE ? OR email LIKE ? OR phone LIKE ?)';
    array_push($args, "%$search%", "%$search%", "%$search%");
}

$cnt = db()->prepare("SELECT COUNT(*) c FROM users $where");
$cnt->execute($args);
$pg = paginate((int)$cnt->fetch()['c'], 15);

$sql = "SELECT u.*,
               (SELECT COUNT(*) FROM bookings b WHERE b.user_id = u.id AND b.status = 'confirmed') AS trips,
               (SELECT COALESCE(SUM(total),0) FROM bookings b WHERE b.user_id = u.id AND b.status = 'confirmed') AS spent
          FROM users u $where
         ORDER BY u.created_at DESC
         LIMIT {$pg['per']} OFFSET {$pg['offset']}";
$st = db()->prepare($sql);
$st->execute($args);
$users = $st->fetchAll();
$qs = $_GET;
?>
<h1>Customers</h1>

<form method="get" class="card" style="padding:14px 18px">
  <div class="flex">
    <div style="flex:1"><label>Search</label><input type="text" name="q" value="<?= e($search) ?>" placeholder="Name, email or phone"></div>
    <div style="align-self:flex-end"><button class="btn" type="submit">Search</button></div>
    <div style="align-self:flex-end"><a class="btn ghost" href="users.php">Reset</a></div>
  </div>
</form>

<div class="table-wrap">
  <table class="data">
    <tr><th>Name</th><th>Contact</th><th>Wallet</th><th>Trips</th><th>Spent</th><th>Status</th><th>Actions</th></tr>
    <?php foreach ($users as $u): ?>
      <tr>
        <td><strong><?= e($u['name']) ?></strong><br><span class="small muted">joined <?= date('d M Y', strtotime($u['created_at'])) ?></span></td>
        <td class="small"><?= e($u['email']) ?><br><span class="muted"><?= e($u['phone']) ?></span></td>
        <td><?= money($u['wallet_balance']) ?></td>
        <td><?= (int)$u['trips'] ?></td>
        <td><?= money($u['spent']) ?></td>
        <td><span class="badge <?= $u['status'] === 'active' ? 'green' : 'red' ?>"><?= e($u['status']) ?></span></td>
        <td class="right" style="white-space:nowrap">
          <form class="inline" method="post" onsubmit="return confirm('<?= $u['status'] === 'active' ? 'Block' : 'Unblock' ?> <?= e($u['name']) ?>?')">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="toggle">
            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <button class="btn sm <?= $u['status'] === 'active' ? 'danger' : 'ghost' ?>" type="submit"><?= $u['status'] === 'active' ? 'Block' : 'Unblock' ?></button>
          </form>
          <form class="inline" method="post" onsubmit="return confirm('Add funds to <?= e($u['name']) ?>?')">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="topup">
            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <input type="number" name="amount" min="1" step="1" placeholder="Amount" style="width:96px;padding:6px 8px;display:inline-block">
            <button class="btn sm" type="submit">Top-up</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$users): ?><tr><td colspan="7" class="muted center">No customers found.</td></tr><?php endif; ?>
  </table>
</div>
<?= pager_links($pg, $qs) ?>

<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
