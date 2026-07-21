<?php
/**
 * Reset the admin password to a known value.
 * Visit tools/reset_admin.php?key=busgo-setup in your browser,
 * then DELETE this file. It only works while the key matches.
 */
require_once __DIR__ . '/../config.php';

if (($_GET['key'] ?? '') !== 'busgo-setup') {
    http_response_code(403);
    exit('Forbidden. Append ?key=busgo-setup to the URL if you are the site owner.');
}

$newPassword = 'admin123';
$hash = password_hash($newPassword, PASSWORD_DEFAULT);
$st = db()->prepare("UPDATE users SET password = ?, status = 'active' WHERE email = 'admin@busgo.com'");
$st->execute([$hash]);

header('Content-Type: text/plain');
echo "Admin password reset.\n\n";
echo "Email:    admin@busgo.com\n";
echo "Password: {$newPassword}\n\n";
echo "IMPORTANT: delete tools/reset_admin.php now, then log in and change this password.\n";
