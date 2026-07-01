<?php
// Get unread notifications count
$unread_count = 0;
if (isLoggedIn()) {
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$_SESSION['user_id']]);
    $unread_count = $stmt->fetch()['count'];
}
?>
<nav class="navbar">
    <div class="navbar-container">
        <div class="navbar-brand">
            <button class="sidebar-toggle" id="sidebarToggle">
                <i class="fas fa-bars"></i>
            </button>
            <a href="<?php echo SITE_URL; ?>admin/dashboard.php" class="brand-link">
                <i class="fas fa-hard-hat"></i>
                <span class="brand-text"><?php echo SITE_NAME; ?></span>
            </a>
        </div>
        
        <div class="navbar-menu" id="navbarMenu">
            <div class="navbar-nav">
                <div class="nav-item dropdown">
                    <button class="nav-link notification-btn" id="notificationBtn">
                        <i class="fas fa-bell"></i>
                        <span class="notification-badge" id="notificationBadge"><?php echo $unread_count; ?></span>
                    </button>
                    <div class="dropdown-menu notification-dropdown" id="notificationDropdown">
                        <div class="dropdown-header">
                            <h6>Notifications</h6>
                            <button class="mark-all-read">Mark all read</button>
                        </div>
                        <div class="dropdown-divider"></div>
                        <div class="notification-list" id="notificationList">
                            <div class="text-center p-3">Loading...</div>
                        </div>
                    </div>
                </div>
                
                <div class="nav-item dropdown">
                    <button class="nav-link user-dropdown-btn">
                        <img src="<?php echo getUserAvatar(['name' => $_SESSION['user_name'] ?? 'User', 'avatar' => $_SESSION['user_avatar'] ?? null]); ?>" 
                             alt="Avatar" class="user-avatar-sm">
                        <span class="user-name"><?php echo $_SESSION['user_name'] ?? 'User'; ?></span>
                        <i class="fas fa-chevron-down"></i>
                    </button>
                    <div class="dropdown-menu user-dropdown">
                        <a href="<?php echo SITE_URL; ?>admin/profile.php" class="dropdown-item">
                            <i class="fas fa-user"></i> My Profile
                        </a>
                        <div class="dropdown-divider"></div>
                        <a href="<?php echo SITE_URL; ?>auth/logout.php" class="dropdown-item text-danger">
                            <i class="fas fa-sign-out-alt"></i> Logout
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</nav>