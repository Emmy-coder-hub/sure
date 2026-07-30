<?php
$pdo = new PDO('mysql:host=localhost;dbname=construction_mgt', 'root', '');
$stmt = $pdo->prepare("UPDATE settings SET fab_instagram=?, fab_whatsapp=?, fab_phone=?, company_phone=? WHERE id=1");
$stmt->execute([
    'https://instagram.com/sure_engineering_group_ltd.37',
    'https://wa.me/250788564847',
    'tel:+250788564847',
    '+250788564847'
]);
echo "Updated " . $stmt->rowCount() . " row(s) in settings table.<br>";
echo "Done! You can delete this file now.";
?>