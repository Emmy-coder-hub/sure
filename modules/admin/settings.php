<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../../auth/login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

$error = '';
$success = '';
$active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'general';

// Check if settings table exists, create if not
try {
    $db->exec("CREATE TABLE IF NOT EXISTS settings (
        id INT PRIMARY KEY DEFAULT 1,
        company_name VARCHAR(200) DEFAULT 'Sure Engineering Group Ltd',
        company_email VARCHAR(100) DEFAULT 'info@sureengineering.rw',
        company_phone VARCHAR(50) DEFAULT '+250788564847',
        company_address TEXT,
        company_logo VARCHAR(255) DEFAULT 'default.png',
        currency VARCHAR(10) DEFAULT 'RWF',
        timezone VARCHAR(50) DEFAULT 'Africa/Kigali',
        date_format VARCHAR(20) DEFAULT 'Y-m-d',
        notification_email VARCHAR(100) DEFAULT 'admin@construction.com',
        low_stock_alert INT DEFAULT 10,
        backup_enabled TINYINT DEFAULT 1,
        maintenance_mode TINYINT DEFAULT 0,
        brochure_path VARCHAR(500) DEFAULT '',
        fab_instagram VARCHAR(500) DEFAULT 'https://instagram.com/sure_engineering_group_ltd.37',
        fab_whatsapp VARCHAR(500) DEFAULT 'https://wa.me/250788564847',
        fab_phone VARCHAR(500) DEFAULT 'tel:+250788564847',
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )");
} catch (PDOException $e) {
    // Table might already exist
}
try { $db->exec("ALTER TABLE settings ADD COLUMN brochure_path VARCHAR(500) DEFAULT ''"); } catch (Exception $e) {}
try { $db->exec("ALTER TABLE settings ADD COLUMN fab_instagram VARCHAR(500) DEFAULT 'https://instagram.com/sure_engineering_group_ltd.37'"); } catch (Exception $e) {}
try { $db->exec("ALTER TABLE settings ADD COLUMN fab_whatsapp VARCHAR(500) DEFAULT 'https://wa.me/250788564847'"); } catch (Exception $e) {}
try { $db->exec("ALTER TABLE settings ADD COLUMN fab_phone VARCHAR(500) DEFAULT 'tel:+250788564847'"); } catch (Exception $e) {}

// Get current settings
$settings = [];
$query = "SELECT * FROM settings WHERE id = 1";
$stmt = $db->prepare($query);
$stmt->execute();

if ($stmt->rowCount() > 0) {
    $settings = $stmt->fetch(PDO::FETCH_ASSOC);
} else {
    // Default settings - FIXED: removed extra array values
    $default_settings = [
        'company_name' => 'Sure Engineering Group Ltd',
        'company_email' => 'info@sureengineering.rw',
        'company_phone' => '+250788564847',
        'company_address' => 'Kigali - Rwanda',
        'company_logo' => 'default.png',
        'currency' => 'RWF',
        'timezone' => 'Africa/Kigali',
        'date_format' => 'Y-m-d',
        'notification_email' => 'admin@construction.com',
        'low_stock_alert' => '10',
        'backup_enabled' => '1',
        'maintenance_mode' => '0'
    ];
    
    // Insert default settings - FIXED: proper named placeholders
    $insert = "INSERT INTO settings (company_name, company_email, company_phone, company_address, company_logo, currency, timezone, date_format, notification_email, low_stock_alert, backup_enabled, maintenance_mode, brochure_path, fab_instagram, fab_whatsapp, fab_phone) 
               VALUES (:company_name, :company_email, :company_phone, :company_address, :company_logo, :currency, :timezone, :date_format, :notification_email, :low_stock_alert, :backup_enabled, :maintenance_mode, :brochure_path, :fab_instagram, :fab_whatsapp, :fab_phone)";
    $stmt = $db->prepare($insert);
    $stmt->execute([
        ':company_name' => $default_settings['company_name'],
        ':company_email' => $default_settings['company_email'],
        ':company_phone' => $default_settings['company_phone'],
        ':company_address' => $default_settings['company_address'],
        ':company_logo' => $default_settings['company_logo'],
        ':currency' => $default_settings['currency'],
        ':timezone' => $default_settings['timezone'],
        ':date_format' => $default_settings['date_format'],
        ':notification_email' => $default_settings['notification_email'],
        ':low_stock_alert' => $default_settings['low_stock_alert'],
        ':backup_enabled' => $default_settings['backup_enabled'],
        ':maintenance_mode' => $default_settings['maintenance_mode'],
        ':brochure_path' => '',
        ':fab_instagram' => 'https://instagram.com/sure_engineering_group_ltd.37',
        ':fab_whatsapp' => 'https://wa.me/250788564847',
        ':fab_phone' => 'tel:+250788564847'
    ]);
    
    $settings = array_merge($default_settings, [
        'brochure_path' => '',
        'fab_instagram' => 'https://instagram.com/sure_engineering_group_ltd.37',
        'fab_whatsapp' => 'https://wa.me/250788564847',
        'fab_phone' => 'tel:+250788564847'
    ]);
}

