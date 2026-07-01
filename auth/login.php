<?php
// Start session only if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../config/db.php';

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    $role = $_SESSION['role'];
    $boss_roles = ['owner', 'ceo', 'vice_ceo', 'comptable'];
    if ($role == 'admin' || in_array($role, $boss_roles)) {
        header("Location: ../modules/admin/dashboard.php");
    } elseif ($role == 'manager') {
        header("Location: ../modules/manager/dashboard.php");
    } elseif ($role == 'supervisor') {
        header("Location: ../modules/supervisor/dashboard.php");
    } elseif ($role == 'worker') {
        header("Location: ../modules/worker/dashboard.php");
    }
    exit();
}

$database = new Database();
$db = $database->getConnection();

$error = '';
$success = '';
$step = isset($_SESSION['reset_step']) ? $_SESSION['reset_step'] : 1;
$reset_data = $_SESSION['reset_data'] ?? [];

// Generate random verification code
function generateVerificationCode() {
    return sprintf("%06d", mt_rand(1, 999999));
}

// Handle forgot password steps
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    
    if ($_POST['action'] == 'verify_username') {
        $username = trim($_POST['username']);
        if (empty($username)) {
            $error = "Please enter your username.";
        } else {
            $query = "SELECT id, email, full_name, employee_id FROM users WHERE username = :username AND status = 'active'";
            $stmt = $db->prepare($query);
            $stmt->bindParam(":username", $username);
            $stmt->execute();
            
            if ($stmt->rowCount() > 0) {
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                $_SESSION['reset_data'] = [
                    'user_id' => $user['id'],
                    'email' => $user['email'],
                    'username' => $username,
                    'full_name' => $user['full_name'],
                    'employee_id' => $user['employee_id']
                ];
                $_SESSION['reset_step'] = 2;
                $step = 2;
                $success = "Username verified! Please enter your email.";
            } else {
                $error = "Username not found.";
            }
        }
    }
    elseif ($_POST['action'] == 'verify_email') {
        $email = trim($_POST['email']);
        if (empty($email)) {
            $error = "Please enter your email address.";
        } elseif ($email != $_SESSION['reset_data']['email']) {
            $error = "Email does not match.";
        } else {
            $_SESSION['reset_step'] = 3;
            $step = 3;
            $success = "Email verified! Enter your Employee ID.";
        }
    }
    elseif ($_POST['action'] == 'verify_employee_id') {
        $employee_id = trim($_POST['employee_id']);
        if (empty($employee_id)) {
            $error = "Please enter your Employee ID.";
        } elseif ($employee_id != $_SESSION['reset_data']['employee_id']) {
            $error = "Employee ID does not match.";
        } else {
            $code = generateVerificationCode();
            $_SESSION['reset_data']['verification_code'] = $code;
            $_SESSION['reset_data']['code_expiry'] = time() + 600;
            $_SESSION['reset_step'] = 4;
            $step = 4;
            $_SESSION['last_code'] = $code;
            $success = "Verification code sent!<br><small class='text-xs'>Demo code: <strong>" . $code . "</strong></small>";
        }
    }
    elseif ($_POST['action'] == 'verify_code') {
        $entered_code = trim($_POST['verification_code']);
        if (empty($entered_code)) {
            $error = "Please enter the verification code.";
        } elseif (!isset($_SESSION['reset_data']['code_expiry']) || time() > $_SESSION['reset_data']['code_expiry']) {
            $error = "Code expired. Request a new one.";
            $_SESSION['reset_step'] = 3;
            $step = 3;
        } elseif ($entered_code != $_SESSION['reset_data']['verification_code']) {
            $error = "Invalid code.";
        } else {
            $_SESSION['reset_step'] = 5;
            $step = 5;
            $success = "Code verified! Reset your password.";
        }
    }
    elseif ($_POST['action'] == 'reset_password') {
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        if (strlen($new_password) < 6) {
            $error = "Password must be at least 6 characters.";
        } elseif ($new_password !== $confirm_password) {
            $error = "Passwords do not match.";
        } else {
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $update_query = "UPDATE users SET password = :password WHERE id = :id";
            $update_stmt = $db->prepare($update_query);
            $update_stmt->bindParam(":password", $hashed_password);
            $update_stmt->bindParam(":id", $_SESSION['reset_data']['user_id']);
            
            if ($update_stmt->execute()) {
                unset($_SESSION['reset_step']);
                unset($_SESSION['reset_data']);
                unset($_SESSION['last_code']);
                $success = "Password reset successfully! Redirecting...";
                echo "<script>setTimeout(() => { window.location.href = 'login.php'; }, 2000);</script>";
            } else {
                $error = "Failed to reset password.";
            }
        }
    }
    elseif ($_POST['action'] == 'resend_code') {
        $code = generateVerificationCode();
        $_SESSION['reset_data']['verification_code'] = $code;
        $_SESSION['reset_data']['code_expiry'] = time() + 600;
        $_SESSION['last_code'] = $code;
        $success = "New code sent!<br><small class='text-xs'>Demo code: <strong>" . $code . "</strong></small>";
    }
}

