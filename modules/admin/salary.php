<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../../auth/login.php");
    exit();
}
$boss_roles = ['admin', 'owner', 'ceo', 'vice_ceo', 'comptable'];
if (!in_array($_SESSION['role'], $boss_roles)) {
    header("Location: ../dashboard.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

$error = '';
$success = '';

// Handle Bulk Daily Rate Update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'bulk_daily_rate') {
    $worker_ids_input = $_POST['worker_ids'] ?? '';
    $worker_ids = is_array($worker_ids_input) ? $worker_ids_input : array_filter(explode(',', $worker_ids_input));
    $daily_rate_amount = floatval($_POST['daily_rate_amount'] ?? 0);

    if (empty($worker_ids)) {
        $error = "Please select at least one worker";
    } elseif ($daily_rate_amount <= 0) {
        $error = "Please enter a valid daily rate amount";
    } else {
        try {
            $updated_count = 0;
            foreach ($worker_ids as $worker_id) {
                $check_exists = $db->prepare("SELECT id FROM workers WHERE user_id = ?");
                $check_exists->execute([$worker_id]);

                if ($check_exists->rowCount() > 0) {
                    $stmt = $db->prepare("UPDATE workers SET daily_rate = ? WHERE user_id = ?");
                    $stmt->execute([$daily_rate_amount, $worker_id]);
                } else {
                    $stmt = $db->prepare("INSERT INTO workers (user_id, daily_rate, status) VALUES (?, ?, 'active')");
                    $stmt->execute([$worker_id, $daily_rate_amount]);
                }
                $updated_count++;
            }
            $success = "Daily rate updated for $updated_count worker(s)!";
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

// Handle Individual Daily Rate Update via AJAX
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    if (isset($_POST['update_daily_rate']) && isset($_POST['worker_id']) && isset($_POST['daily_rate'])) {
        $worker_id = $_POST['worker_id'];
        $daily_rate = floatval($_POST['daily_rate']);

        $check = $db->prepare("SELECT id FROM workers WHERE user_id = ?");
        $check->execute([$worker_id]);

        if ($check->rowCount() > 0) {
            $stmt = $db->prepare("UPDATE workers SET daily_rate = ? WHERE user_id = ?");
            $ok = $stmt->execute([$daily_rate, $worker_id]);
        } else {
            $stmt = $db->prepare("INSERT INTO workers (user_id, daily_rate, status) VALUES (?, ?, 'active')");
            $ok = $stmt->execute([$worker_id, $daily_rate]);
        }

        if ($ok) {
            echo json_encode(['success' => true, 'message' => 'Daily rate updated successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update daily rate']);
        }
        exit;
    }
}

// Handle Salary Payment
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'pay_salary') {
    $pay_worker_id = $_POST['pay_worker_id'] ?? 0;
    $pay_amount = floatval($_POST['pay_amount'] ?? 0);
    $pay_method = $_POST['pay_method'] ?? 'cash';
    $pay_notes = trim($_POST['pay_notes'] ?? '');

    if ($pay_worker_id <= 0 || $pay_amount <= 0) {
        $error = "Please select a worker and enter a valid amount.";
    } else {
        try {
            // Check worker's unpaid balance
            $stmt = $db->prepare("SELECT COALESCE(total_earned_salary, 0) as earned, COALESCE(total_paid_salary, 0) as paid FROM workers WHERE user_id = ?");
            $stmt->execute([$pay_worker_id]);
            $w = $stmt->fetch(PDO::FETCH_ASSOC);
            $unpaid = floatval($w['earned']) - floatval($w['paid']);

            if ($pay_amount > $unpaid) {
                $error = "Payment amount (".number_format($pay_amount)." RWF) exceeds unpaid balance (".number_format($unpaid)." RWF).";
            } else {
                // Check company budget
                $budget = $db->query("SELECT COALESCE(available_budget, 0) FROM company_budget LIMIT 1")->fetchColumn();
                if ($pay_amount > floatval($budget)) {
                    $error = "Insufficient company budget. Available: ".number_format($budget)." RWF.";
                } else {
                    $db->beginTransaction();

                    // Insert payment record
                    $stmt = $db->prepare("INSERT INTO salary_payments (worker_user_id, amount, payment_date, payment_method, notes, paid_by) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$pay_worker_id, $pay_amount, date('Y-m-d'), $pay_method, $pay_notes, $_SESSION['user_id']]);

                    // Update worker's total_paid_salary
                    $stmt = $db->prepare("UPDATE workers SET total_paid_salary = total_paid_salary + ? WHERE user_id = ?");
                    $stmt->execute([$pay_amount, $pay_worker_id]);

                    // Deduct from company budget
                    $db->exec("UPDATE company_budget SET available_budget = available_budget - $pay_amount");

                    // Log activity
                    $worker_name = $db->prepare("SELECT full_name FROM users WHERE id = ?");
                    $worker_name->execute([$pay_worker_id]);
                    $wname = $worker_name->fetchColumn();
                    logActivity($_SESSION['user_id'], 'salary_payment', "Paid ".number_format($pay_amount)." RWF salary to $wname");

                    $db->commit();
                    $success = "Salary payment of ".number_format($pay_amount)." RWF processed successfully!";
                }
            }
        } catch (PDOException $e) {
            $db->rollBack();
            $error = "Payment error: " . $e->getMessage();
        }
    }
}

// AJAX: Get worker salary details
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    if (isset($_GET['get_worker_salary']) && is_numeric($_GET['get_worker_salary'])) {
        $wid = $_GET['get_worker_salary'];
        $stmt = $db->prepare("SELECT u.full_name, COALESCE(w.total_earned_salary, 0) as earned, COALESCE(w.total_paid_salary, 0) as paid FROM users u LEFT JOIN workers w ON w.user_id = u.id WHERE u.id = ?");
        $stmt->execute([$wid]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($data) {
            $data['unpaid'] = floatval($data['earned']) - floatval($data['paid']);
            echo json_encode(['success' => true, 'data' => $data]);
        } else {
            echo json_encode(['success' => false]);
        }
        exit;
    }
}

$month = $_GET['month'] ?? date('Y-m');
$worker_filter = $_GET['worker_id'] ?? '';
$view = $_GET['view'] ?? 'summary';

$date_from = $month . '-01';
$date_to = date('Y-m-t', strtotime($date_from));

$workers_list = $db->query("SELECT u.id, u.full_name FROM users u WHERE " . staffRoleFilter('u') . " ORDER BY u.full_name")->fetchAll(PDO::FETCH_ASSOC);

// Calculate total earned/paid from workers table (all-time)
$all_time_stmt = $db->query("SELECT COALESCE(SUM(total_earned_salary), 0) as total_earned_all, COALESCE(SUM(total_paid_salary), 0) as total_paid_all FROM workers");
$all_time = $all_time_stmt->fetch(PDO::FETCH_ASSOC);
$total_earned_all = floatval($all_time['total_earned_all']);
$total_paid_all = floatval($all_time['total_paid_all']);
$total_unpaid_all = $total_earned_all - $total_paid_all;

// Calculate salary per worker for the period (uses snapshot daily_rate from attendance)
$query = "SELECT u.id, u.full_name, u.department, u.employee_id,
                 COALESCE(w.daily_rate, 0) as daily_rate,
                 COALESCE(w.total_earned_salary, 0) as total_earned_salary,
                 COALESCE(w.total_paid_salary, 0) as total_paid_salary,
                 COUNT(a.id) as total_days,
                 SUM(CASE WHEN a.status IN ('present','late') THEN 1 ELSE 0 END) as present_days,
                 SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent_days,
                 SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late_days,
                 SUM(CASE WHEN a.status = 'half_day' THEN 0.5 ELSE 0 END) as half_days,
                 SUM(
                     CASE WHEN a.status IN ('present','late') THEN COALESCE(a.daily_rate, w.daily_rate, 0)
                          WHEN a.status = 'half_day' THEN COALESCE(a.daily_rate, w.daily_rate, 0) * 0.5
                          ELSE 0 END
                 ) as total_wage
          FROM users u
          LEFT JOIN workers w ON w.user_id = u.id
          LEFT JOIN attendance a ON a.user_id = u.id AND a.date BETWEEN :from1 AND :to1
          WHERE " . staffRoleFilter('u');
if ($worker_filter) $query .= " AND u.id = :wid1";
$query .= " GROUP BY u.id ORDER BY u.full_name ASC";
$stmt = $db->prepare($query);
$stmt->bindParam(":from1", $date_from);
$stmt->bindParam(":to1", $date_to);
if ($worker_filter) $stmt->bindParam(":wid1", $worker_filter);
$stmt->execute();
$workers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_payroll = array_sum(array_column($workers, 'total_wage'));
$total_present = array_sum(array_column($workers, 'present_days'));

// Detailed attendance for a single worker
$detail_records = [];
if ($view == 'detail' && $worker_filter) {
    $stmt = $db->prepare("SELECT a.*, COALESCE(a.daily_rate, (SELECT daily_rate FROM workers WHERE user_id = :uid2), 0) as eff_rate FROM attendance a WHERE a.user_id = :uid AND a.date BETWEEN :from2 AND :to2 ORDER BY a.date DESC");
    $stmt->bindParam(":uid2", $worker_filter);
    $stmt->bindParam(":uid", $worker_filter);
    $stmt->bindParam(":from2", $date_from);
    $stmt->bindParam(":to2", $date_to);
    $stmt->execute();
    $detail_records = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

include '../../includes/header.php';
include '../../includes/sidebar.php';
?>

<style>
    .stat-card { background: white; border-radius: 12px; border: 1px solid #e2e8f0; padding: 15px; transition: all 0.2s; }
    .stat-card:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
    .view-tab { padding: 8px 16px; border-radius: 8px; font-size: 13px; font-weight: 500; cursor: pointer; transition: all 0.2s; border: 1px solid #e2e8f0; color: #64748b; background: white; text-decoration: none; display: inline-block; }
    .view-tab:hover { border-color: #1A3C5E; color: #1A3C5E; }
    .view-tab.active { background: #1A3C5E; color: white; border-color: #1A3C5E; }
    .filter-input { border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 12px; font-size: 13px; }
</style>

<div class="p-6">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Payroll</h1>
            <p class="text-gray-500">Worker salary calculation and attendance summary</p>
        </div>
        <div class="flex gap-2">
            <a href="?month=<?php echo date('Y-m', strtotime($month . '-1 month')); ?>&worker_id=<?php echo $worker_filter; ?>" class="view-tab"><i class="fas fa-chevron-left"></i></a>
            <span class="view-tab font-bold"><?php echo date('F Y', strtotime($date_from)); ?></span>
            <a href="?month=<?php echo date('Y-m', strtotime($month . '+1 month')); ?>&worker_id=<?php echo $worker_filter; ?>" class="view-tab"><i class="fas fa-chevron-right"></i></a>
        </div>
    </div>

    <!-- Filters -->
    <div class="bg-white rounded-xl border border-gray-200 p-4 mb-6">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <div>
                <label class="block text-xs text-gray-500 mb-1">Month</label>
                <input type="month" name="month" value="<?php echo $month; ?>" class="filter-input">
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Worker</label>
                <select name="worker_id" class="filter-input">
                    <option value="">All Workers</option>
                    <?php foreach ($workers_list as $w): ?>
                    <option value="<?php echo $w['id']; ?>" <?php echo $worker_filter == $w['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($w['full_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">View</label>
                <select name="view" class="filter-input">
                    <option value="summary" <?php echo $view == 'summary' ? 'selected' : ''; ?>>Summary</option>
                    <option value="detail" <?php echo $view == 'detail' ? 'selected' : ''; ?>>Detail</option>
                </select>
            </div>
            <button type="submit" class="px-4 py-2 bg-[#1A3C5E] text-white rounded-lg text-sm">Filter</button>
            <a href="salary.php" class="px-4 py-2 bg-gray-200 rounded-lg text-sm text-gray-600">Reset</a>
        </form>
    </div>

    <?php if($success): ?>
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4"><?php echo $success; ?></div>
    <?php endif; ?>
    <?php if($error): ?>
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4"><?php echo $error; ?></div>
    <?php endif; ?>

    <!-- Daily Rate Management -->
    <div class="bg-white rounded-xl border border-gray-200 p-5 mb-6">
        <h3 class="font-semibold text-gray-800 mb-4">Daily Rate Management</h3>
        <form method="POST" id="dailyRateForm">
            <input type="hidden" name="action" value="bulk_daily_rate">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-4">
                <div>
                    <label class="block text-sm font-medium mb-1">Select Workers</label>
                    <button type="button" onclick="selectAllWorkers()" class="text-sm text-blue-600 hover:underline">Select All</button>
                    <button type="button" onclick="deselectAllWorkers()" class="text-sm text-gray-600 hover:underline ml-2">Deselect All</button>
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Daily Rate (RWF)</label>
                    <input type="number" name="daily_rate_amount" class="w-full border rounded-lg px-3 py-2 text-sm" step="1" min="1" placeholder="e.g., 30000">
                </div>
                <div class="flex items-end">
                    <button type="submit" class="px-4 py-2 bg-[#1A3C5E] text-white rounded-lg text-sm w-full">Apply to Selected</button>
                </div>
            </div>
            <input type="hidden" name="worker_ids" id="selectedWorkersInput" value="">
        </form>
    </div>

    <!-- Summary Cards -->
    <div class="grid grid-cols-1 md:grid-cols-5 gap-4 mb-6">
        <div class="stat-card"><p class="text-gray-500 text-xs">Total Payroll (This Month)</p><p class="text-2xl font-bold text-gray-800"><?php echo number_format($total_payroll); ?> RWF</p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">All-Time Earned</p><p class="text-2xl font-bold text-blue-600"><?php echo number_format($total_earned_all); ?> RWF</p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">All-Time Paid</p><p class="text-2xl font-bold text-green-600"><?php echo number_format($total_paid_all); ?> RWF</p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">Total Unpaid Balance</p><p class="text-2xl font-bold text-amber-600"><?php echo number_format($total_unpaid_all); ?> RWF</p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">Workers</p><p class="text-2xl font-bold text-gray-800"><?php echo count($workers); ?></p></div>
    </div>

    <!-- Detail View -->
    <?php if ($view == 'detail' && $worker_filter): ?>
        <?php
        $worker_info = $workers[0] ?? null;
        $worker_name = $worker_list = array_filter($workers_list, fn($w) => $w['id'] == $worker_filter);
        $worker_name = $worker_name ? reset($worker_name)['full_name'] : 'Worker';
        ?>
        <div class="bg-white rounded-xl border border-gray-200 p-4 mb-6">
            <h3 class="font-bold text-gray-800 mb-3">Daily Attendance: <?php echo htmlspecialchars($worker_name); ?></h3>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50">
                        <tr class="border-b">
                            <th class="px-4 py-3 text-left">Date</th>
                            <th class="px-4 py-3 text-left">Status</th>
                            <th class="px-4 py-3 text-center">Check In</th>
                            <th class="px-4 py-3 text-center">Check Out</th>
                            <th class="px-4 py-3 text-right">Hours</th>
                            <th class="px-4 py-3 text-right">Daily Rate</th>
                            <th class="px-4 py-3 text-right">Wage</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($detail_records) > 0): ?>
                            <?php foreach ($detail_records as $r):
                                $day_factor = in_array($r['status'], ['present','late']) ? 1 : ($r['status'] == 'half_day' ? 0.5 : 0);
                                $wage = $r['total_wage'] ?? ($r['eff_rate'] * $day_factor);
                            ?>
                            <tr class="border-b hover:bg-gray-50">
                                <td class="px-4 py-3 font-medium"><?php echo date('d M Y', strtotime($r['date'])); ?></td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-1 text-xs rounded-full 
                                        <?php echo $r['status'] == 'present' ? 'bg-green-100 text-green-700' : ($r['status'] == 'absent' ? 'bg-red-100 text-red-700' : ($r['status'] == 'late' ? 'bg-yellow-100 text-yellow-700' : 'bg-blue-100 text-blue-700')); ?>">
                                        <?php echo ucfirst($r['status']); ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-center text-gray-600"><?php echo $r['check_in'] ?? '-'; ?></td>
                                <td class="px-4 py-3 text-center text-gray-600"><?php echo $r['check_out'] ?? '-'; ?></td>
                                <td class="px-4 py-3 text-right"><?php echo $r['total_hours'] ? number_format($r['total_hours'], 1) . 'h' : '-'; ?></td>
                                <td class="px-4 py-3 text-right"><?php echo number_format($r['eff_rate'] ?? 0); ?> RWF</td>
                                <td class="px-4 py-3 text-right font-bold"><?php echo number_format($wage); ?> RWF</td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                        <tr><td colspan="7" class="text-center py-10 text-gray-400">No attendance records for this period</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Worker Salary Summary -->
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="p-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-800">Worker Salary Breakdown</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50">
                    <tr class="border-b">
                        <th class="px-4 py-3 text-left w-10"><input type="checkbox" id="selectAllCheckbox" class="select-all" onclick="toggleSelectAll()"></th>
                        <th class="px-4 py-3 text-left">Worker</th>
                        <th class="px-4 py-3 text-left">Department</th>
                        <th class="px-4 py-3 text-right">Daily Rate</th>
                        <th class="px-4 py-3 text-center">Present</th>
                        <th class="px-4 py-3 text-center">Absent</th>
                        <th class="px-4 py-3 text-center">Late</th>
                        <th class="px-4 py-3 text-center">Half Day</th>
                        <th class="px-4 py-3 text-right">Monthly Wage</th>
                        <th class="px-4 py-3 text-right">Total Earned</th>
                        <th class="px-4 py-3 text-right">Total Paid</th>
                        <th class="px-4 py-3 text-right">Unpaid Balance</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($workers) > 0): ?>
                        <?php foreach ($workers as $w): 
                            $earned = floatval($w['total_earned_salary']);
                            $paid = floatval($w['total_paid_salary']);
                            $balance = $earned - $paid;
                        ?>
                        <tr class="border-b hover:bg-gray-50">
                            <td class="px-4 py-3"><input type="checkbox" class="worker-checkbox" value="<?php echo $w['id']; ?>"></td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2">
                                    <div class="w-8 h-8 bg-gray-200 rounded-full flex items-center justify-center">
                                        <i class="fas fa-user text-gray-500 text-xs"></i>
                                    </div>
                                    <div>
                                        <a href="?month=<?php echo $month; ?>&worker_id=<?php echo $w['id']; ?>&view=detail" class="font-medium text-gray-800 hover:text-blue-600"><?php echo htmlspecialchars($w['full_name']); ?></a>
                                        <p class="text-xs text-gray-400"><?php echo htmlspecialchars($w['employee_id'] ?? 'ID: ' . $w['id']); ?></p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-gray-600"><?php echo htmlspecialchars($w['department'] ?? 'General'); ?></td>
                            <td class="px-4 py-3 text-right font-medium">
                                <span id="dr_<?php echo $w['id']; ?>"><?php echo number_format($w['daily_rate']); ?> RWF</span>
                                <button onclick="editDailyRate(<?php echo $w['id']; ?>, <?php echo $w['daily_rate']; ?>)" class="text-blue-600 hover:text-blue-800 ml-1"><i class="fas fa-edit text-xs"></i></button>
                            </td>
                            <td class="px-4 py-3 text-center text-green-600 font-medium"><?php echo $w['present_days']; ?></td>
                            <td class="px-4 py-3 text-center text-red-500"><?php echo $w['absent_days']; ?></td>
                            <td class="px-4 py-3 text-center text-yellow-500"><?php echo $w['late_days']; ?></td>
                            <td class="px-4 py-3 text-center text-blue-500"><?php echo $w['half_days']; ?></td>
                            <td class="px-4 py-3 text-right font-bold text-gray-800"><?php echo number_format($w['total_wage']); ?> RWF</td>
                            <td class="px-4 py-3 text-right text-blue-700"><?php echo number_format($earned); ?> RWF</td>
                            <td class="px-4 py-3 text-right text-green-700"><?php echo number_format($paid); ?> RWF</td>
                            <td class="px-4 py-3 text-right font-bold <?php echo $balance > 0 ? 'text-amber-600' : 'text-gray-400'; ?>"><?php echo number_format($balance); ?> RWF</td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                    <tr><td colspan="12" class="text-center py-10 text-gray-400">No worker salary data for <?php echo date('F Y', strtotime($date_from)); ?></td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Salary Payment Section -->
    <div class="bg-white rounded-xl border border-gray-200 p-5 mb-6">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <h3 class="font-bold text-gray-800 text-lg">Salary Payment</h3>
            <div class="text-sm bg-blue-50 border border-blue-200 rounded-lg px-4 py-2">
                <span class="text-blue-700">Company Budget: <strong id="companyBudgetDisplay"><?php echo number_format($db->query("SELECT COALESCE(available_budget, 0) FROM company_budget LIMIT 1")->fetchColumn()); ?></strong> RWF</span>
            </div>
        </div>
        <form method="POST" id="paySalaryForm" class="grid grid-cols-1 md:grid-cols-5 gap-4 items-end">
            <input type="hidden" name="action" value="pay_salary">
            <div>
                <label class="block text-xs text-gray-500 mb-1">Worker</label>
                <select name="pay_worker_id" id="payWorkerSelect" required class="filter-input w-full" onchange="loadWorkerSalary(this.value)">
                    <option value="">Select Worker</option>
                    <?php foreach ($workers_list as $w): ?>
                    <option value="<?php echo $w['id']; ?>"><?php echo htmlspecialchars($w['full_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Unpaid Balance</label>
                <div id="unpaidBalanceDisplay" class="text-lg font-bold text-amber-600 py-1">-- RWF</div>
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Payment Amount (RWF)</label>
                <input type="number" name="pay_amount" id="payAmount" class="filter-input w-full" step="1" min="1" placeholder="Amount" required>
                <button type="button" onclick="setFullPayment()" class="text-xs text-blue-600 hover:underline mt-1">Pay Full Balance</button>
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Method</label>
                <select name="pay_method" class="filter-input w-full">
                    <option value="cash">Cash</option>
                    <option value="bank_transfer">Bank Transfer</option>
                    <option value="mobile_money">Mobile Money</option>
                    <option value="check">Check</option>
                </select>
            </div>
            <button type="submit" class="px-4 py-2 bg-green-600 text-white rounded-lg text-sm font-medium hover:bg-green-700 transition">Process Payment</button>
        </form>
        <div class="mt-3">
            <input type="text" name="pay_notes" form="paySalaryForm" class="filter-input w-full" placeholder="Payment notes (optional)" maxlength="255">
        </div>
    </div>

    <!-- Payment History -->
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden mb-6">
        <div class="p-4 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2">
            <h3 class="font-bold text-gray-800">Payment History</h3>
            <div class="text-xs text-gray-500">Total Paid: <strong id="totalPaidDisplay"><?php echo number_format($db->query("SELECT COALESCE(SUM(amount), 0) FROM salary_payments")->fetchColumn()); ?></strong> RWF</div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50">
                    <tr class="border-b">
                        <th class="px-4 py-3 text-left">Date</th>
                        <th class="px-4 py-3 text-left">Worker</th>
                        <th class="px-4 py-3 text-right">Amount</th>
                        <th class="px-4 py-3 text-center">Method</th>
                        <th class="px-4 py-3 text-left">Notes</th>
                        <th class="px-4 py-3 text-left">Paid By</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $payments = $db->query("
                        SELECT sp.*, u.full_name as worker_name, a.full_name as admin_name
                        FROM salary_payments sp
                        LEFT JOIN users u ON u.id = sp.worker_user_id
                        LEFT JOIN users a ON a.id = sp.paid_by
                        ORDER BY sp.created_at DESC LIMIT 50
                    ")->fetchAll(PDO::FETCH_ASSOC);
                    ?>
                    <?php if (count($payments) > 0): ?>
                        <?php foreach ($payments as $p): ?>
                        <tr class="border-b hover:bg-gray-50">
                            <td class="px-4 py-3"><?php echo date('d M Y', strtotime($p['payment_date'])); ?></td>
                            <td class="px-4 py-3 font-medium text-gray-800"><?php echo htmlspecialchars($p['worker_name']); ?></td>
                            <td class="px-4 py-3 text-right font-bold text-green-700"><?php echo number_format($p['amount']); ?> RWF</td>
                            <td class="px-4 py-3 text-center"><span class="px-2 py-1 text-xs rounded-full bg-blue-100 text-blue-700"><?php echo ucfirst(str_replace('_', ' ', $p['payment_method'])); ?></span></td>
                            <td class="px-4 py-3 text-gray-600 max-w-[200px] truncate"><?php echo htmlspecialchars($p['notes'] ?? '-'); ?></td>
                            <td class="px-4 py-3 text-gray-600"><?php echo htmlspecialchars($p['admin_name'] ?? 'System'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                    <tr><td colspan="6" class="text-center py-8 text-gray-400">No salary payments recorded yet</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Edit Daily Rate Modal -->
<div id="dailyRateModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center" style="display: none;">
    <div class="bg-white rounded-xl max-w-md w-full p-6 mx-4" onclick="event.stopPropagation()">
        <h3 class="text-lg font-semibold mb-4">Edit Daily Rate</h3>
        <input type="hidden" id="editWorkerId">
        <div class="mb-4">
            <label class="block text-sm font-medium mb-2">Daily Rate (RWF)</label>
            <input type="number" id="editDailyRate" class="w-full border rounded-lg px-3 py-2" step="1" min="1">
        </div>
        <div class="flex gap-3">
            <button onclick="saveDailyRate()" class="flex-1 px-4 py-2 bg-[#1A3C5E] text-white rounded-lg text-sm">Save</button>
            <button onclick="closeDailyRateModal()" class="flex-1 px-4 py-2 bg-gray-200 rounded-lg text-sm text-gray-600">Cancel</button>
        </div>
    </div>
</div>

<script>
function toggleSelectAll() {
    const selectAll = document.getElementById('selectAllCheckbox');
    const checkboxes = document.querySelectorAll('.worker-checkbox');
    checkboxes.forEach(cb => cb.checked = selectAll.checked);
}

function selectAllWorkers() {
    const checkboxes = document.querySelectorAll('.worker-checkbox');
    checkboxes.forEach(cb => cb.checked = true);
    document.getElementById('selectAllCheckbox').checked = true;
}

function deselectAllWorkers() {
    const checkboxes = document.querySelectorAll('.worker-checkbox');
    checkboxes.forEach(cb => cb.checked = false);
    document.getElementById('selectAllCheckbox').checked = false;
}

document.getElementById('dailyRateForm').addEventListener('submit', function(e) {
    const selected = [];
    document.querySelectorAll('.worker-checkbox:checked').forEach(cb => {
        selected.push(cb.value);
    });
    if (selected.length === 0) {
        e.preventDefault();
        alert('Please select at least one worker');
        return;
    }
    document.getElementById('selectedWorkersInput').value = selected.join(',');
});

function editDailyRate(id, currentRate) {
    document.getElementById('editWorkerId').value = id;
    document.getElementById('editDailyRate').value = currentRate;
    document.getElementById('dailyRateModal').style.display = 'flex';
}

function closeDailyRateModal() {
    document.getElementById('dailyRateModal').style.display = 'none';
}

function saveDailyRate() {
    const workerId = document.getElementById('editWorkerId').value;
    const newRate = document.getElementById('editDailyRate').value;

    fetch('salary.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: 'update_daily_rate=1&worker_id=' + workerId + '&daily_rate=' + newRate
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            document.getElementById('dr_' + workerId).innerHTML = parseInt(newRate).toLocaleString() + ' RWF';
            closeDailyRateModal();
            showNotification('Daily rate updated!', 'success');
        } else {
            showNotification('Failed to update daily rate', 'error');
        }
    })
    .catch(() => {
        showNotification('Error updating daily rate', 'error');
    });
}

function showNotification(msg, type) {
    const div = document.createElement('div');
    div.className = 'fixed top-20 right-5 z-50 px-4 py-2 rounded shadow-lg text-white ' + (type === 'success' ? 'bg-green-500' : 'bg-red-500');
    div.textContent = msg;
    document.body.appendChild(div);
    setTimeout(() => div.remove(), 3000);
}

// Salary Payment
let currentUnpaid = 0;

function loadWorkerSalary(workerId) {
    const display = document.getElementById('unpaidBalanceDisplay');
    const payAmount = document.getElementById('payAmount');
    if (!workerId) {
        display.innerHTML = '-- RWF';
        payAmount.value = '';
        currentUnpaid = 0;
        return;
    }
    fetch('salary.php?get_worker_salary=' + workerId, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            currentUnpaid = data.data.unpaid;
            display.innerHTML = '<span class="' + (currentUnpaid > 0 ? 'text-amber-600' : 'text-gray-400') + '">' + parseInt(currentUnpaid).toLocaleString() + ' RWF</span>';
        }
    })
    .catch(() => {
        display.innerHTML = 'Error loading';
    });
}

function setFullPayment() {
    if (currentUnpaid > 0) {
        document.getElementById('payAmount').value = currentUnpaid;
    }
}
</script>

<?php include '../../includes/footer.php'; ?>
