<?php
require_once __DIR__ . '/../config.php';
$pageTitle = 'Reviews';
require __DIR__ . '/../includes/admin_header.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['id'] ?? 0);

    if ($action === 'delete') {
        db()->prepare('DELETE FROM reviews WHERE id = ?')->execute([$id]);
        flash('success', 'Review deleted.');
    } elseif (in_array($action, ['approve', 'reject', 'pending'], true)) {
        $map = ['approve' => 'approved', 'reject' => 'rejected', 'pending' => 'pending'];
        db()->prepare('UPDATE reviews SET status = ? WHERE id = ?')->execute([$map[$action], $id]);
        flash('success', 'Review marked ' . $map[$action] . '.');
    }
    redirect('reviews.php');
}

$rows = db()->query(
    "SELECT rv.*, u.name AS customer, r.source, r.destination, b.pnr
       FROM reviews rv
       JOIN users u     ON u.id = rv.user_id
       JOIN bookings b  ON b.id = rv.booking_id
       JOIN schedules s ON s.id = b.schedule_id
       JOIN routes r    ON r.id = s.route_id
      ORDER BY rv.created_at DESC"
)->fetchAll();

$avg = db()->query("SELECT ROUND(AVG(rating),2) a, COUNT(*) c FROM reviews WHERE status = 'approved'")->fetch();
?>
<div class="flex between mb">
  <h1 style="margin:0">Reviews</h1>
  <span class="badge blue">Avg <?= e($avg['a'] ?? '—') ?> ★ from <?= (int)($avg['c'] ?? 0) ?> approved</span>
</div>

<div class="table-wrap">
  <table class="data">
    <tr><th>Customer</th><th>Trip</th><th>Rating</th><th>Comment</th><th>Status</th><th>Actions</th></tr>
    <?php foreach ($rows as $rv):
        $badge = ['approved' => 'green', 'rejected' => 'red', 'pending' => 'amber'][$rv['status']] ?? 'gray'; ?>
      <tr>
        <td><strong><?= e($rv['customer']) ?></strong><br><span class="small muted"><?= e($rv['pnr']) ?></span></td>
        <td class="small"><?= e($rv['source']) ?> &rarr; <?= e($rv['destination']) ?></td>
        <td class="stars"><?= str_repeat('★', (int)$rv['rating']) . str_repeat('☆', 5 - (int)$rv['rating']) ?></td>
        <td style="max-width:320px"><?= e($rv['comment']) ?></td>
        <td><span class="badge <?= $badge ?>"><?= e($rv['status']) ?></span></td>
        <td class="right" style="white-space:nowrap">
          <?php foreach (['approve' => 'Approve', 'reject' => 'Reject'] as $a => $lbl): if ($rv['status'] !== $a . 'd'): ?>
            <form class="inline" method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="<?= $a ?>">
              <input type="hidden" name="id" value="<?= (int)$rv['id'] ?>">
              <button class="btn sm ghost" type="submit"><?= $lbl ?></button>
            </form>
          <?php endif; endforeach; ?>
          <form class="inline" method="post" onsubmit="return confirm('Delete this review?')">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int)$rv['id'] ?>">
            <button class="btn sm danger" type="submit">Delete</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="muted center">No reviews yet.</td></tr><?php endif; ?>
  </table>
</div>

<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
