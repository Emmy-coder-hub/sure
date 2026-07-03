<?php
$role = $_SESSION['role'] ?? '';
$current_page = basename($_SERVER['PHP_SELF']);
$current_page_param = $_GET['page'] ?? '';
$collapsed_class = '';
$boss_roles = ['admin', 'owner', 'ceo', 'vice_ceo', 'comptable'];
$is_boss = in_array($role, $boss_roles);
$is_manager = $is_boss || $role == 'manager';
$is_pure_manager = $role === 'manager';

$sidebar_page_map = [
    '../admin/dashboard.php' => 'dashboard',
    'manage_projects.php' => 'projects',
    'manage_tasks.php' => 'tasks',
    'messages.php' => 'messages',
    'notifications.php' => 'notifications',
    'meetings.php' => 'meetings',
    'manage_workers.php' => 'workers',
    'manage_attendance.php' => 'attendance',
    'salary.php' => 'salary',
    'manage_materials.php' => 'materials',
    'equipment.php' => 'equipment',
    'suppliers.php' => 'suppliers',
    'manage_expense.php' => 'expenses',
    'budget.php' => 'budget',
    'reports.php' => 'reports',
    'manage_users.php' => 'users',
    'project_requests.php' => 'project_requests',
    'manage_homepage.php' => 'homepage',
    'manage_services.php' => 'services',
    'manage_certificates.php' => 'certificates',
    'manage_testimonials.php' => 'testimonials',
    'contact_messages.php' => 'contact_messages',
    'settings.php' => 'settings',
    'profile.php' => 'profile',
];

if (!function_exists('sidebar_href')) {
function sidebar_href($original) {
    global $is_pure_manager, $sidebar_page_map;
    if ($is_pure_manager && isset($sidebar_page_map[$original])) {
        return 'index.php?page=' . $sidebar_page_map[$original];
    }
    return $original;
}
}

if (!function_exists('sidebar_active')) {
function sidebar_active($original) {
    global $is_pure_manager, $current_page, $current_page_param, $sidebar_page_map;
    if ($is_pure_manager && isset($sidebar_page_map[$original])) {
        return $sidebar_page_map[$original] === $current_page_param ? 'active' : '';
    }
    $filename = basename($original);
    return $filename === $current_page ? 'active' : '';
}
}

// Get unread counts for sidebar badges
if (isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/../config/db.php';
    $database = new Database();
    $db = $database->getConnection();
    
    $stmt = $db->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND is_read = 0 AND is_deleted_receiver = 0");
    $stmt->execute([$_SESSION['user_id']]);
    $sidebar_unread_messages = $stmt->fetchColumn();
    
    $stmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$_SESSION['user_id']]);
    $sidebar_unread_notifications = $stmt->fetchColumn();
} else {
    $sidebar_unread_messages = 0;
    $sidebar_unread_notifications = 0;
}
?>