// Handle Back to Login - Direct redirect without any validation
if (isset($_GET['back']) && $_GET['back'] == 'login') {
    unset($_SESSION['reset_step']);
    unset($_SESSION['reset_data']);
    unset($_SESSION['last_code']);
    header("Location: ../public/home.php");
    exit();
}

// Regular login
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'login') {
    $login_input = trim($_POST['login_input']);
    $password = $_POST['password'];
    
    if (empty($login_input) || empty($password)) {
        $error = "Please fill in all fields!";
    } else {
        $query = "SELECT * FROM users WHERE (username = :login_input OR email = :login_input OR employee_id = :login_input) AND status = 'active'";
        $stmt = $db->prepare($query);
        $stmt->bindParam(":login_input", $login_input);
        $stmt->execute();
        
        if ($stmt->rowCount() > 0) {
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (password_verify($password, $user['password'])) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['employee_id'] = $user['employee_id'];
                $_SESSION['department'] = $user['department'];
                
                $update_query = "UPDATE users SET last_login = NOW() WHERE id = :id";
                $update_stmt = $db->prepare($update_query);
                $update_stmt->bindParam(":id", $user['id']);
                $update_stmt->execute();
                
                switch($user['role']) {
                    case 'admin': case 'owner': case 'ceo': case 'vice_ceo': case 'comptable':
                        header("Location: ../modules/admin/dashboard.php"); break;
                    case 'manager': header("Location: ../modules/manager/dashboard.php"); break;
                    case 'supervisor': header("Location: ../modules/supervisor/dashboard.php"); break;
                    case 'worker': header("Location: ../modules/worker/dashboard.php"); break;
                }
                exit();
            } else {
                $error = "Invalid password!";
            }
        } else {
            $error = "User not found!";
        }
    }
}

