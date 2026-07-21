<?php
/**
 * Housekeeping: delete expired seat holds.
 * Locks are also cleared lazily on every seat page, so this is optional —
 * but you can wire it to cron for tidiness:
 *   * * * * * php /path/to/bus-ticket-system/tools/cleanup_locks.php
 */
require_once __DIR__ . '/../config.php';
$before = (int)db()->query('SELECT COUNT(*) c FROM seat_locks')->fetch()['c'];
db()->query('DELETE FROM seat_locks WHERE expires_at < NOW()');
$after = (int)db()->query('SELECT COUNT(*) c FROM seat_locks')->fetch()['c'];
echo 'Removed ' . ($before - $after) . " expired seat lock(s).\n";
