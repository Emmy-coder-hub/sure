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
$edit_user = null;
$delete_id = null;

// Function to generate employee ID (same as signup)
function generateEmployeeId($role, $department, $db) {
    $prefixes = [
        'admin' => 'ADM',
        'manager' => 'MGR',
        'supervisor' => 'SPV',
        'worker' => 'WRK',
        'owner' => 'OWN',
        'ceo' => 'CEO',
        'vice_ceo' => 'VCE',
        'comptable' => 'CPT'
    ];
    
    $dept_prefixes = [
        'construction' => 'CON',
        'electrical' => 'ELE',
        'plumbing' => 'PLB',
        'painting' => 'PNT',
        'carpentry' => 'CRP',
        'management' => 'MGT',
        'administration' => 'ADM'
    ];
    
    $role_prefix = $prefixes[$role] ?? 'WRK';
    $dept_prefix = $dept_prefixes[$department] ?? 'GEN';
    
    $query = "SELECT employee_id FROM users 
              WHERE employee_id LIKE :pattern 
              ORDER BY id DESC LIMIT 1";
    $stmt = $db->prepare($query);
    $pattern = $role_prefix . '-' . $dept_prefix . '%';
    $stmt->bindParam(":pattern", $pattern);
    $stmt->execute();
    
    $last_id = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($last_id && isset($last_id['employee_id'])) {
        $parts = explode('-', $last_id['employee_id']);
        $last_number = intval(end($parts));
        $new_number = $last_number + 1;
    } else {
        $new_number = 1;
    }
    
    return $role_prefix . '-' . $dept_prefix . '-' . str_pad($new_number, 4, '0', STR_PAD_LEFT);
}

// Handle AJAX requests
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    // Handle Get User for Edit
    if (isset($_GET['get_user']) && is_numeric($_GET['get_user'])) {
        $user_id = $_GET['get_user'];
        $stmt = $db->prepare("SELECT id, username, email, full_name, phone, role, department, employee_id, status, hire_date FROM users WHERE id = :id");
        $stmt->bindParam(":id", $user_id);
        $stmt->execute();
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($user) {
            echo json_encode(['success' => true, 'user' => $user]);
        } else {
            echo json_encode(['success' => false]);
        }
        exit;
    }
    
    if (isset($_POST['action']) && $_POST['action'] == 'generate_employee_id') {
        $role = $_POST['role'] ?? '';
        $department = $_POST['department'] ?? '';
        
        if ($role && $department) {
            $employee_id = generateEmployeeId($role, $department, $db);
            echo json_encode(['success' => true, 'employee_id' => $employee_id]);
        } else {
            echo json_encode(['success' => false, 'employee_id' => '']);
        }
        exit;
    }
    
    // Handle reset password
    if (isset($_POST['action']) && $_POST['action'] == 'reset_password') {
        $user_id = $_POST['user_id'] ?? 0;
        $password_type = $_POST['password_type'] ?? 'default';
        $custom_password = $_POST['custom_password'] ?? '';
        
        if ($user_id) {
            if ($password_type == 'default') {
                $new_password = 'password123';
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $message = "Password reset to default: password123";
            } else {
                if (strlen($custom_password) < 6) {
                    echo json_encode(['success' => false, 'message' => 'Password must be at least 6 characters']);
                    exit;
                }
                $new_password = $custom_password;
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $message = "Password has been reset successfully";
            }
            
            $query = "UPDATE users SET password = :password WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(":password", $hashed_password);
            $stmt->bindParam(":id", $user_id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => $message, 'password' => $new_password]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to reset password']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid user ID']);
        }
        exit;
    }
}

// Handle Delete User
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delete_id = $_GET['delete'];
    try {
        $query = "DELETE FROM users WHERE id = :id AND role != 'admin'";
        $stmt = $db->prepare($query);
        $stmt->bindParam(":id", $delete_id);
        if ($stmt->execute()) {
            $success = "User deleted successfully!";
        } else {
            $error = "Cannot delete this user. Admin users cannot be deleted.";
        }
    } catch (PDOException $e) {
        $error = "Error deleting user: " . $e->getMessage();
    }
}

