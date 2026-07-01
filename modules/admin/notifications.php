<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../../auth/login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

$user_id = $_SESSION['user_id'];
$error = '';
$success = '';

// Mark single notification as read via AJAX
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    if (isset($_POST['mark_read']) && isset($_POST['notification_id'])) {
        $notification_id = intval($_POST['notification_id']);
        $stmt = $db->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
        if ($stmt->execute([$notification_id, $user_id])) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false]);
        }
        exit;
    }
    
    // Get unread count
    if (isset($_GET['get_unread_count'])) {
        $stmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
        $stmt->execute([$user_id]);
        $count = $stmt->fetchColumn();
        echo json_encode(['unread_count' => $count]);
        exit;
    }
}

// Mark all as read
if (isset($_GET['mark_all_read'])) {
    $stmt = $db->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $success = "All notifications marked as read";
}

// Delete notification
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $notif_id = $_GET['delete'];
    $stmt = $db->prepare("DELETE FROM notifications WHERE id = ? AND user_id = ?");
    if ($stmt->execute([$notif_id, $user_id])) {
        $success = "Notification deleted";
    }
    header("Location: notifications.php");
    exit();
}

// Clear all notifications
if (isset($_GET['clear_all'])) {
    $stmt = $db->prepare("DELETE FROM notifications WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $success = "All notifications cleared";
    header("Location: notifications.php");
    exit();
}

// Get filter
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Build query
$query = "SELECT * FROM notifications WHERE user_id = ?";
$params = [$user_id];

if ($filter == 'unread') {
    $query .= " AND is_read = 0";
} elseif ($filter == 'read') {
    $query .= " AND is_read = 1";
} elseif (in_array($filter, ['message', 'attendance', 'project', 'task', 'material'])) {
    $query .= " AND type = ?";
    $params[] = $filter;
}

if (!empty($search)) {
    $query .= " AND (title LIKE ? OR message LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
}

$query .= " ORDER BY created_at DESC";

$stmt = $db->prepare($query);
$stmt->execute($params);
$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$stats_stmt = $db->prepare("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN is_read = 0 THEN 1 ELSE 0 END) as unread,
        SUM(CASE WHEN type = 'message' THEN 1 ELSE 0 END) as messages,
        SUM(CASE WHEN type = 'attendance' THEN 1 ELSE 0 END) as attendance,
        SUM(CASE WHEN type = 'project' THEN 1 ELSE 0 END) as projects,
        SUM(CASE WHEN type = 'task' THEN 1 ELSE 0 END) as tasks,
        SUM(CASE WHEN type = 'material' THEN 1 ELSE 0 END) as materials
    FROM notifications 
    WHERE user_id = ?
");
$stats_stmt->execute([$user_id]);
$stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);

$page_title = 'Notifications';
include '../../includes/header.php';
include '../../includes/sidebar.php';
?>

<style>
/* Notifications Page Styles */
.notifications-container {
    max-width: 900px;
    margin: 0 auto;
}

/* Header Stats */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.stat-card {
    background: white;
    border-radius: 16px;
    padding: 16px;
    text-align: center;
    border: 1px solid #e2e8f0;
    transition: all 0.2s;
    cursor: pointer;
}

.stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.05);
}

.stat-card.active {
    border-color: #0f2b4a;
    background: #f0f7ff;
}

.stat-icon {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 10px;
}

.stat-value {
    font-size: 24px;
    font-weight: 700;
    color: #1e293b;
}

.stat-label {
    font-size: 12px;
    color: #64748b;
    margin-top: 4px;
}

/* Filters Bar */
.filters-bar {
    background: white;
    border-radius: 12px;
    border: 1px solid #e2e8f0;
    padding: 12px 16px;
    margin-bottom: 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}