$show_forgot = isset($_GET['forgot']) ? true : false;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Construction Management</title>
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
        
        .step-circle {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            font-weight: 700;
        }
        
        .step-active {
            background: linear-gradient(135deg, #0f2b4a, #1a3f5c);
            color: white;
            box-shadow: 0 2px 8px rgba(15,43,74,0.2);
        }
        
        .step-completed {
            background: linear-gradient(135deg, #059669, #10b981);
            color: white;
            box-shadow: 0 2px 8px rgba(5,150,105,0.2);
        }
        
        .step-pending {
            background: #eef0f2;
            color: #94a3b8;
        }
        
        .step-line {
            width: 50px;
            height: 2px;
            background: #e2e8f0;
        }
        
        .back-link {
            display: block;
            text-align: center;
            color: #6b7280;
            font-size: 14px;
            padding: 8px;
            margin-top: 8px;
            text-decoration: none;
            transition: all 0.2s ease;
        }
        
        .back-link:hover {
            color: #0f2b4a;
        }
        
        @media (max-width: 640px) {
            .step-line { width: 25px; }
            .step-circle { width: 30px; height: 30px; font-size: 11px; }
        }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-5">
    <div class="w-full max-w-[480px]">
        <div class="card shadow-md overflow-hidden">
            <!-- Header -->
            <div class="p-7 pb-4 text-center border-b border-gray-100">
                <i class="fas fa-hard-hat text-3xl text-[#0f2b4a] mb-3 inline-block"></i>
                <h1 class="text-2xl font-semibold text-gray-800">
                    <?php if($step > 1 && $step <= 5): ?>
                        Reset Password
                    <?php elseif($show_forgot): ?>
                        Forgot Password
                    <?php else: ?>
                        Welcome back
                    <?php endif; ?>
                </h1>
                <p class="text-gray-500 text-sm mt-1">
                    <?php 
                    if($step == 2) echo "Step 1 of 4: Verify Email";
                    elseif($step == 3) echo "Step 2 of 4: Verify Employee ID";
                    elseif($step == 4) echo "Step 3 of 4: Enter Code";
                    elseif($step == 5) echo "Step 4 of 4: New Password";
                    elseif($show_forgot) echo "Enter your username to start";
                    else echo "Sign in to your account";
                    ?>
                </p>
            </div>
            
            <div class="p-7 pt-5">
                <?php if($error): ?>
                <div class="mb-5 p-3 bg-red-50 border border-red-200 rounded-xl">
                    <p class="text-red-700 text-sm"><?php echo htmlspecialchars($error); ?></p>
                </div>
                <?php endif; ?>
                
                <?php if($success): ?>
                <div class="mb-5 p-3 bg-green-50 border border-green-200 rounded-xl">
                    <p class="text-green-700 text-sm"><?php echo $success; ?></p>
                </div>
                <?php endif; ?>

                <!-- Step Indicators -->
                <?php if($step > 1 && $step <= 5): ?>
                <div class="flex items-center justify-center mb-6">
                    <div class="step-circle <?php echo $step >= 2 ? 'step-completed' : 'step-pending'; ?>">✓</div>
                    <div class="step-line"></div>
                    <div class="step-circle <?php echo $step >= 3 ? ($step == 3 ? 'step-active' : 'step-completed') : 'step-pending'; ?>">2</div>
                    <div class="step-line"></div>
                    <div class="step-circle <?php echo $step >= 4 ? ($step == 4 ? 'step-active' : 'step-completed') : 'step-pending'; ?>">3</div>
                    <div class="step-line"></div>
                    <div class="step-circle <?php echo $step >= 5 ? ($step == 5 ? 'step-active' : 'step-completed') : 'step-pending'; ?>">4</div>
                </div>
                <?php endif; ?>
                
                <!-- Step 2: Verify Email -->
                <?php if($step == 2): ?>
                <form method="POST">
                    <input type="hidden" name="action" value="verify_email">
                    <div class="mb-4 p-3 bg-blue-50 rounded-lg">
                        <p class="text-sm text-gray-600">Verifying: <strong><?php echo htmlspecialchars($_SESSION['reset_data']['username']); ?></strong></p>
                    </div>
                    <input type="email" name="email" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl" placeholder="Enter your email">
                    <button type="submit" class="btn w-full bg-[#0f2b4a] text-white font-medium py-2.5 rounded-xl hover:bg-[#0a1f38] mt-4">Verify Email</button>
                    <a href="?back=login" class="back-link">← Back</a>
                </form>
                
                <!-- Step 3: Verify Employee ID -->
                <?php elseif($step == 3): ?>
                <form method="POST">
                    <input type="hidden" name="action" value="verify_employee_id">
                    <div class="mb-4 p-3 bg-blue-50 rounded-lg">
                        <p class="text-sm text-gray-600">Verifying: <strong><?php echo htmlspecialchars($_SESSION['reset_data']['full_name']); ?></strong></p>
                    </div>
                    <input type="text" name="employee_id" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl font-mono" placeholder="Employee ID (e.g., ADM-001)">
                    <button type="submit" class="btn w-full bg-[#0f2b4a] text-white font-medium py-2.5 rounded-xl hover:bg-[#0a1f38] mt-4">Verify ID</button>
                    <a href="?back=login" class="back-link">← Back</a>
                </form>
                
                <!-- Step 4: Verify Code -->
                <?php elseif($step == 4): ?>
                <form method="POST">
                    <input type="hidden" name="action" value="verify_code">
                    <div class="mb-4 p-3 bg-blue-50 rounded-lg">
                        <p class="text-sm text-gray-600">Code sent to: <strong><?php echo htmlspecialchars($_SESSION['reset_data']['email']); ?></strong></p>
                    </div>
                    <input type="text" name="verification_code" required maxlength="6" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-center text-2xl tracking-widest font-mono" placeholder="000000">
                    <button type="submit" class="btn w-full bg-[#0f2b4a] text-white font-medium py-2.5 rounded-xl hover:bg-[#0a1f38] mt-4">Verify Code</button>
                    <div class="flex gap-3 mt-3">
                        <button type="submit" name="action" value="resend_code" class="flex-1 text-[#0f2b4a] text-sm py-2 border border-gray-300 rounded-lg">Resend</button>
                        <a href="?back=login" class="flex-1 text-gray-500 text-sm py-2 border border-gray-300 rounded-lg text-center hover:bg-gray-50">Back</a>
                    </div>
                </form>
                
                <!-- Step 5: Reset Password -->
                <?php elseif($step == 5): ?>
                <form method="POST">
                    <input type="hidden" name="action" value="reset_password">
                    <div class="mb-4 p-3 bg-blue-50 rounded-lg">
                        <p class="text-sm text-gray-600">Resetting for: <strong><?php echo htmlspecialchars($_SESSION['reset_data']['full_name']); ?></strong></p>
                    </div>
                    <input type="password" name="new_password" id="new_pass" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl" placeholder="New password (min 6 chars)">
                    <input type="password" name="confirm_password" id="confirm_pass" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl mt-3" placeholder="Confirm password">
                    <button type="submit" class="btn w-full bg-[#0f2b4a] text-white font-medium py-2.5 rounded-xl hover:bg-[#0a1f38] mt-4">Reset Password</button>
                    <a href="?back=login" class="back-link">← Back</a>
                </form>
                
                <!-- Forgot Password Step 1 -->
                <?php elseif($show_forgot): ?>
                <form method="POST">
                    <input type="hidden" name="action" value="verify_username">
                    <input type="text" name="username" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl" placeholder="Enter your username" autofocus>
                    <button type="submit" class="btn w-full bg-[#0f2b4a] text-white font-medium py-2.5 rounded-xl hover:bg-[#0a1f38] mt-4">Continue</button>
                    <a href="?back=login" class="back-link">← Back to Login</a>
                </form>
                
                <!-- Login Form -->
                <?php else: ?>
                <form method="POST">
                    <input type="hidden" name="action" value="login">
                    <input type="text" name="login_input" id="login_input" required autofocus class="w-full px-4 py-2.5 border border-gray-300 rounded-xl" placeholder="Username / Email / Employee ID">
                    <input type="password" name="password" id="password" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl mt-4" placeholder="Password">
                    <div class="flex items-center justify-between text-sm mt-3">
                        <label class="flex items-center cursor-pointer">
                            <input type="checkbox" id="remember" class="rounded border-gray-300">
                            <span class="ml-2 text-gray-600">Remember me</span>
                        </label>
                        <a href="?forgot=true" class="text-[#0f2b4a] hover:text-[#0a1f38]">Forgot password?</a>
                    </div>
                    <button type="submit" class="btn w-full bg-[#0f2b4a] text-white font-medium py-2.5 rounded-xl hover:bg-[#0a1f38] mt-4">Sign in</button>
                    <a href="../public/home.php" class="back-link">← Back to Home</a>
                </form>
                
                <div class="h-px bg-gray-200 my-6"></div>
                
                <div class="text-center">
                    <p class="text-gray-600 text-sm">Don't have an account? <a href="signup.php" class="text-[#0f2b4a] font-medium">Create an account</a></p>
                </div>
                
                <?php endif; ?>
            </div>
        </div>
        
        <div class="text-center mt-6">
            <p class="text-gray-400 text-xs">© 2024 Construction Management System</p>
        </div>
    </div>

    <script>
        // Password confirmation check
        const newPass = document.getElementById('new_pass');
        const confirmPass = document.getElementById('confirm_pass');
        if (confirmPass && newPass) {
            function checkMatch() {
                if (confirmPass.value && newPass.value !== confirmPass.value) {
                    confirmPass.style.borderColor = '#ef4444';
                } else {
                    confirmPass.style.borderColor = '#d1d5db';
                }
            }
            newPass.addEventListener('input', checkMatch);
            confirmPass.addEventListener('input', checkMatch);
        }
        
        // Remember me
        const remember = document.getElementById('remember');
        const loginInput = document.getElementById('login_input');
        if (remember && loginInput) {
            if (localStorage.getItem('rememberMe') === 'true') {
                remember.checked = true;
                loginInput.value = localStorage.getItem('savedLogin') || '';
                const savedPwd = localStorage.getItem('savedPassword');
                if (savedPwd && document.getElementById('password')) {
                    document.getElementById('password').value = savedPwd;
                }
            }
            document.querySelector('form')?.addEventListener('submit', function() {
                if (remember.checked) {
                    localStorage.setItem('rememberMe', 'true');
                    localStorage.setItem('savedLogin', loginInput.value);
                    const pwd = document.getElementById('password');
                    if (pwd) localStorage.setItem('savedPassword', pwd.value);
                } else {
                    localStorage.removeItem('rememberMe');
                    localStorage.removeItem('savedLogin');
                    localStorage.removeItem('savedPassword');
                }
            });
        }
    </script>
</body>
</html>