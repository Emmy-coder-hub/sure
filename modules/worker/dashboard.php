<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';
redirectIfNotAuthorized(['worker']);

$database = new Database();
$db = $database->getConnection();

$user_id = $_SESSION['user_id'];

// Stats
try {
    // Assigned projects count
    $stmt = $db->prepare("SELECT COUNT(DISTINCT p.id) as total FROM projects p
        JOIN project_assignments pa ON p.id = pa.project_id
        WHERE pa.worker_id = (SELECT id FROM workers WHERE user_id = :uid) AND pa.status = 'active'");
    $stmt->bindParam(":uid", $user_id);
    $stmt->execute();
    $total_projects = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
} catch (Exception $e) { $total_projects = 0; }

try {
    // Also check project_workers table
    $stmt = $db->prepare("SELECT COUNT(DISTINCT project_id) as total FROM project_workers WHERE user_id = :uid");
    $stmt->bindParam(":uid", $user_id);
    $stmt->execute();
    $pw = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    $total_projects = max($total_projects, $pw);
} catch (Exception $e) {}

try {
    // Total tasks assigned
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM tasks WHERE assigned_to = :uid");
    $stmt->bindParam(":uid", $user_id);
    $stmt->execute();
    $total_tasks = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
} catch (Exception $e) { $total_tasks = 0; }

try {
    // Pending tasks
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM tasks WHERE assigned_to = :uid AND status = 'pending'");
    $stmt->bindParam(":uid", $user_id);
    $stmt->execute();
    $pending_tasks = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
} catch (Exception $e) { $pending_tasks = 0; }

try {
    // Completed tasks
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM tasks WHERE assigned_to = :uid AND status = 'completed'");
    $stmt->bindParam(":uid", $user_id);
    $stmt->execute();
    $completed_tasks = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
} catch (Exception $e) { $completed_tasks = 0; }

try {
    // This month attendance
    $month_start = date('Y-m-01');
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM attendance WHERE user_id = :uid AND date >= :ms AND status = 'present'");
    $stmt->bindParam(":uid", $user_id);
    $stmt->bindParam(":ms", $month_start);
    $stmt->execute();
    $present_days = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
} catch (Exception $e) { $present_days = 0; }

try {
    // Salary info
    $stmt = $db->prepare("SELECT COALESCE(total_earned_salary, 0) as total_earned_salary, COALESCE(total_paid_salary, 0) as total_paid_salary FROM workers WHERE user_id = :uid");
    $stmt->bindParam(":uid", $user_id);
    $stmt->execute();
    $salary_info = $stmt->fetch(PDO::FETCH_ASSOC);
    $total_earned = floatval($salary_info['total_earned_salary']);
    $total_paid = floatval($salary_info['total_paid_salary']);
    $available_balance = $total_earned - $total_paid;
} catch (Exception $e) { $total_earned = 0; $total_paid = 0; $available_balance = 0; }

try {
    // Today's attendance
    $today = date('Y-m-d');
    $stmt = $db->prepare("SELECT * FROM attendance WHERE user_id = :uid AND date = :td");
    $stmt->bindParam(":uid", $user_id);
    $stmt->bindParam(":td", $today);
    $stmt->execute();
    $today_attendance = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) { $today_attendance = null; }

try {
    // Recent tasks
    $stmt = $db->prepare("SELECT t.*, p.project_name FROM tasks t
        LEFT JOIN projects p ON t.project_id = p.id
        WHERE t.assigned_to = :uid ORDER BY t.created_at DESC LIMIT 5");
    $stmt->bindParam(":uid", $user_id);
    $stmt->execute();
    $recent_tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) { $recent_tasks = []; }

try {
    // Recent notifications
    $stmt = $db->prepare("SELECT * FROM notifications WHERE user_id = :uid ORDER BY created_at DESC LIMIT 5");
    $stmt->bindParam(":uid", $user_id);
    $stmt->execute();
    $recent_notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) { $recent_notifications = []; }

include '../../includes/header.php';
include 'sidebar.php';
?>

<div class="px-4 sm:px-6 lg:px-8 py-8 w-full">
    <div class="mb-8">
        <div class="bg-gradient-to-r from-blue-600 to-indigo-600 rounded-2xl shadow-lg overflow-hidden">
            <div class="px-6 py-8 sm:px-8">
                <h4 class="text-xl sm:text-2xl font-bold text-white mb-2">
                    Welcome back, <?php echo htmlspecialchars($_SESSION['full_name']); ?>!
                </h4>
                <p class="text-blue-100 text-sm sm:text-base">
                    Here's your work overview for today.
                </p>
            </div>
        </div>
    </div>

    <!-- Stats -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
        <div class="bg-white rounded-xl shadow-md hover:shadow-xl transition-all duration-300 overflow-hidden border-l-4 border-blue-500">
            <div class="p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-blue-600 uppercase tracking-wide">My Projects</p>
                        <p class="text-2xl font-bold text-gray-800 mt-2"><?php echo $total_projects; ?></p>
                    </div>
                    <div class="bg-blue-100 rounded-full p-3">
                        <i class="fas fa-building text-blue-600 text-xl"></i>
                    </div>
                </div>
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
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-md hover:shadow-xl transition-all duration-300 overflow-hidden border-l-4 border-green-500">
            <div class="p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-green-600 uppercase tracking-wide">Completed Tasks</p>
                        <p class="text-2xl font-bold text-gray-800 mt-2"><?php echo $completed_tasks; ?></p>
                    </div>
                    <div class="bg-green-100 rounded-full p-3">
                        <i class="fas fa-check-circle text-green-600 text-xl"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-md hover:shadow-xl transition-all duration-300 overflow-hidden border-l-4 border-teal-500">
            <div class="p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-teal-600 uppercase tracking-wide">Present This Month</p>
                        <p class="text-2xl font-bold text-gray-800 mt-2"><?php echo $present_days; ?></p>
                    </div>
                    <div class="bg-teal-100 rounded-full p-3">
                        <i class="fas fa-calendar-check text-teal-600 text-xl"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Salary Overview Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-6 mb-8">
        <div class="bg-gradient-to-br from-amber-50 to-amber-100 rounded-xl shadow-md p-6 border border-amber-200">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-semibold text-amber-700 uppercase tracking-wide">Remaining Wages (Unpaid)</p>
                    <p class="text-2xl font-bold text-amber-800 mt-2"><?php echo number_format($available_balance); ?> RWF</p>
                </div>
                <div class="bg-amber-200 rounded-full p-3">
                    <i class="fas fa-coins text-amber-700 text-xl"></i>
                </div>
            </div>
            <p class="text-xs text-amber-600 mt-2">Total earned minus total paid</p>
        </div>
        <div class="bg-gradient-to-br from-green-50 to-green-100 rounded-xl shadow-md p-6 border border-green-200">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-semibold text-green-700 uppercase tracking-wide">Total Earned Salary</p>
                    <p class="text-2xl font-bold text-green-800 mt-2"><?php echo number_format($total_earned); ?> RWF</p>
                </div>
                <div class="bg-green-200 rounded-full p-3">
                    <i class="fas fa-wallet text-green-700 text-xl"></i>
                </div>
            </div>
            <p class="text-xs text-green-600 mt-2">All-time earnings from attendance</p>
        </div>
        <div class="bg-gradient-to-br from-blue-50 to-blue-100 rounded-xl shadow-md p-6 border border-blue-200">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-semibold text-blue-700 uppercase tracking-wide">Total Paid Salary</p>
                    <p class="text-2xl font-bold text-blue-800 mt-2"><?php echo number_format($total_paid); ?> RWF</p>
                </div>
                <div class="bg-blue-200 rounded-full p-3">
                    <i class="fas fa-hand-holding-usd text-blue-700 text-xl"></i>
                </div>
            </div>
            <p class="text-xs text-blue-600 mt-2">Amount already disbursed</p>
        </div>
    </div>

    <!-- Today's Attendance Status -->
    <div class="bg-white rounded-xl shadow-md p-6 mb-8">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-lg font-semibold text-gray-800">Today's Attendance</h3>
            <span class="text-sm text-gray-500"><?php echo date('l, F d, Y'); ?></span>
        </div>
        <?php if ($today_attendance): ?>
            <div class="flex items-center space-x-3">
                <span class="px-3 py-1 rounded-full text-sm font-medium
                    <?php echo $today_attendance['status'] == 'present' ? 'bg-green-100 text-green-700' :
                        ($today_attendance['status'] == 'late' ? 'bg-yellow-100 text-yellow-700' :
                        ($today_attendance['status'] == 'half_day' ? 'bg-orange-100 text-orange-700' :
                        'bg-red-100 text-red-700')); ?>">
                    <?php echo ucfirst($today_attendance['status']); ?>
                </span>
                <?php if ($today_attendance['check_in']): ?>
                    <span class="text-sm text-gray-600">Check-in: <?php echo date('h:i A', strtotime($today_attendance['check_in'])); ?></span>
                <?php endif; ?>
                <?php if ($today_attendance['check_out']): ?>
                    <span class="text-sm text-gray-600">Check-out: <?php echo date('h:i A', strtotime($today_attendance['check_out'])); ?></span>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <p class="text-sm text-gray-500">No attendance record for today.</p>
        <?php endif; ?>
    </div>

    <div class="grid lg:grid-cols-2 gap-8">
        <!-- Recent Tasks -->
        <div class="bg-white rounded-xl shadow-md overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center">
                <h3 class="text-lg font-semibold text-gray-800">Recent Tasks</h3>
                <a href="tasks.php" class="text-sm text-blue-600 hover:underline">View All</a>
            </div>
            <div class="p-6">
                <?php if (count($recent_tasks) > 0): ?>
                    <?php foreach ($recent_tasks as $task): ?>
                    <div class="flex items-center justify-between py-3 border-b border-gray-50 last:border-0">
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-medium text-gray-800 truncate"><?php echo htmlspecialchars($task['task_name']); ?></p>
                            <p class="text-xs text-gray-500">
                                <?php echo htmlspecialchars($task['project_name'] ?? 'No project'); ?>
                                &middot; <?php echo date('M d', strtotime($task['created_at'])); ?>
                            </p>
                        </div>
                        <span class="ml-3 px-2 py-1 rounded-full text-xs font-medium
                            <?php echo $task['status'] == 'completed' ? 'bg-green-100 text-green-700' :
                                ($task['status'] == 'in_progress' ? 'bg-blue-100 text-blue-700' :
                                'bg-yellow-100 text-yellow-700'); ?>">
                            <?php echo ucfirst(str_replace('_', ' ', $task['status'])); ?>
                        </span>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="text-sm text-gray-500 text-center py-4">No tasks assigned yet.</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Recent Notifications -->
        <div class="bg-white rounded-xl shadow-md overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center">
                <h3 class="text-lg font-semibold text-gray-800">Notifications</h3>
                <a href="notifications.php" class="text-sm text-blue-600 hover:underline">View All</a>
            </div>
            <div class="p-6">
                <?php if (count($recent_notifications) > 0): ?>
                    <?php foreach ($recent_notifications as $note): ?>
                    <div class="flex items-start space-x-3 py-3 border-b border-gray-50 last:border-0">
                        <div class="flex-shrink-0 w-8 h-8 bg-blue-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-bell text-blue-600 text-sm"></i>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-medium text-gray-800"><?php echo htmlspecialchars($note['title'] ?? ''); ?></p>
                            <p class="text-xs text-gray-500"><?php echo htmlspecialchars($note['message'] ?? ''); ?></p>
                            <p class="text-xs text-gray-400 mt-1"><?php echo date('M d, h:i A', strtotime($note['created_at'])); ?></p>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="text-sm text-gray-500 text-center py-4">No notifications yet.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