.filter-buttons {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.filter-btn {
    padding: 6px 14px;
    border-radius: 20px;
    background: #f1f5f9;
    color: #475569;
    text-decoration: none;
    font-size: 13px;
    transition: all 0.2s;
}

.filter-btn:hover {
    background: #e2e8f0;
}

.filter-btn.active {
    background: #0f2b4a;
    color: white;
}

.search-box {
    display: flex;
    gap: 8px;
}

.search-input {
    padding: 8px 12px;
    border: 1px solid #e2e8f0;
    border-radius: 20px;
    font-size: 13px;
    width: 200px;
}

.search-input:focus {
    outline: none;
    border-color: #0f2b4a;
}

/* Notifications List */
.notifications-list {
    background: white;
    border-radius: 16px;
    border: 1px solid #e2e8f0;
    overflow: hidden;
}

.notification-item {
    display: flex;
    align-items: flex-start;
    padding: 16px 20px;
    border-bottom: 1px solid #f1f5f9;
    transition: background 0.2s;
    cursor: pointer;
    text-decoration: none;
}

.notification-item:hover {
    background: #f8fafc;
}

.notification-item.unread {
    background: #f0f7ff;
}

.notification-item.unread:hover {
    background: #e6f0ff;
}

.notification-icon {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 16px;
    flex-shrink: 0;
}

.notification-icon i {
    font-size: 20px;
}

.notification-content {
    flex: 1;
    min-width: 0;
}

.notification-title {
    font-weight: 600;
    color: #1e293b;
    margin-bottom: 4px;
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.notification-message {
    color: #475569;
    font-size: 13px;
    margin-bottom: 6px;
    line-height: 1.4;
}

.notification-time {
    font-size: 11px;
    color: #94a3b8;
    display: flex;
    align-items: center;
    gap: 8px;
}

.unread-dot {
    width: 8px;
    height: 8px;
    background: #3b82f6;
    border-radius: 50%;
    display: inline-block;
}

.notification-actions {
    display: flex;
    gap: 8px;
    margin-left: 12px;
    flex-shrink: 0;
}

.notification-actions button {
    background: none;
    border: none;
    cursor: pointer;
    color: #94a3b8;
    padding: 4px;
    border-radius: 6px;
    transition: all 0.2s;
}

.notification-actions button:hover {
    background: #f1f5f9;
    color: #ef4444;
}

/* Icon Colors */
.icon-message { background: #dbeafe; color: #3b82f6; }
.icon-attendance { background: #d4edda; color: #10b981; }
.icon-project { background: #fef3c7; color: #f59e0b; }
.icon-task { background: #e0e7ff; color: #6366f1; }
.icon-material { background: #fed7aa; color: #ea580c; }
.icon-default { background: #f1f5f9; color: #64748b; }

/* Action Buttons */
.action-buttons {
    display: flex;
    gap: 12px;
    margin-bottom: 20px;
    justify-content: flex-end;
}

.btn-outline {
    padding: 8px 16px;
    border: 1px solid #e2e8f0;
    background: white;
    border-radius: 8px;
    cursor: pointer;
    font-size: 13px;
    transition: all 0.2s;
    color: #475569;
}

.btn-outline:hover {
    background: #f1f5f9;
}

/* Empty State */
.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #94a3b8;
}

.empty-state i {
    font-size: 64px;
    margin-bottom: 16px;
    opacity: 0.5;
}

.empty-state h3 {
    font-size: 18px;
    color: #64748b;
    margin-bottom: 8px;
}

/* Alert */
.alert {
    padding: 12px 16px;
    border-radius: 12px;
    margin-bottom: 20px;
}

.alert-success {
    background: #d4edda;
    color: #155724;
    border-left: 4px solid #28a745;
}

/* Responsive */
@media (max-width: 768px) {
    .stats-grid {
        grid-template-columns: repeat(4, 1fr);
        gap: 10px;
    }
    .stat-card {
        padding: 12px;
    }
    .stat-value {
        font-size: 18px;
    }
    .stat-label {
        font-size: 10px;
    }
    .notification-item {
        padding: 12px 16px;
    }
    .notification-icon {
        width: 40px;
        height: 40px;
        margin-right: 12px;
    }
    .notification-actions {
        flex-direction: column;
    }
}

@media (max-width: 640px) {
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
    .filters-bar {
        flex-direction: column;
        align-items: stretch;
    }
    .search-input {
        width: 100%;
    }
}
</style>

<div class="content">
    <div class="notifications-container">
        <div class="mb-4">
            <h1 class="text-2xl font-bold text-gray-800">
                <i class="fas fa-bell mr-2"></i> Notifications
            </h1>
            <p class="text-gray-500">Stay updated with your latest activities</p>
        </div>

        <?php if($success): ?>
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo $success; ?></div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card <?php echo $filter == 'all' ? 'active' : ''; ?>" onclick="window.location.href='?filter=all'">
                <div class="stat-icon icon-default" style="margin: 0 auto 10px;">
                    <i class="fas fa-bell"></i>
                </div>
                <div class="stat-value"><?php echo $stats['total']; ?></div>
                <div class="stat-label">Total</div>
            </div>
            <div class="stat-card <?php echo $filter == 'unread' ? 'active' : ''; ?>" onclick="window.location.href='?filter=unread'">
                <div class="stat-icon icon-message" style="margin: 0 auto 10px;">
                    <i class="fas fa-envelope"></i>
                </div>
                <div class="stat-value" style="color: #3b82f6;"><?php echo $stats['unread']; ?></div>
                <div class="stat-label">Unread</div>
            </div>
            <div class="stat-card <?php echo $filter == 'message' ? 'active' : ''; ?>" onclick="window.location.href='?filter=message'">
                <div class="stat-icon icon-message" style="margin: 0 auto 10px;">
                    <i class="fas fa-comment"></i>
                </div>
                <div class="stat-value"><?php echo $stats['messages']; ?></div>
                <div class="stat-label">Messages</div>
            </div>
            <div class="stat-card <?php echo $filter == 'project' ? 'active' : ''; ?>" onclick="window.location.href='?filter=project'">
                <div class="stat-icon icon-project" style="margin: 0 auto 10px;">
                    <i class="fas fa-building"></i>
                </div>
                <div class="stat-value"><?php echo $stats['projects']; ?></div>
                <div class="stat-label">Projects</div>
            </div>
            <div class="stat-card <?php echo $filter == 'task' ? 'active' : ''; ?>" onclick="window.location.href='?filter=task'">
                <div class="stat-icon icon-task" style="margin: 0 auto 10px;">
                    <i class="fas fa-tasks"></i>
                </div>
                <div class="stat-value"><?php echo $stats['tasks']; ?></div>
                <div class="stat-label">Tasks</div>
            </div>
            <div class="stat-card <?php echo $filter == 'attendance' ? 'active' : ''; ?>" onclick="window.location.href='?filter=attendance'">
                <div class="stat-icon icon-attendance" style="margin: 0 auto 10px;">
                    <i class="fas fa-calendar-check"></i>
                </div>
                <div class="stat-value"><?php echo $stats['attendance']; ?></div>
                <div class="stat-label">Attendance</div>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="action-buttons">
            <a href="?mark_all_read=1" class="btn-outline" onclick="return confirm('Mark all notifications as read?')">
                <i class="fas fa-check-double mr-1"></i> Mark all as read
            </a>
            <a href="?clear_all=1" class="btn-outline" onclick="return confirm('Clear all notifications? This action cannot be undone.')">
                <i class="fas fa-trash-alt mr-1"></i> Clear all
            </a>
        </div>

        <!-- Filters Bar -->
        <div class="filters-bar">
            <div class="filter-buttons">
                <a href="?filter=all" class="filter-btn <?php echo $filter == 'all' ? 'active' : ''; ?>">All</a>
                <a href="?filter=unread" class="filter-btn <?php echo $filter == 'unread' ? 'active' : ''; ?>">Unread</a>
                <a href="?filter=read" class="filter-btn <?php echo $filter == 'read' ? 'active' : ''; ?>">Read</a>
                <a href="?filter=message" class="filter-btn <?php echo $filter == 'message' ? 'active' : ''; ?>">Messages</a>
                <a href="?filter=project" class="filter-btn <?php echo $filter == 'project' ? 'active' : ''; ?>">Projects</a>
                <a href="?filter=task" class="filter-btn <?php echo $filter == 'task' ? 'active' : ''; ?>">Tasks</a>
                <a href="?filter=material" class="filter-btn <?php echo $filter == 'material' ? 'active' : ''; ?>">Materials</a>
            </div>
            <form method="GET" class="search-box">
                <input type="hidden" name="filter" value="<?php echo $filter; ?>">
                <input type="text" name="search" class="search-input" placeholder="Search notifications..." value="<?php echo htmlspecialchars($search); ?>">
                <button type="submit" style="background: none; border: none; cursor: pointer;">
                    <i class="fas fa-search text-gray-400"></i>
                </button>
            </form>
        </div>

        <!-- Notifications List -->
        <div class="notifications-list">
            <?php if(count($notifications) > 0): ?>
                <?php foreach($notifications as $notif): 
                    $icon_class = 'icon-default';
                    $icon = 'fa-bell';
                    
                    switch($notif['type']) {
                        case 'message':
                            $icon_class = 'icon-message';
                            $icon = 'fa-comment';
                            break;
                        case 'attendance':
                            $icon_class = 'icon-attendance';
                            $icon = 'fa-calendar-check';
                            break;
                        case 'project':
                            $icon_class = 'icon-project';
                            $icon = 'fa-building';
                            break;
                        case 'task':
                            $icon_class = 'icon-task';
                            $icon = 'fa-tasks';
                            break;
                        case 'material':
                            $icon_class = 'icon-material';
                            $icon = 'fa-boxes';
                            break;
                    }
                    
                    $time_ago = '';
                    $time_diff = time() - strtotime($notif['created_at']);
                    if ($time_diff < 60) {
                        $time_ago = 'Just now';
                    } elseif ($time_diff < 3600) {
                        $time_ago = floor($time_diff / 60) . ' minutes ago';
                    } elseif ($time_diff < 86400) {
                        $time_ago = floor($time_diff / 3600) . ' hours ago';
                    } elseif ($time_diff < 604800) {
                        $time_ago = floor($time_diff / 86400) . ' days ago';
                    } else {
                        $time_ago = date('M d, Y', strtotime($notif['created_at']));
                    }
                ?>
                <div class="notification-item <?php echo !$notif['is_read'] ? 'unread' : ''; ?>" 
                     data-id="<?php echo $notif['id']; ?>"
                     data-link="<?php echo $notif['link']; ?>">
                    <div class="notification-icon <?php echo $icon_class; ?>">
                        <i class="fas <?php echo $icon; ?>"></i>
                    </div>
                    <div class="notification-content">
                        <div class="notification-title">
                            <?php echo htmlspecialchars($notif['title']); ?>
                            <?php if(!$notif['is_read']): ?>
                                <span class="unread-dot"></span>
                            <?php endif; ?>
                        </div>
                        <div class="notification-message">
                            <?php echo htmlspecialchars($notif['message']); ?>
                        </div>
                        <div class="notification-time">
                            <i class="far fa-clock"></i> <?php echo $time_ago; ?>
                        </div>
                    </div>
                    <div class="notification-actions">
                        <?php if(!$notif['is_read']): ?>
                            <button onclick="markAsRead(<?php echo $notif['id']; ?>)" title="Mark as read">
                                <i class="fas fa-check"></i>
                            </button>
                        <?php endif; ?>
                        <a href="?delete=<?php echo $notif['id']; ?>" onclick="return confirm('Delete this notification?')" title="Delete">
                            <i class="fas fa-trash-alt"></i>
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-bell-slash"></i>
                    <h3>No notifications</h3>
                    <p>You're all caught up! Check back later for updates.</p>
                    <?php if($filter != 'all'): ?>
                        <a href="?filter=all" class="btn-outline" style="margin-top: 16px; display: inline-block;">View all notifications</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
// Mark notification as read via AJAX
async function markAsRead(notificationId) {
    try {
        const response = await fetch('notifications.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: `mark_read=1&notification_id=${notificationId}`
        });
        const data = await response.json();
        
        if (data.success) {
            // Update UI
            const notificationItem = document.querySelector(`.notification-item[data-id="${notificationId}"]`);
            if (notificationItem) {
                notificationItem.classList.remove('unread');
                const unreadDot = notificationItem.querySelector('.unread-dot');
                if (unreadDot) unreadDot.remove();
                
                // Update unread count in stats
                const unreadStat = document.querySelector('.stat-card:nth-child(2) .stat-value');
                if (unreadStat) {
                    let currentCount = parseInt(unreadStat.textContent);
                    if (currentCount > 0) {
                        unreadStat.textContent = currentCount - 1;
                    }
                }
            }
        }
    } catch (error) {
        console.error('Error marking notification as read:', error);
    }
}

// Click on notification to navigate + mark as read
document.querySelectorAll('.notification-item').forEach(item => {
    item.addEventListener('click', function(e) {
        if (e.target.closest('.notification-actions')) return;
        
        const link = this.dataset.link;
        const notificationId = this.dataset.id;
        
        // Mark as read via beacon (fires even if page unloads)
        if (this.classList.contains('unread')) {
            const formData = new FormData();
            formData.append('mark_read', '1');
            formData.append('notification_id', notificationId);
            navigator.sendBeacon('notifications.php', formData);
            this.classList.remove('unread');
            const dot = this.querySelector('.unread-dot');
            if (dot) dot.remove();
        }
        
        if (link) {
            window.location.href = link;
        }
    });
});

// Auto-refresh unread count periodically
function updateUnreadCount() {
    fetch('notifications.php?get_unread_count=1', {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(response => response.json())
    .then(data => {
        const unreadStat = document.querySelector('.stat-card:nth-child(2) .stat-value');
        if (unreadStat && data.unread_count !== undefined) {
            unreadStat.textContent = data.unread_count;
        }
        
        // Update navbar notification badge if exists
        const notifBadge = document.getElementById('notifBadge');
        if (notifBadge) {
            if (data.unread_count > 0) {
                notifBadge.textContent = data.unread_count;
                notifBadge.style.display = 'inline-block';
            } else {
                notifBadge.style.display = 'none';
            }
        }
    })
    .catch(error => console.error('Error updating unread count:', error));
}

// Update unread count every 30 seconds
setInterval(updateUnreadCount, 30000);
</script>

<?php include '../../includes/footer.php'; ?>