<!-- Sidebar -->
<div class="sidebar" id="sidebar">
    <div class="sidebar-inner">
        <div class="p-5 logo-area">
            <div class="text-center">
                <div class="w-14 h-14 bg-gradient-to-br from-[#0f2b4a] to-[#1a3f5c] rounded-xl flex items-center justify-center mx-auto logo-icon shadow-md">
                    <i class="fas fa-hard-hat text-white text-xl"></i>
                </div>
                <h2 class="text-gray-800 font-bold text-lg mt-3 logo-text">Sure Engineering Group Ltd</h2>
                <p class="text-gray-400 text-xs mt-1 logo-sub">Construction Management</p>
            </div>
        </div>

        <div class="bg-gray-50 rounded-xl mx-3 p-3 mb-4 user-info-area">
            <div class="flex items-center space-x-3">
                <div class="w-10 h-10 bg-gray-200 rounded-full flex items-center justify-center flex-shrink-0">
                    <i class="fas fa-user-circle text-gray-500 text-lg"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-gray-800 text-sm font-medium truncate user-name"><?php echo htmlspecialchars($_SESSION['full_name'] ?? 'User'); ?></p>
                    <p class="text-gray-400 text-xs user-role"><?php echo ucfirst($role); ?></p>
                </div>
            </div>
        </div>

        <nav>
            <div class="sidebar-section">MAIN</div>
            <a href="<?php echo sidebar_href('../admin/dashboard.php'); ?>" class="sidebar-link <?php echo sidebar_active('../admin/dashboard.php'); ?>">
                <i class="fas fa-chart-pie"></i> <span>Dashboard</span>
            </a>
            <a href="<?php echo sidebar_href('manage_projects.php'); ?>" class="sidebar-link <?php echo sidebar_active('manage_projects.php'); ?>">
                <i class="fas fa-building"></i> <span>Projects</span>
            </a>
            <a href="<?php echo sidebar_href('manage_tasks.php'); ?>" class="sidebar-link <?php echo sidebar_active('manage_tasks.php'); ?>">
                <i class="fas fa-tasks"></i> <span>Tasks</span>
            </a>

            <div class="sidebar-section">COMMUNICATION</div>
            <a href="<?php echo sidebar_href('messages.php'); ?>" class="sidebar-link <?php echo sidebar_active('messages.php'); ?>">
                <i class="fas fa-envelope"></i> <span>Messages</span>
                <?php if($sidebar_unread_messages > 0): ?>
                <span class="ml-auto bg-red-500 text-white text-xs font-bold min-w-[20px] h-[20px] flex items-center justify-center rounded-full px-1.5" style="font-size: 10px;"><?php echo $sidebar_unread_messages > 99 ? '99+' : $sidebar_unread_messages; ?></span>
                <?php endif; ?>
            </a>
            <a href="<?php echo sidebar_href('notifications.php'); ?>" class="sidebar-link <?php echo sidebar_active('notifications.php'); ?>">
                <i class="fas fa-bell"></i> <span>Notifications</span>
                <?php if($sidebar_unread_notifications > 0): ?>
                <span class="ml-auto bg-red-500 text-white text-xs font-bold min-w-[20px] h-[20px] flex items-center justify-center rounded-full px-1.5" style="font-size: 10px;"><?php echo $sidebar_unread_notifications > 99 ? '99+' : $sidebar_unread_notifications; ?></span>
                <?php endif; ?>
            </a>
            <a href="<?php echo sidebar_href('meetings.php'); ?>" class="sidebar-link <?php echo sidebar_active('meetings.php'); ?>">
                <i class="fas fa-calendar-alt"></i> <span>Meetings</span>
            </a>

            <?php if($is_manager): ?>
            <div class="sidebar-section">HUMAN RESOURCES</div>
            <a href="<?php echo sidebar_href('manage_workers.php'); ?>" class="sidebar-link <?php echo sidebar_active('manage_workers.php'); ?>">
                <i class="fas fa-users"></i> <span>Workers</span>
            </a>
            <a href="<?php echo sidebar_href('manage_attendance.php'); ?>" class="sidebar-link <?php echo sidebar_active('manage_attendance.php'); ?>">
                <i class="fas fa-calendar-check"></i> <span>Attendance</span>
            </a>
            <a href="<?php echo sidebar_href('salary.php'); ?>" class="sidebar-link <?php echo sidebar_active('salary.php'); ?>">
                <i class="fas fa-money-bill-wave"></i> <span>Salary</span>
            </a>
            <?php endif; ?>

            <?php if($is_manager): ?>
            <div class="sidebar-section">INVENTORY</div>
            <a href="<?php echo sidebar_href('manage_materials.php'); ?>" class="sidebar-link <?php echo sidebar_active('manage_materials.php'); ?>">
                <i class="fas fa-boxes"></i> <span>Materials</span>
            </a>
            <a href="<?php echo sidebar_href('equipment.php'); ?>" class="sidebar-link <?php echo sidebar_active('equipment.php'); ?>">
                <i class="fas fa-tools"></i> <span>Equipment</span>
            </a>
            <a href="<?php echo sidebar_href('suppliers.php'); ?>" class="sidebar-link <?php echo sidebar_active('suppliers.php'); ?>">
                <i class="fas fa-truck"></i> <span>Suppliers</span>
            </a>
            <?php endif; ?>

            <?php if($is_manager): ?>
            <div class="sidebar-section">FINANCIAL</div>
            <a href="<?php echo sidebar_href('manage_expense.php'); ?>" class="sidebar-link <?php echo sidebar_active('manage_expense.php'); ?>">
                <i class="fas fa-credit-card"></i> <span>Expenses</span>
            </a>
            <a href="<?php echo sidebar_href('budget.php'); ?>" class="sidebar-link <?php echo sidebar_active('budget.php'); ?>">
                <i class="fas fa-chart-line"></i> <span>Budget</span>
            </a>
            <a href="<?php echo sidebar_href('reports.php'); ?>" class="sidebar-link <?php echo sidebar_active('reports.php'); ?>">
                <i class="fas fa-file-alt"></i> <span>Reports</span>
            </a>
            <?php endif; ?>

            <?php if($is_boss): ?>
            <div class="sidebar-section">ADMINISTRATION</div>
            <a href="<?php echo sidebar_href('manage_users.php'); ?>" class="sidebar-link <?php echo sidebar_active('manage_users.php'); ?>">
                <i class="fas fa-user-shield"></i> <span>Users</span>
            </a>
            <a href="<?php echo sidebar_href('project_requests.php'); ?>" class="sidebar-link <?php echo sidebar_active('project_requests.php'); ?>">
                <i class="fas fa-file-signature"></i> <span>Project Requests</span>
            </a>
            <a href="<?php echo sidebar_href('manage_homepage.php'); ?>" class="sidebar-link <?php echo sidebar_active('manage_homepage.php'); ?>">
                <i class="fas fa-edit"></i> <span>Website Content</span>
            </a>
            <a href="<?php echo sidebar_href('manage_testimonials.php'); ?>" class="sidebar-link <?php echo sidebar_active('manage_testimonials.php'); ?>">
                <i class="fas fa-star"></i> <span>Testimonials</span>
            </a>
            <a href="<?php echo sidebar_href('contact_messages.php'); ?>" class="sidebar-link <?php echo sidebar_active('contact_messages.php'); ?>">
                <i class="fas fa-envelope-open-text"></i> <span>Contact Messages</span>
            </a>
            <a href="<?php echo sidebar_href('settings.php'); ?>" class="sidebar-link <?php echo sidebar_active('settings.php'); ?>">
                <i class="fas fa-cog"></i> <span>Settings</span>
            </a>
            <?php endif; ?>

            <div class="sidebar-section">PROFILE</div>
            <a href="<?php echo sidebar_href('profile.php'); ?>" class="sidebar-link <?php echo sidebar_active('profile.php'); ?>">
                <i class="fas fa-id-card"></i> <span>My Profile</span>
            </a>

            <div class="border-t border-gray-100 my-3 mx-3"></div>

            <a href="../../auth/logout.php" class="sidebar-link logout">
                <i class="fas fa-sign-out-alt"></i> <span>Logout</span>
            </a>
        </nav>
    </div>

    <div class="sidebar-resizer" id="sidebarResizer"></div>
    <button class="sidebar-toggle" id="sidebarToggle" title="Toggle sidebar">
        <i class="fas fa-chevron-left"></i>
    </button>
