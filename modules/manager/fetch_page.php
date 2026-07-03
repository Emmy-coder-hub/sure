<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';
redirectIfNotAuthorized(['manager']);

$database = new Database();
$db = $database->getConnection();

$page = $_GET['page'] ?? '';

$allowed_pages = [
    'dashboard' => ['file' => 'dashboard.php', 'switch_role' => false, 'title' => 'Dashboard'],
    'projects' => ['file' => 'projects.php', 'switch_role' => false, 'title' => 'Projects'],
    'tasks' => ['file' => '../admin/manage_tasks.php', 'switch_role' => true, 'title' => 'Tasks'],
    'workers' => ['file' => '../admin/manage_workers.php', 'switch_role' => true, 'title' => 'Workers'],
    'attendance' => ['file' => '../admin/manage_attendance.php', 'switch_role' => true, 'title' => 'Attendance'],
    'salary' => ['file' => '../admin/salary.php', 'switch_role' => true, 'title' => 'Salary'],
    'materials' => ['file' => '../admin/manage_materials.php', 'switch_role' => true, 'title' => 'Materials'],
    'equipment' => ['file' => '../admin/equipment.php', 'switch_role' => true, 'title' => 'Equipment'],
    'suppliers' => ['file' => '../admin/suppliers.php', 'switch_role' => true, 'title' => 'Suppliers'],
    'expenses' => ['file' => '../admin/manage_expense.php', 'switch_role' => true, 'title' => 'Expenses'],
    'budget' => ['file' => '../admin/budget.php', 'switch_role' => true, 'title' => 'Budget'],
    'reports' => ['file' => '../admin/reports.php', 'switch_role' => true, 'title' => 'Reports'],
    'messages' => ['file' => '../admin/messages.php', 'switch_role' => true, 'title' => 'Messages'],
    'notifications' => ['file' => '../admin/notifications.php', 'switch_role' => true, 'title' => 'Notifications'],
    'meetings' => ['file' => '../admin/meetings.php', 'switch_role' => true, 'title' => 'Meetings'],
    'profile' => ['file' => '../admin/profile.php', 'switch_role' => true, 'title' => 'Profile'],
];

if (!isset($allowed_pages[$page])) {
    echo json_encode(['success' => false, 'error' => 'Page not found']);
    exit;
}

$page_info = $allowed_pages[$page];
$file_path = $page_info['file'];

try {
    if ($page_info['switch_role']) {
        $_SESSION['managed_by'] = $_SESSION['user_id'];
        $_SESSION['_original_role'] = $_SESSION['role'];
        $_SESSION['role'] = 'admin';
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $_POST['page'] = $page;
    }

    ob_start();
    include $file_path;
    $full_html = ob_get_clean();

    if ($page_info['switch_role']) {
        $_SESSION['role'] = 'manager';
        unset($_SESSION['_original_role']);
        unset($_SESSION['managed_by']);
    }

    $parts = explode('id="mainContent">', $full_html);
    $content_part = end($parts);

    $content_part = preg_replace('/<\/div>\s*<script>\s*function toggleSidebar\s*\(\)\s*\{.*/s', '', $content_part);

    if (trim($content_part) === '') {
        echo json_encode(['success' => false, 'redirect' => 'index.php?page=' . urlencode($page)]);
        exit;
    }

    echo json_encode([
        'success' => true,
        'html' => $content_part,
        'title' => 'Sure Engineering Group Ltd - ' . $page_info['title']
    ]);
} catch (Exception $e) {
    if ($page_info['switch_role']) {
        $_SESSION['role'] = 'manager';
        unset($_SESSION['_original_role']);
        unset($_SESSION['managed_by']);
    }
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
