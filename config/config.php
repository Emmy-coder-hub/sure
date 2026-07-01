<?php
session_start();

// Site Configuration
define('SITE_NAME', 'BuildRwanda Pro');
define('SITE_URL', 'http://localhost/construction-management-rwanda/');
define('CURRENCY', 'RWF');
define('TIMEZONE', 'Africa/Kigali');

date_default_timezone_set(TIMEZONE);

// Database Connection
require_once __DIR__ . '/database.php';
$database = new Database();
$db = $database->getConnection();

// Include Functions
require_once __DIR__ . '/../includes/functions.php';
?>