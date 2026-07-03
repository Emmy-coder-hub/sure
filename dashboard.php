<?php
// Start session only if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config/db.php';
redirectIfNotAuthorized(['admin', 'owner', 'ceo', 'vice_ceo', 'comptable']);

$database = new Database();
$db = $database->getConnection();

// Get all statistics
try {
    // Project statistics
    $query = "SELECT 
                COUNT(*) as total_projects,
                SUM(CASE WHEN status = 'ongoing' THEN 1 ELSE 0 END) as active_projects,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_projects,
                SUM(CASE WHEN status = 'planning' THEN 1 ELSE 0 END) as planning_projects,
                COALESCE(SUM(budget), 0) as total_budget
              FROM projects";
    $stmt = $db->query($query);
    $project_stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Worker statistics
    $query = "SELECT COUNT(*) as total_workers FROM users WHERE " . staffRoleFilter('') . " AND status = 'active'";
    $stmt = $db->query($query);
    $total_workers = $stmt->fetch(PDO::FETCH_ASSOC)['total_workers'];
    
    // Task statistics
    $query = "SELECT 
                COUNT(*) as total_tasks,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_tasks,
                SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_tasks
              FROM tasks";
    $stmt = $db->query($query);
    $task_stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Material statistics
    $query = "SELECT 
                COUNT(*) as total_materials,
                SUM(CASE WHEN status = 'low_stock' THEN 1 ELSE 0 END) as low_stock_items,
                SUM(quantity) as total_quantity,
                SUM(quantity * unit_price) as total_value
              FROM materials";
    $stmt = $db->query($query);
    $material_stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Expense statistics
    $query = "SELECT 
                COALESCE(SUM(amount), 0) as total_expenses,
                COALESCE(SUM(CASE WHEN MONTH(expense_date) = MONTH(CURRENT_DATE()) THEN amount ELSE 0 END), 0) as monthly_expenses
              FROM expenses WHERE status = 'approved'";
    $stmt = $db->query($query);
    $expense_stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Recent notifications
    $query = "SELECT * FROM notifications WHERE user_id = :user_id ORDER BY created_at DESC LIMIT 10";
    $stmt = $db->prepare($query);
    $stmt->bindParam(":user_id", $_SESSION['user_id']);
    $stmt->execute();
    $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Unread notifications count
    $query = "SELECT COUNT(*) as unread FROM notifications WHERE user_id = :user_id AND is_read = FALSE";
    $stmt = $db->prepare($query);
    $stmt->bindParam(":user_id", $_SESSION['user_id']);
    $stmt->execute();
    $unread_count = $stmt->fetch(PDO::FETCH_ASSOC)['unread'];
    
    // Recent projects
    $query = "SELECT p.*, u.full_name as manager_name 
              FROM projects p 
              LEFT JOIN users u ON p.manager_id = u.id 
              ORDER BY p.created_at DESC LIMIT 5";
    $recent_projects = $db->query($query)->fetchAll(PDO::FETCH_ASSOC);
    
    // Recent expenses
    $query = "SELECT e.*, p.project_name 
              FROM expenses e 
              LEFT JOIN projects p ON e.project_id = p.id 
              ORDER BY e.created_at DESC LIMIT 5";
    $recent_expenses = $db->query($query)->fetchAll(PDO::FETCH_ASSOC);
    
    // Low stock materials
    $query = "SELECT * FROM materials WHERE status = 'low_stock' OR quantity <= min_stock_level LIMIT 5";
    $low_stock_materials = $db->query($query)->fetchAll(PDO::FETCH_ASSOC);
    
    // Monthly data for chart
    $query = "SELECT 
                DATE_FORMAT(created_at, '%M') as month,
                COUNT(*) as projects_count
              FROM projects 
              WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
              GROUP BY MONTH(created_at)
              ORDER BY created_at ASC";
    $monthly_projects = $db->query($query)->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    error_log("Admin Dashboard error: " . $e->getMessage());
}

include 'includes/header.php';
include 'includes/sidebar.php';
?>

