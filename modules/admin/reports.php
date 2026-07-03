<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../../auth/login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

$report_type = $_GET['type'] ?? 'financial';
$date_from = $_GET['date_from'] ?? date('Y-m-01');
$date_to = $_GET['date_to'] ?? date('Y-m-d');
$project_filter = $_GET['project_id'] ?? '';

$projects = $db->query("SELECT id, project_name FROM projects ORDER BY project_name")->fetchAll(PDO::FETCH_ASSOC);

// Financial Report
$financial_data = [];
if ($report_type == 'financial') {
    $query = "SELECT p.id, p.project_name, p.budget, p.status,
              COALESCE(SUM(CASE WHEN e.status != 'cancelled' THEN e.amount END), 0) as total_spent,
              COUNT(DISTINCT e.id) as expense_count
              FROM projects p
              LEFT JOIN expenses e ON e.project_id = p.id AND e.expense_date BETWEEN :from1 AND :to1
              WHERE 1=1";
    if ($project_filter) $query .= " AND p.id = :pid1";
    $query .= " GROUP BY p.id ORDER BY p.created_at DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(":from1", $date_from);
    $stmt->bindParam(":to1", $date_to);
    if ($project_filter) $stmt->bindParam(":pid1", $project_filter);
    $stmt->execute();
    $financial_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totals = ['budget' => 0, 'spent' => 0];
    foreach ($financial_data as $r) { $totals['budget'] += $r['budget']; $totals['spent'] += $r['total_spent']; }
}

