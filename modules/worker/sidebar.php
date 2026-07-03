<?php
$role = $_SESSION['role'] ?? '';
$current_page = basename($_SERVER['PHP_SELF']);
$collapsed_class = '';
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
                <p class="text-gray-400 text-xs mt-1 logo-sub">Worker Portal</p>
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
            <a href="dashboard.php" class="sidebar-link <?php echo $current_page == 'dashboard.php' ? 'active' : ''; ?>">
                <i class="fas fa-chart-pie"></i> <span>Dashboard</span>
            </a>
            <a href="projects.php" class="sidebar-link <?php echo $current_page == 'projects.php' ? 'active' : ''; ?>">
                <i class="fas fa-building"></i> <span>My Projects</span>
            </a>
            <a href="tasks.php" class="sidebar-link <?php echo $current_page == 'tasks.php' ? 'active' : ''; ?>">
                <i class="fas fa-tasks"></i> <span>My Tasks</span>
            </a>

            <div class="sidebar-section">ATTENDANCE</div>
            <a href="attendance.php" class="sidebar-link <?php echo $current_page == 'attendance.php' ? 'active' : ''; ?>">
                <i class="fas fa-calendar-check"></i> <span>My Attendance</span>
            </a>
            <a href="salary.php" class="sidebar-link <?php echo $current_page == 'salary.php' ? 'active' : ''; ?>">
                <i class="fas fa-coins"></i> <span>My Salary</span>
            </a>

            <div class="sidebar-section">COMMUNICATION</div>
            <a href="messages.php" class="sidebar-link <?php echo $current_page == 'messages.php' ? 'active' : ''; ?>">
                <i class="fas fa-envelope"></i> <span>Messages</span>
            </a>
            <a href="notifications.php" class="sidebar-link <?php echo $current_page == 'notifications.php' ? 'active' : ''; ?>">
                <i class="fas fa-bell"></i> <span>Notifications</span>
            </a>

            <div class="sidebar-section">PROFILE</div>
            <a href="profile.php" class="sidebar-link <?php echo $current_page == 'profile.php' ? 'active' : ''; ?>">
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

    toggle.addEventListener('click', function() {
        sidebar.classList.toggle('collapsed');
        const collapsed = sidebar.classList.contains('collapsed');
        localStorage.setItem('sidebarCollapsed', collapsed);

        if (mainContent) {
            mainContent.classList.toggle('sidebar-collapsed', collapsed);
            mainContent.style.marginLeft = '';
        }
        if (collapsed) {
            root.style.setProperty('--sidebar-width', '280px');
            localStorage.removeItem('sidebarWidth');
        }
    });

    const mobileToggle = document.getElementById('mobileMenuToggle');
    if (mobileToggle) {
        mobileToggle.addEventListener('click', function() {
            sidebar.classList.toggle('open');
        });
    }

    document.addEventListener('click', function(event) {
        if (window.innerWidth <= 768) {
            if (!sidebar.contains(event.target) && !mobileToggle.contains(event.target)) {
                sidebar.classList.remove('open');
            }
        }
    });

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

    document.querySelectorAll('.sidebar-link').forEach(link => {
        const href = link.getAttribute('href');
        if (href && href !== '#' && window.location.pathname.includes(href)) {
            link.classList.add('active');
        }
    });
})();
</script>

<!-- Main Content wrapper -->
<div class="main-content" id="mainContent">
