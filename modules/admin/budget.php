<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../../auth/login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

$error = '';
$success = '';

// Create income table if not exists
$db->exec("CREATE TABLE IF NOT EXISTS income (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT DEFAULT NULL,
    income_category VARCHAR(100) NOT NULL DEFAULT 'client_payment',
    description TEXT,
    amount DECIMAL(12,2) NOT NULL,
    income_date DATE NOT NULL,
    payment_method VARCHAR(50) DEFAULT NULL,
    reference VARCHAR(100) DEFAULT NULL,
    created_by INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// Handle income add
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['add_income'])) {
        $project_id = $_POST['income_project_id'] ?: null;
        $category = $_POST['income_category'];
        $description = trim($_POST['income_description']);
        $amount = floatval($_POST['income_amount']);
        $income_date = $_POST['income_date'];
        $payment_method = $_POST['income_payment_method'] ?: null;
        $reference = trim($_POST['income_reference']) ?: null;

        if ($amount <= 0) { $error = "Amount must be greater than zero."; }
        elseif (empty($category)) { $error = "Category is required."; }
        else {
            try {
                $stmt = $db->prepare("INSERT INTO income (project_id, income_category, description, amount, income_date, payment_method, reference, created_by) VALUES (:pid, :cat, :desc, :amt, :dt, :pm, :ref, :uid)");
                $stmt->bindParam(":pid", $project_id);
                $stmt->bindParam(":cat", $category);
                $stmt->bindParam(":desc", $description);
                $stmt->bindParam(":amt", $amount);
                $stmt->bindParam(":dt", $income_date);
                $stmt->bindParam(":pm", $payment_method);
                $stmt->bindParam(":ref", $reference);
                $stmt->bindParam(":uid", $_SESSION['user_id']);
                if ($stmt->execute()) {
                    $success = "Income record added successfully!";
                }
            } catch (PDOException $e) { $error = "Database error: " . $e->getMessage(); }
        }
    }

    if (isset($_POST['delete_income'])) {
        $id = $_POST['income_id'];
        $db->prepare("DELETE FROM income WHERE id = ?")->execute([$id]);
        $success = "Income record deleted.";
    }

    if (isset($_POST['update_budget'])) {
        $project_id = $_POST['project_id'];
        $budget = floatval($_POST['budget']);
        if ($budget <= 0) { $error = "Budget must be greater than zero."; }
        else {
            $stmt = $db->prepare("UPDATE projects SET budget = :budget WHERE id = :id");
            $stmt->bindParam(":budget", $budget);
            $stmt->bindParam(":id", $project_id);
            $stmt->execute() ? $success = "Budget updated!" : $error = "Failed to update.";
        }
    }
}

// Projects
$projects = $db->query("SELECT id, project_name, budget, status FROM projects ORDER BY project_name")->fetchAll(PDO::FETCH_ASSOC);

