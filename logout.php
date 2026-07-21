<?php
require_once __DIR__ . '/config.php';
$_SESSION = [];
session_destroy();
session_start();
flash('info', 'You have been logged out. Safe travels!');
redirect('index.php');
