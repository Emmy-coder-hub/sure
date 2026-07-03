<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../../auth/login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

// Ensure daily_rate column exists in workers table
try {
    $db->exec("ALTER TABLE workers ADD COLUMN daily_rate DECIMAL(10,2) DEFAULT 25000");
} catch(PDOException $e) {
    // Column might already exist
}

$error = '';
$success = '';

// Handle Individual Salary Update via AJAX
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    if (isset($_POST['update_salary']) && isset($_POST['worker_id']) && isset($_POST['daily_rate'])) {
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
            echo json_encode(['success' => true, 'message' => 'Salary updated successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update salary']);
        }
        exit;
    }
    
    // Handle Get Worker Details
    if (isset($_GET['get_worker']) && is_numeric($_GET['get_worker'])) {
        $id = $_GET['get_worker'];
        $stmt = $db->prepare("SELECT u.*, COALESCE(w.daily_rate, 25000) as daily_rate 
                               FROM users u 
                               LEFT JOIN workers w ON w.user_id = u.id 
                                 WHERE u.id = :id AND " . staffRoleFilter('u') . ");
        $stmt->bindParam(":id", $id);
        $stmt->execute();
        $worker = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($worker) {
            // Get worker's tasks
            $stmt2 = $db->prepare("SELECT COUNT(*) as total, SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) as completed FROM tasks WHERE assigned_to = :id");
            $stmt2->bindParam(":id", $id);
            $stmt2->execute();
            $task_stats = $stmt2->fetch(PDO::FETCH_ASSOC);
            
            // Get recent tasks
            $stmt3 = $db->prepare("SELECT t.*, p.name as project_name FROM tasks t LEFT JOIN projects p ON t.project_id = p.id WHERE t.assigned_to = :id ORDER BY t.created_at DESC LIMIT 5");
            $stmt3->bindParam(":id", $id);
            $stmt3->execute();
            $recent_tasks = $stmt3->fetchAll(PDO::FETCH_ASSOC);
            
            // Get recent attendance
            $stmt4 = $db->prepare("SELECT * FROM attendance WHERE user_id = :id ORDER BY date DESC LIMIT 10");
            $stmt4->bindParam(":id", $id);
            $stmt4->execute();
            $attendance = $stmt4->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode([
                'success' => true, 
                'worker' => $worker,
                'task_stats' => $task_stats,
                'recent_tasks' => $recent_tasks,
                'attendance' => $attendance
            ]);
        } else {
            echo json_encode(['success' => false]);
        }
        exit;
    }
}

// Handle Delete Worker
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delete_id = $_GET['delete'];
    try {
        // First delete from workers table
        $stmt1 = $db->prepare("DELETE FROM workers WHERE user_id = :id");
        $stmt1->bindParam(":id", $delete_id);
        $stmt1->execute();
        
        // Then delete from users
        $query = "DELETE FROM users WHERE id = :id AND " . staffRoleFilter('');
        $stmt = $db->prepare($query);
        $stmt->bindParam(":id", $delete_id);
        if ($stmt->execute()) {
            $success = "Staff deleted successfully!";
        } else {
            $error = "Failed to delete staff.";
        }
    } catch (PDOException $e) {
        $error = "Error deleting staff: " . $e->getMessage();
    }
}

