<?php
// Start session only if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include database configuration
require_once '../../config/db.php';

// Check if user is logged in and is manager
redirectIfNotAuthorized(['manager']);

$database = new Database();
$db = $database->getConnection();

$manager_id = $_SESSION['user_id'];

// Get statistics for manager dashboard
try {
    // Total projects managed by this manager
    $query = "SELECT COUNT(*) as total FROM projects WHERE manager_id = :manager_id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(":manager_id", $manager_id);
    $stmt->execute();
    $total_projects = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Ongoing projects
    $query = "SELECT COUNT(*) as total FROM projects WHERE manager_id = :manager_id AND status = 'ongoing'";
    $stmt = $db->prepare($query);
    $stmt->bindParam(":manager_id", $manager_id);
    $stmt->execute();
    $ongoing_projects = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Completed projects
    $query = "SELECT COUNT(*) as total FROM projects WHERE manager_id = :manager_id AND status = 'completed'";
    $stmt = $db->prepare($query);
    $stmt->bindParam(":manager_id", $manager_id);
    $stmt->execute();
    $completed_projects = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Total workers assigned to manager's projects
    $query = "SELECT COUNT(DISTINCT pa.worker_id) as total 
              FROM project_assignments pa 
              JOIN projects p ON pa.project_id = p.id 
              WHERE p.manager_id = :manager_id AND pa.status = 'active'";
    $stmt = $db->prepare($query);
    $stmt->bindParam(":manager_id", $manager_id);
    $stmt->execute();
    $total_workers = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Pending tasks
    $query = "SELECT COUNT(*) as total FROM tasks t 
              JOIN projects p ON t.project_id = p.id 
              WHERE p.manager_id = :manager_id AND t.status = 'pending'";
    $stmt = $db->prepare($query);
    $stmt->bindParam(":manager_id", $manager_id);
    $stmt->execute();
    $pending_tasks = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // In-progress tasks
    $query = "SELECT COUNT(*) as total FROM tasks t 
              JOIN projects p ON t.project_id = p.id 
              WHERE p.manager_id = :manager_id AND t.status = 'in_progress'";
    $stmt = $db->prepare($query);
    $stmt->bindParam(":manager_id", $manager_id);
    $stmt->execute();
    $in_progress_tasks = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Total budget managed
    $query = "SELECT COALESCE(SUM(budget), 0) as total FROM projects WHERE manager_id = :manager_id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(":manager_id", $manager_id);
    $stmt->execute();
    $total_budget = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    // Total expenses for my projects
    $query = "SELECT COALESCE(SUM(e.amount), 0) as total FROM expenses e JOIN projects p ON e.project_id = p.id WHERE p.manager_id = :manager_id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(":manager_id", $manager_id);
    $stmt->execute();
    $total_expenses = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    // Overdue tasks count
    $query = "SELECT COUNT(*) as total FROM tasks t JOIN projects p ON t.project_id = p.id WHERE p.manager_id = :manager_id AND t.due_date < CURDATE() AND t.status != 'completed'";
    $stmt = $db->prepare($query);
    $stmt->bindParam(":manager_id", $manager_id);
    $stmt->execute();
    $overdue_tasks = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    // Completed tasks
    $query = "SELECT COUNT(*) as total FROM tasks t 
              JOIN projects p ON t.project_id = p.id 
              WHERE p.manager_id = :manager_id AND t.status = 'completed'";
    $stmt = $db->prepare($query);
    $stmt->bindParam(":manager_id", $manager_id);
    $stmt->execute();
    $completed_tasks = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Get recent projects (last 5)
    $query = "SELECT * FROM projects 
              WHERE manager_id = :manager_id 
              ORDER BY created_at DESC LIMIT 5";
    $stmt = $db->prepare($query);
    $stmt->bindParam(":manager_id", $manager_id);
    $stmt->execute();
    $recent_projects = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get recent tasks (last 10)
    $query = "SELECT t.*, p.project_name, u.full_name as assigned_to_name 
              FROM tasks t 
              JOIN projects p ON t.project_id = p.id 
              LEFT JOIN users u ON t.assigned_to = u.id 
              WHERE p.manager_id = :manager_id 
              ORDER BY t.created_at DESC LIMIT 10";
    $stmt = $db->prepare($query);
    $stmt->bindParam(":manager_id", $manager_id);
    $stmt->execute();
    $recent_tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get workers attendance summary for current month
    $current_month = date('Y-m');
    $query = "SELECT u.id, u.full_name, 
              COUNT(CASE WHEN a.status = 'present' THEN 1 END) as days_present,
              COUNT(CASE WHEN a.status = 'absent' THEN 1 END) as days_absent,
              COUNT(CASE WHEN a.status = 'late' THEN 1 END) as days_late,
              COALESCE(SUM(a.total_hours), 0) as total_hours
              FROM users u
              LEFT JOIN project_assignments pa ON u.id = pa.worker_id
              LEFT JOIN projects p ON pa.project_id = p.id
              LEFT JOIN attendance a ON u.id = a.user_id AND a.date LIKE :current_month
              WHERE p.manager_id = :manager_id AND " . staffRoleFilter('u') . "
              GROUP BY u.id, u.full_name
              ORDER BY total_hours DESC LIMIT 5";
    $stmt = $db->prepare($query);
    $stmt->bindValue(":current_month", $current_month . '%');
    $stmt->execute();
    $worker_attendance = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get project statistics for chart
    $query = "SELECT 
              SUM(CASE WHEN status = 'planning' THEN 1 ELSE 0 END) as planning,
              SUM(CASE WHEN status = 'ongoing' THEN 1 ELSE 0 END) as ongoing,
              SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
              SUM(CASE WHEN status = 'on_hold' THEN 1 ELSE 0 END) as on_hold
              FROM projects 
              WHERE manager_id = :manager_id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(":manager_id", $manager_id);
    $stmt->execute();
    $project_stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Calculate percentages for project stats
    $total_projects_count = $total_projects > 0 ? $total_projects : 1;
    $ongoing_percentage = round(($project_stats['ongoing'] / $total_projects_count) * 100);
    $completed_percentage = round(($project_stats['completed'] / $total_projects_count) * 100);
    
    // Get current month task completion rate
    $query = "SELECT 
              COUNT(*) as total_tasks,
              SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_tasks
              FROM tasks t
              JOIN projects p ON t.project_id = p.id
              WHERE p.manager_id = :manager_id 
              AND MONTH(t.created_at) = MONTH(CURRENT_DATE())
              AND YEAR(t.created_at) = YEAR(CURRENT_DATE())";
    $stmt = $db->prepare($query);
    $stmt->bindParam(":manager_id", $manager_id);
    $stmt->execute();
    $monthly_stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $completion_rate = $monthly_stats['total_tasks'] > 0 
        ? round(($monthly_stats['completed_tasks'] / $monthly_stats['total_tasks']) * 100) 
        : 0;
    
} catch (PDOException $e) {
    error_log("Dashboard error: " . $e->getMessage());
    $total_projects = $ongoing_projects = $completed_projects = $total_workers = 0;
    $pending_tasks = $in_progress_tasks = $completed_tasks = 0;
    $total_budget = $total_expenses = $overdue_tasks = 0;
    $recent_projects = $recent_tasks = $worker_attendance = [];
    $project_stats = ['planning' => 0, 'ongoing' => 0, 'completed' => 0, 'on_hold' => 0];
    $ongoing_percentage = 0;
    $completed_percentage = 0;
    $completion_rate = 0;
}