// Handle General Settings Update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_general'])) {
    $company_name = trim($_POST['company_name']);
    $company_email = trim($_POST['company_email']);
    $company_phone = trim($_POST['company_phone']);
    $company_address = trim($_POST['company_address']);
    $currency = $_POST['currency'];
    $timezone = $_POST['timezone'];
    $date_format = $_POST['date_format'];
    
    if (empty($company_name)) {
        $error = "Company name is required";
    } else {
        $query = "UPDATE settings SET company_name=:company_name, company_email=:company_email, 
                  company_phone=:company_phone, company_address=:company_address, currency=:currency, 
                  timezone=:timezone, date_format=:date_format, fab_instagram=:fab_instagram, fab_whatsapp=:fab_whatsapp, fab_phone=:fab_phone WHERE id=1";
        $stmt = $db->prepare($query);
        $stmt->bindParam(":company_name", $company_name);
        $stmt->bindParam(":company_email", $company_email);
        $stmt->bindParam(":company_phone", $company_phone);
        $stmt->bindParam(":company_address", $company_address);
        $stmt->bindParam(":currency", $currency);
        $stmt->bindParam(":timezone", $timezone);
        $stmt->bindParam(":date_format", $date_format);
        $fab_instagram = trim($_POST['fab_instagram'] ?? '');
        $fab_whatsapp = trim($_POST['fab_whatsapp'] ?? '');
        $fab_phone = trim($_POST['fab_phone'] ?? '');
        $stmt->bindParam(":fab_instagram", $fab_instagram);
        $stmt->bindParam(":fab_whatsapp", $fab_whatsapp);
        $stmt->bindParam(":fab_phone", $fab_phone);
        
        if ($stmt->execute()) {
            $success = "General settings updated successfully!";
            // Refresh settings
            $stmt = $db->prepare("SELECT * FROM settings WHERE id=1");
            $stmt->execute();
            $settings = $stmt->fetch(PDO::FETCH_ASSOC);
        } else {
            $error = "Failed to update settings";
        }
    }
}

// Handle Notification Settings Update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_notifications'])) {
    $notification_email = trim($_POST['notification_email']);
    $low_stock_alert = intval($_POST['low_stock_alert']);
    
    $query = "UPDATE settings SET notification_email=:notification_email, low_stock_alert=:low_stock_alert WHERE id=1";
    $stmt = $db->prepare($query);
    $stmt->bindParam(":notification_email", $notification_email);
    $stmt->bindParam(":low_stock_alert", $low_stock_alert);
    
    if ($stmt->execute()) {
        $success = "Notification settings updated successfully!";
        $settings['notification_email'] = $notification_email;
        $settings['low_stock_alert'] = $low_stock_alert;
    } else {
        $error = "Failed to update notification settings";
    }
}

// Handle System Settings Update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_system'])) {
    $backup_enabled = isset($_POST['backup_enabled']) ? 1 : 0;
    $maintenance_mode = isset($_POST['maintenance_mode']) ? 1 : 0;
    
    $query = "UPDATE settings SET backup_enabled=:backup_enabled, maintenance_mode=:maintenance_mode WHERE id=1";
    $stmt = $db->prepare($query);
    $stmt->bindParam(":backup_enabled", $backup_enabled);
    $stmt->bindParam(":maintenance_mode", $maintenance_mode);
    
    if ($stmt->execute()) {
        $success = "System settings updated successfully!";
        $settings['backup_enabled'] = $backup_enabled;
        $settings['maintenance_mode'] = $maintenance_mode;
    } else {
        $error = "Failed to update system settings";
    }
}

