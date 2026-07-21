<?php
require_once __DIR__ . '/../config.php';
$pageTitle = 'Messages';
require __DIR__ . '/../includes/admin_header.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['id'] ?? 0);
    if ($action === 'read')   { db()->prepare('UPDATE contact_messages SET is_read = 1 WHERE id = ?')->execute([$id]); }
    if ($action === 'unread') { db()->prepare('UPDATE contact_messages SET is_read = 0 WHERE id = ?')->execute([$id]); }
    if ($action === 'delete') { db()->prepare('DELETE FROM contact_messages WHERE id = ?')->execute([$id]); flash('success', 'Message deleted.'); }
    redirect('messages.php' . ($id && $action !== 'delete' ? '?open=' . $id : ''));
}

$open = null;
if (!empty($_GET['open'])) {
    $st = db()->prepare('SELECT * FROM contact_messages WHERE id = ?');
    $st->execute([(int)$_GET['open']]);
    $open = $st->fetch();
    if ($open && !$open['is_read']) {
        db()->prepare('UPDATE contact_messages SET is_read = 1 WHERE id = ?')->execute([$open['id']]);
        $open['is_read'] = 1;
    }
}
$rows = db()->query('SELECT * FROM contact_messages ORDER BY is_read ASC, created_at DESC')->fetchAll();
?>
<h1>Messages</h1>

<div class="form-grid" style="grid-template-columns:1.1fr .9fr;align-items:start">
  <div class="table-wrap">
    <table class="data">
      <tr><th>From</th><th>Subject</th><th>When</th></tr>
      <?php foreach ($rows as $m): ?>
        <tr style="<?= $m['is_read'] ? '' : 'font-weight:700' ?>">
          <td><a href="messages.php?open=<?= (int)$m['id'] ?>"><?= e($m['name']) ?></a>
              <?php if (!$m['is_read']): ?><span class="badge amber">new</span><?php endif; ?>
              <br><span class="small muted"><?= e($m['email']) ?></span></td>
          <td><?= e($m['subject']) ?></td>
          <td class="small muted"><?= date('d M, h:i A', strtotime($m['created_at'])) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="3" class="muted center">Inbox is empty.</td></tr><?php endif; ?>
    </table>
  </div>

  <div class="card">
    <?php if ($open): ?>
      <div class="flex between"><h3 style="margin:0"><?= e($open['subject']) ?></h3>
        <span class="small muted"><?= date('d M Y, h:i A', strtotime($open['created_at'])) ?></span></div>
      <p class="small muted">From <strong><?= e($open['name']) ?></strong> ·
        <a href="mailto:<?= e($open['email']) ?>?subject=Re: <?= e($open['subject']) ?>"><?= e($open['email']) ?></a></p>
      <p style="white-space:pre-wrap"><?= e($open['message']) ?></p>
      <div class="flex mt">
        <a class="btn amber sm" href="mailto:<?= e($open['email']) ?>?subject=Re: <?= rawurlencode($open['subject']) ?>">Reply by email</a>
        <form class="inline" method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="unread">
          <input type="hidden" name="id" value="<?= (int)$open['id'] ?>">
          <button class="btn sm ghost" type="submit">Mark unread</button>
        </form>
        <form class="inline" method="post" onsubmit="return confirm('Delete this message?')">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" value="<?= (int)$open['id'] ?>">
          <button class="btn sm danger" type="submit">Delete</button>
        </form>
      </div>
    <?php else: ?>
      <p class="muted">Select a message to read it here.</p>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
