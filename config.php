<?php
/**
 * BusGo — Bus Ticket Management System
 * Global configuration. Every page starts by requiring this file.
 */

// ---------- Output buffering ----------
// Buffer all output so header()/redirect() remain safe even when a template
// (e.g. the admin header) has already started printing. Redirects discard the
// buffer; normal pages flush automatically when the script ends.
ob_start();

// ---------- Error display (turn OFF in production) ----------
ini_set('display_errors', '1');
error_reporting(E_ALL);

// ---------- Timezone ----------
date_default_timezone_set('Asia/Dhaka');

// ---------- Session ----------
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

// ---------- Database credentials (edit to match your server) ----------
define('DB_HOST', 'localhost');
define('DB_NAME', 'bus_ticket_system');
define('DB_USER', 'root');
define('DB_PASS', '');

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    die('Database connection failed: ' . htmlspecialchars($e->getMessage())
        . '<br>Check credentials in config.php and make sure database.sql has been imported.');
}

require_once __DIR__ . '/includes/functions.php';