// Handle Company Logo Upload
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['upload_logo'])) {
    if (isset($_FILES['company_logo']) && $_FILES['company_logo']['error'] == 0) {
        $allowed = ['jpg', 'jpeg', 'png', 'gif'];
        $filename = $_FILES['company_logo']['name'];
        $filetype = pathinfo($filename, PATHINFO_EXTENSION);
        $filesize = $_FILES['company_logo']['size'];
        
        if (!in_array(strtolower($filetype), $allowed)) {
            $error = "Only JPG, JPEG, PNG, and GIF files are allowed";
        } elseif ($filesize > 2000000) {
            $error = "File size must be less than 2MB";
        } else {
            $upload_dir = "../../uploads/logos/";
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $new_filename = "logo_" . time() . "." . $filetype;
            $upload_path = $upload_dir . $new_filename;
            
            if (move_uploaded_file($_FILES['company_logo']['tmp_name'], $upload_path)) {
                // Delete old logo if not default
                if ($settings['company_logo'] && $settings['company_logo'] != 'default.png') {
                    $old_path = $upload_dir . $settings['company_logo'];
                    if (file_exists($old_path)) {
                        unlink($old_path);
                    }
                }
                
                $query = "UPDATE settings SET company_logo = :logo WHERE id = 1";
                $stmt = $db->prepare($query);
                $stmt->bindParam(":logo", $new_filename);
                
                if ($stmt->execute()) {
                    $success = "Company logo updated successfully!";
                    $settings['company_logo'] = $new_filename;
                } else {
                    $error = "Failed to update logo";
                }
            } else {
                $error = "Failed to upload file";
            }
        }
    } else {
        $error = "Failed to upload file";
    }
}

// Handle Brochure Upload & FAB URLs
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_brochure_fab'])) {
    $fab_instagram = trim($_POST['fab_instagram'] ?? '');
    $fab_whatsapp = trim($_POST['fab_whatsapp'] ?? '');
    $fab_phone = trim($_POST['fab_phone'] ?? '');
    
    $brochure_path = $settings['brochure_path'] ?? '';
    if (!empty($_FILES['brochure_file']['name']) && $_FILES['brochure_file']['error'] == 0) {
        $ext = strtolower(pathinfo($_FILES['brochure_file']['name'], PATHINFO_EXTENSION));
        if ($ext == 'pdf') {
            $bfn = 'brochure_' . time() . '.pdf';
            $bu = '../../uploads/brochure/';
            if (!is_dir($bu)) mkdir($bu, 0777, true);
            if (move_uploaded_file($_FILES['brochure_file']['tmp_name'], $bu . $bfn)) {
                $brochure_path = 'uploads/brochure/' . $bfn;
            }
        }
    }
    
    $query = "UPDATE settings SET brochure_path=?, fab_instagram=?, fab_whatsapp=?, fab_phone=? WHERE id=1";
    $stmt = $db->prepare($query);
    $stmt->execute([$brochure_path, $fab_instagram, $fab_whatsapp, $fab_phone]);
    $success = "Brochure & FAB URLs updated successfully!";
    $stmt = $db->prepare("SELECT * FROM settings WHERE id=1");
    $stmt->execute();
    $settings = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Handle Backup Database
if (isset($_GET['backup'])) {
    $filename = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
    
    $backup_content = "-- Database Backup\n-- Date: " . date('Y-m-d H:i:s') . "\n-- Generated by Sure Engineering Group Ltd System\n\n";
    $backup_content .= "SET FOREIGN_KEY_CHECKS=0;\n\n";
    
    // Get all tables
    $tables = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        $backup_content .= "-- Table: $table\n";
        $backup_content .= "DROP TABLE IF EXISTS `$table`;\n";
        $create = $db->query("SHOW CREATE TABLE $table")->fetch(PDO::FETCH_ASSOC);
        $backup_content .= $create['Create Table'] . ";\n\n";
        
        $data = $db->query("SELECT * FROM $table");
        while ($row = $data->fetch(PDO::FETCH_ASSOC)) {
            $values = array_map(function($val) use ($db) {
                return $db->quote($val);
            }, array_values($row));
            $backup_content .= "INSERT INTO `$table` VALUES (" . implode(", ", $values) . ");\n";
        }
        $backup_content .= "\n";
    }
    $backup_content .= "SET FOREIGN_KEY_CHECKS=1;\n";
    
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo $backup_content;
    exit;
}

