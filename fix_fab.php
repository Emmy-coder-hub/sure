<?php
$pdo = new PDO('mysql:host=localhost;dbname=construction_mgt', 'root', '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$stmt = $pdo->query("SELECT id, additional_data FROM homepage_content WHERE section_key = 'footer_content'");
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if ($row) {
    $data = json_decode($row['additional_data'], true);
    
    if (isset($data['fab']['instagram']) && strpos($data['fab']['instagram'], 'sureengineering') !== false && strpos($data['fab']['instagram'], 'sure_engineering_group_ltd') === false) {
        $data['fab']['instagram'] = 'https://www.instagram.com/sure_engineering_group_ltd.37/';
    }
    if (isset($data['fab']['whatsapp']) && strpos($data['fab']['whatsapp'], '250795457310') !== false) {
        $data['fab']['whatsapp'] = 'https://wa.me/250788564847';
    }
    if (isset($data['fab']['phone']) && strpos($data['fab']['phone'], '250795457310') !== false) {
        $data['fab']['phone'] = 'tel:+250788564847';
    }

    $update = $pdo->prepare("UPDATE homepage_content SET additional_data = ? WHERE id = ?");
    $update->execute([json_encode($data), $row['id']]);
    echo "Updated homepage_content footer_content FAB links.<br>";
} else {
    echo "No footer_content section found.<br>";
}

// Also update settings table
$stmt2 = $pdo->query("SELECT id, fab_instagram, fab_whatsapp, fab_phone FROM settings WHERE id = 1");
$settings = $stmt2->fetch(PDO::FETCH_ASSOC);
if ($settings) {
    $updates = [];
    $params = [];
    if (strpos($settings['fab_instagram'], 'sureengineering') !== false && strpos($settings['fab_instagram'], 'sure_engineering_group_ltd') === false) {
        $updates[] = "fab_instagram = ?";
        $params[] = 'https://www.instagram.com/sure_engineering_group_ltd.37/';
    }
    if (strpos($settings['fab_whatsapp'], '250795457310') !== false) {
        $updates[] = "fab_whatsapp = ?";
        $params[] = 'https://wa.me/250788564847';
    }
    if (strpos($settings['fab_phone'], '250795457310') !== false) {
        $updates[] = "fab_phone = ?";
        $params[] = 'tel:+250788564847';
    }
    if (!empty($updates)) {
        $params[] = 1;
        $pdo->prepare("UPDATE settings SET " . implode(', ', $updates) . " WHERE id = ?")->execute($params);
        echo "Updated settings table FAB links.<br>";
    } else {
        echo "Settings FAB links already correct.<br>";
    }
}

echo "Done! You can delete this file.";
?>