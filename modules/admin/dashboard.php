<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';

$admin_roles = ['admin', 'owner', 'ceo', 'vice_ceo', 'comptable'];
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], $admin_roles)) {
    header("Location: ../../auth/login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

// Handle inline deletes
if (isset($_GET['delete_project']) && is_numeric($_GET['delete_project'])) {
    $stmt = $db->prepare("DELETE FROM projects WHERE id = ?");
    $stmt->execute([$_GET['delete_project']]);
    header("Location: dashboard.php");
    exit;
}
if (isset($_GET['delete_service']) && is_numeric($_GET['delete_service'])) {
    $stmt = $db->prepare("DELETE FROM services WHERE id = ?");
    $stmt->execute([$_GET['delete_service']]);
    header("Location: dashboard.php");
    exit;
}

// Get all statistics
try {
    // Projects
    $total_projects = $db->query("SELECT COUNT(*) FROM projects")->fetchColumn();
    $ongoing_projects = $db->query("SELECT COUNT(*) FROM projects WHERE status = 'ongoing'")->fetchColumn();
    $completed_projects = $db->query("SELECT COUNT(*) FROM projects WHERE status = 'completed'")->fetchColumn();
    
    // Users
    $total_workers = $db->query("SELECT COUNT(*) FROM users WHERE role = 'worker' AND status = 'active'")->fetchColumn();
    $total_managers = $db->query("SELECT COUNT(*) FROM users WHERE role = 'manager' AND status = 'active'")->fetchColumn();
    $total_supervisors = $db->query("SELECT COUNT(*) FROM users WHERE role = 'supervisor' AND status = 'active'")->fetchColumn();
    $total_admins = $db->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'")->fetchColumn();
    $total_users = $db->query("SELECT COUNT(*) FROM users WHERE status = 'active'")->fetchColumn();
    
    // Budget
    $total_budget = $db->query("SELECT COALESCE(SUM(budget), 0) FROM projects")->fetchColumn();
    
    // Tasks
    $task_stats = $db->query("SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status='in_progress' THEN 1 ELSE 0 END) as in_progress,
        SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) as completed 
        FROM tasks")->fetch(PDO::FETCH_ASSOC);
    
    // Monthly projects for chart
    $monthly_projects = $db->query("SELECT 
        DATE_FORMAT(created_at, '%M') as month,
        COUNT(*) as count 
        FROM projects 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
        GROUP BY MONTH(created_at) 
        ORDER BY created_at ASC")->fetchAll(PDO::FETCH_ASSOC);
    
    // Recent users
    $recent_users = $db->query("SELECT * FROM users ORDER BY created_at DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
    
    // Role distribution for chart
    $role_stats = $db->query("SELECT role, COUNT(*) as count FROM users WHERE status = 'active' GROUP BY role")->fetchAll(PDO::FETCH_ASSOC);
    
    // Unread notifications count
    $unread_notifications = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $unread_notifications->execute([$_SESSION['user_id']]);
    $unread_notifications_count = $unread_notifications->fetchColumn();
    
    // Unread messages count
    $unread_messages = $db->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND is_read = 0 AND is_deleted_receiver = 0");
    $unread_messages->execute([$_SESSION['user_id']]);
    $unread_messages_count = $unread_messages->fetchColumn();
    
} catch (PDOException $e) {
    $total_projects = $ongoing_projects = $completed_projects = $total_workers = $total_managers = $total_supervisors = $total_admins = $total_users = $total_budget = 0;
    $task_stats = ['pending' => 0, 'in_progress' => 0, 'completed' => 0];
    $monthly_projects = [];
    $recent_users = [];
    $role_stats = [];
    $unread_notifications_count = 0;
    $unread_messages_count = 0;
}

include '../../includes/header.php';
include '../../includes/sidebar.php';
?>

<!-- Top Bar -->
<div class="top-bar bg-white border-b border-gray-200 px-5 py-3 flex justify-between items-center sticky top-0 z-10">
    <h1 class="text-lg font-semibold text-gray-800">Admin Dashboard</h1>
    <div class="flex items-center space-x-4">
        <a href="messages.php" class="relative text-gray-400 hover:text-gray-600 transition">
            <i class="fas fa-envelope text-lg"></i>
            <?php if($unread_messages_count > 0): ?>
            <span class="absolute -top-2 -right-2 bg-red-500 text-white text-xs font-bold min-w-[18px] h-[18px] flex items-center justify-center rounded-full px-1 shadow" style="font-size: 10px;"><?php echo $unread_messages_count > 99 ? '99+' : $unread_messages_count; ?></span>
            <?php endif; ?>
        </a>
        <a href="notifications.php" class="relative text-gray-400 hover:text-gray-600 transition">
            <i class="fas fa-bell text-lg"></i>
            <?php if($unread_notifications_count > 0): ?>
            <span class="absolute -top-2 -right-2 bg-red-500 text-white text-xs font-bold min-w-[18px] h-[18px] flex items-center justify-center rounded-full px-1 shadow" style="font-size: 10px;"><?php echo $unread_notifications_count > 99 ? '99+' : $unread_notifications_count; ?></span>
            <?php endif; ?>
        </a>
        <div class="flex items-center space-x-2">
            <div class="w-8 h-8 bg-gray-200 rounded-full flex items-center justify-center">
                <i class="fas fa-user text-gray-500 text-sm"></i>
            </div>
            <span class="text-sm text-gray-700 hidden sm:block"><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
        </div>
    </div>
</div>

<!-- Main Content -->
<div class="p-5">
    <!-- Welcome Section -->
    <div class="bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] rounded-2xl p-6 mb-6 text-white shadow-lg shadow-[#0f2b4a]/10">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center">
            <div>
                <h1 class="text-xl font-semibold mb-1">Welcome back, <?php echo htmlspecialchars($_SESSION['full_name']); ?>!</h1>
                <p class="text-blue-200 text-sm">Here's what's happening with your construction projects today.</p>
            </div>
            <div class="mt-3 sm:mt-0">
                <span class="text-blue-200 text-sm bg-white/10 px-3 py-1.5 rounded-full"><i class="far fa-calendar-alt mr-1"></i> <?php echo date('l, F j, Y'); ?></span>
            </div>
        </div>
    </div>

    <!-- Company Info -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="stat-card p-4"><p class="text-gray-400 text-xs uppercase">Company</p><p class="font-semibold text-gray-800 text-sm mt-1">Sure Engineering Group Ltd</p></div>
        <div class="stat-card p-4"><p class="text-gray-400 text-xs uppercase">Owner</p><p class="font-semibold text-gray-800 text-sm mt-1">Shyaka Valens</p></div>
        <div class="stat-card p-4"><p class="text-gray-400 text-xs uppercase">Phone</p><p class="font-semibold text-gray-800 text-sm mt-1">0788 498 305</p></div>
        <div class="stat-card p-4"><p class="text-gray-400 text-xs uppercase">Location</p><p class="font-semibold text-gray-800 text-sm mt-1">Kigali - Rwanda</p></div>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="stat-card p-5">
            <div class="flex justify-between items-start">
                <div><p class="text-gray-400 text-xs uppercase">Total Projects</p><p class="text-2xl font-bold text-gray-800 mt-1" id="totalProjects"><?php echo $total_projects; ?></p></div>
                <i class="fas fa-building text-gray-300 text-xl"></i>
            </div>
            <div class="flex gap-3 mt-3 text-xs"><span class="text-gray-500">Ongoing: <?php echo $ongoing_projects; ?></span><span class="text-gray-500">Completed: <?php echo $completed_projects; ?></span></div>
        </div>
        <div class="stat-card p-5">
            <div class="flex justify-between items-start">
                <div><p class="text-gray-400 text-xs uppercase">Total Workers</p><p class="text-2xl font-bold text-gray-800 mt-1"><?php echo $total_workers; ?></p></div>
                <i class="fas fa-users text-gray-300 text-xl"></i>
            </div>
            <div class="flex gap-3 mt-3 text-xs"><span class="text-gray-500">Managers: <?php echo $total_managers; ?></span><span class="text-gray-500">Supervisors: <?php echo $total_supervisors; ?></span></div>
        </div>
        <div class="stat-card p-5">
            <div class="flex justify-between items-start">
                <div><p class="text-gray-400 text-xs uppercase">Total Budget</p><p class="text-2xl font-bold text-gray-800 mt-1"><?php echo number_format($total_budget); ?> RWF</p></div>
                <i class="fas fa-chart-line text-gray-300 text-xl"></i>
            </div>
            <div class="mt-3"><div class="w-full bg-gray-200 rounded-full h-1.5"><div class="bg-gray-600 rounded-full h-1.5" style="width: 65%"></div></div><p class="text-xs text-gray-400 mt-1">Utilization: 65%</p></div>
        </div>
        <div class="stat-card p-5">
            <div class="flex justify-between items-start">
                <div><p class="text-gray-400 text-xs uppercase">Total Users</p><p class="text-2xl font-bold text-gray-800 mt-1"><?php echo $total_users; ?></p></div>
                <i class="fas fa-user-circle text-gray-300 text-xl"></i>
            </div>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
        <!-- Monthly Projects Chart -->
        <div class="stat-card p-5">
            <h3 class="font-semibold text-gray-800 mb-4">Monthly Projects</h3>
            <canvas id="monthlyChart" height="200"></canvas>
        </div>
        
        <!-- Task Status Chart -->
        <div class="stat-card p-5">
            <h3 class="font-semibold text-gray-800 mb-4">Task Status</h3>
            <canvas id="taskChart" height="200"></canvas>
        </div>
    </div>

    <!-- Second Charts Row -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
        <!-- Project Status Chart -->
        <div class="stat-card p-5">
            <h3 class="font-semibold text-gray-800 mb-4">Project Status</h3>
            <canvas id="projectChart" height="200"></canvas>
        </div>
        
        <!-- User Role Distribution Chart -->
        <div class="stat-card p-5">
            <h3 class="font-semibold text-gray-800 mb-4">User Role Distribution</h3>
            <canvas id="roleChart" height="200"></canvas>
        </div>
    </div>

    <!-- Recent Users Table -->
    <div class="stat-card overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100"><h3 class="font-semibold text-gray-800">Recent Users</h3></div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="border-b border-gray-100"><th class="text-left px-5 py-3 text-gray-500 font-medium text-xs">User</th><th class="text-left px-5 py-3 text-gray-500 font-medium text-xs hide-mobile">Email</th><th class="text-left px-5 py-3 text-gray-500 font-medium text-xs">Role</th><th class="text-left px-5 py-3 text-gray-500 font-medium text-xs hide-mobile">Joined</th></tr></thead>
                <tbody>
                    <?php foreach($recent_users as $user): ?>
                    <tr class="border-b border-gray-50 hover:bg-gray-50">
                        <td class="px-5 py-3"><div class="flex items-center space-x-2"><div class="w-7 h-7 bg-gray-100 rounded-full flex items-center justify-center"><i class="fas fa-user text-gray-400 text-xs"></i></div><span class="font-medium text-gray-800 text-sm"><?php echo htmlspecialchars($user['full_name']); ?></span></div></td>
                        <td class="px-5 py-3 text-gray-500 text-xs hide-mobile"><?php echo htmlspecialchars($user['email']); ?></td>
                        <td class="px-5 py-3"><span class="px-2 py-1 text-xs rounded-full bg-gray-100 text-gray-700"><?php
                            $role_labels = ['admin'=>'Admin','manager'=>'Manager','supervisor'=>'Supervisor','worker'=>'Worker','owner'=>'Owner','ceo'=>'CEO','vice_ceo'=>'Vice CEO','comptable'=>'Comptable'];
                            echo $role_labels[$user['role']] ?? ucfirst($user['role']);
                        ?></span></td>
                        <td class="px-5 py-3 text-gray-400 text-xs hide-mobile"><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Recent Projects Table -->
    <div class="stat-card overflow-hidden mt-6">
        <div class="px-5 py-3 border-b border-gray-100 flex justify-between items-center">
            <h3 class="font-semibold text-gray-800">Recent Projects</h3>
            <a href="manage_projects.php" class="text-xs text-[#0f2b4a] hover:underline">Manage All</a>
        </div>
        <div class="overflow-x-auto">
            <?php
            $recent_projects_dash = $db->query("SELECT p.*, u.full_name as manager_name FROM projects p LEFT JOIN users u ON p.manager_id = u.id ORDER BY p.created_at DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
            ?>
            <table class="w-full text-sm">
                <thead><tr class="border-b border-gray-100"><th class="text-left px-5 py-3 text-gray-500 font-medium text-xs">Project</th><th class="text-left px-5 py-3 text-gray-500 font-medium text-xs">Status</th><th class="text-left px-5 py-3 text-gray-500 font-medium text-xs hide-mobile">Manager</th><th class="text-center px-5 py-3 text-gray-500 font-medium text-xs">Actions</th></tr></thead>
                <tbody>
                    <?php foreach($recent_projects_dash as $rp): ?>
                    <tr class="border-b border-gray-50 hover:bg-gray-50">
                        <td class="px-5 py-3"><span class="font-medium text-gray-800 text-sm"><?php echo htmlspecialchars($rp['project_name']); ?></span></td>
                        <td class="px-5 py-3"><span class="px-2 py-1 text-xs rounded-full <?php echo $rp['status'] == 'ongoing' ? 'bg-green-100 text-green-700' : ($rp['status'] == 'completed' ? 'bg-purple-100 text-purple-700' : 'bg-yellow-100 text-yellow-700'); ?>"><?php echo ucfirst($rp['status']); ?></span></td>
                        <td class="px-5 py-3 text-gray-500 text-xs hide-mobile"><?php echo htmlspecialchars($rp['manager_name'] ?? 'Unassigned'); ?></td>
                        <td class="px-5 py-3 text-center">
                            <div class="flex items-center justify-center gap-2">
                                <a href="manage_projects.php?edit=<?php echo $rp['id']; ?>" class="text-blue-600 hover:text-blue-800 text-xs" title="Edit"><i class="fas fa-edit"></i></a>
                                <a href="?delete_project=<?php echo $rp['id']; ?>" onclick="return confirm('Delete this project?')" class="text-red-500 hover:text-red-700 text-xs" title="Delete"><i class="fas fa-trash-alt"></i></a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Recent Services Table -->
    <div class="stat-card overflow-hidden mt-6">
        <div class="px-5 py-3 border-b border-gray-100 flex justify-between items-center">
            <h3 class="font-semibold text-gray-800">Services</h3>
            <a href="manage_services.php" class="text-xs text-[#0f2b4a] hover:underline">Manage All</a>
        </div>
        <div class="overflow-x-auto">
            <?php $recent_services = $db->query("SELECT * FROM services ORDER BY sort_order ASC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC); ?>
            <table class="w-full text-sm">
                <thead><tr class="border-b border-gray-100"><th class="text-left px-5 py-3 text-gray-500 font-medium text-xs">Service</th><th class="text-left px-5 py-3 text-gray-500 font-medium text-xs">Status</th><th class="text-center px-5 py-3 text-gray-500 font-medium text-xs">Actions</th></tr></thead>
                <tbody>
                    <?php foreach($recent_services as $rs): ?>
                    <tr class="border-b border-gray-50 hover:bg-gray-50">
                        <td class="px-5 py-3"><span class="font-medium text-gray-800 text-sm"><?php echo htmlspecialchars($rs['title']); ?></span></td>
                        <td class="px-5 py-3"><span class="px-2 py-1 text-xs rounded-full <?php echo $rs['is_active'] ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500'; ?>"><?php echo $rs['is_active'] ? 'Active' : 'Hidden'; ?></span></td>
                        <td class="px-5 py-3 text-center">
                            <div class="flex items-center justify-center gap-2">
                                <a href="manage_services.php?edit=<?php echo $rs['id']; ?>" class="text-blue-600 hover:text-blue-800 text-xs" title="Edit"><i class="fas fa-edit"></i></a>
                                <a href="?delete_service=<?php echo $rs['id']; ?>" onclick="return confirm('Delete this service?')" class="text-red-500 hover:text-red-700 text-xs" title="Delete"><i class="fas fa-trash-alt"></i></a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mt-6">
        <a href="manage_projects.php" class="btn-primary text-white text-center py-2.5 rounded-xl text-sm font-medium shadow-md"><i class="fas fa-plus-circle mr-2"></i> New Project</a>
        <a href="manage_services.php" class="btn-primary text-white text-center py-2.5 rounded-xl text-sm font-medium shadow-md"><i class="fas fa-plus-circle mr-2"></i> New Service</a>
        <a href="manage_workers.php" class="btn-primary text-white text-center py-2.5 rounded-xl text-sm font-medium shadow-md"><i class="fas fa-user-plus mr-2"></i> Add Worker</a>
        <a href="manage_users.php" class="border border-gray-200 text-gray-600 text-center py-2.5 rounded-xl text-sm font-medium hover:bg-gray-50 hover:border-gray-300 transition"><i class="fas fa-user-shield mr-2"></i> Manage Users</a>
    </div>
</div>

<script>
// Monthly Projects Chart
const monthlyCtx = document.getElementById('monthlyChart').getContext('2d');
new Chart(monthlyCtx, {
    type: 'line',
    data: {
        labels: [<?php foreach($monthly_projects as $m) echo "'" . $m['month'] . "',"; ?>],
        datasets: [{
            label: 'Projects Created',
            data: [<?php foreach($monthly_projects as $m) echo $m['count'] . ","; ?>],
            borderColor: '#0f2b4a',
            backgroundColor: 'rgba(15, 43, 74, 0.06)',
            tension: 0.4,
            fill: true,
            pointBackgroundColor: '#0f2b4a',
            pointRadius: 4,
            pointHoverRadius: 6
        }]
    },
    options: { responsive: true, maintainAspectRatio: true, plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } } } }
});

// Task Status Chart
const taskCtx = document.getElementById('taskChart').getContext('2d');
new Chart(taskCtx, {
    type: 'doughnut',
    data: { labels: ['Pending', 'In Progress', 'Completed'], datasets: [{ data: [<?php echo $task_stats['pending']; ?>, <?php echo $task_stats['in_progress']; ?>, <?php echo $task_stats['completed']; ?>], backgroundColor: ['#f0f2f5', '#94a3b8', '#0f2b4a'], borderWidth: 0 }] },
    options: { responsive: true, maintainAspectRatio: true, plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } } } }
});

