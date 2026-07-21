<?php
if (!function_exists('e')) { require_once __DIR__ . '/../config.php'; }
require_admin();
$flash  = get_flash();
$active = basename($_SERVER['SCRIPT_NAME']);
$pageTitle = $pageTitle ?? 'Admin';

if (!function_exists('side_item')) {
    function side_item(string $file, string $label, string $active): void {
        $on = $active === $file ? ' on' : '';
        echo '<a class="item' . $on . '" href="' . e($file) . '">' . e($label) . '</a>';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> — Admin — <?= e(setting('site_name', 'BusGo')) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Archivo:wght@600;700;800&amp;family=Public+Sans:wght@400;600;700&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/style.css">
</head>
<body class="admin">
<aside class="sidebar">
  <a class="brand" href="index.php"><?= e(setting('site_name', 'BusGo')) ?><span class="dot">.</span> <span class="small" style="font-weight:600;color:#8fa0bd">admin</span></a>
  <?php
  side_item('index.php',     'Dashboard', $active);
  side_item('bookings.php',  'Bookings',  $active);
  side_item('schedules.php', 'Schedules', $active);
  side_item('buses.php',     'Buses',     $active);
  side_item('routes.php',    'Routes',    $active);
  side_item('coupons.php',   'Coupons',   $active);
  side_item('users.php',     'Users',     $active);
  side_item('reviews.php',   'Reviews',   $active);
  side_item('messages.php',  'Messages',  $active);
  side_item('reports.php',   'Reports',   $active);
  side_item('settings.php',  'Settings',  $active);
  ?>
  <div class="sep"></div>
  <a class="item" href="../index.php">&larr; View site</a>
  <a class="item" href="../logout.php">Log out</a>
</aside>
<main class="admin-main">
<?php if ($flash): ?>
  <div class="flash <?= e($flash['type']) ?>"><?= e($flash['msg']) ?></div>
<?php endif; ?>