// Handle Add/Edit Worker
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_worker'])) {
    $worker_id = $_POST['worker_id'] ?? '';
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);
    $department = trim($_POST['department']);
    $employee_id = trim($_POST['employee_id']);
    if (empty($employee_id)) {
        $count = $db->query("SELECT COUNT(*) FROM users")->fetchColumn();
        $employee_id = 'SE-' . str_pad($count + 1, 4, '0', STR_PAD_LEFT);
    }
    $daily_rate = floatval($_POST['daily_rate']);
    $hire_date = $_POST['hire_date'];
    $status = $_POST['status'];
    $password = $_POST['password'] ?? '';
    $role = canManageManagers() ? ($_POST['role'] ?? 'worker') : 'worker';
    
    if (empty($full_name) || empty($email)) {
        $error = "Please fill in all required fields.";
    } else {
        try {
            if ($worker_id) {
                // Update existing worker
                if (!empty($password)) {
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $query = "UPDATE users SET full_name=:full_name, email=:email, phone=:phone, address=:address, 
                              department=:department, employee_id=:employee_id, hire_date=:hire_date, status=:status, 
                              password=:password WHERE id=:id";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(":password", $hashed_password);
                } else {
                    $query = "UPDATE users SET full_name=:full_name, email=:email, phone=:phone, address=:address, 
                              department=:department, employee_id=:employee_id, hire_date=:hire_date, status=:status 
                              WHERE id=:id";
                    $stmt = $db->prepare($query);
                }
                $stmt->bindParam(":id", $worker_id);
                
                if ($stmt->execute()) {
                    // Update daily rate in workers table
                    $check_worker = $db->prepare("SELECT id FROM workers WHERE user_id = ?");
                    $check_worker->execute([$worker_id]);
                    if ($check_worker->rowCount() > 0) {
                        $update_rate = $db->prepare("UPDATE workers SET daily_rate = ? WHERE user_id = ?");
                        $update_rate->execute([$daily_rate, $worker_id]);
                    } else {
                        $update_rate = $db->prepare("INSERT INTO workers (user_id, daily_rate, status) VALUES (?, ?, ?)");
                        $update_rate->execute([$worker_id, $daily_rate, $status]);
                    }
                    $success = "Staff updated successfully!";
                } else {
                    $error = "Failed to update staff.";
                }
            } else {
                // Check if email exists
                $check = $db->prepare("SELECT id FROM users WHERE email = :email");
                $check->bindParam(":email", $email);
                $check->execute();
                
                if ($check->rowCount() > 0) {
                    $error = "Email already exists!";
                } elseif (empty($password)) {
                    $error = "Password is required for new workers.";
                } else {
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $username = strtolower(str_replace(' ', '_', $full_name)) . rand(100, 999);
                    $query = "INSERT INTO users (username, email, password, full_name, phone, address, role, department, employee_id, hire_date, status, created_at) 
                              VALUES (:username, :email, :password, :full_name, :phone, :address, :role, :department, :employee_id, :hire_date, :status, NOW())";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(":username", $username);
                    $stmt->bindParam(":email", $email);
                    $stmt->bindParam(":password", $hashed_password);
                    $stmt->bindParam(":full_name", $full_name);
                    $stmt->bindParam(":phone", $phone);
                    $stmt->bindParam(":address", $address);
                    $stmt->bindParam(":department", $department);
                    $stmt->bindParam(":employee_id", $employee_id);
                    $stmt->bindParam(":hire_date", $hire_date);
                    $stmt->bindParam(":status", $status);
                    $stmt->bindParam(":role", $role);
                    
                    if ($stmt->execute()) {
                        $user_id = $db->lastInsertId();
                        // Add to workers table
                        $insert_worker = $db->prepare("INSERT INTO workers (user_id, daily_rate, status) VALUES (?, ?, ?)");
                        $insert_worker->execute([$user_id, $daily_rate, $status]);
                        $success = ucfirst($role) . " added successfully!";
                    } else {
                        $error = "Failed to save " . $role . ".";
                    }
                }
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

// Get worker for editing
$edit_worker = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = $_GET['edit'];
    $stmt = $db->prepare("SELECT u.*, COALESCE(w.daily_rate, 25000) as daily_rate 
                           FROM users u 
                           LEFT JOIN workers w ON w.user_id = u.id 
                             WHERE u.id = :id AND " . staffRoleFilter('u') . ");
    $stmt->bindParam(":id", $edit_id);
    $stmt->execute();
    $edit_worker = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Get all workers with their daily rates
$search = isset($_GET['search']) ? $_GET['search'] : '';
$department_filter = isset($_GET['department']) ? $_GET['department'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';

$query = "SELECT u.*, COALESCE(w.daily_rate, 25000) as daily_rate 
          FROM users u 
          LEFT JOIN workers w ON w.user_id = u.id 
          WHERE " . staffRoleFilter('u');
if (!empty($search)) {
    $query .= " AND (u.full_name LIKE :search OR u.email LIKE :search OR u.employee_id LIKE :search)";
}
if (!empty($department_filter)) {
    $query .= " AND u.department = :department";
}
if (!empty($status_filter)) {
    $query .= " AND u.status = :status";
}
$query .= " ORDER BY u.created_at DESC";

$stmt = $db->prepare($query);
if (!empty($search)) {
    $search_param = "%$search%";
    $stmt->bindParam(":search", $search_param);
}
if (!empty($department_filter)) {
    $stmt->bindParam(":department", $department_filter);
}
if (!empty($status_filter)) {
    $stmt->bindParam(":status", $status_filter);
}
$stmt->execute();
$workers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$total_workers = count($workers);
$active_workers = count(array_filter($workers, function($w) { return $w['status'] == 'active'; }));
$inactive_workers = count(array_filter($workers, function($w) { return $w['status'] == 'inactive'; }));
$total_salary = array_sum(array_column($workers, 'daily_rate'));

include '../../includes/header.php';
include '../../includes/sidebar.php';
?>

<style>
    .top-bar { background: white; border-bottom: 1px solid #e2e8f0; padding: 15px 20px; display: flex; justify-content: space-between; align-items: center; position: sticky; top: 0; z-index: 10; }
    .stat-card { background: white; border-radius: 12px; border: 1px solid #e2e8f0; padding: 15px; transition: all 0.2s; }
    .stat-card:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
    .btn-primary { background: #1A3C5E; color: white; padding: 8px 16px; border-radius: 8px; border: none; cursor: pointer; transition: background 0.2s; }
    .btn-primary:hover { background: #0F2A44; }
    .btn-secondary { background: #e2e8f0; color: #333; padding: 8px 16px; border-radius: 8px; border: none; cursor: pointer; }
    .salary-badge { background: #e8f5e9; color: #2e7d32; padding: 4px 8px; border-radius: 6px; font-size: 12px; font-weight: 500; }
    .modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 1000; display: flex; align-items: center; justify-content: center; }
    .modal-content { background: white; border-radius: 16px; max-width: 90%; width: 500px; max-height: 90vh; overflow-y: auto; }
    .select-all { cursor: pointer; }
    .salary-input { width: 120px; padding: 4px 8px; border: 1px solid #e2e8f0; border-radius: 6px; }
</style>

<div class="p-6">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-800">Staff Management</h1>
        <p class="text-gray-500">Manage workers and managers, track performance, and set daily wages</p>
    </div>

    <?php if($success): ?>
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4"><?php echo $success; ?></div>
    <?php endif; ?>
    
    <?php if($error): ?>
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4"><?php echo $error; ?></div>
    <?php endif; ?>

    <!-- Statistics Cards -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
        <div class="stat-card"><div><p class="text-gray-500 text-xs">Total Workers</p><p class="text-2xl font-bold text-gray-800"><?php echo $total_workers; ?></p></div></div>
        <div class="stat-card"><div><p class="text-gray-500 text-xs">Active Workers</p><p class="text-2xl font-bold text-green-600"><?php echo $active_workers; ?></p></div></div>
        <div class="stat-card"><div><p class="text-gray-500 text-xs">Inactive</p><p class="text-2xl font-bold text-red-600"><?php echo $inactive_workers; ?></p></div></div>
    </div>

    <!-- Add Worker Button & Filters -->
    <div class="flex flex-wrap justify-between items-center gap-4 mb-5">
        <button onclick="openAddModal()" class="btn-primary flex items-center gap-2">
            <i class="fas fa-plus-circle"></i> Add New Worker
        </button>
        
        <div class="flex flex-wrap gap-3">
            <form method="GET" class="flex">
                <input type="text" name="search" placeholder="Search workers..." value="<?php echo htmlspecialchars($search); ?>" class="border rounded-l-lg px-3 py-2 text-sm w-48">
                <button type="submit" class="bg-gray-100 border border-l-0 rounded-r-lg px-3 py-2"><i class="fas fa-search"></i></button>
            </form>
            
            <form method="GET" class="flex gap-2">
                <select name="department" class="border rounded-lg px-3 py-2 text-sm">
                    <option value="">All Depts</option>
                    <option value="construction" <?php echo $department_filter == 'construction' ? 'selected' : ''; ?>>Construction</option>
                    <option value="electrical" <?php echo $department_filter == 'electrical' ? 'selected' : ''; ?>>Electrical</option>
                    <option value="plumbing" <?php echo $department_filter == 'plumbing' ? 'selected' : ''; ?>>Plumbing</option>
                </select>
                <select name="status" class="border rounded-lg px-3 py-2 text-sm">
                    <option value="">All Status</option>
                    <option value="active" <?php echo $status_filter == 'active' ? 'selected' : ''; ?>>Active</option>
                    <option value="inactive" <?php echo $status_filter == 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                </select>
                <button type="submit" class="bg-gray-100 border rounded-lg px-3 py-2"><i class="fas fa-filter"></i></button>
                <?php if($search || $department_filter || $status_filter): ?>
                <a href="manage_workers.php" class="bg-gray-100 border rounded-lg px-3 py-2">Clear</a>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <!-- Workers Table -->
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50">
                    <tr class="border-b">
                        <th class="px-4 py-3 text-left">Worker</th>
                        <th class="px-4 py-3 text-left">Contact</th>
                        <th class="px-4 py-3 text-left">Department</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(count($workers) > 0): ?>
                        <?php foreach($workers as $worker): ?>
                        <tr class="border-b hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 bg-gray-200 rounded-full flex items-center justify-center">
                                        <i class="fas fa-user text-gray-500 text-sm"></i>
                                    </div>
                                    <div>
                                        <p class="font-medium text-gray-800"><?php echo htmlspecialchars($worker['full_name']); ?></p>
                                        <p class="text-xs text-gray-400"><?php echo htmlspecialchars($worker['employee_id'] ?? 'No ID'); ?></p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-xs text-gray-500">
                                <div><?php echo htmlspecialchars($worker['email']); ?></div>
                                <div class="text-gray-400"><?php echo htmlspecialchars($worker['phone'] ?? 'No phone'); ?></div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-1 text-xs rounded-full bg-gray-100"><?php echo ucfirst($worker['department'] ?? 'General'); ?></span>
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-1 text-xs rounded-full <?php echo $worker['status'] == 'active' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>">
                                    <?php echo ucfirst($worker['status']); ?>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <div class="flex items-center justify-center gap-2">
                                    <a href="?edit=<?php echo $worker['id']; ?>" class="text-blue-600 hover:text-blue-800" title="Edit"><i class="fas fa-edit"></i></a>
                                    <a href="?delete=<?php echo $worker['id']; ?>" onclick="return confirm('Delete this worker?')" class="text-red-500 hover:text-red-700" title="Delete"><i class="fas fa-trash"></i></a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="5" class="text-center py-10 text-gray-400">No workers found</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add/Edit Worker Modal -->
<div id="workerModal" class="modal-overlay" style="display: none;">
    <div class="modal-content" style="max-width: 600px;" onclick="event.stopPropagation()">
        <div class="sticky top-0 bg-white border-b px-6 py-4 flex justify-between items-center">
            <h3 class="text-lg font-semibold"><?php echo $edit_worker ? 'Edit Worker' : 'Add New Worker'; ?></h3>
            <button onclick="closeModal()" class="text-gray-400 text-2xl">&times;</button>
        </div>
        <form method="POST" class="p-6">
            <input type="hidden" name="save_worker" value="1">
            <input type="hidden" name="worker_id" value="<?php echo $edit_worker['id'] ?? ''; ?>">
            
            <div class="grid grid-cols-2 gap-4">
                <div class="col-span-2">
                    <label class="block text-sm font-medium mb-1">Full Name *</label>
                    <input type="text" name="full_name" value="<?php echo htmlspecialchars($edit_worker['full_name'] ?? ''); ?>" required class="w-full border rounded-lg px-3 py-2">
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Email *</label>
                    <input type="email" name="email" value="<?php echo htmlspecialchars($edit_worker['email'] ?? ''); ?>" required class="w-full border rounded-lg px-3 py-2">
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Phone</label>
                    <input type="tel" name="phone" value="<?php echo htmlspecialchars($edit_worker['phone'] ?? ''); ?>" class="w-full border rounded-lg px-3 py-2">
                </div>
                <div class="col-span-2">
                    <label class="block text-sm font-medium mb-1">Address</label>
                    <textarea name="address" rows="2" class="w-full border rounded-lg px-3 py-2"><?php echo htmlspecialchars($edit_worker['address'] ?? ''); ?></textarea>
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Department</label>
                    <select name="department" class="w-full border rounded-lg px-3 py-2">
                        <option value="">Select</option>
                        <option value="construction" <?php echo ($edit_worker['department'] ?? '') == 'construction' ? 'selected' : ''; ?>>Construction</option>
                        <option value="electrical" <?php echo ($edit_worker['department'] ?? '') == 'electrical' ? 'selected' : ''; ?>>Electrical</option>
                        <option value="plumbing" <?php echo ($edit_worker['department'] ?? '') == 'plumbing' ? 'selected' : ''; ?>>Plumbing</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Role</label>
                    <select name="role" class="w-full border rounded-lg px-3 py-2" <?php echo $edit_worker ? 'disabled' : ''; ?>>
                        <option value="worker" <?php echo ($edit_worker['role'] ?? 'worker') == 'worker' ? 'selected' : ''; ?>>Worker</option>
                        <?php if(canManageManagers()): ?>
                        <option value="manager" <?php echo ($edit_worker['role'] ?? '') == 'manager' ? 'selected' : ''; ?>>Manager</option>
                        <?php endif; ?>
                    </select>
                    <?php if($edit_worker): ?><input type="hidden" name="role" value="<?php echo $edit_worker['role']; ?>"><?php endif; ?>
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Employee ID</label>
                    <input type="text" name="employee_id" value="<?php echo htmlspecialchars($edit_worker['employee_id'] ?? ''); ?>" class="w-full border rounded-lg px-3 py-2">
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Daily Rate (RWF)</label>
                    <input type="number" name="daily_rate" value="<?php echo $edit_worker['daily_rate'] ?? 25000; ?>" class="w-full border rounded-lg px-3 py-2" step="1">
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Hire Date</label>
                    <input type="date" name="hire_date" value="<?php echo $edit_worker['hire_date'] ?? ''; ?>" class="w-full border rounded-lg px-3 py-2">
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Status</label>
                    <select name="status" class="w-full border rounded-lg px-3 py-2">
                        <option value="active" <?php echo ($edit_worker['status'] ?? '') == 'active' ? 'selected' : ''; ?>>Active</option>
                        <option value="inactive" <?php echo ($edit_worker['status'] ?? '') == 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                    </select>
                </div>
                <?php if(!$edit_worker): ?>
                <div>
                    <label class="block text-sm font-medium mb-1">Password *</label>
                    <input type="password" name="password" class="w-full border rounded-lg px-3 py-2" placeholder="Min 6 chars">
                </div>
                <?php endif; ?>
            </div>
            <div class="flex gap-3 mt-6">
                <button type="submit" class="btn-primary flex-1">Save Staff</button>
                <button type="button" onclick="closeModal()" class="btn-secondary flex-1">Cancel</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Salary Modal -->
<div id="salaryModal" class="modal-overlay" style="display: none;">
    <div class="modal-content" style="max-width: 400px;" onclick="event.stopPropagation()">
        <div class="p-6">
            <h3 class="text-lg font-semibold mb-4">Edit Daily Rate</h3>
            <input type="hidden" id="salaryWorkerId">
            <div class="mb-4">
                <label class="block text-sm font-medium mb-2">Worker: <span id="salaryWorkerName" class="font-bold"></span></label>
                <input type="number" id="salaryAmount" class="w-full border rounded-lg px-3 py-2" step="1">
            </div>
            <div class="flex gap-3">
                <button onclick="saveSalary()" class="btn-primary flex-1">Save Rate</button>
                <button onclick="closeSalaryModal()" class="btn-secondary flex-1">Cancel</button>
            </div>
        </div>
    </div>
</div>

<script>
// Edit individual salary
function editSalary(id, name, currentRate) {
    document.getElementById('salaryWorkerId').value = id;
    document.getElementById('salaryWorkerName').innerHTML = name;
    document.getElementById('salaryAmount').value = currentRate;
    document.getElementById('salaryModal').style.display = 'flex';
}

function saveSalary() {
    const workerId = document.getElementById('salaryWorkerId').value;
    const newRate = document.getElementById('salaryAmount').value;
    
    fetch('manage_workers.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: 'update_salary=1&worker_id=' + workerId + '&daily_rate=' + newRate
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            document.getElementById('salary_' + workerId).innerHTML = 'RWF ' + parseInt(newRate).toLocaleString();
            closeSalaryModal();
            showNotification('Salary updated successfully!', 'success');
        } else {
            showNotification('Failed to update salary', 'error');
        }
    })
    .catch(error => {
        showNotification('Error updating salary', 'error');
    });
}

function closeSalaryModal() {
    document.getElementById('salaryModal').style.display = 'none';
}

// Modal functions
function openAddModal() {
    document.getElementById('workerModal').style.display = 'flex';
}

function closeModal() {
    document.getElementById('workerModal').style.display = 'none';
    window.location.href = 'manage_workers.php';
}

function showNotification(msg, type) {
    const div = document.createElement('div');
    div.className = `fixed top-20 right-5 z-50 px-4 py-2 rounded shadow-lg ${type === 'success' ? 'bg-green-500 text-white' : 'bg-red-500 text-white'}`;
    div.innerHTML = msg;
    document.body.appendChild(div);
    setTimeout(() => div.remove(), 3000);
}

function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// Auto-open modal if edit parameter
<?php if(isset($_GET['edit'])): ?>
document.addEventListener('DOMContentLoaded', function() { document.getElementById('workerModal').style.display = 'flex'; });
<?php endif; ?>
</script>

<?php include '../../includes/footer.php'; ?>