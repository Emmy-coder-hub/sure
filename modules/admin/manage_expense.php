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
$selected_month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');

// Handle AJAX request for getting expense details
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    if (isset($_GET['calc_category'])) {
        $cat = $_GET['calc_category'];
        $total = 0;
        if ($cat == 'equipment') {
            try {
                $check_cost = $db->query("SHOW COLUMNS FROM equipment LIKE 'cost'");
                $check_purchase_cost = $db->query("SHOW COLUMNS FROM equipment LIKE 'purchase_cost'");
                if ($check_cost->rowCount() > 0) {
                    $total = $db->query("SELECT COALESCE(SUM(cost), 0) FROM equipment")->fetchColumn();
                } elseif ($check_purchase_cost->rowCount() > 0) {
                    $total = $db->query("SELECT COALESCE(SUM(purchase_cost), 0) FROM equipment")->fetchColumn();
                } else {
                    $total = $db->query("SELECT COALESCE(SUM(purchase_price), 0) FROM equipment")->fetchColumn();
                }
            } catch (PDOException $e) {
                $total = 0;
            }
        } elseif ($cat == 'materials') {
            $total = $db->query("SELECT COALESCE(SUM(quantity * unit_price), 0) FROM materials")->fetchColumn();
        } elseif ($cat == 'salaries') {
            $m = date('Y-m');
            $total = $db->query("SELECT COALESCE(SUM(CASE WHEN a.status IN ('present','late') THEN COALESCE(a.daily_rate, w.daily_rate, 0) WHEN a.status = 'half_day' THEN COALESCE(a.daily_rate, w.daily_rate, 0) * 0.5 ELSE 0 END), 0) FROM attendance a LEFT JOIN workers w ON w.user_id = a.user_id WHERE a.date LIKE '$m%' AND a.status IN ('present','late','half_day')")->fetchColumn();
        }
        echo json_encode(['total' => round($total), 'label' => ucfirst($cat) . ' Total Cost']);
        exit;
    }

    if (isset($_GET['get_expense']) && is_numeric($_GET['get_expense'])) {
        $id = $_GET['get_expense'];
        $stmt = $db->prepare("SELECT * FROM expenses WHERE id = :id");
        $stmt->bindParam(":id", $id);
        $stmt->execute();
        $expense = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($expense) {
            echo json_encode(['success' => true, 'expense' => $expense]);
        } else {
            echo json_encode(['success' => false]);
        }
        exit;
    }
}

// Handle Delete Expense
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delete_id = $_GET['delete'];
    try {
        $query = "DELETE FROM expenses WHERE id = :id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(":id", $delete_id);
        if ($stmt->execute()) {
            $success = "Expense deleted successfully!";
        } else {
            $error = "Failed to delete expense.";
        }
    } catch (PDOException $e) {
        $error = "Error deleting expense: " . $e->getMessage();
    }
}

