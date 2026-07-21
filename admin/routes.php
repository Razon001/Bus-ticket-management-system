<?php
require_once __DIR__ . '/../config.php';
$pageTitle = 'Routes';
require __DIR__ . '/../includes/admin_header.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        try {
            db()->prepare('DELETE FROM routes WHERE id = ?')->execute([(int)$_POST['id']]);
            flash('success', 'Route deleted.');
        } catch (PDOException $ex) {
            flash('error', 'This route has schedules attached and cannot be deleted.');
        }
        redirect('routes.php');
    }

    if ($action === 'add_point') {
        $rid  = (int)$_POST['route_id'];
        $name = trim($_POST['point_name'] ?? '');
        $type = ($_POST['point_type'] ?? '') === 'dropping' ? 'dropping' : 'boarding';
        if (mb_strlen($name) < 2) {
            flash('error', 'Enter a point name.');
        } else {
            db()->prepare('INSERT INTO boarding_points (route_id, name, type) VALUES (?,?,?)')
                ->execute([$rid, $name, $type]);
            flash('success', ucfirst($type) . ' point added.');
        }
        redirect('routes.php?edit=' . $rid);
    }

    if ($action === 'del_point') {
        $rid = (int)$_POST['route_id'];
        db()->prepare('DELETE FROM boarding_points WHERE id = ?')->execute([(int)$_POST['point_id']]);
        flash('success', 'Point removed.');
        redirect('routes.php?edit=' . $rid);
    }

    if ($action === 'save') {
        $id   = (int)($_POST['id'] ?? 0);
        $src  = trim($_POST['source'] ?? '');
        $dst  = trim($_POST['destination'] ?? '');
        $km   = (int)($_POST['distance_km'] ?? 0);
        $mins = (int)($_POST['duration_minutes'] ?? 0);

        if (mb_strlen($src) < 2 || mb_strlen($dst) < 2 || strcasecmp($src, $dst) === 0 || $km < 1 || $mins < 10) {
            flash('error', 'Fill every field — cities must differ, distance ≥ 1 km, duration ≥ 10 min.');
            redirect('routes.php' . ($id ? '?edit=' . $id : ''));
        }
        try {
            if ($id) {
                db()->prepare('UPDATE routes SET source=?, destination=?, distance_km=?, duration_minutes=? WHERE id=?')
                    ->execute([$src, $dst, $km, $mins, $id]);
                flash('success', 'Route updated.');
            } else {
                db()->prepare('INSERT INTO routes (source, destination, distance_km, duration_minutes) VALUES (?,?,?,?)')
                    ->execute([$src, $dst, $km, $mins]);
                flash('success', 'Route created.');
            }
        } catch (PDOException $ex) {
            flash('error', 'A route between these two cities already exists.');
        }
        redirect('routes.php');
    }
}

$edit   = null;
$points = [];
if (!empty($_GET['edit'])) {
    $st = db()->prepare('SELECT * FROM routes WHERE id = ?');
    $st->execute([(int)$_GET['edit']]);
    $edit = $st->fetch();
    if ($edit) {
        $st = db()->prepare('SELECT * FROM boarding_points WHERE route_id = ? ORDER BY type, id');
        $st->execute([$edit['id']]);
        $points = $st->fetchAll();
    }
}
$routes = db()->query('SELECT * FROM routes ORDER BY source, destination')->fetchAll();
?>
<h1>Routes</h1>

<div class="form-grid" style="grid-template-columns:.9fr 1.1fr;align-items:start">
  <div>
    <form method="post" class="card">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <h3><?= $edit ? 'Edit route' : 'Add a route' ?></h3>
      <div class="form-grid">
        <div class="field"><label>From (source)</label>
          <input type="text" name="source" required value="<?= e($edit['source'] ?? '') ?>"></div>
        <div class="field"><label>To (destination)</label>
          <input type="text" name="destination" required value="<?= e($edit['destination'] ?? '') ?>"></div>
      </div>
      <div class="form-grid">
        <div class="field"><label>Distance (km)</label>
          <input type="number" name="distance_km" min="1" required value="<?= (int)($edit['distance_km'] ?? '') ?>"></div>
        <div class="field"><label>Duration (minutes)</label>
          <input type="number" name="duration_minutes" min="10" required value="<?= (int)($edit['duration_minutes'] ?? '') ?>"></div>
      </div>
      <div class="flex">
        <button class="btn amber" type="submit"><?= $edit ? 'Save changes' : 'Add route' ?></button>
        <?php if ($edit): ?><a class="btn ghost" href="routes.php">Cancel</a><?php endif; ?>
      </div>
    </form>

    <?php if ($edit): ?>
      <div class="card">
        <h3>Counters on <?= e($edit['source']) ?> &rarr; <?= e($edit['destination']) ?></h3>
        <?php if ($points): ?>
          <table class="data">
            <tr><th>Point</th><th>Type</th><th></th></tr>
            <?php foreach ($points as $p): ?>
              <tr>
                <td><?= e($p['name']) ?></td>
                <td><span class="badge <?= $p['type'] === 'boarding' ? 'blue' : 'amber' ?>"><?= e($p['type']) ?></span></td>
                <td class="right">
                  <form class="inline" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="del_point">
                    <input type="hidden" name="route_id" value="<?= (int)$edit['id'] ?>">
                    <input type="hidden" name="point_id" value="<?= (int)$p['id'] ?>">
                    <button class="btn sm danger" type="submit">Remove</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </table>
        <?php else: ?>
          <p class="muted small">No boarding or dropping points yet — travellers will see “—”.</p>
        <?php endif; ?>
        <form method="post" class="flex mt">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add_point">
          <input type="hidden" name="route_id" value="<?= (int)$edit['id'] ?>">
          <input type="text" name="point_name" placeholder="Counter / point name" required style="max-width:220px">
          <select name="point_type" style="max-width:140px">
            <option value="boarding">Boarding</option>
            <option value="dropping">Dropping</option>
          </select>
          <button class="btn sm" type="submit">Add point</button>
        </form>
      </div>
    <?php endif; ?>
  </div>

  <div class="table-wrap">
    <table class="data">
      <tr><th>Route</th><th>Distance</th><th>Duration</th><th></th></tr>
      <?php foreach ($routes as $r): ?>
        <tr>
          <td><strong><?= e($r['source']) ?> &rarr; <?= e($r['destination']) ?></strong></td>
          <td><?= (int)$r['distance_km'] ?> km</td>
          <td><?= fmt_duration((int)$r['duration_minutes']) ?></td>
          <td class="right" style="white-space:nowrap">
            <a class="btn sm ghost" href="routes.php?edit=<?= (int)$r['id'] ?>">Edit / points</a>
            <form class="inline" method="post" onsubmit="return confirm('Delete this route?')">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button class="btn sm danger" type="submit">Delete</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
</div>

<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
