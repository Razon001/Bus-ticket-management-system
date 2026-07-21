<?php
if (!function_exists('e')) { require_once __DIR__ . '/../config.php'; }
$u = user();
$flash = get_flash();
$pageTitle = $pageTitle ?? 'Home';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> — <?= e(setting('site_name', 'BusGo')) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Archivo:wght@600;700;800&amp;family=Public+Sans:wght@400;600;700&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header class="topbar no-print">
  <div class="container">
    <a class="brand" href="index.php"><?= e(setting('site_name', 'BusGo')) ?><span class="dot">.</span></a>
    <nav class="nav">
      <a href="index.php">Home</a>
      <a href="contact.php">Contact</a>
      <?php if ($u): ?>
        <a href="my_bookings.php">My bookings</a>
        <a href="profile.php">Profile</a>
        <?php if (is_admin()): ?><a href="admin/index.php">Admin</a><?php endif; ?>
        <a class="cta" href="logout.php">Log out</a>
      <?php else: ?>
        <a href="login.php">Log in</a>
        <a class="cta" href="register.php">Register</a>
      <?php endif; ?>
    </nav>
  </div>
</header>
<?php if ($flash): ?>
  <div class="container no-print"><div class="flash <?= e($flash['type']) ?>"><?= e($flash['msg']) ?></div></div>
<?php endif; ?>
