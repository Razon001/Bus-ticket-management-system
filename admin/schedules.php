<?php
require_once __DIR__ . '/../config.php';
$pageTitle = 'Schedules';
require __DIR__ . '/../includes/admin_header.php';

$WEEK = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        try {
            db()->prepare('DELETE FROM schedules WHERE id = ?')->execute([(int)$_POST['id']]);
            flash('success', 'Schedule deleted.');
        } catch (PDOException $ex) {
            flash('error', 'This schedule has bookings — set it to inactive instead of deleting.');
        }
        redirect('schedules.php');
    }

    if ($action === 'save') {
        $id     = (int)($_POST['id'] ?? 0);
        $busId  = (int)($_POST['bus_id'] ?? 0);
        $rtId   = (int)($_POST['route_id'] ?? 0);
        $dep    = $_POST['departure_time'] ?? '';
        $arr    = $_POST['arrival_time'] ?? '';
        $fare   = (float)($_POST['fare'] ?? 0);
        $days   = array_values(array_intersect((array)($_POST['days'] ?? []), $WEEK));
        $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

        if (!$busId || !$rtId || !preg_match('/^\d{2}:\d{2}/', $dep) || !preg_match('/^\d{2}:\d{2}/', $arr)
            || $fare < 1 || !$days) {
            flash('error', 'Choose a bus, route, valid times, a fare and at least one operating day.');
            redirect('schedules.php' . ($id ? '?edit=' . $id : ''));
        }
        $daysStr = implode(',', $days);
        if ($id) {
            db()->prepare('UPDATE schedules SET bus_id=?, route_id=?, departure_time=?, arrival_time=?, fare=?, operating_days=?, status=? WHERE id=?')
                ->execute([$busId, $rtId, $dep, $arr, $fare, $daysStr, $status, $id]);
            flash('success', 'Schedule updated.');
        } else {
            db()->prepare('INSERT INTO schedules (bus_id, route_id, departure_time, arrival_time, fare, operating_days, status) VALUES (?,?,?,?,?,?,?)')
                ->execute([$busId, $rtId, $dep, $arr, $fare, $daysStr, $status]);
            flash('success', 'Schedule created.');
        }
        redirect('schedules.php');
    }
}

$edit = null;
if (!empty($_GET['edit'])) {
    $st = db()->prepare('SELECT * FROM schedules WHERE id = ?');
    $st->execute([(int)$_GET['edit']]);
    $edit = $st->fetch();
}
$editDays = $edit ? explode(',', $edit['operating_days']) : $WEEK;

$buses  = db()->query("SELECT id, bus_name, bus_number, bus_type FROM buses ORDER BY bus_name")->fetchAll();
$routes = db()->query('SELECT id, source, destination FROM routes ORDER BY source, destination')->fetchAll();
$rows   = db()->query(
    "SELECT s.*, b.bus_name, b.bus_number, r.source, r.destination
       FROM schedules s
       JOIN buses b  ON b.id = s.bus_id
       JOIN routes r ON r.id = s.route_id
      ORDER BY r.source, r.destination, s.departure_time"
)->fetchAll();
?>
<h1>Schedules</h1>

<div class="form-grid" style="grid-template-columns:.9fr 1.1fr;align-items:start">
  <form method="post" class="card">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <h3><?= $edit ? 'Edit schedule' : 'Add a schedule' ?></h3>
    <div class="field"><label>Bus</label>
      <select name="bus_id" required>
        <option value="">Select a bus</option>
        <?php foreach ($buses as $b): ?>
          <option value="<?= (int)$b['id'] ?>" <?= (($edit['bus_id'] ?? 0) == $b['id']) ? 'selected' : '' ?>>
            <?= e($b['bus_name']) ?> (<?= e($b['bus_number']) ?>, <?= e($b['bus_type']) ?>)</option>
        <?php endforeach; ?>
      </select></div>
    <div class="field"><label>Route</label>
      <select name="route_id" required>
        <option value="">Select a route</option>
        <?php foreach ($routes as $r): ?>
          <option value="<?= (int)$r['id'] ?>" <?= (($edit['route_id'] ?? 0) == $r['id']) ? 'selected' : '' ?>>
            <?= e($r['source']) ?> → <?= e($r['destination']) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="form-grid">
      <div class="field"><label>Departure</label>
        <input type="time" name="departure_time" required value="<?= e(substr($edit['departure_time'] ?? '', 0, 5)) ?>"></div>
      <div class="field"><label>Arrival (est.)</label>
        <input type="time" name="arrival_time" required value="<?= e(substr($edit['arrival_time'] ?? '', 0, 5)) ?>"></div>
    </div>
    <div class="form-grid">
      <div class="field"><label>Fare (<?= e(setting('currency')) ?>)</label>
        <input type="number" name="fare" min="1" step="1" required value="<?= e($edit['fare'] ?? '') ?>"></div>
      <div class="field"><label>Status</label>
        <select name="status">
          <option value="active" <?= (($edit['status'] ?? 'active') === 'active') ? 'selected' : '' ?>>active</option>
          <option value="inactive" <?= (($edit['status'] ?? '') === 'inactive') ? 'selected' : '' ?>>inactive</option>
        </select></div>
    </div>
    <div class="field"><label>Operating days</label>
      <div class="checks">
        <?php foreach ($WEEK as $d): ?>
          <label><input type="checkbox" name="days[]" value="<?= $d ?>" <?= in_array($d, $editDays, true) ? 'checked' : '' ?>> <?= $d ?></label>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="flex">
      <button class="btn amber" type="submit"><?= $edit ? 'Save changes' : 'Add schedule' ?></button>
      <?php if ($edit): ?><a class="btn ghost" href="schedules.php">Cancel</a><?php endif; ?>
    </div>
  </form>

  <div class="table-wrap">
    <table class="data">
      <tr><th>Route</th><th>Bus</th><th>Time</th><th>Fare</th><th>Days</th><th>Status</th><th></th></tr>
      <?php foreach ($rows as $s): ?>
        <tr>
          <td><strong><?= e($s['source']) ?> &rarr; <?= e($s['destination']) ?></strong></td>
          <td class="small"><?= e($s['bus_name']) ?><br><span class="muted"><?= e($s['bus_number']) ?></span></td>
          <td class="small"><?= fmt_time($s['departure_time']) ?><br><span class="muted"><?= fmt_time($s['arrival_time']) ?></span></td>
          <td><?= money($s['fare']) ?></td>
          <td class="small muted"><?= e(str_replace(',', ' ', $s['operating_days'])) ?></td>
          <td><span class="badge <?= $s['status'] === 'active' ? 'green' : 'gray' ?>"><?= e($s['status']) ?></span></td>
          <td class="right" style="white-space:nowrap">
            <a class="btn sm ghost" href="schedules.php?edit=<?= (int)$s['id'] ?>">Edit</a>
            <form class="inline" method="post" onsubmit="return confirm('Delete this schedule?')">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
              <button class="btn sm danger" type="submit">Delete</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
</div>

<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