// Project Status Report
$project_status = [];
if ($report_type == 'project_status') {
    $query = "SELECT p.*, u.full_name as manager_name,
              COUNT(DISTINCT t.id) as task_count,
              SUM(CASE WHEN t.status = 'completed' THEN 1 ELSE 0 END) as completed_tasks,
              COALESCE(SUM(e.amount), 0) as total_expense
              FROM projects p
              LEFT JOIN users u ON p.manager_id = u.id
              LEFT JOIN tasks t ON t.project_id = p.id
              LEFT JOIN expenses e ON e.project_id = p.id AND e.status != 'cancelled'
              WHERE p.created_at BETWEEN :from2 AND :to2";
    if ($project_filter) $query .= " AND p.id = :pid2";
    $query .= " GROUP BY p.id ORDER BY p.created_at DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(":from2", $date_from);
    $stmt->bindParam(":to2", $date_to);
    if ($project_filter) $stmt->bindParam(":pid2", $project_filter);
    $stmt->execute();
    $project_status = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Task Report
$task_data = [];
if ($report_type == 'tasks') {
    $query = "SELECT t.*, p.project_name, u.full_name as assigned_name
              FROM tasks t
              LEFT JOIN projects p ON t.project_id = p.id
              LEFT JOIN users u ON t.assigned_to = u.id
              WHERE t.created_at BETWEEN :from3 AND :to3";
    $params = [':from3' => $date_from, ':to3' => $date_to];
    if ($project_filter) { $query .= " AND t.project_id = :pid3"; $params[':pid3'] = $project_filter; }
    $query .= " ORDER BY t.created_at DESC";
    $stmt = $db->prepare($query);
    foreach ($params as $k => $v) $stmt->bindValue($k, $v);
    $stmt->execute();
    $task_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $task_stats = ['pending' => 0, 'in_progress' => 0, 'completed' => 0, 'cancelled' => 0];
    foreach ($task_data as $t) { $task_stats[$t['status']] = ($task_stats[$t['status']] ?? 0) + 1; }
}

// Material Report
$material_data = [];
if ($report_type == 'materials') {
    $query = "SELECT m.*
              FROM materials m
              WHERE m.created_at BETWEEN :from4 AND :to4
              ORDER BY m.created_at DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(":from4", $date_from);
    $stmt->bindParam(":to4", $date_to);
    $stmt->execute();
    $material_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Worker Report
$worker_data = [];
if ($report_type == 'workers') {
    $query = "SELECT u.id, u.full_name, u.department, u.status,
              COALESCE(w.daily_rate, 25000) as daily_rate,
              COUNT(DISTINCT a.id) as attendance_days,
              SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as days_present,
              COUNT(DISTINCT t.id) as total_tasks,
              SUM(CASE WHEN t.status = 'completed' THEN 1 ELSE 0 END) as completed_tasks
              FROM users u
              LEFT JOIN workers w ON w.user_id = u.id
              LEFT JOIN attendance a ON a.user_id = u.id AND a.date BETWEEN :from5 AND :to5
              LEFT JOIN tasks t ON t.assigned_to = u.id AND t.created_at BETWEEN :from6 AND :to6
              WHERE " . staffRoleFilter('u') . "
              GROUP BY u.id
              ORDER BY u.full_name ASC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(":from5", $date_from);
    $stmt->bindParam(":to5", $date_to);
    $stmt->bindParam(":from6", $date_from);
    $stmt->bindParam(":to6", $date_to);
    $stmt->execute();
    $worker_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

include '../../includes/header.php';
include '../../includes/sidebar.php';
?>

<style>
    .stat-card { background: white; border-radius: 12px; border: 1px solid #e2e8f0; padding: 15px; transition: all 0.2s; }
    .stat-card:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
    .btn-primary { background: #1A3C5E; color: white; padding: 8px 16px; border-radius: 8px; border: none; cursor: pointer; transition: background 0.2s; }
    .btn-primary:hover { background: #0F2A44; }
    .btn-secondary { background: #e2e8f0; color: #333; padding: 8px 16px; border-radius: 8px; border: none; cursor: pointer; }
    .report-tab { padding: 8px 16px; border-radius: 8px; font-size: 13px; font-weight: 500; cursor: pointer; transition: all 0.2s; border: 1px solid #e2e8f0; color: #64748b; background: white; }
    .report-tab:hover { border-color: #1A3C5E; color: #1A3C5E; }
    .report-tab.active { background: #1A3C5E; color: white; border-color: #1A3C5E; }
    .filter-input { border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 12px; font-size: 13px; }
    .progress-bar { height: 6px; border-radius: 3px; background: #e2e8f0; overflow: hidden; }
    .progress-fill { height: 100%; border-radius: 3px; }
</style>

<div class="p-6">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Reports</h1>
            <p class="text-gray-500">View and export project reports</p>
        </div>
        <button onclick="window.print()" class="btn-primary flex items-center gap-2"><i class="fas fa-print"></i> Print</button>
    </div>

    <!-- Report Type Tabs -->
    <div class="flex flex-wrap gap-2 mb-6">
        <a href="?type=financial&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>" class="report-tab <?php echo $report_type == 'financial' ? 'active' : ''; ?>"><i class="fas fa-coins mr-1"></i> Financial</a>
        <a href="?type=project_status&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>" class="report-tab <?php echo $report_type == 'project_status' ? 'active' : ''; ?>"><i class="fas fa-building mr-1"></i> Project Status</a>
        <a href="?type=tasks&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>" class="report-tab <?php echo $report_type == 'tasks' ? 'active' : ''; ?>"><i class="fas fa-tasks mr-1"></i> Tasks</a>
        <a href="?type=materials&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>" class="report-tab <?php echo $report_type == 'materials' ? 'active' : ''; ?>"><i class="fas fa-boxes mr-1"></i> Materials</a>
        <a href="?type=workers&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>" class="report-tab <?php echo $report_type == 'workers' ? 'active' : ''; ?>"><i class="fas fa-users mr-1"></i> Workers</a>
    </div>

    <!-- Filters -->
    <div class="bg-white rounded-xl border border-gray-200 p-4 mb-6">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <input type="hidden" name="type" value="<?php echo $report_type; ?>">
            <div>
                <label class="block text-xs text-gray-500 mb-1">From</label>
                <input type="date" name="date_from" value="<?php echo $date_from; ?>" class="filter-input">
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">To</label>
                <input type="date" name="date_to" value="<?php echo $date_to; ?>" class="filter-input">
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Project</label>
                <select name="project_id" class="filter-input">
                    <option value="">All Projects</option>
                    <?php foreach ($projects as $p): ?>
                    <option value="<?php echo $p['id']; ?>" <?php echo $project_filter == $p['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($p['project_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn-primary">Generate</button>
            <?php if ($date_from != date('Y-m-01') || $date_to != date('Y-m-d') || $project_filter): ?>
            <a href="reports.php?type=<?php echo $report_type; ?>" class="btn-secondary">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <!-- Financial Report -->
    <?php if ($report_type == 'financial'): ?>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
        <div class="stat-card"><p class="text-gray-500 text-xs">Total Budget</p><p class="text-2xl font-bold text-gray-800"><?php echo number_format($totals['budget']); ?> RWF</p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">Total Spent</p><p class="text-2xl font-bold text-blue-600"><?php echo number_format($totals['spent']); ?> RWF</p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">Remaining</p><p class="text-2xl font-bold text-green-600"><?php echo number_format($totals['budget'] - $totals['spent']); ?> RWF</p></div>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50">
                    <tr class="border-b">
                        <th class="px-4 py-3 text-left">Project</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Budget (RWF)</th>
                        <th class="px-4 py-3 text-right">Spent (RWF)</th>
                        <th class="px-4 py-3 text-right">Remaining (RWF)</th>
                        <th class="px-4 py-3 text-center">Utilization</th>
                        <th class="px-4 py-3 text-right">Expenses</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($financial_data) > 0): ?>
                        <?php foreach ($financial_data as $r):
                            $pct = $r['budget'] > 0 ? round(($r['total_spent'] / $r['budget']) * 100) : 0;
                            $rem = $r['budget'] - $r['total_spent'];
                        ?>
                        <tr class="border-b hover:bg-gray-50">
                            <td class="px-4 py-3 font-medium text-gray-800"><?php echo htmlspecialchars($r['project_name']); ?></td>
                            <td class="px-4 py-3"><span class="px-2 py-1 text-xs rounded-full <?php echo $r['status'] == 'completed' ? 'bg-purple-100 text-purple-700' : ($r['status'] == 'ongoing' ? 'bg-green-100 text-green-700' : 'bg-yellow-100 text-yellow-700'); ?>"><?php echo ucfirst($r['status']); ?></span></td>
                            <td class="px-4 py-3 text-right"><?php echo number_format($r['budget']); ?></td>
                            <td class="px-4 py-3 text-right text-blue-600"><?php echo number_format($r['total_spent']); ?></td>
                            <td class="px-4 py-3 text-right <?php echo $rem >= 0 ? 'text-green-600' : 'text-red-600'; ?>"><?php echo number_format($rem); ?></td>
                            <td class="px-4 py-3 text-center">
                                <div class="flex items-center gap-2 justify-center">
                                    <div class="progress-bar w-20"><div class="progress-fill <?php echo $pct > 80 ? 'bg-red-500' : ($pct > 60 ? 'bg-yellow-500' : 'bg-blue-500'); ?>" style="width: <?php echo min($pct, 100); ?>%"></div></div>
                                    <span class="text-xs text-gray-500"><?php echo $pct; ?>%</span>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right text-gray-600"><?php echo $r['expense_count']; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                    <tr><td colspan="7" class="text-center py-10 text-gray-400">No data for the selected period</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Project Status Report -->
    <?php elseif ($report_type == 'project_status'): ?>
    <?php
        $status_counts = ['planning' => 0, 'ongoing' => 0, 'completed' => 0, 'on_hold' => 0];
        foreach ($project_status as $p) $status_counts[$p['status']] = ($status_counts[$p['status']] ?? 0) + 1;
    ?>
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
        <div class="stat-card"><p class="text-gray-500 text-xs">Total Projects</p><p class="text-2xl font-bold text-gray-800"><?php echo count($project_status); ?></p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">Ongoing</p><p class="text-2xl font-bold text-green-600"><?php echo $status_counts['ongoing']; ?></p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">Completed</p><p class="text-2xl font-bold text-purple-600"><?php echo $status_counts['completed']; ?></p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">Planning / On Hold</p><p class="text-2xl font-bold text-yellow-600"><?php echo $status_counts['planning'] + $status_counts['on_hold']; ?></p></div>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50">
                    <tr class="border-b">
                        <th class="px-4 py-3 text-left">Project</th>
                        <th class="px-4 py-3 text-left">Manager</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Budget</th>
                        <th class="px-4 py-3 text-right">Spent</th>
                        <th class="px-4 py-3 text-center">Tasks</th>
                        <th class="px-4 py-3 text-center">Completed</th>
                        <th class="px-4 py-3 text-center">Completion</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($project_status) > 0): ?>
                        <?php foreach ($project_status as $p):
                            $completion = $p['task_count'] > 0 ? round(($p['completed_tasks'] / $p['task_count']) * 100) : 0;
                        ?>
                        <tr class="border-b hover:bg-gray-50">
                            <td class="px-4 py-3 font-medium text-gray-800"><?php echo htmlspecialchars($p['project_name']); ?></td>
                            <td class="px-4 py-3 text-gray-600"><?php echo htmlspecialchars($p['manager_name'] ?? 'Unassigned'); ?></td>
                            <td class="px-4 py-3"><span class="px-2 py-1 text-xs rounded-full <?php echo $p['status'] == 'completed' ? 'bg-purple-100 text-purple-700' : ($p['status'] == 'ongoing' ? 'bg-green-100 text-green-700' : 'bg-yellow-100 text-yellow-700'); ?>"><?php echo ucfirst($p['status']); ?></span></td>
                            <td class="px-4 py-3 text-right"><?php echo number_format($p['budget']); ?></td>
                            <td class="px-4 py-3 text-right text-blue-600"><?php echo number_format($p['total_expense']); ?></td>
                            <td class="px-4 py-3 text-center"><?php echo $p['task_count']; ?></td>
                            <td class="px-4 py-3 text-center text-green-600"><?php echo $p['completed_tasks']; ?></td>
                            <td class="px-4 py-3 text-center">
                                <div class="flex items-center gap-2 justify-center">
                                    <div class="progress-bar w-16"><div class="progress-fill bg-green-500" style="width: <?php echo $completion; ?>%"></div></div>
                                    <span class="text-xs text-gray-500"><?php echo $completion; ?>%</span>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                    <tr><td colspan="8" class="text-center py-10 text-gray-400">No data for the selected period</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Tasks Report -->
    <?php elseif ($report_type == 'tasks'): ?>
    <?php $task_total = array_sum($task_stats); ?>
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
        <div class="stat-card"><p class="text-gray-500 text-xs">Total Tasks</p><p class="text-2xl font-bold text-gray-800"><?php echo $task_total; ?></p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">Pending</p><p class="text-2xl font-bold text-yellow-600"><?php echo $task_stats['pending']; ?></p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">In Progress</p><p class="text-2xl font-bold text-blue-600"><?php echo $task_stats['in_progress']; ?></p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">Completed</p><p class="text-2xl font-bold text-green-600"><?php echo $task_stats['completed']; ?></p></div>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50">
                    <tr class="border-b">
                        <th class="px-4 py-3 text-left">Task</th>
                        <th class="px-4 py-3 text-left">Project</th>
                        <th class="px-4 py-3 text-left">Assigned To</th>
                        <th class="px-4 py-3 text-left">Priority</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-left">Due Date</th>
                        <th class="px-4 py-3 text-left">Created</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($task_data) > 0): ?>
                        <?php foreach ($task_data as $t): ?>
                        <tr class="border-b hover:bg-gray-50">
                            <td class="px-4 py-3 font-medium text-gray-800"><?php echo htmlspecialchars($t['task_name']); ?></td>
                            <td class="px-4 py-3 text-gray-600"><?php echo htmlspecialchars($t['project_name'] ?? '-'); ?></td>
                            <td class="px-4 py-3 text-gray-600"><?php echo htmlspecialchars($t['assigned_name'] ?? 'Unassigned'); ?></td>
                            <td class="px-4 py-3"><span class="px-2 py-1 text-xs rounded-full <?php echo $t['priority'] == 'high' ? 'bg-red-100 text-red-700' : ($t['priority'] == 'medium' ? 'bg-yellow-100 text-yellow-700' : 'bg-green-100 text-green-700'); ?>"><?php echo ucfirst($t['priority']); ?></span></td>
                            <td class="px-4 py-3"><span class="px-2 py-1 text-xs rounded-full <?php echo $t['status'] == 'completed' ? 'bg-green-100 text-green-700' : ($t['status'] == 'in_progress' ? 'bg-blue-100 text-blue-700' : 'bg-yellow-100 text-yellow-700'); ?>"><?php echo ucfirst(str_replace('_', ' ', $t['status'])); ?></span></td>
                            <td class="px-4 py-3 text-gray-600"><?php echo $t['due_date'] ? date('d M Y', strtotime($t['due_date'])) : '-'; ?></td>
                            <td class="px-4 py-3 text-gray-500"><?php echo date('d M Y', strtotime($t['created_at'])); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                    <tr><td colspan="7" class="text-center py-10 text-gray-400">No tasks found for the selected period</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Materials Report -->
    <?php elseif ($report_type == 'materials'): ?>
    <?php
        $mat_total = array_sum(array_map(fn($m) => $m['quantity'] * $m['unit_price'], $material_data));
        $mat_qty = array_sum(array_column($material_data, 'quantity'));
    ?>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
        <div class="stat-card"><p class="text-gray-500 text-xs">Total Items</p><p class="text-2xl font-bold text-gray-800"><?php echo count($material_data); ?></p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">Total Quantity</p><p class="text-2xl font-bold text-blue-600"><?php echo number_format($mat_qty); ?></p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">Total Cost</p><p class="text-2xl font-bold text-purple-600"><?php echo number_format($mat_total); ?> RWF</p></div>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50">
                    <tr class="border-b">
                        <th class="px-4 py-3 text-left">Material</th>
                        <th class="px-4 py-3 text-left">Category</th>
                        <th class="px-4 py-3 text-right">Quantity</th>
                        <th class="px-4 py-3 text-right">Unit Price</th>
                        <th class="px-4 py-3 text-right">Total Cost</th>
                        <th class="px-4 py-3 text-left">Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($material_data) > 0): ?>
                        <?php foreach ($material_data as $m): ?>
                        <tr class="border-b hover:bg-gray-50">
                            <td class="px-4 py-3 font-medium text-gray-800"><?php echo htmlspecialchars($m['material_name']); ?></td>
                            <td class="px-4 py-3 text-gray-600"><?php echo htmlspecialchars($m['category'] ?? 'General'); ?></td>
                            <td class="px-4 py-3 text-right"><?php echo number_format($m['quantity']); ?></td>
                            <td class="px-4 py-3 text-right"><?php echo number_format($m['unit_price']); ?> RWF</td>
                            <td class="px-4 py-3 text-right font-medium"><?php echo number_format($m['quantity'] * $m['unit_price']); ?> RWF</td>
                            <td class="px-4 py-3 text-gray-500"><?php echo date('d M Y', strtotime($m['created_at'])); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                    <tr><td colspan="6" class="text-center py-10 text-gray-400">No materials found for the selected period</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Workers Report -->
    <?php elseif ($report_type == 'workers'): ?>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
        <div class="stat-card"><p class="text-gray-500 text-xs">Total Workers</p><p class="text-2xl font-bold text-gray-800"><?php echo count($worker_data); ?></p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">Active</p><p class="text-2xl font-bold text-green-600"><?php echo count(array_filter($worker_data, fn($w) => $w['status'] == 'active')); ?></p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">Avg Attendance</p><p class="text-2xl font-bold text-blue-600"><?php echo count($worker_data) > 0 ? round(array_sum(array_column($worker_data, 'days_present')) / count($worker_data)) : 0; ?> days</p></div>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50">
                    <tr class="border-b">
                        <th class="px-4 py-3 text-left">Worker</th>
                        <th class="px-4 py-3 text-left">Department</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Daily Rate</th>
                        <th class="px-4 py-3 text-center">Attendance</th>
                        <th class="px-4 py-3 text-center">Tasks</th>
                        <th class="px-4 py-3 text-center">Completed</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($worker_data) > 0): ?>
                        <?php foreach ($worker_data as $w):
                            $att_pct = $w['attendance_days'] > 0 ? round(($w['days_present'] / $w['attendance_days']) * 100) : 0;
                        ?>
                        <tr class="border-b hover:bg-gray-50">
                            <td class="px-4 py-3 font-medium text-gray-800"><?php echo htmlspecialchars($w['full_name']); ?></td>
                            <td class="px-4 py-3 text-gray-600"><?php echo htmlspecialchars($w['department'] ?? 'General'); ?></td>
                            <td class="px-4 py-3"><span class="px-2 py-1 text-xs rounded-full <?php echo $w['status'] == 'active' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>"><?php echo ucfirst($w['status']); ?></span></td>
                            <td class="px-4 py-3 text-right"><?php echo number_format($w['daily_rate']); ?> RWF</td>
                            <td class="px-4 py-3 text-center">
                                <div class="flex items-center gap-2 justify-center">
                                    <div class="progress-bar w-16"><div class="progress-fill bg-green-500" style="width: <?php echo $att_pct; ?>%"></div></div>
                                    <span class="text-xs text-gray-500"><?php echo $w['days_present']; ?>/<?php echo $w['attendance_days']; ?></span>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-center"><?php echo $w['total_tasks']; ?></td>
                            <td class="px-4 py-3 text-center text-green-600"><?php echo $w['completed_tasks']; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                    <tr><td colspan="7" class="text-center py-10 text-gray-400">No worker data found for the selected period</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php include '../../includes/footer.php'; ?>
