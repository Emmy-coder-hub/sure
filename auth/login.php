<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../config/db.php';
require_once '../config/mailer.php';

$admin_roles = ['admin', 'owner', 'ceo', 'vice_ceo', 'comptable'];

if (isset($_SESSION['user_id'])) {
    $role = $_SESSION['role'];
    if ($role == 'admin' || in_array($role, $admin_roles)) {
        header("Location: ../modules/admin/dashboard.php");
    } elseif ($role == 'manager') {
        header("Location: ../modules/manager/index.php");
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

$show_forgot = isset($_GET['forgot']) ? true : false;
$show_2fa = isset($_GET['2fa']) ? true : false;

function generateVerificationCode() {
    return sprintf("%06d", mt_rand(1, 999999));
}

// Handle back to login - clear everything
if (isset($_GET['back']) && $_GET['back'] == 'login') {
    unset($_SESSION['reset_step']);
    unset($_SESSION['reset_data']);
    unset($_SESSION['2fa_data']);
    header("Location: login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {

    // ── Regular Login ──
    if ($_POST['action'] == 'login') {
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

                    // ── Admin 2FA Required ──
                    if (in_array($user['role'], $admin_roles)) {
                        $code = generateVerificationCode();

                        $_SESSION['2fa_data'] = [
                            'user_id'       => $user['id'],
                            'username'      => $user['username'],
                            'full_name'     => $user['full_name'],
                            'role'          => $user['role'],
                            'employee_id'   => $user['employee_id'],
                            'department'    => $user['department'],
                            'email'         => $user['email'],
                            'verification_code' => $code,
                            'code_expiry'   => time() + 600,
                            'attempts'      => 0,
                        ];

                        $mailer = new Mailer();
                        if ($mailer->send2FACode($user['email'], $user['full_name'], $code)) {
                            $success = "<i class='fas fa-check-circle mr-1'></i> Verification code sent to your email: <strong>" . htmlspecialchars($user['email']) . "</strong>. Please check your inbox and enter the code below.";
                        } else {
                            $error = "Failed to send verification code. Please try again.";
                        }
                        $show_2fa = true;

                    } else {
                        // ── Normal login (non-admin) ──
                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['username'] = $user['username'];
                        $_SESSION['full_name'] = $user['full_name'];
                        $_SESSION['role'] = $user['role'];
                        $_SESSION['employee_id'] = $user['employee_id'];
                        $_SESSION['department'] = $user['department'];

                        $update = $db->prepare("UPDATE users SET last_login = NOW() WHERE id = :id");
                        $update->bindParam(":id", $user['id']);
                        $update->execute();

                        switch($user['role']) {
                            case 'manager': header("Location: ../modules/manager/index.php"); break;
                            case 'supervisor': header("Location: ../modules/supervisor/dashboard.php"); break;
                            case 'worker': header("Location: ../modules/worker/dashboard.php"); break;
                        }
                        exit();
                    }
                } else {
                    $error = "Invalid password!";
                }
            } else {
                $error = "User not found!";
            }
        }
    }

    // ── 2FA: Verify Code ──
    elseif ($_POST['action'] == 'verify_2fa') {
        if (!isset($_SESSION['2fa_data'])) {
            header("Location: login.php");
            exit();
        }

        $entered = trim($_POST['verification_code']);
        $twoFa = $_SESSION['2fa_data'];

        if (empty($entered)) {
            $error = "Please enter the verification code.";
        } elseif (time() > $twoFa['code_expiry']) {
            $error = "Code expired. Request a new one.";
            unset($_SESSION['2fa_data']);
            header("Location: login.php");
            exit();
        } elseif ($twoFa['attempts'] >= 5) {
            $error = "Too many failed attempts. Please login again.";
            unset($_SESSION['2fa_data']);
            header("Location: login.php");
            exit();
        } elseif ($entered !== $twoFa['verification_code']) {
            $_SESSION['2fa_data']['attempts']++;
            $remaining = 5 - $_SESSION['2fa_data']['attempts'];
            $error = "Invalid verification code. {$remaining} attempts remaining.";
        } else {
            // Code correct — complete login
            $_SESSION['user_id'] = $twoFa['user_id'];
            $_SESSION['username'] = $twoFa['username'];
            $_SESSION['full_name'] = $twoFa['full_name'];
            $_SESSION['role'] = $twoFa['role'];
            $_SESSION['employee_id'] = $twoFa['employee_id'];
            $_SESSION['department'] = $twoFa['department'];

            $update = $db->prepare("UPDATE users SET last_login = NOW() WHERE id = :id");
            $update->bindParam(":id", $twoFa['user_id']);
            $update->execute();

            unset($_SESSION['2fa_data']);

            header("Location: ../modules/admin/dashboard.php");
            exit();
        }

        $show_2fa = true;
    }

    // ── 2FA: Resend Code ──
    elseif ($_POST['action'] == 'resend_2fa') {
        if (!isset($_SESSION['2fa_data'])) {
            header("Location: login.php");
            exit();
        }

        $code = generateVerificationCode();
        $_SESSION['2fa_data']['verification_code'] = $code;
        $_SESSION['2fa_data']['code_expiry'] = time() + 600;
        $_SESSION['2fa_data']['attempts'] = 0;

        $mailer = new Mailer();
        $email = $_SESSION['2fa_data']['email'];
        $name  = $_SESSION['2fa_data']['full_name'];

        if ($mailer->send2FACode($email, $name, $code)) {
            $success = "<i class='fas fa-check-circle mr-1'></i> New verification code sent to your email: <strong>" . htmlspecialchars($email) . "</strong>. Please check your inbox.";
        } else {
            $error = "Failed to send verification code. Please try again.";
        }
        $show_2fa = true;
    }

    // ── 2FA: Cancel ──
    elseif ($_POST['action'] == 'cancel_2fa') {
        unset($_SESSION['2fa_data']);
        header("Location: login.php");
        exit();
    }

    // ── Forgot Password: Send Code ──
    elseif ($_POST['action'] == 'forgot_password') {
        $email = trim($_POST['email']);
        if (empty($email)) {
            $error = "Please enter your email address.";
        } else {
            $query = "SELECT id, email, full_name, employee_id FROM users WHERE email = :email AND status = 'active'";
            $stmt = $db->prepare($query);
            $stmt->bindParam(":email", $email);
            $stmt->execute();

            if ($stmt->rowCount() > 0) {
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                $code = generateVerificationCode();

                $_SESSION['reset_data'] = [
                    'user_id' => $user['id'],
                    'email' => $user['email'],
                    'full_name' => $user['full_name'],
                    'employee_id' => $user['employee_id'],
                    'verification_code' => $code,
                    'code_expiry' => time() + 600
                ];
                $_SESSION['reset_step'] = 2;

                $mailer = new Mailer();
                if ($mailer->sendVerificationCode($user['email'], $user['full_name'], $code)) {
                    $success = "<i class='fas fa-check-circle mr-1'></i> Verification code sent to your email: <strong>" . htmlspecialchars($user['email']) . "</strong>. Please check your inbox and enter the code below.";
                } else {
                    $error = "Failed to send verification code. Please try again.";
                }
            } else {
                $error = "No active account found with that email address.";
            }
        }
    }

    // ── Forgot Password: Verify Code ──
    elseif ($_POST['action'] == 'verify_code') {
        $entered_code = trim($_POST['verification_code']);
        if (empty($entered_code)) {
            $error = "Please enter the verification code.";
        } elseif (!isset($_SESSION['reset_data']['code_expiry']) || time() > $_SESSION['reset_data']['code_expiry']) {
            $error = "Code expired. Request a new one.";
            $_SESSION['reset_step'] = 1;
        } elseif ($entered_code != $_SESSION['reset_data']['verification_code']) {
            $error = "Invalid verification code.";
        } else {
            $_SESSION['reset_step'] = 3;
            $success = "Code verified! Set your new password.";
        }
    }

    // ── Forgot Password: Resend Code ──
    elseif ($_POST['action'] == 'resend_code') {
        $code = generateVerificationCode();
        $_SESSION['reset_data']['verification_code'] = $code;
        $_SESSION['reset_data']['code_expiry'] = time() + 600;

        $mailer = new Mailer();
        $email = $_SESSION['reset_data']['email'];
        $name = $_SESSION['reset_data']['full_name'];
        if ($mailer->sendVerificationCode($email, $name, $code)) {
            $success = "<i class='fas fa-check-circle mr-1'></i> New verification code sent to your email: <strong>" . htmlspecialchars($email) . "</strong>. Please check your inbox.";
        } else {
            $error = "Failed to send verification code. Please try again.";
        }
    }

    // ── Forgot Password: Reset Password ──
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
                $success = "Password reset successfully! Redirecting to login...";
                echo "<script>setTimeout(() => { window.location.href = 'login.php'; }, 2000);</script>";
            } else {
                $error = "Failed to reset password. Please try again.";
            }
        }
    }
}