<div class="px-4 sm:px-6 lg:px-8 py-8 w-full">
    <!-- Welcome Section -->
    <div class="mb-8">
        <div class="bg-gradient-to-r from-blue-700 to-indigo-800 rounded-2xl shadow-lg overflow-hidden">
            <div class="px-6 py-8 sm:px-8">
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center">
                    <div>
                        <h4 class="text-xl sm:text-2xl font-bold text-white mb-2">
                            Welcome back, <?php echo htmlspecialchars($_SESSION['full_name']); ?>!
                        </h4>
                        <p class="text-blue-100 text-sm sm:text-base">
                            Here's what's happening with your construction management system today.
                        </p>
                    </div>
                    <div class="mt-3 sm:mt-0 flex gap-3">
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-semibold bg-white/20 text-white">
                            <i class="fas fa-calendar-alt mr-2"></i>
                            <?php echo date('l, F j, Y'); ?>
                        </span>
                        <?php if($unread_count > 0): ?>
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-semibold bg-red-500 text-white">
                            <i class="fas fa-bell mr-2"></i>
                            <?php echo $unread_count; ?> New
                        </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
        <!-- Total Projects Card -->
        <div class="bg-white rounded-xl shadow-md hover:shadow-xl transition-all duration-300 overflow-hidden border-l-4 border-blue-500">
            <div class="p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-blue-600 uppercase tracking-wide">Total Projects</p>
                        <p class="text-2xl font-bold text-gray-800 mt-2"><?php echo number_format($project_stats['total_projects'] ?? 0); ?></p>
                    </div>
                    <div class="bg-blue-100 rounded-full p-3">
                        <i class="fas fa-building text-blue-600 text-xl"></i>
                    </div>
                </div>
                <div class="mt-4 grid grid-cols-2 gap-2 text-center text-xs">
                    <span class="text-green-600"><i class="fas fa-play-circle"></i> Active: <?php echo $project_stats['active_projects'] ?? 0; ?></span>
                    <span class="text-purple-600"><i class="fas fa-check-circle"></i> Completed: <?php echo $project_stats['completed_projects'] ?? 0; ?></span>
                </div>
            </div>
        </div>

        <!-- Workers Card -->
        <div class="bg-white rounded-xl shadow-md hover:shadow-xl transition-all duration-300 overflow-hidden border-l-4 border-green-500">
            <div class="p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-green-600 uppercase tracking-wide">Total Workers</p>
                        <p class="text-2xl font-bold text-gray-800 mt-2"><?php echo number_format($total_workers ?? 0); ?></p>
                    </div>
                    <div class="bg-green-100 rounded-full p-3">
                        <i class="fas fa-users text-green-600 text-xl"></i>
                    </div>
                </div>
                <div class="mt-4">
                    <div class="w-full bg-gray-200 rounded-full h-2">
                        <div class="bg-green-600 rounded-full h-2" style="width: 75%"></div>
                    </div>
                    <p class="text-xs text-gray-500 mt-2">Active workforce</p>
                </div>
            </div>
        </div>

        <!-- Budget Card -->
        <div class="bg-white rounded-xl shadow-md hover:shadow-xl transition-all duration-300 overflow-hidden border-l-4 border-purple-500">
            <div class="p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-purple-600 uppercase tracking-wide">Total Budget</p>
                        <p class="text-2xl font-bold text-gray-800 mt-2"><?php echo number_format($project_stats['total_budget'] ?? 0); ?> RWF</p>
                    </div>
                    <div class="bg-purple-100 rounded-full p-3">
                        <i class="fas fa-chart-line text-purple-600 text-xl"></i>
                    </div>
                </div>
                <div class="mt-4 flex justify-between text-xs">
                    <span class="text-red-600">Expenses: <?php echo number_format($expense_stats['total_expenses'] ?? 0); ?> RWF</span>
                    <span class="text-green-600">Remaining: <?php echo number_format(($project_stats['total_budget'] ?? 0) - ($expense_stats['total_expenses'] ?? 0)); ?> RWF</span>
                </div>
            </div>
        </div>

        <!-- Tasks Card -->
        <div class="bg-white rounded-xl shadow-md hover:shadow-xl transition-all duration-300 overflow-hidden border-l-4 border-yellow-500">
            <div class="p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-yellow-600 uppercase tracking-wide">Pending Tasks</p>
                        <p class="text-2xl font-bold text-gray-800 mt-2"><?php echo number_format($task_stats['pending_tasks'] ?? 0); ?></p>
                    </div>
                    <div class="bg-yellow-100 rounded-full p-3">
                        <i class="fas fa-tasks text-yellow-600 text-xl"></i>
                    </div>
                </div>
                <div class="mt-4 flex justify-between text-xs">
                    <span class="text-blue-600"><i class="fas fa-spinner"></i> Progress: <?php echo $task_stats['in_progress'] ?? 0; ?></span>
                    <span class="text-green-600"><i class="fas fa-check"></i> Done: <?php echo $task_stats['completed_tasks'] ?? 0; ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Second Row Statistics -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6 mb-8">
        <!-- Materials Card -->
        <div class="bg-white rounded-xl shadow-md overflow-hidden">
            <div class="bg-gradient-to-r from-orange-600 to-red-600 px-6 py-4">
                <h5 class="text-white font-semibold text-lg">Materials Inventory</h5>
            </div>
            <div class="p-6">
                <div class="grid grid-cols-2 gap-4 text-center">
                    <div>
                        <p class="text-2xl font-bold text-gray-800"><?php echo number_format($material_stats['total_materials'] ?? 0); ?></p>
                        <p class="text-xs text-gray-500">Material Types</p>
                    </div>
                    <div>
                        <p class="text-2xl font-bold text-red-600"><?php echo number_format($material_stats['low_stock_items'] ?? 0); ?></p>
                        <p class="text-xs text-gray-500">Low Stock Items</p>
                    </div>
                </div>
                <div class="mt-4">
                    <div class="w-full bg-gray-200 rounded-full h-2">
                        <?php $stock_percentage = ($material_stats['total_materials'] ?? 1) > 0 ? round((($material_stats['total_materials'] - $material_stats['low_stock_items']) / $material_stats['total_materials']) * 100) : 0; ?>
                        <div class="bg-green-600 rounded-full h-2" style="width: <?php echo $stock_percentage; ?>%"></div>
                    </div>
                    <p class="text-xs text-gray-500 mt-2 text-center"><?php echo $stock_percentage; ?>% Stock Healthy</p>
                </div>
            </div>
        </div>

        <!-- Expenses Card -->
        <div class="bg-white rounded-xl shadow-md overflow-hidden">
            <div class="bg-gradient-to-r from-teal-600 to-cyan-600 px-6 py-4">
                <h5 class="text-white font-semibold text-lg">Expenses Overview</h5>
            </div>
            <div class="p-6">
                <div class="text-center">
                    <p class="text-3xl font-bold text-gray-800"><?php echo number_format($expense_stats['total_expenses'] ?? 0); ?> RWF</p>
                    <p class="text-xs text-gray-500 mt-1">Total Expenses</p>
                </div>
                <div class="mt-4">
                    <div class="flex justify-between text-xs mb-1">
                        <span>This Month</span>
                        <span><?php echo number_format($expense_stats['monthly_expenses'] ?? 0); ?> RWF</span>
                    </div>
                    <div class="w-full bg-gray-200 rounded-full h-2">
                        <?php $monthly_percentage = ($project_stats['total_budget'] ?? 1) > 0 ? round((($expense_stats['monthly_expenses'] ?? 0) / ($project_stats['total_budget'] ?? 1)) * 100) : 0; ?>
                        <div class="bg-orange-600 rounded-full h-2" style="width: <?php echo min($monthly_percentage, 100); ?>%"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions Card -->
        <div class="bg-white rounded-xl shadow-md overflow-hidden">
            <div class="bg-gradient-to-r from-indigo-600 to-purple-600 px-6 py-4">
                <h5 class="text-white font-semibold text-lg">Quick Actions</h5>
            </div>
            <div class="p-6">
                <div class="grid grid-cols-2 gap-3">
                    <a href="manage_projects.php?action=create" class="text-center p-2 bg-blue-50 rounded-lg hover:bg-blue-100 transition">
                        <i class="fas fa-plus-circle text-blue-600 text-xl mb-1 block"></i>
                        <span class="text-xs text-gray-700">Add Project</span>
                    </a>
                    <a href="manage_users.php?action=create" class="text-center p-2 bg-green-50 rounded-lg hover:bg-green-100 transition">
                        <i class="fas fa-user-plus text-green-600 text-xl mb-1 block"></i>
                        <span class="text-xs text-gray-700">Add User</span>
                    </a>
                    <a href="materials.php?action=add" class="text-center p-2 bg-orange-50 rounded-lg hover:bg-orange-100 transition">
                        <i class="fas fa-boxes text-orange-600 text-xl mb-1 block"></i>
                        <span class="text-xs text-gray-700">Add Material</span>
                    </a>
                    <a href="expenses.php?action=add" class="text-center p-2 bg-purple-50 rounded-lg hover:bg-purple-100 transition">
                        <i class="fas fa-receipt text-purple-600 text-xl mb-1 block"></i>
                        <span class="text-xs text-gray-700">Add Expense</span>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
        <!-- Monthly Projects Chart -->
        <div class="bg-white rounded-xl shadow-md overflow-hidden">
            <div class="bg-gradient-to-r from-gray-800 to-gray-900 px-6 py-4">
                <h5 class="text-white font-semibold text-lg">Monthly Projects</h5>
            </div>
            <div class="p-6">
                <canvas id="projectsChart" height="250"></canvas>
            </div>
        </div>

        <!-- Task Status Chart -->
        <div class="bg-white rounded-xl shadow-md overflow-hidden">
            <div class="bg-gradient-to-r from-gray-800 to-gray-900 px-6 py-4">
                <h5 class="text-white font-semibold text-lg">Task Status Distribution</h5>
            </div>
            <div class="p-6">
                <canvas id="tasksChart" height="250"></canvas>
            </div>
        </div>
    </div>

    <!-- Low Stock Alert -->
    <?php if(count($low_stock_materials) > 0): ?>
    <div class="bg-red-50 border-l-4 border-red-500 rounded-lg p-4 mb-8">
        <div class="flex items-center">
            <div class="flex-shrink-0">
                <i class="fas fa-exclamation-triangle text-red-500 text-xl"></i>
            </div>
            <div class="ml-3">
                <h3 class="text-sm font-medium text-red-800">Low Stock Alert</h3>
                <div class="mt-1 text-sm text-red-700">
                    <p>The following materials are running low:</p>
                    <ul class="list-disc list-inside mt-1">
                        <?php foreach($low_stock_materials as $material): ?>
                        <li><?php echo htmlspecialchars($material['material_name']); ?> - Only <?php echo $material['quantity']; ?> <?php echo $material['unit']; ?> left (Min: <?php echo $material['min_stock_level']; ?>)</li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Recent Projects & Expenses -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
        <!-- Recent Projects -->
        <div class="bg-white rounded-xl shadow-md overflow-hidden">
            <div class="bg-gradient-to-r from-blue-600 to-indigo-600 px-6 py-4">
                <h5 class="text-white font-semibold text-lg">Recent Projects</h5>
            </div>
            <div class="p-6">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr><th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Project</th><th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Manager</th><th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th><th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Budget</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach($recent_projects as $project): ?>
                            <tr class="hover:bg-gray-50"><td class="px-4 py-3 text-sm text-gray-900"><?php echo htmlspecialchars($project['project_name']); ?></td><td class="px-4 py-3 text-sm text-gray-600"><?php echo htmlspecialchars($project['manager_name'] ?? 'Unassigned'); ?></td><td class="px-4 py-3"><span class="px-2 py-1 text-xs rounded-full <?php echo $project['status'] == 'ongoing' ? 'bg-green-100 text-green-800' : ($project['status'] == 'completed' ? 'bg-purple-100 text-purple-800' : 'bg-yellow-100 text-yellow-800'); ?>"><?php echo ucfirst($project['status']); ?></span></td><td class="px-4 py-3 text-sm text-gray-600"><?php echo number_format($project['budget'] ?? 0); ?> RWF</td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Recent Expenses -->
        <div class="bg-white rounded-xl shadow-md overflow-hidden">
            <div class="bg-gradient-to-r from-teal-600 to-cyan-600 px-6 py-4">
                <h5 class="text-white font-semibold text-lg">Recent Expenses</h5>
            </div>
            <div class="p-6">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50"><tr><th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Description</th><th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Amount</th><th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th><th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th></tr></thead>
                        <tbody>
                            <?php foreach($recent_expenses as $expense): ?>
                            <tr class="hover:bg-gray-50"><td class="px-4 py-3 text-sm text-gray-900"><?php echo htmlspecialchars($expense['description']); ?></td><td class="px-4 py-3 text-sm text-gray-600"><?php echo number_format($expense['amount']); ?> RWF</td><td class="px-4 py-3 text-sm text-gray-500"><?php echo date('M d, Y', strtotime($expense['expense_date'])); ?></td><td class="px-4 py-3"><span class="px-2 py-1 text-xs rounded-full <?php echo $expense['status'] == 'approved' ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800'; ?>"><?php echo ucfirst($expense['status']); ?></span></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Notifications Section -->
    <div class="bg-white rounded-xl shadow-md overflow-hidden">
        <div class="bg-gradient-to-r from-gray-800 to-gray-900 px-6 py-4">
            <h5 class="text-white font-semibold text-lg"><i class="fas fa-bell mr-2"></i> Recent Notifications</h5>
        </div>
        <div class="p-6">
            <?php if(count($notifications) > 0): ?>
            <div class="space-y-3">
                <?php foreach($notifications as $notification): ?>
                <div class="flex items-start p-3 hover:bg-gray-50 rounded-lg transition <?php echo !$notification['is_read'] ? 'bg-blue-50' : ''; ?>">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 rounded-full flex items-center justify-center <?php echo $notification['type'] == 'warning' ? 'bg-yellow-100' : ($notification['type'] == 'success' ? 'bg-green-100' : 'bg-blue-100'); ?>">
                            <i class="fas fa-<?php echo $notification['type'] == 'warning' ? 'exclamation-triangle' : ($notification['type'] == 'success' ? 'check-circle' : 'info-circle'); ?> text-<?php echo $notification['type'] == 'warning' ? 'yellow' : ($notification['type'] == 'success' ? 'green' : 'blue'); ?>-600"></i>
                        </div>
                    </div>
                    <div class="ml-3 flex-1">
                        <p class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($notification['title']); ?></p>
                        <p class="text-sm text-gray-600"><?php echo htmlspecialchars($notification['message']); ?></p>
                        <p class="text-xs text-gray-400 mt-1"><?php echo date('M d, Y H:i', strtotime($notification['created_at'])); ?></p>
                    </div>
                    <?php if(!$notification['is_read']): ?>
                    <button onclick="markAsRead(<?php echo $notification['id']; ?>)" class="text-xs text-blue-600 hover:text-blue-800">Mark read</button>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <p class="text-center text-gray-500 py-4">No notifications</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Projects Chart
