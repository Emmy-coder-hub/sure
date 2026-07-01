<?php
$db = new PDO('mysql:host=localhost;dbname=construction_mgt', 'root', '');
$tables = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
echo "Tables:\n";
foreach ($tables as $t) echo "  $t\n";

echo "\nadmin modules directory:\n";
$dir = 'D:/xampp/htdocs/construction-management-rwanda/modules/admin';
if (is_dir($dir)) {
    foreach (scandir($dir) as $f) {
        if ($f !== '.' && $f !== '..') echo "  $f\n";
    }
}
