<?php
require_once __DIR__ . '/../config.php';
$pageTitle = 'Buses';
require __DIR__ . '/../includes/admin_header.php';

$types   = ['AC', 'Non-AC', 'Sleeper', 'Semi-Sleeper'];
$layouts = ['2x2', '2x1'];
$states  = ['active', 'maintenance', 'inactive'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        try {
            db()->prepare('DELETE FROM buses WHERE id = ?')->execute([(int)$_POST['id']]);
            flash('success', 'Bus deleted.');
        } catch (PDOException $ex) {
            flash('error', 'This bus has schedules attached — set it to inactive instead of deleting.');
        }
        redirect('buses.php');
    }

    if ($action === 'save') {
        $id     = (int)($_POST['id'] ?? 0);
        $name   = trim($_POST['bus_name'] ?? '');
        $number = strtoupper(trim($_POST['bus_number'] ?? ''));
        $type   = $_POST['bus_type'] ?? '';
        $layout = $_POST['seat_layout'] ?? '';
        $seats  = (int)($_POST['total_seats'] ?? 0);
        $amen   = trim($_POST['amenities'] ?? '');
        $status = $_POST['status'] ?? 'active';

        if (mb_strlen($name) < 2 || mb_strlen($number) < 2 || !in_array($type, $types, true)
            || !in_array($layout, $layouts, true) || $seats < 10 || $seats > 60
            || !in_array($status, $states, true)) {
            flash('error', 'Please fill every field correctly (seats between 10 and 60).');
            redirect('buses.php' . ($id ? '?edit=' . $id : ''));
        }
        try {
            if ($id) {
                db()->prepare('UPDATE buses SET bus_name=?, bus_number=?, bus_type=?, seat_layout=?, total_seats=?, amenities=?, status=? WHERE id=?')
                    ->execute([$name, $number, $type, $layout, $seats, $amen, $status, $id]);
                flash('success', 'Bus updated.');
            } else {
                db()->prepare('INSERT INTO buses (bus_name, bus_number, bus_type, seat_layout, total_seats, amenities, status) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$name, $number, $type, $layout, $seats, $amen, $status]);
                flash('success', 'Bus added to the fleet.');
            }
        } catch (PDOException $ex) {
            flash('error', 'That registration number is already in use.');
        }
        redirect('buses.php');
    }
}

$edit = null;
if (!empty($_GET['edit'])) {
    $st = db()->prepare('SELECT * FROM buses WHERE id = ?');
    $st->execute([(int)$_GET['edit']]);
    $edit = $st->fetch();
}
$buses = db()->query('SELECT * FROM buses ORDER BY bus_name')->fetchAll();
?>
<h1>Fleet — buses</h1>

<div class="form-grid" style="grid-template-columns:.9fr 1.1fr;align-items:start">
  <form method="post" class="card">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <h3><?= $edit ? 'Edit bus' : 'Add a bus' ?></h3>
    <div class="field"><label>Bus name</label>
      <input type="text" name="bus_name" required value="<?= e($edit['bus_name'] ?? '') ?>" placeholder="e.g. Green Line Express"></div>
    <div class="field"><label>Registration no.</label>
      <input type="text" name="bus_number" required value="<?= e($edit['bus_number'] ?? '') ?>" placeholder="e.g. GL-1101"></div>
    <div class="form-grid">
      <div class="field"><label>Type</label>
        <select name="bus_type">
          <?php foreach ($types as $t): ?>
            <option <?= (($edit['bus_type'] ?? '') === $t) ? 'selected' : '' ?>><?= $t ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="field"><label>Seat layout</label>
        <select name="seat_layout">
          <?php foreach ($layouts as $l): ?>
            <option <?= (($edit['seat_layout'] ?? '') === $l) ? 'selected' : '' ?>><?= $l ?></option>
          <?php endforeach; ?>
        </select></div>
    </div>
    <div class="form-grid">
      <div class="field"><label>Total seats</label>
        <input type="number" name="total_seats" min="10" max="60" required value="<?= (int)($edit['total_seats'] ?? 40) ?>"></div>
      <div class="field"><label>Status</label>
        <select name="status">
          <?php foreach ($states as $s): ?>
            <option <?= (($edit['status'] ?? 'active') === $s) ? 'selected' : '' ?>><?= $s ?></option>
          <?php endforeach; ?>
        </select></div>
    </div>
    <div class="field"><label>Amenities (comma separated)</label>
      <input type="text" name="amenities" value="<?= e($edit['amenities'] ?? '') ?>" placeholder="WiFi, AC, Water"></div>
    <div class="flex">
      <button class="btn amber" type="submit"><?= $edit ? 'Save changes' : 'Add bus' ?></button>
      <?php if ($edit): ?><a class="btn ghost" href="buses.php">Cancel</a><?php endif; ?>
    </div>
  </form>

  <div class="table-wrap">
    <table class="data">
      <tr><th>Bus</th><th>Type</th><th>Layout</th><th>Seats</th><th>Status</th><th></th></tr>
      <?php foreach ($buses as $b): ?>
        <tr>
          <td><strong><?= e($b['bus_name']) ?></strong><br><span class="small muted"><?= e($b['bus_number']) ?></span></td>
          <td><?= e($b['bus_type']) ?></td>
          <td><?= e($b['seat_layout']) ?></td>
          <td><?= (int)$b['total_seats'] ?></td>
          <td><span class="badge <?= $b['status'] === 'active' ? 'green' : ($b['status'] === 'maintenance' ? 'amber' : 'gray') ?>"><?= e($b['status']) ?></span></td>
          <td class="right" style="white-space:nowrap">
            <a class="btn sm ghost" href="buses.php?edit=<?= (int)$b['id'] ?>">Edit</a>
            <form class="inline" method="post" onsubmit="return confirm('Delete <?= e($b['bus_name']) ?>?')">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
              <button class="btn sm danger" type="submit">Delete</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
</div>

<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