</div>

<!-- Mobile Menu Toggle -->
<button class="mobile-menu-toggle" id="mobileMenuToggle" style="display:none;position:fixed;bottom:20px;right:20px;z-index:1001;width:50px;height:50px;background:linear-gradient(135deg,#0f2b4a,#1a3f5c);border:none;border-radius:50%;align-items:center;justify-content:center;cursor:pointer;box-shadow:0 6px 20px rgba(15,43,74,0.3);">
    <i class="fas fa-bars text-white text-lg"></i>
</button>

<script>
(function() {
    const sidebar = document.getElementById('sidebar');
    const resizer = document.getElementById('sidebarResizer');
    const toggle = document.getElementById('sidebarToggle');
    const root = document.documentElement;
    const mainContent = document.querySelector('.main-content');

    // Load saved state
    const savedWidth = localStorage.getItem('sidebarWidth');
    const savedCollapsed = localStorage.getItem('sidebarCollapsed');

    if (savedWidth) {
        const w = parseInt(savedWidth);
        if (w >= 180 && w <= 500) {
            root.style.setProperty('--sidebar-width', w + 'px');
        }
    }

    if (savedCollapsed === 'true') {
        sidebar.classList.add('collapsed');
        if (mainContent) mainContent.classList.add('sidebar-collapsed');
    }

    // Auto-collapse if sidebar exceeds 35% of viewport
    function fitSidebar() {
        if (window.innerWidth <= 768) return;
        var cur = parseInt(root.style.getPropertyValue('--sidebar-width')) || 280;
        var maxW = Math.floor(window.innerWidth * 0.35);
        if (maxW < 180) maxW = 180;
        if (cur > maxW) {
            var newW = Math.max(180, maxW);
            root.style.setProperty('--sidebar-width', newW + 'px');
            localStorage.setItem('sidebarWidth', newW);
            if (mainContent) mainContent.style.marginLeft = newW + 'px';
        }
    }
    fitSidebar();
    window.addEventListener('resize', fitSidebar);

    // Resize handle
    let isResizing = false;

    resizer.addEventListener('mousedown', function(e) {
        isResizing = true;
        resizer.classList.add('resizing');
        document.body.style.cursor = 'col-resize';
        document.body.style.userSelect = 'none';
        e.preventDefault();
    });

    document.addEventListener('mousemove', function(e) {
        if (!isResizing) return;
        let newWidth = e.clientX;
        if (newWidth < 180) newWidth = 180;
        var maxAllowed = window.innerWidth * 0.35;
        if (newWidth > maxAllowed) newWidth = Math.max(180, Math.floor(maxAllowed));

        root.style.setProperty('--sidebar-width', newWidth + 'px');
        localStorage.setItem('sidebarWidth', newWidth);

        if (mainContent) {
            mainContent.style.marginLeft = newWidth + 'px';
        }
    });

    document.addEventListener('mouseup', function() {
        if (isResizing) {
            isResizing = false;
            resizer.classList.remove('resizing');
            document.body.style.cursor = '';
            document.body.style.userSelect = '';
        }
    });

    // Toggle collapse
    toggle.addEventListener('click', function() {
        sidebar.classList.toggle('collapsed');
        const collapsed = sidebar.classList.contains('collapsed');
        localStorage.setItem('sidebarCollapsed', collapsed);

        if (mainContent) {
            mainContent.classList.toggle('sidebar-collapsed', collapsed);
            // Reset explicit margin when toggling so CSS transition works
            mainContent.style.marginLeft = '';
        }
        // Also reset explicit width when collapsing so CSS var takes over
        if (collapsed) {
            root.style.setProperty('--sidebar-width', '280px');
            localStorage.removeItem('sidebarWidth');
        }
    });

    // Mobile menu toggle
    const mobileToggle = document.getElementById('mobileMenuToggle');
    if (mobileToggle) {
        mobileToggle.addEventListener('click', function() {
            sidebar.classList.toggle('open');
        });
    }

    // Close sidebar when clicking outside on mobile
    document.addEventListener('click', function(event) {
        if (window.innerWidth <= 768) {
            if (!sidebar.contains(event.target) && !mobileToggle.contains(event.target)) {
                sidebar.classList.remove('open');
            }
        }
    });

    // Show mobile toggle on small screens
    if (window.innerWidth <= 768) {
        mobileToggle.style.display = 'flex';
    }
    window.addEventListener('resize', function() {
        if (window.innerWidth <= 768) {
            mobileToggle.style.display = 'flex';
            sidebar.classList.remove('collapsed');
        } else {
            mobileToggle.style.display = 'none';
        }
    });

    // Highlight current page link
    document.querySelectorAll('.sidebar-link').forEach(link => {
        const href = link.getAttribute('href');
        if (href && href !== '#') {
            if (href.indexOf('index.php?page=') === 0) {
                const p = href.replace('index.php?page=', '');
                if (window.location.search.indexOf('page=' + p) >= 0) {
                    link.classList.add('active');
                }
            } else if (window.location.pathname.includes(href)) {
                link.classList.add('active');
            }
        }
    });
})();
</script>

<!-- Main Content wrapper -->
<div class="main-content" id="mainContent">