// Handle Add/Edit Expense
if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_POST['update_status'])) {
    $expense_id = $_POST['expense_id'] ?? '';
    $expense_category = trim($_POST['expense_category']);
    $description = trim($_POST['description']);
    $amount = floatval($_POST['amount']);
    $expense_date = $_POST['expense_date'];
    $payment_method = $_POST['payment_method'];
    $project_id = $_POST['project_id'] ?: null;
    $status = $_POST['status'];
    $receipt = null;
    
    if (empty($expense_category) || empty($description) || $amount <= 0) {
        $error = "Please fill in all required fields.";
    } else {
        try {
            // Handle file upload
            if (isset($_FILES['receipt']) && $_FILES['receipt']['error'] == 0) {
                $allowed = ['jpg', 'jpeg', 'png', 'pdf'];
                $filename = $_FILES['receipt']['name'];
                $filetype = pathinfo($filename, PATHINFO_EXTENSION);
                $filesize = $_FILES['receipt']['size'];
                
                if (!in_array(strtolower($filetype), $allowed)) {
                    $error = "Only JPG, JPEG, PNG, PDF files are allowed";
                } elseif ($filesize > 2000000) {
                    $error = "File size must be less than 2MB";
                } else {
                    $upload_dir = "../../uploads/receipts/";
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0777, true);
                    }
                    $receipt = "receipt_" . time() . "_" . rand(1000, 9999) . "." . $filetype;
                    $upload_path = $upload_dir . $receipt;
                    move_uploaded_file($_FILES['receipt']['tmp_name'], $upload_path);
                }
            }
            
            if (empty($error)) {
                if ($expense_id) {
                    // Update existing expense
                    if ($receipt) {
                        $query = "UPDATE expenses SET expense_category=:expense_category, description=:description, 
                                  amount=:amount, expense_date=:expense_date, payment_method=:payment_method, 
                                  project_id=:project_id, status=:status, receipt_path=:receipt WHERE id=:id";
                        $stmt = $db->prepare($query);
                        $stmt->bindParam(":receipt", $receipt);
                    } else {
                        $query = "UPDATE expenses SET expense_category=:expense_category, description=:description, 
                                  amount=:amount, expense_date=:expense_date, payment_method=:payment_method, 
                                  project_id=:project_id, status=:status WHERE id=:id";
                        $stmt = $db->prepare($query);
                    }
                    $stmt->bindParam(":id", $expense_id);
                } else {
                    // Add new expense
                    $query = "INSERT INTO expenses (expense_category, description, amount, expense_date, 
                              payment_method, project_id, status, receipt_path, created_by, created_at) 
                              VALUES (:expense_category, :description, :amount, :expense_date, 
                              :payment_method, :project_id, :status, :receipt, :created_by, NOW())";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(":created_by", $_SESSION['user_id']);
                    $stmt->bindParam(":receipt", $receipt);
                }
                
                $stmt->bindParam(":expense_category", $expense_category);
                $stmt->bindParam(":description", $description);
                $stmt->bindParam(":amount", $amount);
                $stmt->bindParam(":expense_date", $expense_date);
                $stmt->bindParam(":payment_method", $payment_method);
                $stmt->bindParam(":project_id", $project_id);
                $stmt->bindParam(":status", $status);
                
                if ($stmt->execute()) {
                    $success = $expense_id ? "Expense updated successfully!" : "Expense added successfully!";
                } else {
                    $error = "Failed to save expense.";
                }
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

// Handle Status Update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_status'])) {
    $expense_id = $_POST['expense_id'];
    $status = $_POST['status'];
    
    try {
        $query = "UPDATE expenses SET status = :status WHERE id = :id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(":status", $status);
        $stmt->bindParam(":id", $expense_id);
        
        if ($stmt->execute()) {
            $success = "Expense status updated successfully!";
        } else {
            $error = "Failed to update status.";
        }
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

// Get projects for dropdown
$projects = $db->query("SELECT id, project_name FROM projects ORDER BY project_name")->fetchAll(PDO::FETCH_ASSOC);

// Get all expenses with filters
$search = isset($_GET['search']) ? $_GET['search'] : '';
$category_filter = isset($_GET['category']) ? $_GET['category'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$project_filter = isset($_GET['project']) ? $_GET['project'] : '';

$query = "SELECT e.*, p.project_name, u.full_name as created_by_name 
          FROM expenses e 
          LEFT JOIN projects p ON e.project_id = p.id 
          LEFT JOIN users u ON e.created_by = u.id 
          WHERE 1=1";
if (!empty($search)) {
    $query .= " AND (e.description LIKE :search OR e.expense_category LIKE :search)";
}
if (!empty($category_filter)) {
    $query .= " AND e.expense_category = :category";
}
if (!empty($status_filter)) {
    $query .= " AND e.status = :status";
}
if (!empty($project_filter)) {
    $query .= " AND e.project_id = :project";
}
$query .= " ORDER BY e.expense_date DESC";

$stmt = $db->prepare($query);
if (!empty($search)) {
    $search_param = "%$search%";
    $stmt->bindParam(":search", $search_param);
}
if (!empty($category_filter)) {
    $stmt->bindParam(":category", $category_filter);
}
if (!empty($status_filter)) {
    $stmt->bindParam(":status", $status_filter);
}
if (!empty($project_filter)) {
    $stmt->bindParam(":project", $project_filter);
}
$stmt->execute();
$expenses = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$total_expenses = array_sum(array_column($expenses, 'amount'));
$approved_expenses = array_sum(array_filter($expenses, function($e) { return $e['status'] == 'approved'; }));
$pending_expenses = array_sum(array_filter($expenses, function($e) { return $e['status'] == 'pending'; }));

// Get totals from other sources
try {
    $check_cost = $db->query("SHOW COLUMNS FROM equipment LIKE 'cost'");
    $check_purchase_cost = $db->query("SHOW COLUMNS FROM equipment LIKE 'purchase_cost'");
    if ($check_cost->rowCount() > 0) {
        $equipment_total = $db->query("SELECT COALESCE(SUM(cost), 0) FROM equipment")->fetchColumn();
    } elseif ($check_purchase_cost->rowCount() > 0) {
        $equipment_total = $db->query("SELECT COALESCE(SUM(purchase_cost), 0) FROM equipment")->fetchColumn();
    } else {
        $equipment_total = $db->query("SELECT COALESCE(SUM(purchase_price), 0) FROM equipment")->fetchColumn();
    }
} catch (PDOException $e) {
    $equipment_total = 0;
}

$material_total = $db->query("SELECT COALESCE(SUM(quantity * unit_price), 0) FROM materials")->fetchColumn();
$salary_total = $db->query("SELECT COALESCE(SUM(CASE WHEN a.status IN ('present','late') THEN COALESCE(a.daily_rate, w.daily_rate, 0) WHEN a.status = 'half_day' THEN COALESCE(a.daily_rate, w.daily_rate, 0) * 0.5 ELSE 0 END), 0) FROM attendance a LEFT JOIN workers w ON w.user_id = a.user_id WHERE a.date LIKE '" . date('Y-m') . "%' AND a.status IN ('present','late','half_day')")->fetchColumn();
$grand_total_expense = $total_expenses + $equipment_total + $material_total + $salary_total;

// Monthly expenses for chart
$monthly_expenses = $db->prepare("SELECT 
    DATE_FORMAT(expense_date, '%M') as month,
    SUM(amount) as total
    FROM expenses 
    WHERE expense_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY MONTH(expense_date)
    ORDER BY expense_date ASC");
$monthly_expenses->execute();
$monthly_data = $monthly_expenses->fetchAll(PDO::FETCH_ASSOC);

// Category expenses for chart
$category_expenses = $db->prepare("SELECT 
    expense_category,
    SUM(amount) as total
    FROM expenses 
    GROUP BY expense_category
    ORDER BY total DESC");
$category_expenses->execute();
$category_data = $category_expenses->fetchAll(PDO::FETCH_ASSOC);

include '../../includes/header.php';
include '../../includes/sidebar.php';
?>

<!-- Top Bar -->
<div class="top-bar bg-white border-b border-gray-200 px-5 py-3 flex justify-between items-center sticky top-0 z-10">
    <h1 class="text-lg font-semibold text-gray-800">Expenses Management</h1>
    <div class="flex items-center space-x-4">
        <i class="fas fa-bell text-gray-400 cursor-pointer hover:text-gray-600"></i>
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
    <?php if($success): ?>
    <div class="bg-green-50 border border-green-200 rounded-xl p-3 mb-4">
        <p class="text-green-700 text-sm"><?php echo $success; ?></p>
    </div>
    <?php endif; ?>
    
    <?php if($error): ?>
    <div class="bg-red-50 border border-red-200 rounded-xl p-3 mb-4">
        <p class="text-red-700 text-sm"><?php echo $error; ?></p>
    </div>
    <?php endif; ?>

    <!-- Statistics Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-400 text-xs uppercase">Total Expenses</p>
                    <p class="text-2xl font-bold text-gray-800"><?php echo number_format($total_expenses); ?> RWF</p>
                </div>
                <i class="fas fa-money-bill-wave text-2xl text-gray-400"></i>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-400 text-xs uppercase">Approved</p>
                    <p class="text-2xl font-bold text-green-600"><?php echo number_format($approved_expenses); ?> RWF</p>
                </div>
                <i class="fas fa-check-circle text-2xl text-gray-400"></i>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-400 text-xs uppercase">Pending</p>
                    <p class="text-2xl font-bold text-yellow-600"><?php echo number_format($pending_expenses); ?> RWF</p>
                </div>
                <i class="fas fa-clock text-2xl text-gray-400"></i>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-400 text-xs uppercase">Total Expenses</p>
                    <p class="text-2xl font-bold text-purple-600"><?php echo count($expenses); ?></p>
                </div>
                <i class="fas fa-receipt text-2xl text-gray-400"></i>
            </div>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <h3 class="font-semibold text-gray-800 mb-4">Monthly Expenses</h3>
            <canvas id="monthlyChart" height="200"></canvas>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <h3 class="font-semibold text-gray-800 mb-4">Expenses by Category</h3>
            <canvas id="categoryChart" height="200"></canvas>
        </div>
    </div>

    <!-- Add Expense Button & Filters -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-5">
        <button onclick="openAddModal()" class="bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white px-5 py-2.5 rounded-xl text-sm font-medium flex items-center hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md shadow-[#0f2b4a]/15">
            <i class="fas fa-plus-circle mr-2"></i> Add New Expense
        </button>
        
        <div class="flex flex-col sm:flex-row gap-3">
            <form method="GET" class="flex">
                <input type="text" name="search" placeholder="Search expenses..." value="<?php echo htmlspecialchars($search); ?>" class="border border-gray-300 rounded-l-xl px-4 py-2 text-sm w-48 focus:outline-none focus:border-gray-400">
                <button type="submit" class="bg-gray-100 border border-l-0 border-gray-300 rounded-r-xl px-4 py-2 text-sm hover:bg-gray-200">
                    <i class="fas fa-search text-gray-500"></i>
                </button>
            </form>
            
            <form method="GET" class="flex gap-2">
                <select name="category" class="border border-gray-300 rounded-xl px-4 py-2 text-sm focus:outline-none">
                    <option value="">All Categories</option>
                    <option value="materials" <?php echo $category_filter == 'materials' ? 'selected' : ''; ?>>Materials</option>
                    <option value="salaries" <?php echo $category_filter == 'salaries' ? 'selected' : ''; ?>>Salaries</option>
                    <option value="transport" <?php echo $category_filter == 'transport' ? 'selected' : ''; ?>>Transport</option>
                    <option value="equipment" <?php echo $category_filter == 'equipment' ? 'selected' : ''; ?>>Equipment</option>
                    <option value="utilities" <?php echo $category_filter == 'utilities' ? 'selected' : ''; ?>>Utilities</option>
                    <option value="other" <?php echo $category_filter == 'other' ? 'selected' : ''; ?>>Other</option>
                </select>
                
                <select name="status" class="border border-gray-300 rounded-xl px-4 py-2 text-sm focus:outline-none">
                    <option value="">All Status</option>
                    <option value="approved" <?php echo $status_filter == 'approved' ? 'selected' : ''; ?>>Approved</option>
                    <option value="pending" <?php echo $status_filter == 'pending' ? 'selected' : ''; ?>>Pending</option>
                    <option value="rejected" <?php echo $status_filter == 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                </select>
                
                <select name="project" class="border border-gray-300 rounded-xl px-4 py-2 text-sm focus:outline-none">
                    <option value="">All Projects</option>
                    <?php foreach($projects as $project): ?>
                    <option value="<?php echo $project['id']; ?>" <?php echo $project_filter == $project['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($project['project_name']); ?></option>
                    <?php endforeach; ?>
                </select>
                
                <button type="submit" class="bg-gray-100 border border-gray-300 rounded-xl px-4 py-2 text-sm hover:bg-gray-200">
                    <i class="fas fa-filter text-gray-500"></i>
                </button>
                <?php if($search || $category_filter || $status_filter || $project_filter): ?>
                <a href="manage_expense.php" class="bg-gray-100 border border-gray-300 rounded-xl px-4 py-2 text-sm hover:bg-gray-200">
                    <i class="fas fa-times"></i> Clear
                </a>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <!-- Expenses Table -->
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Date</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Category</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Description</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Project</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Amount</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Status</th>
                        <th class="text-center px-5 py-3 text-gray-600 font-medium text-xs">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(count($expenses) > 0): ?>
                        <?php foreach($expenses as $expense): ?>
                        <tr class="border-b border-gray-100 hover:bg-gray-50">
                            <td class="px-5 py-3 text-gray-500 text-xs"><?php echo date('M d, Y', strtotime($expense['expense_date'])); ?></td>
                            <td class="px-5 py-3">
                                <span class="px-2 py-1 text-xs rounded-full bg-gray-100 text-gray-700">
                                    <?php echo ucfirst($expense['expense_category']); ?>
                                </span>
                            </td>
                            <td class="px-5 py-3 text-gray-800"><?php echo htmlspecialchars($expense['description']); ?></td>
                            <td class="px-5 py-3 text-gray-500 text-xs"><?php echo htmlspecialchars($expense['project_name'] ?? 'General'); ?></td>
                            <td class="px-5 py-3 text-gray-600 font-semibold"><?php echo number_format($expense['amount']); ?> RWF</td>
                            <td class="px-5 py-3">
                                <select onchange="updateStatus(<?php echo $expense['id']; ?>, this.value)" class="px-2 py-1 text-xs rounded-full border-0 
                                    <?php echo $expense['status'] == 'approved' ? 'bg-green-100 text-green-700' : 
                                        ($expense['status'] == 'pending' ? 'bg-yellow-100 text-yellow-700' : 'bg-red-100 text-red-700'); ?>">
                                    <option value="pending" <?php echo $expense['status'] == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="approved" <?php echo $expense['status'] == 'approved' ? 'selected' : ''; ?>>Approved</option>
                                    <option value="rejected" <?php echo $expense['status'] == 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                                </select>
                            </td>
                            <td class="px-5 py-3 text-center">
                                <div class="flex items-center justify-center space-x-2">
                                    <button onclick="openEditModal(<?php echo $expense['id']; ?>)" class="text-blue-600 hover:text-blue-800 transition" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <a href="?delete=<?php echo $expense['id']; ?>" onclick="return confirm('Are you sure you want to delete this expense?')" class="text-red-500 hover:text-red-700 transition" title="Delete">
                                        <i class="fas fa-trash-alt"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="px-5 py-10 text-center text-gray-400">
                                <i class="fas fa-receipt text-3xl mb-2 block"></i>
                                <p>No expenses found</p>
                                <button onclick="openAddModal()" class="mt-3 text-[#0f2b4a] text-sm hover:underline">Add your first expense</button>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
             </table>
        </div>
    </div>

    <!-- Expense Totals Summary -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 mt-6">
        <div class="bg-white rounded-xl border border-gray-200 p-3">
            <p class="text-gray-400 text-xs uppercase tracking-wide">Direct Expenses</p>
            <p class="text-lg font-bold text-gray-800"><?php echo number_format($total_expenses); ?> RWF</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-3">
            <p class="text-gray-400 text-xs uppercase tracking-wide">Equipment Costs</p>
            <p class="text-lg font-bold text-orange-600"><?php echo number_format($equipment_total); ?> RWF</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-3">
            <p class="text-gray-400 text-xs uppercase tracking-wide">Material Costs</p>
            <p class="text-lg font-bold text-blue-600"><?php echo number_format($material_total); ?> RWF</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-3">
            <p class="text-gray-400 text-xs uppercase tracking-wide">Salary Costs</p>
            <p class="text-lg font-bold text-purple-600"><?php echo number_format($salary_total); ?> RWF</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-3 bg-gray-50">
            <p class="text-gray-600 text-xs uppercase tracking-wide font-semibold">Grand Total</p>
            <p class="text-lg font-bold text-gray-900"><?php echo number_format($grand_total_expense); ?> RWF</p>
        </div>
    </div>
</div>

<!-- Add/Edit Expense Modal -->
<div id="expenseModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden items-center justify-center p-4" onclick="closeModal(event)">
    <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto" onclick="event.stopPropagation()">
        <div class="sticky top-0 bg-white border-b border-gray-100 px-6 py-4 flex justify-between items-center">
            <h3 id="modalTitle" class="text-lg font-semibold text-gray-800">Add New Expense</h3>
            <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600 text-2xl">&times;</button>
        </div>
        
        <form method="POST" enctype="multipart/form-data" class="p-6 space-y-4" id="expenseForm">
            <input type="hidden" name="expense_id" id="expense_id">
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Expense Date *</label>
                    <input type="date" name="expense_date" id="expense_date" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Category *</label>
                    <select name="expense_category" id="expense_category" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                        <option value="">Select Category</option>
                        <option value="materials">Materials</option>
                        <option value="salaries">Salaries</option>
                        <option value="transport">Transport</option>
                        <option value="equipment">Equipment</option>
                        <option value="utilities">Utilities</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                
                <div class="md:col-span-2">
                    <label class="block text-gray-700 text-sm font-medium mb-1">Description *</label>
                    <textarea name="description" id="description" rows="2" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none"></textarea>
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Amount (RWF) *</label>
                    <div class="flex gap-2">
                        <input type="number" name="amount" id="amount" step="100" required class="flex-1 px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                        <button type="button" onclick="autoCalculate()" class="px-3 py-2 bg-gray-100 border border-gray-300 rounded-lg text-sm hover:bg-gray-200" title="Auto-calculate from category"><i class="fas fa-calculator"></i></button>
                    </div>
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Payment Method</label>
                    <select name="payment_method" id="payment_method" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                        <option value="cash">Cash</option>
                        <option value="bank_transfer">Bank Transfer</option>
                        <option value="mobile_money">Mobile Money</option>
                        <option value="check">Check</option>
                    </select>
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Related Project</label>
                    <select name="project_id" id="project_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                        <option value="">General (No Project)</option>
                        <?php foreach($projects as $project): ?>
                        <option value="<?php echo $project['id']; ?>"><?php echo htmlspecialchars($project['project_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Status</label>
                    <select name="status" id="status" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                        <option value="pending">Pending</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Rejected</option>
                    </select>
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Receipt (Optional)</label>
                    <input type="file" name="receipt" id="receipt" accept="image/*,.pdf" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                    <p class="text-gray-400 text-xs mt-1">JPG, PNG, PDF (Max 2MB)</p>
                </div>
            </div>
            
            <div class="flex gap-3 pt-4">
                <button type="submit" class="flex-1 bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white py-2 rounded-lg text-sm font-medium hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md">Save Expense</button>
                <button type="button" onclick="closeModal()" class="flex-1 border border-gray-300 text-gray-700 py-2 rounded-lg text-sm font-medium hover:bg-gray-50">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    // Monthly Expenses Chart
    const monthlyCtx = document.getElementById('monthlyChart').getContext('2d');
    new Chart(monthlyCtx, {
        type: 'bar',
        data: {
            labels: [<?php foreach($monthly_data as $m) echo "'" . $m['month'] . "',"; ?>],
            datasets: [{
                label: 'Expenses (RWF)',
                data: [<?php foreach($monthly_data as $m) echo $m['total'] . ","; ?>],
                backgroundColor: '#0f2b4a',
                borderRadius: 8
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            scales: { y: { beginAtZero: true, ticks: { callback: function(value) { return value.toLocaleString() + ' RWF'; } } } }
        }
    });
    
    // Category Expenses Chart
    const categoryCtx = document.getElementById('categoryChart').getContext('2d');
    new Chart(categoryCtx, {
        type: 'doughnut',
        data: {
            labels: [<?php foreach($category_data as $c) echo "'" . ucfirst($c['expense_category']) . "',"; ?>],
            datasets: [{
                data: [<?php foreach($category_data as $c) echo $c['total'] . ","; ?>],
                backgroundColor: ['#0f2b4a', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#6b7280'],
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: { legend: { position: 'bottom' } }
        }
    });
    
    function updateStatus(expenseId, status) {
        fetch(window.location.href, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'update_status=1&expense_id=' + expenseId + '&status=' + status
        })
        .then(response => response.text())
        .then(() => location.reload());
    }
    
    function openAddModal() {
        document.getElementById('modalTitle').innerText = 'Add New Expense';
        document.getElementById('expenseForm').reset();
        document.getElementById('expense_id').value = '';
        document.getElementById('expense_date').valueAsDate = new Date();
        document.getElementById('expenseModal').classList.remove('hidden');
        document.getElementById('expenseModal').classList.add('flex');
    }
    
    function openEditModal(expenseId) {
        fetch(`?get_expense=${expenseId}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                document.getElementById('modalTitle').innerText = 'Edit Expense';
                document.getElementById('expense_id').value = data.expense.id;
                document.getElementById('expense_date').value = data.expense.expense_date;
                document.getElementById('expense_category').value = data.expense.expense_category;
                document.getElementById('description').value = data.expense.description;
                document.getElementById('amount').value = data.expense.amount;
                document.getElementById('payment_method').value = data.expense.payment_method;
                document.getElementById('project_id').value = data.expense.project_id || '';
                document.getElementById('status').value = data.expense.status;
                document.getElementById('expenseModal').classList.remove('hidden');
                document.getElementById('expenseModal').classList.add('flex');
            }
        })
        .catch(error => console.error('Error:', error));
    }
    
    function autoCalculate() {
        const cat = document.getElementById('expense_category').value;
        if (!cat || !['equipment','materials','salaries'].includes(cat)) {
            alert('Select Equipment, Materials, or Salaries category to auto-calculate');
            return;
        }
        fetch('manage_expense.php?calc_category=' + cat, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(r => r.json())
        .then(data => {
            if (data.total > 0) {
                document.getElementById('amount').value = data.total;
            } else {
                alert('No ' + cat + ' costs found to calculate from');
            }
        })
        .catch(() => alert('Error calculating total'));
    }

    function closeModal(event) {
        document.getElementById('expenseModal').classList.remove('flex');
        document.getElementById('expenseModal').classList.add('hidden');
    }
    
    // Auto-open edit modal if edit parameter is present
    <?php if(isset($_GET['edit'])): ?>
    document.addEventListener('DOMContentLoaded', function() {
        openEditModal(<?php echo intval($_GET['edit']); ?>);
    });
    <?php endif; ?>
</script>

<?php include '../../includes/footer.php'; ?>