include '../../includes/header.php';
include '../../includes/sidebar.php';
?>

<!-- Top Bar -->
<div class="top-bar bg-white border-b border-gray-200 px-5 py-3 flex justify-between items-center sticky top-0 z-10">
    <h1 class="text-lg font-semibold text-gray-800">System Settings</h1>
    <div class="flex items-center space-x-4">
        <i class="fas fa-bell text-gray-400 cursor-pointer hover:text-gray-600"></i>
        <div class="flex items-center space-x-2">
            <div class="w-8 h-8 bg-gray-200 rounded-full flex items-center justify-center">
                <i class="fas fa-user text-gray-500 text-sm"></i>
            </div>
            <span class="text-sm text-gray-700 hidden sm:block"><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
        </div>
    </div>
</div>

<!-- Main Content -->
<div class="p-5 max-w-6xl mx-auto">
    <?php if($success): ?>
    <div class="bg-green-50 border border-green-200 rounded-xl p-3 mb-4">
        <p class="text-green-700 text-sm"><?php echo $success; ?></p>
    </div>
    <?php endif; ?>
    
    <?php if($error): ?>
    <div class="bg-red-50 border border-red-200 rounded-xl p-3 mb-4">
        <p class="text-red-700 text-sm"><?php echo $error; ?></p>
    </div>
    <?php endif; ?>

    <!-- Tabs -->
    <div class="flex flex-wrap border-b border-gray-200 mb-6">
        <button onclick="showTab('general')" id="tabGeneralBtn" class="px-5 py-2.5 text-sm font-medium <?php echo $active_tab == 'general' ? 'text-[#0f2b4a] border-b-2 border-[#0f2b4a]' : 'text-gray-500 hover:text-gray-700'; ?>">
            <i class="fas fa-building mr-2"></i> General
        </button>
        <button onclick="showTab('notifications')" id="tabNotificationsBtn" class="px-5 py-2.5 text-sm font-medium <?php echo $active_tab == 'notifications' ? 'text-[#0f2b4a] border-b-2 border-[#0f2b4a]' : 'text-gray-500 hover:text-gray-700'; ?>">
            <i class="fas fa-bell mr-2"></i> Notifications
        </button>
        <button onclick="showTab('system')" id="tabSystemBtn" class="px-5 py-2.5 text-sm font-medium <?php echo $active_tab == 'system' ? 'text-[#0f2b4a] border-b-2 border-[#0f2b4a]' : 'text-gray-500 hover:text-gray-700'; ?>">
            <i class="fas fa-cog mr-2"></i> System
        </button>
        <button onclick="showTab('backup')" id="tabBackupBtn" class="px-5 py-2.5 text-sm font-medium <?php echo $active_tab == 'backup' ? 'text-[#0f2b4a] border-b-2 border-[#0f2b4a]' : 'text-gray-500 hover:text-gray-700'; ?>">
            <i class="fas fa-database mr-2"></i> Backup
        </button>
    </div>

    <!-- General Settings Tab -->
    <div id="generalTab" class="<?php echo $active_tab == 'general' ? '' : 'hidden'; ?>">
        <div class="bg-white rounded-xl border border-gray-200 p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">Company Information</h3>
            <form method="POST" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="md:col-span-2">
                        <label class="block text-gray-700 text-sm font-medium mb-1">Company Name *</label>
                        <input type="text" name="company_name" value="<?php echo htmlspecialchars($settings['company_name']); ?>" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-gray-700 text-sm font-medium mb-1">Company Email</label>
                        <input type="email" name="company_email" value="<?php echo htmlspecialchars($settings['company_email']); ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-gray-700 text-sm font-medium mb-1">Company Phone</label>
                        <input type="text" name="company_phone" value="<?php echo htmlspecialchars($settings['company_phone']); ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-gray-700 text-sm font-medium mb-1">Company Address</label>
                        <textarea name="company_address" rows="2" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none"><?php echo htmlspecialchars($settings['company_address']); ?></textarea>
                    </div>
                    <div>
                        <label class="block text-gray-700 text-sm font-medium mb-1">Currency</label>
                        <select name="currency" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                            <option value="RWF" <?php echo $settings['currency'] == 'RWF' ? 'selected' : ''; ?>>Rwandan Franc (RWF)</option>
                            <option value="USD" <?php echo $settings['currency'] == 'USD' ? 'selected' : ''; ?>>US Dollar (USD)</option>
                            <option value="EUR" <?php echo $settings['currency'] == 'EUR' ? 'selected' : ''; ?>>Euro (EUR)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-gray-700 text-sm font-medium mb-1">Time Zone</label>
                        <select name="timezone" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                            <option value="Africa/Kigali" <?php echo $settings['timezone'] == 'Africa/Kigali' ? 'selected' : ''; ?>>Africa/Kigali</option>
                            <option value="Africa/Nairobi" <?php echo $settings['timezone'] == 'Africa/Nairobi' ? 'selected' : ''; ?>>Africa/Nairobi</option>
                            <option value="UTC" <?php echo $settings['timezone'] == 'UTC' ? 'selected' : ''; ?>>UTC</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-gray-700 text-sm font-medium mb-1">Date Format</label>
                        <select name="date_format" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                            <option value="Y-m-d" <?php echo $settings['date_format'] == 'Y-m-d' ? 'selected' : ''; ?>>YYYY-MM-DD</option>
                            <option value="d/m/Y" <?php echo $settings['date_format'] == 'd/m/Y' ? 'selected' : ''; ?>>DD/MM/YYYY</option>
                            <option value="m/d/Y" <?php echo $settings['date_format'] == 'm/d/Y' ? 'selected' : ''; ?>>MM/DD/YYYY</option>
                        </select>
                    </div>
                </div>
                <div class="flex justify-end pt-4">
                    <button type="submit" name="update_general" class="bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white px-6 py-2 rounded-lg text-sm font-medium hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md">
                        <i class="fas fa-save mr-2"></i> Save Changes
                    </button>
                </div>
            </form>
        </div>

        <!-- Company Logo Section -->
        <div class="bg-white rounded-xl border border-gray-200 p-6 mt-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">Company Logo</h3>
            <div class="flex flex-col md:flex-row items-center gap-6">
                <div class="w-32 h-32 bg-gray-100 rounded-xl flex items-center justify-center overflow-hidden border border-gray-200">
                    <?php 
                    $logo_path = "../../uploads/logos/" . $settings['company_logo'];
                    if (file_exists($logo_path) && $settings['company_logo'] != 'default.png') {
                        echo '<img src="' . $logo_path . '" alt="Logo" class="w-full h-full object-cover">';
                    } else {
                        echo '<i class="fas fa-building text-gray-400 text-4xl"></i>';
                    }
                    ?>
                </div>
                <form method="POST" enctype="multipart/form-data" class="flex-1">
                    <div class="mb-3">
                        <label class="block text-gray-700 text-sm font-medium mb-1">Upload New Logo</label>
                        <input type="file" name="company_logo" accept="image/*" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                        <p class="text-gray-400 text-xs mt-1">JPG, PNG, GIF (Max 2MB)</p>
                    </div>
                    <button type="submit" name="upload_logo" class="bg-gray-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-gray-700 transition">
                        <i class="fas fa-upload mr-2"></i> Upload Logo
                    </button>
                </form>
            </div>
        </div>

        <!-- Company Brochure & FAB URLs -->
        <div class="bg-white rounded-xl border border-gray-200 p-6 mt-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">Company Brochure &amp; FAB URLs</h3>
            <form method="POST" enctype="multipart/form-data" class="space-y-4">
                <div class="form-group">
                    <label>Company Brochure (PDF)</label>
                    <input type="file" name="brochure_file" accept=".pdf" class="form-control">
                    <?php if(!empty($settings['brochure_path'])): ?>
                    <div style="margin-top:6px;"><a href="../../<?php echo $settings['brochure_path']; ?>" target="_blank" style="color:#0f2b4a;font-size:13px;"><i class="fas fa-file-pdf mr-1"></i> Current brochure</a></div>
                    <?php endif; ?>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin-bottom:16px;">
                    <div class="form-group">
                        <label>FAB Instagram URL</label>
                        <input type="text" name="fab_instagram" class="form-control" value="<?php echo htmlspecialchars($settings['fab_instagram'] ?? 'https://instagram.com/sure_engineering_group_ltd.37'); ?>">
                    </div>
                    <div class="form-group">
                        <label>FAB WhatsApp URL</label>
                        <input type="text" name="fab_whatsapp" class="form-control" value="<?php echo htmlspecialchars($settings['fab_whatsapp'] ?? 'https://wa.me/250788564847'); ?>">
                    </div>
                    <div class="form-group">
                        <label>FAB Phone URL</label>
                        <input type="text" name="fab_phone" class="form-control" value="<?php echo htmlspecialchars($settings['fab_phone'] ?? 'tel:+250788564847'); ?>">
                    </div>
                </div>
                <div class="flex justify-end pt-4">
                    <button type="submit" name="update_brochure_fab" class="bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white px-6 py-2 rounded-lg text-sm font-medium hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md">
                        <i class="fas fa-save mr-2"></i> Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Notifications Settings Tab -->
    <div id="notificationsTab" class="<?php echo $active_tab == 'notifications' ? '' : 'hidden'; ?>">
        <div class="bg-white rounded-xl border border-gray-200 p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">Notification Settings</h3>
            <form method="POST" class="space-y-4">
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Notification Email</label>
                    <input type="email" name="notification_email" value="<?php echo htmlspecialchars($settings['notification_email']); ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                    <p class="text-gray-400 text-xs mt-1">Email address to receive system notifications</p>
                </div>
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Low Stock Alert Threshold</label>
                    <input type="number" name="low_stock_alert" value="<?php echo $settings['low_stock_alert']; ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                    <p class="text-gray-400 text-xs mt-1">Send alert when material stock falls below this number</p>
                </div>
                <div class="flex justify-end pt-4">
                    <button type="submit" name="update_notifications" class="bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white px-6 py-2 rounded-lg text-sm font-medium hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md">
                        <i class="fas fa-save mr-2"></i> Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- System Settings Tab -->
    <div id="systemTab" class="<?php echo $active_tab == 'system' ? '' : 'hidden'; ?>">
        <div class="bg-white rounded-xl border border-gray-200 p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">System Configuration</h3>
            <form method="POST" class="space-y-4">
                <div class="space-y-3">
                    <label class="flex items-center justify-between p-3 bg-gray-50 rounded-lg cursor-pointer">
                        <div>
                            <span class="font-medium text-gray-800">Auto Backup</span>
                            <p class="text-xs text-gray-500">Automatically backup database daily</p>
                        </div>
                        <div class="relative inline-block w-12 mr-2 align-middle select-none">
                            <input type="checkbox" name="backup_enabled" id="backup_enabled" class="toggle-checkbox absolute block w-6 h-6 rounded-full bg-white border-4 appearance-none cursor-pointer" <?php echo $settings['backup_enabled'] ? 'checked' : ''; ?>>
                            <label for="backup_enabled" class="toggle-label block overflow-hidden h-6 rounded-full bg-gray-300 cursor-pointer"></label>
                        </div>
                    </label>
                    
                    <label class="flex items-center justify-between p-3 bg-gray-50 rounded-lg cursor-pointer">
                        <div>
                            <span class="font-medium text-gray-800">Maintenance Mode</span>
                            <p class="text-xs text-gray-500">Put system in maintenance mode (only admins can access)</p>
                        </div>
                        <div class="relative inline-block w-12 mr-2 align-middle select-none">
                            <input type="checkbox" name="maintenance_mode" id="maintenance_mode" class="toggle-checkbox absolute block w-6 h-6 rounded-full bg-white border-4 appearance-none cursor-pointer" <?php echo $settings['maintenance_mode'] ? 'checked' : ''; ?>>
                            <label for="maintenance_mode" class="toggle-label block overflow-hidden h-6 rounded-full bg-gray-300 cursor-pointer"></label>
                        </div>
                    </label>
                </div>
                <div class="flex justify-end pt-4">
                    <button type="submit" name="update_system" class="bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white px-6 py-2 rounded-lg text-sm font-medium hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md">
                        <i class="fas fa-save mr-2"></i> Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Backup Tab -->
    <div id="backupTab" class="<?php echo $active_tab == 'backup' ? '' : 'hidden'; ?>">
        <div class="bg-white rounded-xl border border-gray-200 p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">Database Backup</h3>
            <div class="text-center py-8">
                <i class="fas fa-database text-5xl text-gray-300 mb-4"></i>
                <p class="text-gray-600 mb-4">Download a complete backup of your database including all tables, structure, and data.</p>
                <a href="?backup=1" class="inline-flex items-center bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white px-6 py-2.5 rounded-lg text-sm font-medium hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md">
                    <i class="fas fa-download mr-2"></i> Download Backup
                </a>
                <p class="text-gray-400 text-xs mt-4">Last backup: <?php echo date('Y-m-d H:i:s'); ?></p>
            </div>
        </div>

        <!-- System Information -->
        <div class="bg-white rounded-xl border border-gray-200 p-6 mt-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">System Information</h3>
            <div class="space-y-2 text-sm">
                <div class="flex justify-between py-2 border-b">
                    <span class="text-gray-500">PHP Version</span>
                    <span class="text-gray-800 font-medium"><?php echo phpversion(); ?></span>
                </div>
                <div class="flex justify-between py-2 border-b">
                    <span class="text-gray-500">MySQL Version</span>
                    <span class="text-gray-800 font-medium"><?php echo $db->getAttribute(PDO::ATTR_SERVER_VERSION); ?></span>
                </div>
                <div class="flex justify-between py-2 border-b">
                    <span class="text-gray-500">Server Software</span>
                    <span class="text-gray-800 font-medium"><?php echo $_SERVER['SERVER_SOFTWARE'] ?? 'N/A'; ?></span>
                </div>
                <div class="flex justify-between py-2">
                    <span class="text-gray-500">Upload Max Size</span>
                    <span class="text-gray-800 font-medium"><?php echo ini_get('upload_max_filesize'); ?></span>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    /* Toggle Switch Styles */
    .toggle-checkbox:checked {
        right: 0;
        border-color: #0f2b4a;
    }
    .toggle-checkbox:checked + .toggle-label {
        background-color: #0f2b4a;
    }
    .toggle-checkbox {
        right: 0;
        transition: all 0.3s;
    }
    .toggle-label {
        transition: background-color 0.3s;
    }
