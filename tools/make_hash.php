<?php
/**
 * Generate a bcrypt hash for any password (handy when seeding the DB manually).
 * Usage (CLI):     php tools/make_hash.php "myPassword"
 * Usage (browser): tools/make_hash.php?p=myPassword   — then DELETE this file.
 */
$pw = $argv[1] ?? ($_GET['p'] ?? null);
if ($pw === null) {
    echo "Provide a password: php tools/make_hash.php \"secret\"  (or ?p=secret in a browser)\n";
    exit;
}
if (PHP_SAPI !== 'cli') header('Content-Type: text/plain');
echo password_hash($pw, PASSWORD_DEFAULT) . "\n";
