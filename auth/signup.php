<?php
// Start session only if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../config/db.php';

$database = new Database();
$db = $database->getConnection();

$error = '';
$success = '';

// Check if user is admin (for creating admin accounts)
$is_admin = isset($_SESSION['role']) && $_SESSION['role'] == 'admin';

// Function to generate employee ID
function generateEmployeeId($role, $department, $db) {
    // Prefix based on role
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
    
    // Prefix based on department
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
    
    // Get the latest employee ID for this role and department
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

// Handle AJAX request for generating employee ID
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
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
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $full_name = trim($_POST['full_name']);
    $phone = trim($_POST['phone']);
    $role = $_POST['role'];
    $department = trim($_POST['department']);
    $employee_id = trim($_POST['employee_id']);
    
    // Role-based validation
    $allowed_roles = ['worker', 'supervisor'];
    if ($is_admin) {
        $allowed_roles = ['admin', 'manager', 'supervisor', 'worker', 'owner', 'ceo', 'vice_ceo', 'comptable'];
    }
    
    if (!in_array($role, $allowed_roles)) {
        $error = "You cannot register as $role. Please contact administrator.";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match!";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters!";
    } else {
        try {
            // Check if user exists
            $check_query = "SELECT id FROM users WHERE username = :username OR email = :email";
            $check_stmt = $db->prepare($check_query);
            $check_stmt->bindParam(":username", $username);
            $check_stmt->bindParam(":email", $email);
            $check_stmt->execute();
            
            if ($check_stmt->rowCount() > 0) {
                $error = "Username or email already exists!";
            } else {
                // Check if employee ID already exists
                $check_emp_query = "SELECT id FROM users WHERE employee_id = :employee_id";
                $check_emp_stmt = $db->prepare($check_emp_query);
                $check_emp_stmt->bindParam(":employee_id", $employee_id);
                $check_emp_stmt->execute();
                
                if ($check_emp_stmt->rowCount() > 0) {
                    $employee_id = generateEmployeeId($role, $department, $db);
                }
                
                // Hash password
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                
                // Set status based on role
                $status = 'active';
                if (!$is_admin && ($role == 'admin' || $role == 'manager')) {
                    $status = 'pending';
                }
                
                // Insert user
                $query = "INSERT INTO users (username, email, password, full_name, phone, role, status, employee_id, department) 
                          VALUES (:username, :email, :password, :full_name, :phone, :role, :status, :employee_id, :department)";
                $stmt = $db->prepare($query);
                $stmt->bindParam(":username", $username);
                $stmt->bindParam(":email", $email);
                $stmt->bindParam(":password", $hashed_password);
                $stmt->bindParam(":full_name", $full_name);
                $stmt->bindParam(":phone", $phone);
                $stmt->bindParam(":role", $role);
                $stmt->bindParam(":status", $status);
                $stmt->bindParam(":employee_id", $employee_id);
                $stmt->bindParam(":department", $department);
                
                if ($stmt->execute()) {
                    if ($status == 'pending') {
                        $success = "Registration submitted! Your employee ID is: $employee_id. Account will be reviewed by an administrator.";
                    } else {
                        $success = "Registration successful! Your employee ID is: $employee_id. You can now login.";
                    }
                    $_POST = array();
                } else {
                    $error = "Registration failed. Please try again.";
                }
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign Up - Construction Management</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { font-family: 'Inter', sans-serif; -webkit-font-smoothing: antialiased; -moz-osx-font-smoothing: grayscale; }
        
        body {
            background: linear-gradient(160deg, #eef2f7 0%, #e3e9f0 100%);
            min-height: 100vh;
        }
        
        .card {
            background: white;
            border-radius: 24px;
            box-shadow: 0 4px 30px rgba(0,0,0,0.05), 0 1px 8px rgba(0,0,0,0.02);
        }
        
        input, select {
            transition: all 0.25s ease;
            font-size: 14px;
        }
        
        input:focus, select:focus {
            border-color: #0f2b4a;
            box-shadow: 0 0 0 3px rgba(15, 43, 74, 0.08);
            outline: none;
        }
        
        .btn {
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            background: linear-gradient(135deg, #0f2b4a 0%, #1a3f5c 100%);
            box-shadow: 0 4px 14px rgba(15,43,74,0.2);
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(15,43,74,0.3);
        }
        
        .role-card {
            border: 2px solid transparent;
            transition: all 0.25s ease;
        }
        
        .role-card.selected {
            border-color: #0f2b4a;
            background: #f0f5fb;
        }
        
        .role-card:hover {
            border-color: #cbd5e1;
            transform: translateY(-1px);
        }
        
        .employee-id-field {
            background: #f8fafc;
            font-family: monospace;
            font-size: 14px;
            letter-spacing: 0.5px;
        }
        
        .regenerate-btn {
            transition: all 0.2s ease;
        }
        
        .regenerate-btn:hover {
            background: #eef3f9;
        }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-5">
    <div class="w-full max-w-[520px]">
        <div class="card shadow-md overflow-hidden">
            <!-- Header -->
            <div class="p-7 pb-4 text-center border-b border-gray-100">
                <i class="fas fa-hard-hat text-3xl text-[#0f2b4a] mb-3 inline-block"></i>
                <h1 class="text-2xl font-semibold text-gray-800">Create account</h1>
                <p class="text-gray-500 text-sm mt-1">Join our construction team</p>
            </div>
            
            <div class="p-7 pt-5">
                <?php if($error): ?>
                <div class="mb-5 p-3 bg-red-50 border border-red-200 rounded-xl">
                    <p class="text-red-700 text-sm"><?php echo htmlspecialchars($error); ?></p>
                </div>
                <?php endif; ?>
                
                <?php if($success): ?>
                <div class="mb-5 p-3 bg-green-50 border border-green-200 rounded-xl">
                    <p class="text-green-700 text-sm"><?php echo htmlspecialchars($success); ?></p>
                </div>
                <?php endif; ?>
                
                <form method="POST" action="" class="space-y-4" id="signupForm">
                    <div>
                        <label class="block text-gray-700 text-sm font-medium mb-2">Full name *</label>
                        <input type="text" name="full_name" value="<?php echo isset($_POST['full_name']) ? htmlspecialchars($_POST['full_name']) : ''; ?>" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-gray-800" placeholder="Enter your full name">
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 text-sm font-medium mb-2">
                            Employee ID
                            <span class="text-xs text-gray-500 ml-2">(Auto-generated)</span>
                        </label>
                        <div class="relative">
                            <input type="text" name="employee_id" id="employee_id" readonly class="employee-id-field w-full px-4 py-2.5 border border-gray-300 rounded-xl text-gray-700 bg-gray-50 cursor-not-allowed" placeholder="Select role and department">
                            <button type="button" id="regenerateIdBtn" class="regenerate-btn absolute right-2 top-1/2 transform -translate-y-1/2 px-3 py-1 text-sm text-[#0f2b4a] hover:bg-gray-100 rounded-lg transition">
                                <i class="fas fa-sync-alt mr-1"></i> Regenerate
                            </button>
                        </div>
                        <p class="text-gray-400 text-xs mt-1.5">Format: ROLE-DEPT-0000 (automatically assigned)</p>
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 text-sm font-medium mb-2">Username *</label>
                        <input type="text" name="username" value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-gray-800" placeholder="Choose a username">
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 text-sm font-medium mb-2">Email *</label>
                        <input type="email" name="email" value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-gray-800" placeholder="your@email.com">
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 text-sm font-medium mb-2">Phone number *</label>
                        <input type="tel" name="phone" value="<?php echo isset($_POST['phone']) ? htmlspecialchars($_POST['phone']) : ''; ?>" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-gray-800" placeholder="+250 788 123 456">
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 text-sm font-medium mb-2">Department *</label>
                        <select name="department" id="department" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-gray-800 bg-white">
                            <option value="">Select department</option>
                            <option value="construction" <?php echo (isset($_POST['department']) && $_POST['department'] == 'construction') ? 'selected' : ''; ?>>Construction</option>
                            <option value="electrical" <?php echo (isset($_POST['department']) && $_POST['department'] == 'electrical') ? 'selected' : ''; ?>>Electrical</option>
                            <option value="plumbing" <?php echo (isset($_POST['department']) && $_POST['department'] == 'plumbing') ? 'selected' : ''; ?>>Plumbing</option>
                            <option value="painting" <?php echo (isset($_POST['department']) && $_POST['department'] == 'painting') ? 'selected' : ''; ?>>Painting</option>
                            <option value="carpentry" <?php echo (isset($_POST['department']) && $_POST['department'] == 'carpentry') ? 'selected' : ''; ?>>Carpentry</option>
                            <option value="management" <?php echo (isset($_POST['department']) && $_POST['department'] == 'management') ? 'selected' : ''; ?>>Management</option>
                            <option value="administration" <?php echo (isset($_POST['department']) && $_POST['department'] == 'administration') ? 'selected' : ''; ?>>Administration</option>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 text-sm font-medium mb-3">I want to join as *</label>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="role-card cursor-pointer p-3 rounded-xl border border-gray-200 text-center hover:bg-gray-50 transition" data-role="worker">
                                <input type="radio" name="role" value="worker" class="hidden role-radio" <?php echo (isset($_POST['role']) && $_POST['role'] == 'worker') ? 'checked' : (!isset($_POST['role']) ? 'checked' : ''); ?>>
                                <i class="fas fa-hard-hat text-2xl text-gray-600 mb-1 inline-block"></i>
                                <p class="font-medium text-gray-800 text-sm">Worker</p>
                                <p class="text-xs text-gray-500">Field operations</p>
                            </label>
                            
                            <label class="role-card cursor-pointer p-3 rounded-xl border border-gray-200 text-center hover:bg-gray-50 transition" data-role="supervisor">
                                <input type="radio" name="role" value="supervisor" class="hidden role-radio" <?php echo (isset($_POST['role']) && $_POST['role'] == 'supervisor') ? 'checked' : ''; ?>>
                                <i class="fas fa-clipboard-list text-2xl text-gray-600 mb-1 inline-block"></i>
                                <p class="font-medium text-gray-800 text-sm">Supervisor</p>
                                <p class="text-xs text-gray-500">Team management</p>
                            </label>
                            
                            <label class="role-card cursor-pointer p-3 rounded-xl border border-gray-200 text-center hover:bg-gray-50 transition <?php echo !$is_admin ? 'opacity-60' : ''; ?>" data-role="manager">
                                <input type="radio" name="role" value="manager" class="hidden role-radio" <?php echo (isset($_POST['role']) && $_POST['role'] == 'manager') ? 'checked' : ''; ?> <?php echo !$is_admin ? 'disabled' : ''; ?>>
                                <i class="fas fa-chart-line text-2xl text-gray-600 mb-1 inline-block"></i>
                                <p class="font-medium text-gray-800 text-sm">Manager</p>
                                <p class="text-xs text-gray-500">Project oversight</p>
                                <?php if(!$is_admin): ?>
                                <p class="text-xs text-amber-600 mt-1">Admin approval</p>
                                <?php endif; ?>
                            </label>
                            
                            <?php if($is_admin): ?>
                            <label class="role-card cursor-pointer p-3 rounded-xl border border-gray-200 text-center hover:bg-gray-50 transition" data-role="admin">
                                <input type="radio" name="role" value="admin" class="hidden role-radio" <?php echo (isset($_POST['role']) && $_POST['role'] == 'admin') ? 'checked' : ''; ?>>
                                <i class="fas fa-crown text-2xl text-gray-600 mb-1 inline-block"></i>
                                <p class="font-medium text-gray-800 text-sm">Admin</p>
                                <p class="text-xs text-gray-500">Full system access</p>
                            </label>
                            <label class="role-card cursor-pointer p-3 rounded-xl border border-gray-200 text-center hover:bg-gray-50 transition" data-role="owner">
                                <input type="radio" name="role" value="owner" class="hidden role-radio">
                                <i class="fas fa-gem text-2xl text-gray-600 mb-1 inline-block"></i>
                                <p class="font-medium text-gray-800 text-sm">Owner</p>
                                <p class="text-xs text-gray-500">Business owner</p>
                            </label>
                            <label class="role-card cursor-pointer p-3 rounded-xl border border-gray-200 text-center hover:bg-gray-50 transition" data-role="ceo">
                                <input type="radio" name="role" value="ceo" class="hidden role-radio">
                                <i class="fas fa-user-tie text-2xl text-gray-600 mb-1 inline-block"></i>
                                <p class="font-medium text-gray-800 text-sm">CEO</p>
                                <p class="text-xs text-gray-500">Chief executive</p>
                            </label>
                            <label class="role-card cursor-pointer p-3 rounded-xl border border-gray-200 text-center hover:bg-gray-50 transition" data-role="vice_ceo">
                                <input type="radio" name="role" value="vice_ceo" class="hidden role-radio">
                                <i class="fas fa-user-tie text-2xl text-gray-400 mb-1 inline-block"></i>
                                <p class="font-medium text-gray-800 text-sm">Vice CEO</p>
                                <p class="text-xs text-gray-500">Deputy executive</p>
                            </label>
                            <label class="role-card cursor-pointer p-3 rounded-xl border border-gray-200 text-center hover:bg-gray-50 transition" data-role="comptable">
                                <input type="radio" name="role" value="comptable" class="hidden role-radio">
                                <i class="fas fa-calculator text-2xl text-gray-600 mb-1 inline-block"></i>
                                <p class="font-medium text-gray-800 text-sm">Comptable</p>
                                <p class="text-xs text-gray-500">Financial accounts</p>
                            </label>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 text-sm font-medium mb-2">Password *</label>
                        <input type="password" name="password" id="password" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-gray-800" placeholder="Minimum 6 characters">
                        <p class="text-gray-400 text-xs mt-1.5">Use 6+ characters with letters and numbers</p>
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 text-sm font-medium mb-2">Confirm password *</label>
                        <input type="password" name="confirm_password" id="confirm_password" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-gray-800" placeholder="Type password again">
                    </div>
                    
                    <div class="flex items-start gap-2">
                        <input type="checkbox" id="terms" required class="mt-1">
                        <label for="terms" class="text-xs text-gray-600">
                            I agree to the <a href="#" class="text-[#0f2b4a]">Terms of Service</a> and 
                            <a href="#" class="text-[#0f2b4a]">Privacy Policy</a>
                        </label>
                    </div>
                    
                    <button type="submit" class="btn w-full bg-[#0f2b4a] text-white font-medium py-2.5 rounded-xl hover:bg-[#0a1f38] cursor-pointer mt-4">
                        Create account
                    </button>
                </form>
                
                <div class="h-px bg-gray-200 my-6"></div>
                
                <div class="text-center">
                    <p class="text-gray-600 text-sm">
                        Already have an account? 
                        <a href="login.php" class="text-[#0f2b4a] hover:text-[#0a1f38] font-medium">Sign in</a>
                    </p>
                </div>
                
                <?php if(!$is_admin): ?>
                <div class="mt-5 p-3 bg-gray-50 rounded-lg">
                    <p class="text-xs text-gray-500 text-center">
                        <i class="fas fa-info-circle mr-1"></i>
                        Manager accounts require admin approval. You'll be notified when approved.
                    </p>
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="text-center mt-6">
            <p class="text-gray-400 text-xs">© 2024 Construction Management System</p>
        </div>
    </div>

    <script>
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
                // Fallback generation
                const prefixes = {
                    'admin': 'ADM',
                    'manager': 'MGR',
                    'supervisor': 'SPV',
                    'worker': 'WRK',
                    'owner': 'OWN',
                    'ceo': 'CEO',
                    'vice_ceo': 'VCE',
                    'comptable': 'CPT'
                };
                const dept_prefixes = {
                    'construction': 'CON',
                    'electrical': 'ELE',
                    'plumbing': 'PLB',
                    'painting': 'PNT',
                    'carpentry': 'CRP',
                    'management': 'MGT',
                    'administration': 'ADM'
                };
                const rolePrefix = prefixes[role] || 'WRK';
                const deptPrefix = dept_prefixes[department] || 'GEN';
                const randomNum = Math.floor(Math.random() * 9000) + 1000;
                return `${rolePrefix}-${deptPrefix}-${randomNum}`;
            }
        }
        
        // Update employee ID when role or department changes
        async function updateEmployeeId() {
            const selectedRole = document.querySelector('input[name="role"]:checked');
            const department = document.getElementById('department').value;
            const employeeIdInput = document.getElementById('employee_id');
            
            if (selectedRole && department) {
                const role = selectedRole.value;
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
        
        // Role card selection
        const roleCards = document.querySelectorAll('.role-card');
        
        roleCards.forEach((card) => {
            const radio = card.querySelector('.role-radio');
            if (radio && !radio.disabled) {
                card.addEventListener('click', () => {
                    radio.checked = true;
                    roleCards.forEach(c => c.classList.remove('selected'));
                    card.classList.add('selected');
                    updateEmployeeId();
                });
            }
        });
        
        // Department change event
        const departmentSelect = document.getElementById('department');
        if (departmentSelect) {
            departmentSelect.addEventListener('change', updateEmployeeId);
        }
        
        // Regenerate button
        const regenerateBtn = document.getElementById('regenerateIdBtn');
        if (regenerateBtn) {
            regenerateBtn.addEventListener('click', async () => {
                const selectedRole = document.querySelector('input[name="role"]:checked');
                const department = document.getElementById('department').value;
                
                if (selectedRole && department) {
                    const role = selectedRole.value;
                    const employeeIdInput = document.getElementById('employee_id');
                    const newId = await generateEmployeeId(role, department);
                    if (newId) {
                        employeeIdInput.value = newId;
                        const originalText = regenerateBtn.innerHTML;
                        regenerateBtn.innerHTML = '<i class="fas fa-check mr-1"></i> Updated!';
                        setTimeout(() => {
                            regenerateBtn.innerHTML = originalText;
                        }, 2000);
                    }
                }
            });
        }
        
        // Password validation
        const password = document.getElementById('password');
        const confirm = document.getElementById('confirm_password');
        
        function validatePassword() {
            if (confirm.value.length > 0) {
                if (password.value !== confirm.value) {
                    confirm.style.borderColor = '#ef4444';
                    return false;
                } else {
                    confirm.style.borderColor = '#10b981';
                    return true;
                }
            } else {
                confirm.style.borderColor = '#d1d5db';
                return true;
            }
        }
        
        if (confirm) {
            confirm.addEventListener('input', validatePassword);
            password.addEventListener('input', validatePassword);
        }
        
        // Form validation
        const form = document.getElementById('signupForm');
        if (form) {
            form.addEventListener('submit', function(e) {
                if (password.value !== confirm.value) {
                    e.preventDefault();
                    alert('Passwords do not match!');
                    return false;
                }
                
                const terms = document.getElementById('terms');
                if (!terms.checked) {
                    e.preventDefault();
                    alert('Please agree to the Terms of Service and Privacy Policy');
                    return false;
                }
                
                const employeeId = document.getElementById('employee_id').value;
                if (!employeeId) {
                    e.preventDefault();
                    alert('Please select role and department to generate Employee ID');
                    return false;
                }
                
                return true;
            });
        }
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', () => {
            const defaultRole = document.querySelector('input[name="role"]:checked');
            const department = document.getElementById('department').value;
            if (defaultRole && department) {
                updateEmployeeId();
            }
        });
    </script>
</body>
</html>