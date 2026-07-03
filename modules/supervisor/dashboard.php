<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';
redirectIfNotAuthorized(['supervisor']);

$database = new Database();
$db = $database->getConnection();

try {
    // Total projects
    $total_projects = $db->query("SELECT COUNT(*) FROM projects")->fetchColumn();

    // Ongoing projects
    $ongoing_projects = $db->query("SELECT COUNT(*) FROM projects WHERE status = 'ongoing'")->fetchColumn();

    // Total workers
    $total_workers = $db->query("SELECT COUNT(*) FROM users WHERE " . staffRoleFilter('') . " AND status = 'active'")->fetchColumn();

    // Pending tasks
    $pending_tasks = $db->query("SELECT COUNT(*) FROM tasks WHERE status = 'pending'")->fetchColumn();

    // In progress tasks
    $in_progress_tasks = $db->query("SELECT COUNT(*) FROM tasks WHERE status = 'in_progress'")->fetchColumn();

    // Completed tasks
    $completed_tasks = $db->query("SELECT COUNT(*) FROM tasks WHERE status = 'completed'")->fetchColumn();

    // Today's attendance count
    $today = date('Y-m-d');
    $present_today = $db->prepare("SELECT COUNT(*) FROM attendance WHERE date = :td AND status = 'present'");
    $present_today->execute([':td' => $today]);
    $present_today = $present_today->fetchColumn();

    // Equipment stats
    $equipment_total = $db->query("SELECT COALESCE(SUM(purchase_cost), 0) FROM equipment")->fetchColumn();
    $equipment_in_use = $db->query("SELECT COUNT(*) FROM equipment WHERE status = 'in_use'")->fetchColumn();

    // Low stock materials
    $low_stock = $db->query("SELECT COUNT(*) FROM materials WHERE status = 'low_stock' OR quantity <= min_stock_level")->fetchColumn();

    // Recent projects
    $recent_projects = $db->query("SELECT id, project_name, status, start_date FROM projects ORDER BY created_at DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);

    // Recent tasks
    $recent_tasks = $db->query("SELECT t.*, p.project_name, u.full_name as assigned_name FROM tasks t LEFT JOIN projects p ON t.project_id = p.id LEFT JOIN users u ON t.assigned_to = u.id ORDER BY t.created_at DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);

    // Today's attendance list
    $today_attendance = $db->prepare("SELECT a.*, u.full_name FROM attendance a JOIN users u ON a.user_id = u.id WHERE a.date = :td ORDER BY a.check_in DESC");
    $today_attendance->execute([':td' => $today]);
    $today_attendance = $today_attendance->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Supervisor Dashboard error: " . $e->getMessage());
    $total_projects = $ongoing_projects = $total_workers = 0;
    $pending_tasks = $in_progress_tasks = $completed_tasks = 0;
    $present_today = $equipment_total = $equipment_in_use = $low_stock = 0;
    $recent_projects = $recent_tasks = $today_attendance = [];
}

include '../../includes/header.php';
include 'sidebar.php';
?>

<div class="px-4 sm:px-6 lg:px-8 py-8 w-full">
    <!-- Welcome Section -->
    <div class="mb-8">
        <div class="bg-gradient-to-r from-purple-600 to-indigo-600 rounded-2xl shadow-lg overflow-hidden">
            <div class="px-6 py-8 sm:px-8">
                <h4 class="text-xl sm:text-2xl font-bold text-white mb-2">
                    Welcome back, <?php echo htmlspecialchars($_SESSION['full_name']); ?>!
                </h4>
                <p class="text-purple-100 text-sm sm:text-base">
                    Site supervision overview for <?php echo date('l, F j, Y'); ?>
                </p>
            </div>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
        <div class="bg-white rounded-xl shadow-md hover:shadow-xl transition-all duration-300 overflow-hidden border-l-4 border-blue-500">
            <div class="p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-blue-600 uppercase tracking-wide">Total Projects</p>
                        <p class="text-2xl font-bold text-gray-800 mt-2"><?php echo $total_projects; ?></p>
                    </div>
                    <div class="bg-blue-100 rounded-full p-3">
                        <i class="fas fa-building text-blue-600 text-xl"></i>
                    </div>
                </div>
                <div class="mt-2 text-xs text-gray-500"><span class="text-green-600"><?php echo $ongoing_projects; ?> ongoing</span></div>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-md hover:shadow-xl transition-all duration-300 overflow-hidden border-l-4 border-green-500">
            <div class="p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-green-600 uppercase tracking-wide">Workers</p>
                        <p class="text-2xl font-bold text-gray-800 mt-2"><?php echo $total_workers; ?></p>
                    </div>
                    <div class="bg-green-100 rounded-full p-3">
                        <i class="fas fa-users text-green-600 text-xl"></i>
                    </div>
                </div>
                <div class="mt-2 text-xs text-gray-500"><span class="text-teal-600"><?php echo $present_today; ?> present today</span></div>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-md hover:shadow-xl transition-all duration-300 overflow-hidden border-l-4 border-yellow-500">
            <div class="p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-yellow-600 uppercase tracking-wide">Pending Tasks</p>
                        <p class="text-2xl font-bold text-gray-800 mt-2"><?php echo $pending_tasks; ?></p>
                    </div>
                    <div class="bg-yellow-100 rounded-full p-3">
                        <i class="fas fa-clock text-yellow-600 text-xl"></i>
                    </div>
                </div>
                <div class="mt-2 text-xs text-gray-500"><span class="text-blue-600"><?php echo $in_progress_tasks; ?> in progress</span></div>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-md hover:shadow-xl transition-all duration-300 overflow-hidden border-l-4 border-orange-500">
            <div class="p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-orange-600 uppercase tracking-wide">Equipment In Use</p>
                        <p class="text-2xl font-bold text-gray-800 mt-2"><?php echo $equipment_in_use; ?></p>
                    </div>
                    <div class="bg-orange-100 rounded-full p-3">
                        <i class="fas fa-tools text-orange-600 text-xl"></i>
                    </div>
                </div>
                <div class="mt-2 text-xs text-gray-500">
                    <?php if($low_stock > 0): ?>
                    <span class="text-red-600"><?php echo $low_stock; ?> materials low stock</span>
                    <?php else: ?>
                    <span class="text-green-600">All materials stocked</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
        <!-- Task Status -->
        <div class="bg-white rounded-xl shadow-md overflow-hidden">
            <div class="bg-gradient-to-r from-blue-600 to-blue-700 px-6 py-4">
                <h6 class="text-white font-semibold text-lg">Task Status</h6>
            </div>
            <div class="p-6">
                <canvas id="taskChart" height="200"></canvas>
                <div class="grid grid-cols-3 gap-4 mt-4 text-center">
                    <div><div class="text-xl font-bold text-yellow-600"><?php echo $pending_tasks; ?></div><p class="text-xs text-gray-500">Pending</p></div>
                    <div><div class="text-xl font-bold text-blue-600"><?php echo $in_progress_tasks; ?></div><p class="text-xs text-gray-500">In Progress</p></div>
                    <div><div class="text-xl font-bold text-green-600"><?php echo $completed_tasks; ?></div><p class="text-xs text-gray-500">Completed</p></div>
                </div>
            </div>
        </div>

        <!-- Today's Attendance -->
        <div class="bg-white rounded-xl shadow-md overflow-hidden">
            <div class="bg-gradient-to-r from-teal-600 to-teal-700 px-6 py-4">
                <h6 class="text-white font-semibold text-lg">Today's Attendance</h6>
            </div>
            <div class="p-6">
                <?php if(count($today_attendance) > 0): ?>
                <div class="space-y-2 max-h-[260px] overflow-y-auto">
                    <?php foreach($today_attendance as $a): ?>
                    <div class="flex items-center justify-between text-sm py-1 border-b border-gray-50 last:border-0">
                        <span class="text-gray-700"><?php echo htmlspecialchars($a['full_name']); ?></span>
                        <span class="px-2 py-0.5 text-xs rounded-full <?php echo $a['status'] == 'present' ? 'bg-green-100 text-green-700' : ($a['status'] == 'late' ? 'bg-yellow-100 text-yellow-700' : ($a['status'] == 'half_day' ? 'bg-orange-100 text-orange-700' : 'bg-red-100 text-red-700')); ?>">
                            <?php echo ucfirst($a['status']); ?>
                        </span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <p class="text-center text-gray-400 py-8 text-sm">No attendance records for today</p>
                <?php endif; ?>
                <div class="mt-3 text-center">
                    <a href="../admin/manage_attendance.php" class="text-sm text-blue-600 hover:underline">Manage Attendance &rarr;</a>
                </div>
            </div>
        </div>

        <!-- Site Overview -->
        <div class="bg-white rounded-xl shadow-md overflow-hidden">
            <div class="bg-gradient-to-r from-purple-600 to-purple-700 px-6 py-4">
                <h6 class="text-white font-semibold text-lg">Site Overview</h6>
            </div>
            <div class="p-6">
                <div class="space-y-4">
                    <div class="flex items-center justify-between">
                        <span class="text-sm text-gray-600">Total Projects</span>
                        <span class="font-semibold"><?php echo $total_projects; ?></span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-sm text-gray-600">Ongoing</span>
                        <span class="font-semibold text-green-600"><?php echo $ongoing_projects; ?></span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-sm text-gray-600">Active Workers</span>
                        <span class="font-semibold"><?php echo $total_workers; ?></span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-sm text-gray-600">Equipment Value</span>
                        <span class="font-semibold text-orange-600"><?php echo number_format($equipment_total); ?> RWF</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-sm text-gray-600">Tasks Completed</span>
                        <span class="font-semibold text-green-600"><?php echo $completed_tasks; ?></span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-sm text-gray-600">Low Stock Items</span>
                        <span class="font-semibold <?php echo $low_stock > 0 ? 'text-red-600' : 'text-green-600'; ?>"><?php echo $low_stock; ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Projects & Tasks -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
        <!-- Recent Projects -->
        <div class="bg-white rounded-xl shadow-md overflow-hidden">
            <div class="bg-gradient-to-r from-indigo-600 to-purple-600 px-6 py-4 flex justify-between items-center">
                <h5 class="text-white font-semibold text-lg">Recent Projects</h5>
                <a href="../admin/manage_projects.php" class="text-white text-xs hover:underline">View All</a>
            </div>
            <div class="p-6">
                <?php if(count($recent_projects) > 0): ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b border-gray-100 bg-gray-50"><th class="px-3 py-2 text-left text-xs text-gray-500">Project</th><th class="px-3 py-2 text-left text-xs text-gray-500">Status</th><th class="px-3 py-2 text-left text-xs text-gray-500">Start</th></tr></thead>
                        <tbody>
                            <?php foreach($recent_projects as $p): ?>
                            <tr class="border-b border-gray-50 hover:bg-gray-50">
                                <td class="px-3 py-2 text-gray-800"><?php echo htmlspecialchars($p['project_name']); ?></td>
                                <td class="px-3 py-2"><span class="px-2 py-0.5 text-xs rounded-full <?php echo $p['status'] == 'ongoing' ? 'bg-green-100 text-green-700' : ($p['status'] == 'completed' ? 'bg-purple-100 text-purple-700' : 'bg-yellow-100 text-yellow-700'); ?>"><?php echo ucfirst($p['status']); ?></span></td>
                                <td class="px-3 py-2 text-xs text-gray-500"><?php echo date('M d, Y', strtotime($p['start_date'])); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <p class="text-center text-gray-400 py-6 text-sm">No projects yet</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Recent Tasks -->
        <div class="bg-white rounded-xl shadow-md overflow-hidden">
            <div class="bg-gradient-to-r from-blue-600 to-indigo-600 px-6 py-4 flex justify-between items-center">
                <h5 class="text-white font-semibold text-lg">Recent Tasks</h5>
                <a href="../admin/manage_tasks.php" class="text-white text-xs hover:underline">View All</a>
            </div>
            <div class="p-6">
                <?php if(count($recent_tasks) > 0): ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b border-gray-100 bg-gray-50"><th class="px-3 py-2 text-left text-xs text-gray-500">Task</th><th class="px-3 py-2 text-left text-xs text-gray-500">Project</th><th class="px-3 py-2 text-left text-xs text-gray-500">Assigned To</th><th class="px-3 py-2 text-left text-xs text-gray-500">Status</th></tr></thead>
                        <tbody>
                            <?php foreach($recent_tasks as $t): ?>
                            <tr class="border-b border-gray-50 hover:bg-gray-50">
                                <td class="px-3 py-2 text-gray-800"><?php echo htmlspecialchars($t['task_name']); ?></td>
                                <td class="px-3 py-2 text-xs text-gray-500"><?php echo htmlspecialchars($t['project_name'] ?? '-'); ?></td>
                                <td class="px-3 py-2 text-xs text-gray-500"><?php echo htmlspecialchars($t['assigned_name'] ?? 'Unassigned'); ?></td>
                                <td class="px-3 py-2"><span class="px-2 py-0.5 text-xs rounded-full <?php echo $t['status'] == 'pending' ? 'bg-yellow-100 text-yellow-700' : ($t['status'] == 'in_progress' ? 'bg-blue-100 text-blue-700' : 'bg-green-100 text-green-700'); ?>"><?php echo ucfirst(str_replace('_', ' ', $t['status'])); ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <p class="text-center text-gray-400 py-6 text-sm">No tasks yet</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="bg-white rounded-xl shadow-md overflow-hidden">
        <div class="bg-gradient-to-r from-gray-800 to-gray-900 px-6 py-4">
            <h5 class="text-white font-semibold text-lg">Quick Actions</h5>
        </div>
        <div class="p-6">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <a href="../admin/manage_attendance.php" class="flex items-center justify-center px-4 py-3 bg-teal-600 text-white rounded-lg hover:bg-teal-700 transition">
                    <i class="fas fa-calendar-check mr-2"></i> Mark Attendance
                </a>
                <a href="../admin/manage_tasks.php?action=create" class="flex items-center justify-center px-4 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition">
                    <i class="fas fa-plus-circle mr-2"></i> New Task
                </a>
                <a href="../admin/equipment.php" class="flex items-center justify-center px-4 py-3 bg-orange-600 text-white rounded-lg hover:bg-orange-700 transition">
                    <i class="fas fa-tools mr-2"></i> View Equipment
                </a>
                <a href="../admin/manage_materials.php" class="flex items-center justify-center px-4 py-3 bg-green-600 text-white rounded-lg hover:bg-green-700 transition">
                    <i class="fas fa-boxes mr-2"></i> Check Materials
                </a>
            </div>
        </div>
    </div>
</div>

<script>
const taskCtx = document.getElementById('taskChart').getContext('2d');
new Chart(taskCtx, {
    type: 'doughnut',
    data: {
        labels: ['Pending', 'In Progress', 'Completed'],
        datasets: [{
            data: [<?php echo $pending_tasks; ?>, <?php echo $in_progress_tasks; ?>, <?php echo $completed_tasks; ?>],
            backgroundColor: ['#f59e0b', '#3b82f6', '#10b981'],
            borderWidth: 0
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: true,
        plugins: { legend: { position: 'bottom', labels: { font: { size: 12 } } } }
    }
});
</script>

<?php include '../../includes/footer.php'; ?>