include '../../includes/header.php';
include '../../includes/sidebar.php';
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
                    Manage your projects, track your team's performance, and stay on top of deadlines.
                </p>
            </div>
        </div>
    </div>

    <!-- Statistics Cards Grid -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
        <!-- Total Projects Card -->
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
            </div>
        </div>

        <!-- Ongoing Projects Card -->
        <div class="bg-white rounded-xl shadow-md hover:shadow-xl transition-all duration-300 overflow-hidden border-l-4 border-green-500">
            <div class="p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-green-600 uppercase tracking-wide">Ongoing Projects</p>
                        <p class="text-2xl font-bold text-gray-800 mt-2"><?php echo $ongoing_projects; ?></p>
                    </div>
                    <div class="bg-green-100 rounded-full p-3">
                        <i class="fas fa-spinner text-green-600 text-xl"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Total Workers Card -->
        <div class="bg-white rounded-xl shadow-md hover:shadow-xl transition-all duration-300 overflow-hidden border-l-4 border-teal-500">
            <div class="p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-teal-600 uppercase tracking-wide">Total Workers</p>
                        <p class="text-2xl font-bold text-gray-800 mt-2"><?php echo $total_workers; ?></p>
                    </div>
                    <div class="bg-teal-100 rounded-full p-3">
                        <i class="fas fa-users text-teal-600 text-xl"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Budget Card -->
        <div class="bg-white rounded-xl shadow-md hover:shadow-xl transition-all duration-300 overflow-hidden border-l-4 border-purple-500">
            <div class="p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-purple-600 uppercase tracking-wide">My Budget</p>
                        <p class="text-2xl font-bold text-gray-800 mt-2"><?php echo number_format($total_budget, 0); ?> RWF</p>
                    </div>
                    <div class="bg-purple-100 rounded-full p-3">
                        <i class="fas fa-chart-pie text-purple-600 text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-gray-400 mt-2">Expenses: <?php echo number_format($total_expenses, 0); ?> RWF</p>
            </div>
        </div>

        <!-- Overdue Tasks Card -->
        <div class="bg-white rounded-xl shadow-md hover:shadow-xl transition-all duration-300 overflow-hidden border-l-4 border-red-500">
            <div class="p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-red-600 uppercase tracking-wide">Overdue Tasks</p>
                        <p class="text-2xl font-bold text-gray-800 mt-2"><?php echo $overdue_tasks; ?></p>
                    </div>
                    <div class="bg-red-100 rounded-full p-3">
                        <i class="fas fa-exclamation-triangle text-red-600 text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-gray-400 mt-2">Pending: <?php echo $pending_tasks; ?> tasks</p>
            </div>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
        <!-- Task Overview Chart -->
        <div class="bg-white rounded-xl shadow-md overflow-hidden">
            <div class="bg-gradient-to-r from-blue-600 to-blue-700 px-6 py-4">
                <h6 class="text-white font-semibold text-lg">Task Overview</h6>
            </div>
            <div class="p-6">
                <canvas id="taskChart" height="200"></canvas>
                <div class="grid grid-cols-3 gap-4 mt-6 text-center">
                    <div>
                        <div class="text-xl font-bold text-yellow-600"><?php echo $pending_tasks; ?></div>
                        <p class="text-xs text-gray-500 mt-1">Pending</p>
                    </div>
                    <div>
                        <div class="text-xl font-bold text-teal-600"><?php echo $in_progress_tasks; ?></div>
                        <p class="text-xs text-gray-500 mt-1">In Progress</p>
                    </div>
                    <div>
                        <div class="text-xl font-bold text-green-600"><?php echo $completed_tasks; ?></div>
                        <p class="text-xs text-gray-500 mt-1">Completed</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Project Status Chart -->
        <div class="bg-white rounded-xl shadow-md overflow-hidden">
            <div class="bg-gradient-to-r from-green-600 to-green-700 px-6 py-4">
                <h6 class="text-white font-semibold text-lg">Project Status</h6>
            </div>
            <div class="p-6">
                <canvas id="projectChart" height="200"></canvas>
                <div class="mt-6 space-y-3">
                    <div>
                        <div class="flex justify-between text-sm mb-1">
                            <span>Ongoing Projects</span>
                            <span><?php echo $project_stats['ongoing']; ?> (<?php echo $ongoing_percentage; ?>%)</span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2">
                            <div class="bg-teal-600 rounded-full h-2" style="width: <?php echo $ongoing_percentage; ?>%"></div>
                        </div>
                    </div>
                    <div>
                        <div class="flex justify-between text-sm mb-1">
                            <span>Completed Projects</span>
                            <span><?php echo $project_stats['completed']; ?> (<?php echo $completed_percentage; ?>%)</span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2">
                            <div class="bg-green-600 rounded-full h-2" style="width: <?php echo $completed_percentage; ?>%"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Monthly Performance -->
        <div class="bg-white rounded-xl shadow-md overflow-hidden">
            <div class="bg-gradient-to-r from-teal-600 to-teal-700 px-6 py-4">
                <h6 class="text-white font-semibold text-lg">Monthly Performance</h6>
            </div>
            <div class="p-6 text-center">
                <div class="text-5xl font-bold text-teal-600 mb-4"><?php echo $completion_rate; ?>%</div>
                <div class="mb-4">
                    <div class="w-full bg-gray-200 rounded-full h-4">
                        <div class="bg-green-600 rounded-full h-4 transition-all duration-500 flex items-center justify-center text-xs text-white font-semibold"
                             style="width: <?php echo $completion_rate; ?>%">
                            <?php if($completion_rate > 20): ?><?php echo $completion_rate; ?>%<?php endif; ?>
                        </div>
                    </div>
                </div>
                <p class="text-gray-500 text-sm">
                    <i class="fas fa-calendar-alt mr-1"></i> 
                    <?php echo date('F Y'); ?> Performance
                </p>
            </div>
        </div>
    </div>

    <!-- Recent Projects & Tasks -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
        <!-- Recent Projects -->
        <div class="bg-white rounded-xl shadow-md overflow-hidden">
            <div class="bg-gradient-to-r from-purple-600 to-indigo-600 px-6 py-4 flex justify-between items-center">
                <h5 class="text-white font-semibold text-lg">My Projects</h5>
                <a href="projects.php" class="text-purple-200 text-xs hover:text-white transition"><i class="fas fa-external-link-alt mr-1"></i> View All</a>
            </div>
            <div class="p-6">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Project</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Budget</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Action</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php if(count($recent_projects) > 0): ?>
                                <?php foreach($recent_projects as $project): ?>
                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td class="px-4 py-3 text-sm text-gray-900 font-medium"><?php echo htmlspecialchars($project['project_name']); ?></td>
                                    <td class="px-4 py-3">
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full 
                                            <?php 
                                                echo $project['status'] == 'ongoing' ? 'bg-green-100 text-green-800' : 
                                                    ($project['status'] == 'planning' ? 'bg-blue-100 text-blue-800' : 
                                                    ($project['status'] == 'completed' ? 'bg-purple-100 text-purple-800' : 'bg-yellow-100 text-yellow-800')); 
                                            ?>">
                                            <?php echo ucfirst($project['status']); ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-sm text-gray-600"><?php echo number_format(floatval($project['budget'] ?? 0), 0); ?> RWF</td>
                                    <td class="px-4 py-3">
                                        <a href="projects.php?view=<?php echo $project['id']; ?>" 
                                           class="inline-flex items-center px-3 py-1 bg-teal-100 text-teal-700 rounded-md hover:bg-teal-200 transition-colors text-sm">
                                            <i class="fas fa-eye mr-1"></i> View
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" class="px-4 py-3 text-center text-gray-500">No projects yet</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Recent Tasks -->
        <div class="bg-white rounded-xl shadow-md overflow-hidden">
            <div class="bg-gradient-to-r from-blue-600 to-indigo-600 px-6 py-4 flex justify-between items-center">
                <h5 class="text-white font-semibold text-lg">Team Tasks</h5>
                <a href="tasks.php" class="text-blue-200 text-xs hover:text-white transition"><i class="fas fa-external-link-alt mr-1"></i> Manage All</a>
            </div>
            <div class="p-6">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Task</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Assigned To</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Deadline</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php if(count($recent_tasks) > 0): ?>
                                <?php foreach($recent_tasks as $task): ?>
                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td class="px-4 py-3 text-sm text-gray-900 font-medium"><?php echo htmlspecialchars($task['task_name']); ?></td>
                                    <td class="px-4 py-3 text-sm text-gray-600"><?php echo htmlspecialchars($task['assigned_to_name'] ?? 'Unassigned'); ?></td>
                                    <td class="px-4 py-3">
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full 
                                            <?php 
                                                echo $task['status'] == 'pending' ? 'bg-yellow-100 text-yellow-800' : 
                                                    ($task['status'] == 'in_progress' ? 'bg-blue-100 text-blue-800' : 
                                                    ($task['status'] == 'completed' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800')); 
                                            ?>">
                                            <?php echo ucfirst($task['status']); ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-sm">
                                        <?php 
                                        $due_date = new DateTime($task['due_date']);
                                        $today = new DateTime();
                                        $interval = $today->diff($due_date);
                                        
                                        if($task['status'] != 'completed') {
                                            if($due_date < $today) {
                                                echo '<span class="text-red-600 font-semibold"><i class="fas fa-exclamation-circle mr-1"></i>Overdue</span>';
                                            } else {
                                                echo '<span class="text-orange-600">' . $interval->days . ' days left</span>';
                                            }
                                        } else {
                                            echo '<span class="text-gray-400"><i class="fas fa-check-circle mr-1 text-green-500"></i>Done</span>';
                                        }
                                        ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" class="px-4 py-3 text-center text-gray-500">No tasks assigned yet</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Worker Performance -->
    <div class="bg-white rounded-xl shadow-md overflow-hidden mb-8">
        <div class="bg-gradient-to-r from-purple-600 to-pink-600 px-6 py-4">
            <h5 class="text-white font-semibold text-lg">Top Worker Performance (<?php echo date('F Y'); ?>)</h5>
        </div>
        <div class="p-6">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Worker Name</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Days Present</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Days Absent</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Days Late</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Hours</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Performance</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if(count($worker_attendance) > 0): ?>
                            <?php foreach($worker_attendance as $worker): 
                                $total_days = $worker['days_present'] + $worker['days_absent'] + $worker['days_late'];
                                $performance = $total_days > 0 ? round(($worker['days_present'] / $total_days) * 100) : 0;
                            ?>
                            <tr class="hover:bg-gray-50 transition-colors">
                                <td class="px-4 py-3 text-sm font-medium text-gray-900"><?php echo htmlspecialchars($worker['full_name']); ?></td>
                                <td class="px-4 py-3 text-sm text-green-600 font-semibold"><?php echo $worker['days_present']; ?></td>
                                <td class="px-4 py-3 text-sm text-red-600"><?php echo $worker['days_absent']; ?></td>
                                <td class="px-4 py-3 text-sm text-yellow-600"><?php echo $worker['days_late']; ?></td>
                                <td class="px-4 py-3 text-sm text-gray-700 font-semibold"><?php echo $worker['total_hours']; ?> hrs</td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center">
                                        <div class="flex-1 mr-3">
                                            <div class="w-full bg-gray-200 rounded-full h-2">
                                                <div class="bg-green-600 rounded-full h-2 transition-all duration-500" style="width: <?php echo $performance; ?>%"></div>
                                            </div>
                                        </div>
                                        <span class="text-sm font-semibold text-gray-700"><?php echo $performance; ?>%</span>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="px-4 py-3 text-center text-gray-500">No attendance data available</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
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
                <a href="projects.php?action=create" 
                   class="flex items-center justify-center px-4 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-all duration-300 transform hover:scale-105 shadow-sm">
                    <i class="fas fa-plus-circle mr-2"></i> New Project
                </a>
                <a href="tasks.php?action=create" 
                   class="flex items-center justify-center px-4 py-3 bg-green-600 text-white rounded-lg hover:bg-green-700 transition-all duration-300 transform hover:scale-105 shadow-sm">
                    <i class="fas fa-tasks mr-2"></i> Assign Task
                </a>
                <a href="attendance.php" 
                   class="flex items-center justify-center px-4 py-3 bg-teal-600 text-white rounded-lg hover:bg-teal-700 transition-all duration-300 transform hover:scale-105 shadow-sm">
                    <i class="fas fa-calendar-check mr-2"></i> View Attendance
                </a>
                <a href="salary.php" 
                   class="flex items-center justify-center px-4 py-3 bg-purple-600 text-white rounded-lg hover:bg-purple-700 transition-all duration-300 transform hover:scale-105 shadow-sm">
                    <i class="fas fa-coins mr-2"></i> Payroll
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Include Chart.js for graphs -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Task Chart
const taskCtx = document.getElementById('taskChart').getContext('2d');
new Chart(taskCtx, {
    type: 'doughnut',
    data: {
        labels: ['Pending', 'In Progress', 'Completed'],
        datasets: [{
            data: [<?php echo $pending_tasks; ?>, <?php echo $in_progress_tasks; ?>, <?php echo $completed_tasks; ?>],
            backgroundColor: ['#f59e0b', '#14b8a6', '#10b981'],
            borderWidth: 0
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: true,
        plugins: {
            legend: {
                position: 'bottom',
                labels: {
                    font: {
                        size: 12
                    }
                }
            }
        }
    }
});

// Project Chart
const projectCtx = document.getElementById('projectChart').getContext('2d');
new Chart(projectCtx, {
    type: 'bar',
    data: {
        labels: ['Planning', 'Ongoing', 'Completed', 'On Hold'],
        datasets: [{
            label: 'Number of Projects',
            data: [
                <?php echo $project_stats['planning']; ?>, 
                <?php echo $project_stats['ongoing']; ?>, 
                <?php echo $project_stats['completed']; ?>, 
                <?php echo $project_stats['on_hold']; ?>
            ],
            backgroundColor: ['#0ea5e9', '#14b8a6', '#10b981', '#f59e0b'],
            borderRadius: 8,
            borderWidth: 0
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: true,
        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    stepSize: 1,
                    precision: 0
                },
                grid: {
                    display: true,
                    color: '#e5e7eb'
                }
            },
            x: {
                grid: {
                    display: false
                }
            }
        },
        plugins: {
            legend: {
                display: false
            },
            tooltip: {
                backgroundColor: '#1f2937',
                titleColor: '#fff',
                bodyColor: '#e5e7eb',
                padding: 10,
                cornerRadius: 8
            }
        }
    }
});

// Optional: Auto-refresh data every 60 seconds
let autoRefresh = setInterval(function() {
    // Only refresh if page is visible
    if (!document.hidden) {
        location.reload();
    }
}, 60000);

// Clear interval on page unload
window.addEventListener('beforeunload', function() {
    clearInterval(autoRefresh);
});
</script>

<style>
/* Custom animations and transitions */
.transition-all {
    transition-property: all;
    transition-timing-function: cubic-bezier(0.4, 0, 0.2, 1);
    transition-duration: 300ms;
}

.hover\:shadow-xl:hover {
    box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
}

/* Responsive table adjustments */
@media (max-width: 768px) {
    .overflow-x-auto {
        -webkit-overflow-scrolling: touch;
    }
}
</style>

<?php include '../../includes/footer.php'; ?>