</style>

<script>
    function showTab(tab) {
        const tabs = ['general', 'notifications', 'system', 'backup'];
        tabs.forEach(t => {
            document.getElementById(t + 'Tab').classList.add('hidden');
            document.getElementById('tab' + t.charAt(0).toUpperCase() + t.slice(1) + 'Btn').classList.remove('text-[#0f2b4a]', 'border-b-2', 'border-[#0f2b4a]');
            document.getElementById('tab' + t.charAt(0).toUpperCase() + t.slice(1) + 'Btn').classList.add('text-gray-500');
        });
        
        document.getElementById(tab + 'Tab').classList.remove('hidden');
        document.getElementById('tab' + tab.charAt(0).toUpperCase() + tab.slice(1) + 'Btn').classList.add('text-[#0f2b4a]', 'border-b-2', 'border-[#0f2b4a]');
        document.getElementById('tab' + tab.charAt(0).toUpperCase() + tab.slice(1) + 'Btn').classList.remove('text-gray-500');
        
        history.pushState(null, '', '?tab=' + tab);
    }
    
    // Auto-show tab based on URL parameter
    const urlParams = new URLSearchParams(window.location.search);
    const tabParam = urlParams.get('tab');
    if (tabParam && ['general', 'notifications', 'system', 'backup'].includes(tabParam)) {
        showTab(tabParam);
    }
</script>

<?php include '../../includes/footer.php'; ?>