// Handle Add/Edit User
if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    $user_id = $_POST['user_id'] ?? '';
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $full_name = trim($_POST['full_name']);
    $phone = trim($_POST['phone']);
    $role = $_POST['role'];
    $department = trim($_POST['department']);
    $employee_id = trim($_POST['employee_id']);
    $status = $_POST['status'];
    $password = $_POST['password'] ?? '';
    
    if (empty($username) || empty($email) || empty($full_name)) {
        $error = "Please fill in all required fields.";
    } else {
        try {
            if ($user_id) {
                // Update existing user
                if (!empty($password)) {
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $query = "UPDATE users SET username=:username, email=:email, full_name=:full_name, phone=:phone, role=:role, department=:department, employee_id=:employee_id, status=:status, password=:password WHERE id=:id";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(":password", $hashed_password);
                } else {
                    $query = "UPDATE users SET username=:username, email=:email, full_name=:full_name, phone=:phone, role=:role, department=:department, employee_id=:employee_id, status=:status WHERE id=:id";
                    $stmt = $db->prepare($query);
                }
                $stmt->bindParam(":id", $user_id);
                $stmt->bindParam(":username", $username);
                $stmt->bindParam(":email", $email);
                $stmt->bindParam(":full_name", $full_name);
                $stmt->bindParam(":phone", $phone);
                $stmt->bindParam(":role", $role);
                $stmt->bindParam(":department", $department);
                $stmt->bindParam(":employee_id", $employee_id);
                $stmt->bindParam(":status", $status);
                
                if ($stmt->execute()) {
                    $success = "User updated successfully!";
                } else {
                    $error = "Failed to update user.";
                }
            } else {
                // Check if user exists
                $check = $db->prepare("SELECT id FROM users WHERE username = :username OR email = :email");
                $check->bindParam(":username", $username);
                $check->bindParam(":email", $email);
                $check->execute();
                
                if ($check->rowCount() > 0) {
                    $error = "Username or email already exists!";
                } elseif (empty($password)) {
                    $error = "Password is required for new users.";
                } else {
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $query = "INSERT INTO users (username, email, password, full_name, phone, role, department, employee_id, status, created_at) 
                              VALUES (:username, :email, :password, :full_name, :phone, :role, :department, :employee_id, :status, NOW())";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(":username", $username);
                    $stmt->bindParam(":email", $email);
                    $stmt->bindParam(":password", $hashed_password);
                    $stmt->bindParam(":full_name", $full_name);
                    $stmt->bindParam(":phone", $phone);
                    $stmt->bindParam(":role", $role);
                    $stmt->bindParam(":department", $department);
                    $stmt->bindParam(":employee_id", $employee_id);
                    $stmt->bindParam(":status", $status);
                    
                    if ($stmt->execute()) {
                        $success = "User created successfully! Employee ID: $employee_id";
                    } else {
                        $error = "Failed to create user.";
                    }
                }
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

// Get edit user data
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = $_GET['edit'];
    $stmt = $db->prepare("SELECT * FROM users WHERE id = :id");
    $stmt->bindParam(":id", $edit_id);
    $stmt->execute();
    $edit_user = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Get all users
$search = isset($_GET['search']) ? $_GET['search'] : '';
$role_filter = isset($_GET['role']) ? $_GET['role'] : '';

$query = "SELECT * FROM users WHERE 1=1";
if (!empty($search)) {
    $query .= " AND (username LIKE :search OR full_name LIKE :search OR email LIKE :search)";
}
if (!empty($role_filter)) {
    $query .= " AND role = :role";
}
$query .= " ORDER BY created_at DESC";

$stmt = $db->prepare($query);
if (!empty($search)) {
    $search_param = "%$search%";
    $stmt->bindParam(":search", $search_param);
}
if (!empty($role_filter)) {
    $stmt->bindParam(":role", $role_filter);
}
$stmt->execute();
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

include '../../includes/header.php';
include '../../includes/sidebar.php';
?>

<!-- Top Bar -->
<div class="top-bar bg-white border-b border-gray-200 px-5 py-3 flex justify-between items-center sticky top-0 z-10">
    <h1 class="text-lg font-semibold text-gray-800">Manage Users</h1>
    <div class="flex items-center space-x-4">
        <i class="fas fa-bell text-gray-400 cursor-pointer hover:text-gray-600" onclick="showNotification('Welcome to User Management', 'info')"></i>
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

    <!-- Add User Button & Filters -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-5">
        <button onclick="openAddModal()" class="bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white px-5 py-2.5 rounded-xl text-sm font-medium flex items-center hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md shadow-[#0f2b4a]/15">
            <i class="fas fa-plus-circle mr-2"></i> Add New User
        </button>
        
        <div class="flex flex-col sm:flex-row gap-3">
            <form method="GET" class="flex">
                <input type="text" name="search" placeholder="Search users..." value="<?php echo htmlspecialchars($search); ?>" class="border border-gray-300 rounded-l-xl px-4 py-2 text-sm w-48 focus:outline-none focus:border-gray-400">
                <button type="submit" class="bg-gray-100 border border-l-0 border-gray-300 rounded-r-xl px-4 py-2 text-sm hover:bg-gray-200">
                    <i class="fas fa-search text-gray-500"></i>
                </button>
            </form>
            
            <form method="GET" class="flex">
                <select name="role" class="border border-gray-300 rounded-xl px-4 py-2 text-sm focus:outline-none">
                    <option value="">All Roles</option>
                    <option value="admin" <?php echo $role_filter == 'admin' ? 'selected' : ''; ?>>Admin</option>
                    <option value="manager" <?php echo $role_filter == 'manager' ? 'selected' : ''; ?>>Manager</option>
                    <option value="supervisor" <?php echo $role_filter == 'supervisor' ? 'selected' : ''; ?>>Supervisor</option>
                    <option value="worker" <?php echo $role_filter == 'worker' ? 'selected' : ''; ?>>Worker</option>
                    <option value="owner" <?php echo $role_filter == 'owner' ? 'selected' : ''; ?>>Owner</option>
                    <option value="ceo" <?php echo $role_filter == 'ceo' ? 'selected' : ''; ?>>CEO</option>
                    <option value="vice_ceo" <?php echo $role_filter == 'vice_ceo' ? 'selected' : ''; ?>>Vice CEO</option>
                    <option value="comptable" <?php echo $role_filter == 'comptable' ? 'selected' : ''; ?>>Comptable</option>
                </select>
                <button type="submit" class="bg-gray-100 border border-l-0 border-gray-300 rounded-r-xl px-4 py-2 text-sm hover:bg-gray-200 ml-1">
                    <i class="fas fa-filter text-gray-500"></i>
                </button>
                <?php if($search || $role_filter): ?>
                <a href="manage_users.php" class="bg-gray-100 border border-gray-300 rounded-xl px-4 py-2 text-sm hover:bg-gray-200 ml-2">
                    <i class="fas fa-times"></i> Clear
                </a>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <!-- Users Table -->
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">User</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs hide-mobile">Email</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Role</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Employee ID</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Status</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs hide-mobile">Joined</th>
                        <th class="text-center px-5 py-3 text-gray-600 font-medium text-xs">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(count($users) > 0): ?>
                        <?php foreach($users as $user): ?>
                        <tr class="border-b border-gray-100 hover:bg-gray-50">
                            <td class="px-5 py-3">
                                <div class="flex items-center space-x-2">
                                    <div class="w-8 h-8 bg-gray-100 rounded-full flex items-center justify-center">
                                        <i class="fas fa-user text-gray-400 text-xs"></i>
                                    </div>
                                    <div>
                                        <p class="font-medium text-gray-800 text-sm"><?php echo htmlspecialchars($user['full_name']); ?></p>
                                        <p class="text-gray-400 text-xs hide-desktop"><?php echo htmlspecialchars($user['email']); ?></p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-3 text-gray-500 text-xs hide-mobile"><?php echo htmlspecialchars($user['email']); ?></td>
                            <td class="px-5 py-3">
                                <span class="px-2 py-1 text-xs rounded-full 
                                    <?php
                                        $role_colors = [
                                            'admin' => 'bg-red-100 text-red-700',
                                            'manager' => 'bg-blue-100 text-blue-700',
                                            'supervisor' => 'bg-purple-100 text-purple-700',
                                            'worker' => 'bg-gray-100 text-gray-700',
                                            'owner' => 'bg-yellow-100 text-yellow-700',
                                            'ceo' => 'bg-indigo-100 text-indigo-700',
                                            'vice_ceo' => 'bg-pink-100 text-pink-700',
                                            'comptable' => 'bg-teal-100 text-teal-700'
                                        ];
                                        echo $role_colors[$user['role']] ?? 'bg-gray-100 text-gray-700';
                                    ?>">
                                    <?php
                                        $role_names = [
                                            'admin' => 'Admin', 'manager' => 'Manager', 'supervisor' => 'Supervisor',
                                            'worker' => 'Worker', 'owner' => 'Owner', 'ceo' => 'CEO',
                                            'vice_ceo' => 'Vice CEO', 'comptable' => 'Comptable'
                                        ];
                                        echo $role_names[$user['role']] ?? ucfirst($user['role']);
                                    ?>
                                </span>
                            </td>
                            <td class="px-5 py-3 text-gray-500 text-xs font-mono"><?php echo htmlspecialchars($user['employee_id'] ?? 'N/A'); ?></td>
                            <td class="px-5 py-3">
                                <span class="px-2 py-1 text-xs rounded-full <?php echo $user['status'] == 'active' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>">
                                    <?php echo ucfirst($user['status']); ?>
                                </span>
                            </td>
                            <td class="px-5 py-3 text-gray-400 text-xs hide-mobile"><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                            <td class="px-5 py-3 text-center">
                                <div class="flex items-center justify-center space-x-2">
                                    <button onclick="openEditModal(<?php echo $user['id']; ?>)" class="text-blue-600 hover:text-blue-800 transition" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button onclick="openResetModal(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['full_name']); ?>')" class="text-yellow-600 hover:text-yellow-800 transition" title="Reset Password">
                                        <i class="fas fa-key"></i>
                                    </button>
                                    <?php if($user['role'] != 'admin'): ?>
                                    <a href="?delete=<?php echo $user['id']; ?>" onclick="return confirm('Are you sure you want to delete this user?')" class="text-red-500 hover:text-red-700 transition" title="Delete">
                                        <i class="fas fa-trash-alt"></i>
                                    </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="px-5 py-10 text-center text-gray-400">
                                <i class="fas fa-users text-3xl mb-2 block"></i>
                                <p>No users found</p>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add/Edit User Modal -->
<div id="userModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden items-center justify-center p-4" onclick="closeModal(event)">
    <div class="bg-white rounded-2xl max-w-md w-full max-h-[90vh] overflow-y-auto" onclick="event.stopPropagation()">
        <div class="sticky top-0 bg-white border-b border-gray-100 px-6 py-4 flex justify-between items-center">
            <h3 id="modalTitle" class="text-lg font-semibold text-gray-800">Add New User</h3>
            <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600 text-2xl">&times;</button>
        </div>
        
        <form method="POST" class="p-6 space-y-4" id="userForm">
            <input type="hidden" name="user_id" id="user_id">
            
            <div>
                <label class="block text-gray-700 text-sm font-medium mb-1">Full Name *</label>
                <input type="text" name="full_name" id="full_name" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
            </div>
            
            <div>
                <label class="block text-gray-700 text-sm font-medium mb-1">Username *</label>
                <input type="text" name="username" id="username" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
            </div>
            
            <div>
                <label class="block text-gray-700 text-sm font-medium mb-1">Email *</label>
                <input type="email" name="email" id="email" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
            </div>
            
            <div>
                <label class="block text-gray-700 text-sm font-medium mb-1">Phone</label>
                <input type="text" name="phone" id="phone" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
            </div>
            
            <div>
                <label class="block text-gray-700 text-sm font-medium mb-1">Role *</label>
                <select name="role" id="role" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none" onchange="updateEmployeeIdField()">
                    <option value="worker">Worker</option>
                    <option value="supervisor">Supervisor</option>
                    <option value="manager">Manager</option>
                    <option value="admin">Admin</option>
                    <option value="owner">Owner</option>
                    <option value="ceo">CEO</option>
                    <option value="vice_ceo">Vice CEO</option>
                    <option value="comptable">Comptable</option>
                </select>
            </div>
            
            <div>
                <label class="block text-gray-700 text-sm font-medium mb-1">Department *</label>
                <select name="department" id="department" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none" onchange="updateEmployeeIdField()">
                    <option value="">Select Department</option>
                    <option value="construction">Construction</option>
                    <option value="electrical">Electrical</option>
                    <option value="plumbing">Plumbing</option>
                    <option value="painting">Painting</option>
                    <option value="carpentry">Carpentry</option>
                    <option value="management">Management</option>
                    <option value="administration">Administration</option>
                </select>
            </div>
            
            <div>
                <label class="block text-gray-700 text-sm font-medium mb-1">
                    Employee ID
                    <span class="text-xs text-gray-500 ml-2">(Auto-generated)</span>
                </label>
                <div class="relative">
                    <input type="text" name="employee_id" id="employee_id" readonly class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-gray-50 font-mono text-sm cursor-not-allowed" placeholder="Select role and department">
                    <button type="button" id="regenerateIdBtn" class="absolute right-2 top-1/2 transform -translate-y-1/2 px-2 py-1 text-xs text-[#0f2b4a] hover:bg-gray-100 rounded transition">
                        <i class="fas fa-sync-alt mr-1"></i> Regenerate
                    </button>
                </div>
                <p class="text-gray-400 text-xs mt-1">Format: ROLE-DEPT-0000 (automatically assigned)</p>
            </div>
            
            <div>
                <label class="block text-gray-700 text-sm font-medium mb-1">Status *</label>
                <select name="status" id="status" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                    <option value="pending">Pending</option>
                </select>
            </div>
            
            <div id="passwordField">
                <label class="block text-gray-700 text-sm font-medium mb-1">Password <span id="passwordRequired" class="text-red-500 text-xs">*</span></label>
                <input type="password" name="password" id="password" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none" placeholder="Minimum 6 characters">
                <p class="text-gray-400 text-xs mt-1" id="passwordHint">Required for new users. Leave blank to keep current password when editing.</p>
            </div>
            
            <div class="flex gap-3 pt-4">
                <button type="submit" class="flex-1 bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white py-2 rounded-lg text-sm font-medium hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md">Save User</button>
                <button type="button" onclick="closeModal()" class="flex-1 border border-gray-300 text-gray-700 py-2 rounded-lg text-sm font-medium hover:bg-gray-50">Cancel</button>
            </div>
        </form>
    </div>
</div>

<!-- Reset Password Modal -->
<div id="resetModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden items-center justify-center p-4" onclick="closeResetModal(event)">
    <div class="bg-white rounded-2xl max-w-md w-full" onclick="event.stopPropagation()">
        <div class="border-b border-gray-100 px-6 py-4 flex justify-between items-center">
            <h3 class="text-lg font-semibold text-gray-800">Reset Password</h3>
            <button onclick="closeResetModal()" class="text-gray-400 hover:text-gray-600 text-2xl">&times;</button>
        </div>
        
        <div class="p-6">
            <p class="text-gray-600 text-sm mb-4" id="resetUserName">Reset password for: <span class="font-semibold"></span></p>
            <input type="hidden" id="resetUserId">
            
            <div class="space-y-4">
                <div class="border rounded-lg p-4 cursor-pointer hover:bg-gray-50 transition" onclick="selectPasswordType('default')">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center space-x-3">
                            <input type="radio" name="password_type" id="defaultRadio" value="default" class="w-4 h-4 text-[#0f2b4a]" checked>
                            <label for="defaultRadio" class="font-medium text-gray-800 cursor-pointer">Default Password</label>
                        </div>
                        <code class="bg-gray-100 px-2 py-1 rounded text-sm">password123</code>
                    </div>
                    <p class="text-gray-500 text-xs mt-2 ml-7">Reset to system default password (password123)</p>
                </div>
                
                <div class="border rounded-lg p-4 cursor-pointer hover:bg-gray-50 transition" onclick="selectPasswordType('custom')">
                    <div class="flex items-center space-x-3">
                        <input type="radio" name="password_type" id="customRadio" value="custom" class="w-4 h-4 text-[#0f2b4a]">
                        <label for="customRadio" class="font-medium text-gray-800 cursor-pointer">Custom Password</label>
                    </div>
                    <div class="ml-7 mt-3" id="customPasswordField" style="display: none;">
                        <input type="password" id="customPassword" placeholder="Enter new password" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                        <p class="text-gray-400 text-xs mt-1">Minimum 6 characters</p>
                    </div>
                </div>
            </div>
            
            <div class="flex gap-3 mt-6 pt-4">
                <button onclick="confirmResetPassword()" class="flex-1 bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white py-2 rounded-lg text-sm font-medium hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md">Reset Password</button>
                <button onclick="closeResetModal()" class="flex-1 border border-gray-300 text-gray-700 py-2 rounded-lg text-sm font-medium hover:bg-gray-50">Cancel</button>
            </div>
        </div>
    </div>
</div>

<script>
    let currentResetUserId = null;
    let currentResetUserName = null;
    
    // Function to generate employee ID via AJAX
    async function generateEmployeeId(role, department) {
        if (!role || !department) {
            return '';
        }
        
        try {
            const formData = new FormData();
            formData.append('action', 'generate_employee_id');
            formData.append('role', role);
            formData.append('department', department);
            
            const response = await fetch(window.location.href, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            });
            const data = await response.json();
            return data.employee_id;
        } catch (error) {
            console.error('Error generating employee ID:', error);
            const prefixes = { 'admin': 'ADM', 'manager': 'MGR', 'supervisor': 'SPV', 'worker': 'WRK', 'owner': 'OWN', 'ceo': 'CEO', 'vice_ceo': 'VCE', 'comptable': 'CPT' };
            const dept_prefixes = { 'construction': 'CON', 'electrical': 'ELE', 'plumbing': 'PLB', 'painting': 'PNT', 'carpentry': 'CRP', 'management': 'MGT', 'administration': 'ADM' };
            const rolePrefix = prefixes[role] || 'WRK';
            const deptPrefix = dept_prefixes[department] || 'GEN';
            const randomNum = Math.floor(Math.random() * 9000) + 1000;
            return `${rolePrefix}-${deptPrefix}-${randomNum}`;
        }
    }
    
    // Update employee ID when role or department changes
    async function updateEmployeeIdField() {
        const role = document.getElementById('role').value;
        const department = document.getElementById('department').value;
        const employeeIdInput = document.getElementById('employee_id');
        
        if (role && department) {
            employeeIdInput.placeholder = 'Generating...';
            const newId = await generateEmployeeId(role, department);
            if (newId) {
                employeeIdInput.value = newId;
                employeeIdInput.placeholder = '';
            } else {
                employeeIdInput.placeholder = 'Select role and department';
            }
        } else {
            employeeIdInput.value = '';
            employeeIdInput.placeholder = 'Select role and department';
        }
    }
    
    // Regenerate button
    document.getElementById('regenerateIdBtn')?.addEventListener('click', async () => {
        const role = document.getElementById('role').value;
        const department = document.getElementById('department').value;
        
        if (role && department) {
            const employeeIdInput = document.getElementById('employee_id');
            const newId = await generateEmployeeId(role, department);
            if (newId) {
                employeeIdInput.value = newId;
                const btn = document.getElementById('regenerateIdBtn');
                const originalText = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-check mr-1"></i> Updated!';
                setTimeout(() => { btn.innerHTML = originalText; }, 2000);
            }
        }
    });
    
    function openAddModal() {
        document.getElementById('modalTitle').innerText = 'Add New User';
        document.getElementById('userForm').reset();
        document.getElementById('user_id').value = '';
        document.getElementById('employee_id').value = '';
        document.getElementById('employee_id').placeholder = 'Select role and department';
        document.getElementById('passwordField').style.display = 'block';
        document.getElementById('passwordRequired').style.display = 'inline';
        document.getElementById('passwordHint').innerHTML = 'Required for new users. Minimum 6 characters.';
        document.getElementById('userModal').classList.remove('hidden');
        document.getElementById('userModal').classList.add('flex');
    }
    
    function openEditModal(userId) {
        fetch(`manage_users.php?get_user=${userId}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.getElementById('modalTitle').innerText = 'Edit User';
                    document.getElementById('user_id').value = data.user.id;
                    document.getElementById('full_name').value = data.user.full_name;
                    document.getElementById('username').value = data.user.username;
                    document.getElementById('email').value = data.user.email;
                    document.getElementById('phone').value = data.user.phone || '';
                    document.getElementById('role').value = data.user.role;
                    document.getElementById('department').value = data.user.department || '';
                    document.getElementById('employee_id').value = data.user.employee_id || '';
                    document.getElementById('status').value = data.user.status;
                    document.getElementById('password').value = '';
                    document.getElementById('passwordField').style.display = 'block';
                    document.getElementById('passwordRequired').style.display = 'none';
                    document.getElementById('passwordHint').innerHTML = 'Leave blank to keep current password.';
                    document.getElementById('userModal').classList.remove('hidden');
                    document.getElementById('userModal').classList.add('flex');
                }
            })
            .catch(error => console.error('Error:', error));
    }
    
    function closeModal(event) {
        document.getElementById('userModal').classList.remove('flex');
        document.getElementById('userModal').classList.add('hidden');
    }
    
    function openResetModal(userId, userName) {
        currentResetUserId = userId;
        currentResetUserName = userName;
        document.getElementById('resetUserName').innerHTML = `Reset password for: <span class="font-semibold">${userName}</span>`;
        document.getElementById('resetUserId').value = userId;
        document.getElementById('defaultRadio').checked = true;
        document.getElementById('customRadio').checked = false;
        document.getElementById('customPasswordField').style.display = 'none';
        document.getElementById('customPassword').value = '';
        document.getElementById('resetModal').classList.remove('hidden');
        document.getElementById('resetModal').classList.add('flex');
    }
    
    function closeResetModal() {
        document.getElementById('resetModal').classList.remove('flex');
        document.getElementById('resetModal').classList.add('hidden');
    }
    
    function selectPasswordType(type) {
        if (type === 'default') {
            document.getElementById('defaultRadio').checked = true;
            document.getElementById('customRadio').checked = false;
            document.getElementById('customPasswordField').style.display = 'none';
        } else {
            document.getElementById('customRadio').checked = true;
            document.getElementById('defaultRadio').checked = false;
            document.getElementById('customPasswordField').style.display = 'block';
            document.getElementById('customPassword').focus();
        }
    }
    
    function confirmResetPassword() {
        const userId = currentResetUserId;
        const isCustom = document.getElementById('customRadio').checked;
        let customPassword = '';
        
        if (isCustom) {
            customPassword = document.getElementById('customPassword').value;
            if (customPassword.length < 6) {
                alert('Password must be at least 6 characters');
                return;
            }
        }
        
        const formData = new FormData();
        formData.append('action', 'reset_password');
        formData.append('user_id', userId);
        formData.append('password_type', isCustom ? 'custom' : 'default');
        if (isCustom) {
            formData.append('custom_password', customPassword);
        }
        
        fetch(window.location.href, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert(data.message);
                closeResetModal();
                location.reload();
            } else {
                alert(data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Failed to reset password');
        });
    }
    
    // Form validation
    document.getElementById('userForm')?.addEventListener('submit', function(e) {
        const password = document.getElementById('password').value;
        const userId = document.getElementById('user_id').value;
        const employeeId = document.getElementById('employee_id').value;
        
        if (!userId && password.length < 6 && password.length > 0) {
            e.preventDefault();
            alert('Password must be at least 6 characters');
            return false;
        }
        if (!userId && !password) {
            e.preventDefault();
            alert('Password is required for new users');
            return false;
        }
        if (!employeeId) {
            e.preventDefault();
            alert('Please select role and department to generate Employee ID');
            return false;
        }
    });
    
    // Initialize on page load
    document.getElementById('role')?.addEventListener('change', updateEmployeeIdField);
    document.getElementById('department')?.addEventListener('change', updateEmployeeIdField);
</script>

<?php include '../../includes/footer.php'; ?>