$step = isset($_SESSION['reset_step']) ? $_SESSION['reset_step'] : 1;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sure Engineering Group LTD - Login</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { font-family: 'Inter', sans-serif; -webkit-font-smoothing: antialiased; -moz-osx-font-smoothing: grayscale; }
        body { background: linear-gradient(160deg, #eef2f7 0%, #e3e9f0 100%); min-height: 100vh; }
        .card { background: white; border-radius: 24px; box-shadow: 0 4px 30px rgba(0,0,0,0.05), 0 1px 8px rgba(0,0,0,0.02); }
        input, select { transition: all 0.25s ease; font-size: 14px; }
        input:focus, select:focus { border-color: #0f2b4a; box-shadow: 0 0 0 3px rgba(15, 43, 74, 0.08); outline: none; }
        .btn { transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1); background: linear-gradient(135deg, #0f2b4a 0%, #1a3f5c 100%); box-shadow: 0 4px 14px rgba(15,43,74,0.2); }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(15,43,74,0.3); }
        .back-link { display: block; text-align: center; color: #6b7280; font-size: 14px; padding: 8px; margin-top: 8px; text-decoration: none; transition: all 0.2s ease; }
        .back-link:hover { color: #0f2b4a; }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-5">
    <div class="w-full max-w-[480px]">
        <div class="card shadow-md overflow-hidden">
            <div class="p-7 pb-4 text-center border-b border-gray-100">
                <i class="fas fa-hard-hat text-3xl text-[#0f2b4a] mb-3 inline-block"></i>

                <?php if($show_2fa): ?>
                    <h1 class="text-2xl font-semibold text-gray-800">Verify Your Identity</h1>
                    <p class="text-gray-500 text-sm mt-1">Enter the 6-digit code sent to your email</p>

                <?php elseif($show_forgot && $step >= 2): ?>
                    <h1 class="text-2xl font-semibold text-gray-800">Reset Password</h1>
                    <p class="text-gray-500 text-sm mt-1">
                        <?php echo $step == 2 ? "Step 1 of 2: Enter Verification Code" : "Step 2 of 2: Set New Password"; ?>
                    </p>

                <?php elseif($show_forgot): ?>
                    <h1 class="text-2xl font-semibold text-gray-800">Forgot Password</h1>
                    <p class="text-gray-500 text-sm mt-1">Enter your email to receive a verification code</p>

                <?php else: ?>
                    <h1 class="text-2xl font-semibold text-gray-800">Welcome back</h1>
                    <p class="text-gray-500 text-sm mt-1">Sign in to your account</p>
                <?php endif; ?>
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

                <?php if($show_2fa && isset($_SESSION['2fa_data'])): ?>
                <!-- ═══════ 2FA VERIFICATION ═══════ -->
                <div class="mb-5 text-center">
                    <div class="w-16 h-16 bg-blue-50 rounded-full flex items-center justify-center mx-auto mb-3">
                        <i class="fas fa-shield-alt text-2xl text-[#0f2b4a]"></i>
                    </div>
                    <p class="text-sm text-gray-600">
                        We sent a 6-digit verification code to<br>
                        <strong class="text-gray-800"><?php echo htmlspecialchars($_SESSION['2fa_data']['email']); ?></strong>
                    </p>
                </div>

                <form method="POST" id="twoFaForm">
                    <input type="hidden" name="action" value="verify_2fa">
                    <input type="text" name="verification_code" required maxlength="6"
                           class="w-full px-4 py-3 border border-gray-300 rounded-xl text-center text-2xl tracking-widest font-mono"
                           placeholder="000000" autofocus autocomplete="one-time-code">
                    <button type="submit" class="btn w-full bg-[#0f2b4a] text-white font-medium py-2.5 rounded-xl hover:bg-[#0a1f38] mt-4">
                        <i class="fas fa-check-circle mr-2"></i>Verify & Login
                    </button>
                    <div class="flex gap-3 mt-3">
                        <button type="submit" name="action" value="resend_2fa" onclick="document.getElementById('twoFaForm').querySelector('[name=action]').value='resend_2fa';document.getElementById('twoFaForm').querySelector('[name=verification_code]').removeAttribute('required')" class="flex-1 text-[#0f2b4a] text-sm py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                            <i class="fas fa-redo mr-1"></i>Resend Code
                        </button>
                        <button type="submit" name="action" value="cancel_2fa" onclick="document.getElementById('twoFaForm').querySelector('[name=action]').value='cancel_2fa';document.getElementById('twoFaForm').querySelector('[name=verification_code]').removeAttribute('required')" class="flex-1 text-gray-500 text-sm py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                            Cancel
                        </button>
                    </div>
                </form>

                <?php elseif($show_forgot && $step == 2): ?>
                <!-- ═══════ FORGOT PASSWORD: VERIFY CODE ═══════ -->
                <form method="POST" id="forgotCodeForm">
                    <input type="hidden" name="action" value="verify_code">
                    <div class="mb-4 p-3 bg-blue-50 rounded-lg">
                        <p class="text-sm text-gray-600">Code sent to: <strong><?php echo htmlspecialchars($_SESSION['reset_data']['email']); ?></strong></p>
                    </div>
                    <input type="text" name="verification_code" required maxlength="6" class="w-full px-4 py-3 border border-gray-300 rounded-xl text-center text-2xl tracking-widest font-mono" placeholder="000000" autofocus>
                    <button type="submit" class="btn w-full bg-[#0f2b4a] text-white font-medium py-2.5 rounded-xl hover:bg-[#0a1f38] mt-4">Verify Code</button>
                    <div class="flex gap-3 mt-3">
                        <button type="submit" name="action" value="resend_code" onclick="document.getElementById('forgotCodeForm').querySelector('[name=action]').value='resend_code';document.getElementById('forgotCodeForm').querySelector('[name=verification_code]').removeAttribute('required')" class="flex-1 text-[#0f2b4a] text-sm py-2 border border-gray-300 rounded-lg hover:bg-gray-50">Resend Code</button>
                        <a href="?back=login" class="flex-1 text-gray-500 text-sm py-2 border border-gray-300 rounded-lg text-center hover:bg-gray-50">Back to Login</a>
                    </div>
                </form>

                <?php elseif($show_forgot && $step == 3): ?>
                <!-- ═══════ FORGOT PASSWORD: NEW PASSWORD ═══════ -->
                <form method="POST" id="resetForm">
                    <input type="hidden" name="action" value="reset_password">
                    <div class="mb-4 p-3 bg-blue-50 rounded-lg">
                        <p class="text-sm text-gray-600">Setting new password for: <strong><?php echo htmlspecialchars($_SESSION['reset_data']['full_name']); ?></strong></p>
                    </div>
                    <div class="relative mb-3">
                        <input type="password" name="new_password" id="new_pass" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl pr-10" placeholder="New password (min 6 chars)">
                        <button type="button" onclick="togglePass('new_pass', this)" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"><i class="fas fa-eye"></i></button>
                    </div>
                    <div class="relative mb-2">
                        <input type="password" name="confirm_password" id="confirm_pass" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl pr-10" placeholder="Confirm password">
                        <button type="button" onclick="togglePass('confirm_pass', this)" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"><i class="fas fa-eye"></i></button>
                    </div>
                    <p id="passMatch" class="text-xs mb-3 h-4"></p>
                    <button type="submit" class="btn w-full bg-[#0f2b4a] text-white font-medium py-2.5 rounded-xl hover:bg-[#0a1f38]">Reset Password</button>
                    <a href="?back=login" class="back-link">Back to Login</a>
                </form>

                <?php elseif($show_forgot): ?>
                <!-- ═══════ FORGOT PASSWORD: ENTER EMAIL ═══════ -->
                <form method="POST">
                    <input type="hidden" name="action" value="forgot_password">
                    <div class="mb-4 text-center">
                        <div class="w-14 h-14 bg-blue-50 rounded-full flex items-center justify-center mx-auto mb-3">
                            <i class="fas fa-envelope text-xl text-[#0f2b4a]"></i>
                        </div>
                        <p class="text-sm text-gray-500">Enter the email address associated with your account and we'll send you a verification code.</p>
                    </div>
                    <input type="email" name="email" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl" placeholder="Enter your email address" autofocus>
                    <button type="submit" class="btn w-full bg-[#0f2b4a] text-white font-medium py-2.5 rounded-xl hover:bg-[#0a1f38] mt-4">
                        <i class="fas fa-paper-plane mr-2"></i>Send Verification Code
                    </button>
                    <a href="login.php" class="back-link">Back to Login</a>
                </form>

                <?php else: ?>
                <!-- ═══════ LOGIN FORM ═══════ -->
                <form method="POST">
                    <input type="hidden" name="action" value="login">
                    <input type="text" name="login_input" id="login_input" required autofocus class="w-full px-4 py-2.5 border border-gray-300 rounded-xl" placeholder="Username / Email / Employee ID">
                    <div class="relative mt-4">
                        <input type="password" name="password" id="password" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl pr-10" placeholder="Password">
                        <button type="button" onclick="togglePass('password', this)" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"><i class="fas fa-eye"></i></button>
                    </div>
                    <div class="flex items-center justify-between text-sm mt-3">
                        <label class="flex items-center cursor-pointer">
                            <input type="checkbox" id="remember" class="rounded border-gray-300">
                            <span class="ml-2 text-gray-600">Remember me</span>
                        </label>
                        <a href="?forgot=true" class="text-[#0f2b4a] hover:text-[#0a1f38]">Forgot password?</a>
                    </div>
                    <button type="submit" class="btn w-full bg-[#0f2b4a] text-white font-medium py-2.5 rounded-xl hover:bg-[#0a1f38] mt-4">Sign in</button>
                    <a href="../public/home.php" class="back-link">Back to Home</a>
                </form>

                <div class="h-px bg-gray-200 my-6"></div>
                <div class="text-center">
                    <p class="text-gray-600 text-sm">Don't have an account? <a href="signup.php" class="text-[#0f2b4a] font-medium">Create an account</a></p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="text-center mt-6">
            <p class="text-gray-400 text-xs">&copy; <?php echo date('Y'); ?> Sure Engineering Group LTD</p>
        </div>
    </div>

    <script>
        function togglePass(id, btn) {
            const inp = document.getElementById(id);
            const icon = btn.querySelector('i');
            if (inp.type === 'password') {
                inp.type = 'text';
                icon.classList.replace('fa-eye', 'fa-eye-slash');
            } else {
                inp.type = 'password';
                icon.classList.replace('fa-eye-slash', 'fa-eye');
            }
        }

        const newPass = document.getElementById('new_pass');
        const confirmPass = document.getElementById('confirm_pass');
        const matchLabel = document.getElementById('passMatch');
        if (confirmPass && newPass && matchLabel) {
            function checkMatch() {
                if (confirmPass.value.length > 0) {
                    if (newPass.value === confirmPass.value) {
                        matchLabel.textContent = 'Passwords match';
                        matchLabel.className = 'text-xs mb-3 h-4 text-green-600';
                        confirmPass.style.borderColor = '#10b981';
                    } else {
                        matchLabel.textContent = 'Passwords do not match';
                        matchLabel.className = 'text-xs mb-3 h-4 text-red-500';
                        confirmPass.style.borderColor = '#ef4444';
                    }
                } else {
                    matchLabel.textContent = '';
                    confirmPass.style.borderColor = '#d1d5db';
                }
            }
            newPass.addEventListener('input', checkMatch);
            confirmPass.addEventListener('input', checkMatch);
        }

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
            const loginForm = document.querySelector('form[action=""]');
            if (loginForm) {
                loginForm.addEventListener('submit', function() {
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
        }
    </script>
</body>
</html>