const projectsCtx = document.getElementById('projectsChart').getContext('2d');
new Chart(projectsCtx, {
    type: 'line',
    data: {
        labels: [<?php foreach($monthly_projects as $m) echo "'" . $m['month'] . "',"; ?>],
        datasets: [{
            label: 'Projects Created',
            data: [<?php foreach($monthly_projects as $m) echo $m['projects_count'] . ","; ?>],
            borderColor: '#3b82f6',
            backgroundColor: 'rgba(59, 130, 246, 0.1)',
            tension: 0.4,
            fill: true
        }]
    },
    options: { responsive: true, maintainAspectRatio: true }
});

// Tasks Chart
const tasksCtx = document.getElementById('tasksChart').getContext('2d');
new Chart(tasksCtx, {
    type: 'doughnut',
    data: {
        labels: ['Pending', 'In Progress', 'Completed'],
        datasets: [{
            data: [<?php echo $task_stats['pending_tasks'] ?? 0; ?>, <?php echo $task_stats['in_progress'] ?? 0; ?>, <?php echo $task_stats['completed_tasks'] ?? 0; ?>],
            backgroundColor: ['#f59e0b', '#3b82f6', '#10b981'],
            borderWidth: 0
        }]
    },
    options: { responsive: true, maintainAspectRatio: true, plugins: { legend: { position: 'bottom' } } }
});

function markAsRead(id) {
    fetch('mark_notification.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'id=' + id
    }).then(() => location.reload());
}
</script>

<?php include 'includes/footer.php'; ?>