// Project Status Chart
const projectCtx = document.getElementById('projectChart').getContext('2d');
new Chart(projectCtx, {
    type: 'bar',
    data: { labels: ['Ongoing', 'Completed', 'Planning'], datasets: [{ label: 'Projects', data: [<?php echo $ongoing_projects; ?>, <?php echo $completed_projects; ?>, <?php echo $total_projects - $ongoing_projects - $completed_projects; ?>], backgroundColor: ['#0f2b4a', '#94a3b8', '#e2e8f0'], borderRadius: 8 }] },
    options: { responsive: true, maintainAspectRatio: true, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }, plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } } } }
});

// User Role Distribution Chart
const roleCtx = document.getElementById('roleChart').getContext('2d');
new Chart(roleCtx, {
    type: 'doughnut',
    data: { labels: ['Admins', 'Managers', 'Supervisors', 'Workers'], datasets: [{ data: [<?php echo $total_admins; ?>, <?php echo $total_managers; ?>, <?php echo $total_supervisors; ?>, <?php echo $total_workers; ?>], backgroundColor: ['#0f2b4a', '#475569', '#94a3b8', '#cbd5e1'], borderWidth: 0 }] },
    options: { responsive: true, maintainAspectRatio: true, plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } } } }
});
</script>

<?php include '../../includes/footer.php'; ?>