// Income data
$income_total = $db->query("SELECT COALESCE(SUM(amount), 0) FROM income")->fetchColumn();
$income_records = $db->query("SELECT i.*, p.project_name FROM income i LEFT JOIN projects p ON i.project_id = p.id ORDER BY i.income_date DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);

// Income by category
$income_by_cat = $db->query("SELECT income_category, SUM(amount) as total, COUNT(*) as count FROM income GROUP BY income_category ORDER BY total DESC")->fetchAll(PDO::FETCH_ASSOC);

// ===== EXPENSES FROM ALL SOURCES =====

// 1. Expenses table (approved)
$expense_total = $db->query("SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE status != 'cancelled'")->fetchColumn();
$expense_by_cat = $db->query("SELECT expense_category as category, SUM(amount) as total, COUNT(*) as count FROM expenses WHERE status != 'cancelled' GROUP BY expense_category ORDER BY total DESC")->fetchAll(PDO::FETCH_ASSOC);

// 2. Material costs (materials purchased)
$material_total = $db->query("SELECT COALESCE(SUM(quantity * unit_price), 0) FROM materials")->fetchColumn();
$material_count = $db->query("SELECT COUNT(*) FROM materials")->fetchColumn();

// 3. Salary from attendance (daily_rate * days)
$salary_total = $db->query("SELECT COALESCE(SUM(CASE WHEN a.status IN ('present','late') THEN COALESCE(a.daily_rate, w.daily_rate, 0) WHEN a.status = 'half_day' THEN COALESCE(a.daily_rate, w.daily_rate, 0) * 0.5 ELSE 0 END), 0) FROM attendance a LEFT JOIN workers w ON w.user_id = a.user_id WHERE a.status IN ('present','late','half_day')")->fetchColumn();
$salary_count = $db->query("SELECT COUNT(DISTINCT a.user_id) FROM attendance a WHERE a.status IN ('present','late','half_day')")->fetchColumn();

// 4. Salary paid (disbursed) from salary_payments
$salary_paid_total = $db->query("SELECT COALESCE(SUM(amount), 0) FROM salary_payments")->fetchColumn();

// 5. All expenses by source type
$expense_sources = [
    ['source' => 'Expenses (Direct)', 'total' => (float)$expense_total, 'count' => array_sum(array_column($expense_by_cat, 'count'))],
    ['source' => 'Materials', 'total' => (float)$material_total, 'count' => (int)$material_count],
    ['source' => 'Salaries & Wages (Earned)', 'total' => (float)$salary_total, 'count' => (int)$salary_count],
    ['source' => 'Salaries (Disbursed)', 'total' => (float)$salary_paid_total, 'count' => 0],
];

$all_expenses_total = array_sum(array_column($expense_sources, 'total'));
$salary_paid_budget_total = (float)$salary_paid_total;
$net_position = (float)$income_total - $all_expenses_total;

// Per-project finances
$project_finance = $db->query("
    SELECT p.id, p.project_name, p.budget, p.status,
           COALESCE((SELECT SUM(amount) FROM income WHERE project_id = p.id), 0) as income,
           COALESCE((SELECT SUM(amount) FROM expenses WHERE project_id = p.id AND status != 'cancelled'), 0) as expenses,
           COALESCE((SELECT COALESCE(SUM(CASE WHEN a.status IN ('present','late') THEN COALESCE(a.daily_rate, w.daily_rate, 0) WHEN a.status = 'half_day' THEN COALESCE(a.daily_rate, w.daily_rate, 0) * 0.5 ELSE 0 END), 0) FROM attendance a LEFT JOIN workers w ON w.user_id = a.user_id), 0) as salary
    FROM projects p
    GROUP BY p.id
    ORDER BY p.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Monthly financial data for chart
$year_from = date('Y') - 2;
$monthly_data = $db->query("
    SELECT m.month,
           COALESCE(inc.total_income, 0) as income,
           COALESCE(exp.total_expense, 0) as expenses,
           COALESCE(mat.total_material, 0) as materials,
           COALESCE(sal.total_salary, 0) as salary
    FROM (
        SELECT DISTINCT DATE_FORMAT(date_seq, '%Y-%m') as month FROM (
            SELECT DATE_ADD('$year_from-01-01', INTERVAL t.n MONTH) as date_seq
            FROM (SELECT 0 n UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9 UNION SELECT 10 UNION SELECT 11 UNION SELECT 12 UNION SELECT 13 UNION SELECT 14 UNION SELECT 15 UNION SELECT 16 UNION SELECT 17 UNION SELECT 18 UNION SELECT 19 UNION SELECT 20 UNION SELECT 21 UNION SELECT 22 UNION SELECT 23) t
            WHERE DATE_ADD('$year_from-01-01', INTERVAL t.n MONTH) <= NOW()
        ) dates
    ) m
    LEFT JOIN (SELECT DATE_FORMAT(income_date, '%Y-%m') as month, SUM(amount) as total_income FROM income GROUP BY month) inc ON m.month = inc.month
    LEFT JOIN (SELECT DATE_FORMAT(expense_date, '%Y-%m') as month, SUM(amount) as total_expense FROM expenses WHERE status != 'cancelled' GROUP BY month) exp ON m.month = exp.month
    LEFT JOIN (SELECT DATE_FORMAT(created_at, '%Y-%m') as month, SUM(quantity * unit_price) as total_material FROM materials GROUP BY month) mat ON m.month = mat.month
    LEFT JOIN (SELECT DATE_FORMAT(date, '%Y-%m') as month, SUM(CASE WHEN a.status IN ('present','late') THEN COALESCE(a.daily_rate, w.daily_rate, 0) WHEN a.status = 'half_day' THEN COALESCE(a.daily_rate, w.daily_rate, 0) * 0.5 ELSE 0 END) as total_salary FROM attendance a LEFT JOIN workers w ON w.user_id = a.user_id WHERE a.status IN ('present','late','half_day') GROUP BY month) sal ON m.month = sal.month
    ORDER BY m.month ASC
")->fetchAll(PDO::FETCH_ASSOC);

include '../../includes/header.php';
include '../../includes/sidebar.php';
?>

<style>
    .stat-card { background: white; border-radius: 12px; border: 1px solid #e2e8f0; padding: 15px; transition: all 0.2s; }
    .stat-card:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
    .btn-primary { background: #1A3C5E; color: white; padding: 8px 16px; border-radius: 8px; border: none; cursor: pointer; transition: background 0.2s; }
    .btn-primary:hover { background: #0F2A44; }
    .btn-secondary { background: #e2e8f0; color: #333; padding: 8px 16px; border-radius: 8px; border: none; cursor: pointer; }
    .progress-bar { height: 8px; border-radius: 4px; background: #e2e8f0; overflow: hidden; }
    .progress-fill { height: 100%; border-radius: 4px; transition: width 0.5s; }
    .tab-btn { padding: 8px 16px; border-radius: 8px; font-size: 13px; font-weight: 500; cursor: pointer; transition: all 0.2s; border: 1px solid #e2e8f0; color: #64748b; background: white; text-decoration: none; display: inline-block; }
    .tab-btn:hover { border-color: #1A3C5E; color: #1A3C5E; }
    .tab-btn.active { background: #1A3C5E; color: white; border-color: #1A3C5E; }
    .filter-input { border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 12px; font-size: 13px; }
    .modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 1000; display: flex; align-items: center; justify-content: center; }
    .modal-content { background: white; border-radius: 16px; max-width: 90%; width: 500px; max-height: 90vh; overflow-y: auto; }
</style>

<div class="p-6">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Financial Overview</h1>
            <p class="text-gray-500">All income, expenses, and budget tracking</p>
        </div>
        <div class="flex items-center gap-3">
            <form method="GET" class="flex items-center gap-2">
                <select name="year" class="filter-input" onchange="this.form.submit()">
                    <?php for ($y = date('Y'); $y >= 2024; $y--): ?>
                    <option value="<?php echo $y; ?>" <?php echo (isset($_GET['year']) && $_GET['year'] == $y) || (!isset($_GET['year']) && $y == date('Y')) ? 'selected' : ''; ?>><?php echo $y; ?></option>
                    <?php endfor; ?>
                </select>
            </form>
            <button onclick="document.getElementById('incomeModal').style.display='flex'" class="btn-primary flex items-center gap-2"><i class="fas fa-plus"></i> Add Income</button>
        </div>
    </div>

    <?php if($success): ?>
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4"><?php echo $success; ?></div>
    <?php endif; ?>
    <?php if($error): ?>
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4"><?php echo $error; ?></div>
    <?php endif; ?>

    <!-- Top Summary Cards -->
    <div class="grid grid-cols-1 md:grid-cols-5 gap-4 mb-6">
        <div class="stat-card border-l-4 border-l-green-500">
            <p class="text-gray-500 text-xs">Total Income</p>
            <p class="text-2xl font-bold text-green-600 mt-1"><?php echo number_format($income_total); ?> RWF</p>
        </div>
        <div class="stat-card border-l-4 border-l-red-500">
            <p class="text-gray-500 text-xs">Total Expenses</p>
            <p class="text-2xl font-bold text-red-600 mt-1"><?php echo number_format($all_expenses_total); ?> RWF</p>
        </div>
        <div class="stat-card border-l-4 <?php echo $net_position >= 0 ? 'border-l-blue-500' : 'border-l-red-500'; ?>">
            <p class="text-gray-500 text-xs">Net Position</p>
            <p class="text-2xl font-bold <?php echo $net_position >= 0 ? 'text-blue-600' : 'text-red-600'; ?> mt-1"><?php echo number_format($net_position); ?> RWF</p>
        </div>
        <div class="stat-card">
            <p class="text-gray-500 text-xs">Total Budget</p>
            <p class="text-2xl font-bold text-gray-800 mt-1"><?php echo number_format(array_sum(array_column($projects, 'budget'))); ?> RWF</p>
        </div>
        <div class="stat-card">
            <p class="text-gray-500 text-xs">Projects</p>
            <p class="text-2xl font-bold text-gray-800 mt-1"><?php echo count($projects); ?></p>
        </div>
    </div>

    <!-- Expense Sources Breakdown -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-6">
        <?php foreach ($expense_sources as $es): 
            $pct = $all_expenses_total > 0 ? round(($es['total'] / $all_expenses_total) * 100) : 0;
            $colors = ['bg-blue-500', 'bg-orange-500', 'bg-purple-500'];
            $color = $colors[array_search($es['source'], array_column($expense_sources, 'source'))] ?? 'bg-gray-500';
        ?>
        <div class="stat-card">
            <p class="text-gray-500 text-xs"><?php echo $es['source']; ?></p>
            <p class="text-2xl font-bold mt-1"><?php echo number_format($es['total']); ?> RWF</p>
            <div class="flex items-center gap-2 mt-2">
                <div class="progress-bar flex-1"><div class="progress-fill <?php echo $color; ?>" style="width: <?php echo $pct; ?>%"></div></div>
                <span class="text-xs text-gray-500"><?php echo $pct; ?>%</span>
            </div>
            <p class="text-xs text-gray-400 mt-1"><?php echo $es['count']; ?> records</p>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Tabs -->
    <div class="flex flex-wrap gap-2 mb-6">
        <a href="#overview" class="tab-btn active" onclick="showTab('overview', this)">Overview</a>
        <a href="#income" class="tab-btn" onclick="showTab('income', this)">Income</a>
        <a href="#expense-breakdown" class="tab-btn" onclick="showTab('expense-breakdown', this)">Expenses by Category</a>
        <a href="#projects" class="tab-btn" onclick="showTab('projects', this)">Per Project</a>
        <a href="#budget" class="tab-btn" onclick="showTab('budget', this)">Budget</a>
    </div>

    <!-- Tab: Overview -->
    <div id="tab-overview" class="tab-content">
        <!-- Chart -->
        <div class="bg-white rounded-xl border border-gray-200 p-5 mb-6">
            <h3 class="font-semibold text-gray-800 mb-4">Monthly Income vs Expenses</h3>
            <canvas id="financialChart" height="250"></canvas>
            <?php if(empty($monthly_data)): ?>
            <div class="text-center py-8 text-gray-400">No financial data yet</div>
            <?php endif; ?>
        </div>

        <!-- Income vs Expense Pie -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
            <div class="bg-white rounded-xl border border-gray-200 p-5">
                <h3 class="font-semibold text-gray-800 mb-4">Income by Category</h3>
                <?php if(count($income_by_cat) > 0): 
                    $ic_total = array_sum(array_column($income_by_cat, 'total'));
                    foreach($income_by_cat as $ic):
                    $ic_pct = $ic_total > 0 ? round(($ic['total'] / $ic_total) * 100, 1) : 0;
                ?>
                <div class="mb-3">
                    <div class="flex justify-between text-sm mb-1">
                        <span class="text-gray-700"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $ic['income_category']))); ?></span>
                        <span class="text-gray-500"><?php echo number_format($ic['total']); ?> RWF (<?php echo $ic_pct; ?>%)</span>
                    </div>
                    <div class="progress-bar"><div class="progress-fill bg-green-500" style="width: <?php echo $ic_pct; ?>%"></div></div>
                </div>
                <?php endforeach; ?>
                <?php else: ?>
                <div class="text-center py-8 text-gray-400">No income data yet</div>
                <?php endif; ?>
            </div>

            <div class="bg-white rounded-xl border border-gray-200 p-5">
                <h3 class="font-semibold text-gray-800 mb-4">Expense Sources</h3>
                <?php 
                $es_total = array_sum(array_column($expense_sources, 'total'));
                $es_colors = ['#3b82f6', '#f97316', '#8b5cf6', '#ef4444'];
                foreach($expense_sources as $i => $es):
                    $es_pct = $es_total > 0 ? round(($es['total'] / $es_total) * 100, 1) : 0;
                ?>
                <div class="mb-3">
                    <div class="flex justify-between text-sm mb-1">
                        <span class="text-gray-700"><?php echo $es['source']; ?></span>
                        <span class="text-gray-500"><?php echo number_format($es['total']); ?> RWF (<?php echo $es_pct; ?>%)</span>
                    </div>
                    <div class="progress-bar"><div class="progress-fill" style="width: <?php echo $es_pct; ?>%; background: <?php echo $es_colors[$i] ?? '#6b7280'; ?>"></div></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Tab: Income Records -->
    <div id="tab-income" class="tab-content" style="display:none">
        <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
            <div class="p-4 border-b border-gray-100 flex justify-between items-center">
                <h3 class="font-semibold text-gray-800">Income Records</h3>
                <span class="text-sm text-gray-500">Total: <?php echo number_format($income_total); ?> RWF</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50">
                        <tr class="border-b">
                            <th class="px-4 py-3 text-left">Date</th>
                            <th class="px-4 py-3 text-left">Category</th>
                            <th class="px-4 py-3 text-left">Description</th>
                            <th class="px-4 py-3 text-left">Project</th>
                            <th class="px-4 py-3 text-left">Method</th>
                            <th class="px-4 py-3 text-right">Amount</th>
                            <th class="px-4 py-3 text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(count($income_records) > 0): ?>
                            <?php foreach($income_records as $inc): ?>
                            <tr class="border-b hover:bg-gray-50">
                                <td class="px-4 py-3"><?php echo date('d M Y', strtotime($inc['income_date'])); ?></td>
                                <td class="px-4 py-3"><span class="px-2 py-1 bg-green-100 text-green-700 text-xs rounded-full"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $inc['income_category']))); ?></span></td>
                                <td class="px-4 py-3 text-gray-600"><?php echo htmlspecialchars($inc['description'] ?? '-'); ?></td>
                                <td class="px-4 py-3 text-gray-600"><?php echo htmlspecialchars($inc['project_name'] ?? '-'); ?></td>
                                <td class="px-4 py-3"><?php echo $inc['payment_method'] ? ucfirst(str_replace('_', ' ', $inc['payment_method'])) : '-'; ?></td>
                                <td class="px-4 py-3 text-right font-medium text-green-600"><?php echo number_format($inc['amount']); ?> RWF</td>
                                <td class="px-4 py-3 text-center">
                                    <form method="POST" onsubmit="return confirm('Delete this income record?')" style="display:inline">
                                        <input type="hidden" name="income_id" value="<?php echo $inc['id']; ?>">
                                        <button type="submit" name="delete_income" class="text-red-500 hover:text-red-700 text-xs"><i class="fas fa-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                        <tr><td colspan="7" class="text-center py-10 text-gray-400">No income records yet. Click "Add Income" to start.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Tab: Expenses by Category -->
    <div id="tab-expense-breakdown" class="tab-content" style="display:none">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-xl border border-gray-200 p-5">
                <h3 class="font-semibold text-gray-800 mb-4">Direct Expenses by Category</h3>
                <?php if(count($expense_by_cat) > 0): 
                    $ec_total = array_sum(array_column($expense_by_cat, 'total'));
                    foreach($expense_by_cat as $ec):
                    $ec_pct = $ec_total > 0 ? round(($ec['total'] / $ec_total) * 100, 1) : 0;
                ?>
                <div class="mb-3">
                    <div class="flex justify-between text-sm mb-1">
                        <span class="text-gray-700"><?php echo htmlspecialchars(ucfirst($ec['category'])); ?></span>
                        <span class="text-gray-500"><?php echo number_format($ec['total']); ?> RWF (<?php echo $ec_pct; ?>%)</span>
                    </div>
                    <div class="progress-bar"><div class="progress-fill bg-blue-500" style="width: <?php echo $ec_pct; ?>%"></div></div>
                </div>
                <?php endforeach; ?>
                <?php else: ?>
                <div class="text-center py-8 text-gray-400">No expense data</div>
                <?php endif; ?>
            </div>
            <div class="bg-white rounded-xl border border-gray-200 p-5">
                <h3 class="font-semibold text-gray-800 mb-4">All Expense Sources</h3>
                <div class="space-y-4">
                    <div class="border rounded-lg p-4">
                        <p class="text-sm text-gray-500">Direct Expenses</p>
                        <p class="text-xl font-bold text-blue-600"><?php echo number_format($expense_total); ?> RWF</p>
                        <p class="text-xs text-gray-400">From expense records</p>
                    </div>
                    <div class="border rounded-lg p-4">
                        <p class="text-sm text-gray-500">Materials</p>
                        <p class="text-xl font-bold text-orange-600"><?php echo number_format($material_total); ?> RWF</p>
                        <p class="text-xs text-gray-400">Inventory value (qty &times; unit price)</p>
                    </div>
                    <div class="border rounded-lg p-4">
                        <p class="text-sm text-gray-500">Salaries & Wages (Earned)</p>
                        <p class="text-xl font-bold text-purple-600"><?php echo number_format($salary_total); ?> RWF</p>
                        <p class="text-xs text-gray-400">From attendance records</p>
                    </div>
                    <div class="border rounded-lg p-4">
                        <p class="text-sm text-gray-500">Salaries (Disbursed)</p>
                        <p class="text-xl font-bold text-red-600"><?php echo number_format($salary_paid_total); ?> RWF</p>
                        <p class="text-xs text-gray-400">Actual payments to workers</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Tab: Per Project -->
    <div id="tab-projects" class="tab-content" style="display:none">
        <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50">
                        <tr class="border-b">
                            <th class="px-4 py-3 text-left">Project</th>
                            <th class="px-4 py-3 text-left">Status</th>
                            <th class="px-4 py-3 text-right">Budget</th>
                            <th class="px-4 py-3 text-right">Income</th>
                            <th class="px-4 py-3 text-right">Expenses</th>
                            <th class="px-4 py-3 text-right">Salary</th>
                            <th class="px-4 py-3 text-right">Total Cost</th>
                            <th class="px-4 py-3 text-right">Profit/Loss</th>
                            <th class="px-4 py-3 text-center">Margin</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(count($project_finance) > 0): ?>
                            <?php foreach($project_finance as $pf):
                                $total_expense = $pf['expenses'] + $pf['salary'];
                                $profit = $pf['income'] - $total_expense;
                                $margin = $pf['income'] > 0 ? round(($profit / $pf['income']) * 100, 1) : 0;
                            ?>
                            <tr class="border-b hover:bg-gray-50">
                                <td class="px-4 py-3 font-medium text-gray-800"><?php echo htmlspecialchars($pf['project_name']); ?></td>
                                <td class="px-4 py-3"><span class="px-2 py-1 text-xs rounded-full <?php echo $pf['status'] == 'completed' ? 'bg-purple-100 text-purple-700' : ($pf['status'] == 'ongoing' ? 'bg-green-100 text-green-700' : 'bg-yellow-100 text-yellow-700'); ?>"><?php echo ucfirst($pf['status']); ?></span></td>
                                <td class="px-4 py-3 text-right"><?php echo number_format($pf['budget']); ?></td>
                                <td class="px-4 py-3 text-right text-green-600"><?php echo number_format($pf['income']); ?></td>
                                <td class="px-4 py-3 text-right text-red-600"><?php echo number_format($pf['expenses']); ?></td>
                                <td class="px-4 py-3 text-right text-purple-600"><?php echo number_format($pf['salary']); ?></td>
                                <td class="px-4 py-3 text-right text-red-600"><?php echo number_format($total_expense); ?></td>
                                <td class="px-4 py-3 text-right font-medium <?php echo $profit >= 0 ? 'text-green-600' : 'text-red-600'; ?>"><?php echo number_format($profit); ?></td>
                                <td class="px-4 py-3 text-center"><span class="px-2 py-1 text-xs rounded-full <?php echo $margin >= 0 ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>"><?php echo $margin; ?>%</span></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                        <tr><td colspan="9" class="text-center py-10 text-gray-400">No project data</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Tab: Budget -->
    <div id="tab-budget" class="tab-content" style="display:none">
        <div class="bg-white rounded-xl border border-gray-200 p-5 mb-6">
            <h3 class="font-semibold text-gray-800 mb-4">Project Budget Breakdown</h3>
            <div class="space-y-4">
                <?php if(count($projects) > 0): ?>
                    <?php
                    $budget_subtotals = $db->query("SELECT p.id, p.project_name, p.budget,
                        COALESCE((SELECT SUM(amount) FROM expenses WHERE project_id = p.id AND status != 'cancelled'), 0) as total_spent,
                        COUNT(DISTINCT e.id) as expense_count
                        FROM projects p
                        LEFT JOIN expenses e ON e.project_id = p.id AND e.status != 'cancelled'
                        GROUP BY p.id ORDER BY p.created_at DESC
                    ")->fetchAll(PDO::FETCH_ASSOC);
                    ?>
                    <?php foreach($budget_subtotals as $p): 
                        $p_util = $p['budget'] > 0 ? round(($p['total_spent'] / $p['budget']) * 100) : 0;
                        $remaining = $p['budget'] - $p['total_spent'];
                        $bar_color = $p_util > 80 ? 'bg-red-500' : ($p_util > 60 ? 'bg-yellow-500' : 'bg-blue-500');
                    ?>
                    <div class="border border-gray-100 rounded-lg p-4">
                        <div class="flex flex-wrap justify-between items-start gap-2 mb-3">
                            <div>
                                <h4 class="font-medium text-gray-800"><?php echo htmlspecialchars($p['project_name']); ?></h4>
                                <span class="text-xs text-gray-500"><?php echo $p['expense_count']; ?> expenses</span>
                            </div>
                            <div class="text-right">
                                <p class="text-sm font-semibold text-gray-800"><?php echo number_format($p['budget']); ?> RWF</p>
                                <button onclick="openEditModal(<?php echo $p['id']; ?>, '<?php echo htmlspecialchars(addslashes($p['project_name'])); ?>', <?php echo $p['budget']; ?>)" class="text-blue-600 hover:text-blue-800 text-xs">Edit Budget</button>
                            </div>
                        </div>
                        <div class="progress-bar"><div class="progress-fill <?php echo $bar_color; ?>" style="width: <?php echo min($p_util, 100); ?>%"></div></div>
                        <div class="flex justify-between text-xs text-gray-500 mt-1">
                            <span>Spent: <?php echo number_format($p['total_spent']); ?> RWF (<?php echo $p_util; ?>%)</span>
                            <span class="<?php echo $remaining >= 0 ? 'text-green-600' : 'text-red-600'; ?>">Remaining: <?php echo number_format($remaining); ?> RWF</span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                <div class="text-center py-8 text-gray-400">No projects yet.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Add Income Modal -->
<div id="incomeModal" class="modal-overlay" style="display:none;" onclick="this.style.display='none'">
    <div class="modal-content" onclick="event.stopPropagation()">
        <div class="sticky top-0 bg-white border-b px-6 py-4 flex justify-between items-center">
            <h3 class="text-lg font-semibold">Add Income Record</h3>
            <button onclick="document.getElementById('incomeModal').style.display='none'" class="text-gray-400 text-2xl">&times;</button>
        </div>
        <form method="POST" class="p-6">
            <input type="hidden" name="add_income" value="1">
            <div class="grid grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-sm font-medium mb-1">Category</label>
                    <select name="income_category" required class="w-full border rounded-lg px-3 py-2 text-sm">
                        <option value="client_payment">Client Payment</option>
                        <option value="milestone">Milestone Payment</option>
                        <option value="deposit">Deposit</option>
                        <option value="advance">Advance Payment</option>
                        <option value="grant">Grant</option>
                        <option value="loan">Loan</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Amount (RWF)</label>
                    <input type="number" name="income_amount" step="100" min="0" required class="w-full border rounded-lg px-3 py-2 text-sm">
                </div>
            </div>
            <div class="mb-4">
                <label class="block text-sm font-medium mb-1">Description</label>
                <input type="text" name="income_description" class="w-full border rounded-lg px-3 py-2 text-sm" placeholder="e.g. Q1 payment for road project">
            </div>
            <div class="grid grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-sm font-medium mb-1">Date</label>
                    <input type="date" name="income_date" value="<?php echo date('Y-m-d'); ?>" required class="w-full border rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Project (optional)</label>
                    <select name="income_project_id" class="w-full border rounded-lg px-3 py-2 text-sm">
                        <option value="">-- None --</option>
                        <?php foreach($projects as $p): ?>
                        <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['project_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-sm font-medium mb-1">Payment Method</label>
                    <select name="income_payment_method" class="w-full border rounded-lg px-3 py-2 text-sm">
                        <option value="">-- Select --</option>
                        <option value="cash">Cash</option>
                        <option value="bank_transfer">Bank Transfer</option>
                        <option value="check">Check</option>
                        <option value="mobile_money">Mobile Money</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Reference</label>
                    <input type="text" name="income_reference" class="w-full border rounded-lg px-3 py-2 text-sm" placeholder="Invoice/Ref #">
                </div>
            </div>
            <div class="flex gap-3">
                <button type="submit" class="btn-primary flex-1">Save Income</button>
                <button type="button" onclick="document.getElementById('incomeModal').style.display='none'" class="btn-secondary flex-1">Cancel</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Budget Modal -->
<div id="editModal" class="modal-overlay" style="display:none;" onclick="this.style.display='none'">
    <div class="modal-content" onclick="event.stopPropagation()">
        <div class="sticky top-0 bg-white border-b px-6 py-4 flex justify-between items-center">
            <h3 class="text-lg font-semibold">Edit Project Budget</h3>
            <button onclick="document.getElementById('editModal').style.display='none'" class="text-gray-400 text-2xl">&times;</button>
        </div>
        <form method="POST" class="p-6">
            <input type="hidden" name="update_budget" value="1">
            <input type="hidden" name="project_id" id="editProjectId">
            <div class="mb-4">
                <label class="block text-sm font-medium mb-1">Project</label>
                <p id="editProjectName" class="text-gray-800 font-medium"></p>
            </div>
            <div class="mb-4">
                <label class="block text-sm font-medium mb-1">Budget (RWF)</label>
                <input type="number" name="budget" id="editBudget" step="1000" min="0" class="w-full border rounded-lg px-3 py-2">
            </div>
            <div class="flex gap-3">
                <button type="submit" class="btn-primary flex-1">Save Budget</button>
                <button type="button" onclick="document.getElementById('editModal').style.display='none'" class="btn-secondary flex-1">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
function showTab(tab, btn) {
    document.querySelectorAll('.tab-content').forEach(el => el.style.display = 'none');
    document.getElementById('tab-' + tab).style.display = 'block';
    document.querySelectorAll('.tab-btn').forEach(el => el.classList.remove('active'));
    btn.classList.add('active');
}

function openEditModal(id, name, budget) {
    document.getElementById('editProjectId').value = id;
    document.getElementById('editProjectName').textContent = name;
    document.getElementById('editBudget').value = budget;
    document.getElementById('editModal').style.display = 'flex';
}

// Financial Chart
<?php if(!empty($monthly_data)): ?>
const months = <?php echo json_encode(array_column($monthly_data, 'month')); ?>;
const incomeData = <?php echo json_encode(array_map(function($m) { return (float)$m['income']; }, $monthly_data)); ?>;
const expenseData = <?php echo json_encode(array_map(function($m) { return (float)$m['expenses']; }, $monthly_data)); ?>;
const materialData = <?php echo json_encode(array_map(function($m) { return (float)$m['materials']; }, $monthly_data)); ?>;
const salaryData = <?php echo json_encode(array_map(function($m) { return (float)$m['salary']; }, $monthly_data)); ?>;

const ctx = document.getElementById('financialChart')?.getContext('2d');
if (ctx) {
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: months,
            datasets: [
                { label: 'Income', data: incomeData, backgroundColor: 'rgba(34, 197, 94, 0.7)', borderColor: '#22c55e', borderWidth: 1 },
                { label: 'Expenses', data: expenseData, backgroundColor: 'rgba(59, 130, 246, 0.7)', borderColor: '#3b82f6', borderWidth: 1 },
                { label: 'Materials', data: materialData, backgroundColor: 'rgba(249, 115, 22, 0.7)', borderColor: '#f97316', borderWidth: 1 },
                { label: 'Salaries', data: salaryData, backgroundColor: 'rgba(139, 92, 246, 0.7)', borderColor: '#8b5cf6', borderWidth: 1 }
            ]
        },
        options: {
            responsive: true,
            plugins: { legend: { position: 'top', labels: { boxWidth: 12, font: { size: 11 } } } },
            scales: { y: { beginAtZero: true, stacked: false, ticks: { callback: v => v.toLocaleString() } } }
        }
    });
}
<?php endif; ?>
</script>

<?php include '../../includes/footer.php'; ?>
