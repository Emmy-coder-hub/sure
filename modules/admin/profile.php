<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../../auth/login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$user_id = $_SESSION['user_id'];

$error = '';
$success = '';
$active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'profile';

// Get user data
$stmt = $db->prepare("SELECT * FROM users WHERE id = :id");
$stmt->bindParam(":id", $user_id);
$stmt->execute();
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Handle Profile Update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])) {
    $full_name = trim($_POST['full_name']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);
    
    if (empty($full_name)) {
        $error = "Full name is required";
    } else {
        $query = "UPDATE users SET full_name = :full_name, phone = :phone, address = :address WHERE id = :id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(":full_name", $full_name);
        $stmt->bindParam(":phone", $phone);
        $stmt->bindParam(":address", $address);
        $stmt->bindParam(":id", $user_id);
        
        if ($stmt->execute()) {
            $_SESSION['full_name'] = $full_name;
            $success = "Profile updated successfully!";
            // Refresh user data
            $stmt = $db->prepare("SELECT * FROM users WHERE id = :id");
            $stmt->bindParam(":id", $user_id);
            $stmt->execute();
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
        } else {
            $error = "Failed to update profile";
        }
    }
}

// Handle Password Change
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        $error = "Please fill in all password fields";
    } elseif (strlen($new_password) < 6) {
        $error = "New password must be at least 6 characters";
    } elseif ($new_password !== $confirm_password) {
        $error = "New passwords do not match";
    } else {
        // Verify current password
        if (password_verify($current_password, $user['password'])) {
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $query = "UPDATE users SET password = :password WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(":password", $hashed_password);
            $stmt->bindParam(":id", $user_id);
            
            if ($stmt->execute()) {
                $success = "Password changed successfully!";
            } else {
                $error = "Failed to change password";
            }
        } else {
            $error = "Current password is incorrect";
        }
    }
}

// Handle Profile Picture Upload
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['upload_photo'])) {
    if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] == 0) {
        $allowed = ['jpg', 'jpeg', 'png', 'gif'];
        $filename = $_FILES['profile_image']['name'];
        $filetype = pathinfo($filename, PATHINFO_EXTENSION);
        $filesize = $_FILES['profile_image']['size'];
        
        if (!in_array(strtolower($filetype), $allowed)) {
            $error = "Only JPG, JPEG, PNG, and GIF files are allowed";
        } elseif ($filesize > 2000000) {
            $error = "File size must be less than 2MB";
        } else {
            $upload_dir = "../../uploads/profiles/";
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $new_filename = "user_" . $user_id . "_" . time() . "." . $filetype;
            $upload_path = $upload_dir . $new_filename;
            
            if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $upload_path)) {
                // Delete old profile image if not default
                if ($user['profile_image'] && $user['profile_image'] != 'default.png') {
                    $old_path = $upload_dir . $user['profile_image'];
                    if (file_exists($old_path)) {
                        unlink($old_path);
                    }
                }
                
                $query = "UPDATE users SET profile_image = :image WHERE id = :id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(":image", $new_filename);
                $stmt->bindParam(":id", $user_id);
                
                if ($stmt->execute()) {
                    $_SESSION['profile_image'] = $new_filename;
                    $success = "Profile picture updated successfully!";
                    // Refresh user data
                    $stmt = $db->prepare("SELECT * FROM users WHERE id = :id");
                    $stmt->bindParam(":id", $user_id);
                    $stmt->execute();
                    $user = $stmt->fetch(PDO::FETCH_ASSOC);
                } else {
                    $error = "Failed to update profile picture";
                }
            } else {
                $error = "Failed to upload file";
            }
        }
    } else {
        $error = "Please select a file to upload";
    }
}

include '../../includes/header.php';
include '../../includes/sidebar.php';
?>

<!-- Top Bar -->
<div class="top-bar bg-white border-b border-gray-200 px-5 py-3 flex justify-between items-center sticky top-0 z-10">
    <h1 class="text-lg font-semibold text-gray-800">My Profile</h1>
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
<div class="p-5 max-w-5xl mx-auto">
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

    <!-- Profile Header -->
    <div class="bg-white rounded-xl border border-gray-200 p-6 mb-6">
        <div class="flex flex-col md:flex-row items-center gap-6">
            <!-- Profile Image -->
            <div class="relative">
                <div class="w-28 h-28 rounded-full bg-gray-200 flex items-center justify-center overflow-hidden">
                    <?php 
                    $profile_image = isset($user['profile_image']) && $user['profile_image'] != 'default.png' ? $user['profile_image'] : 'default.png';
                    $image_path = "../../uploads/profiles/" . $profile_image;
                    if (file_exists($image_path) && $profile_image != 'default.png') {
                        echo '<img src="' . $image_path . '" alt="Profile" class="w-full h-full object-cover">';
                    } else {
                        echo '<i class="fas fa-user text-gray-400 text-5xl"></i>';
                    }
                    ?>
                </div>
                <button onclick="openPhotoModal()" class="absolute bottom-0 right-0 bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white p-1.5 rounded-full text-xs hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md">
                    <i class="fas fa-camera"></i>
                </button>
            </div>
            
            <!-- User Info -->
            <div class="text-center md:text-left">
                <h2 class="text-2xl font-bold text-gray-800"><?php echo htmlspecialchars($user['full_name']); ?></h2>
                <p class="text-gray-500 mt-1">
                    <i class="fas fa-envelope mr-1"></i> <?php echo htmlspecialchars($user['email']); ?>
                </p>
                <p class="text-gray-500 mt-1">
                    <i class="fas fa-id-card mr-1"></i> Employee ID: <?php echo htmlspecialchars($user['employee_id'] ?? 'N/A'); ?>
                </p>
                <p class="text-gray-500 mt-1">
                    <i class="fas fa-briefcase mr-1"></i> Role: <span class="font-semibold"><?php echo ucfirst($user['role']); ?></span>
                </p>
                <p class="text-gray-500 mt-1">
                    <i class="fas fa-calendar-alt mr-1"></i> Member since: <?php echo date('F j, Y', strtotime($user['created_at'])); ?>
                </p>
            </div>
        </div>
    </div>

    <!-- Tabs -->
    <div class="flex border-b border-gray-200 mb-6">
        <button onclick="showTab('profile')" id="tabProfileBtn" class="px-5 py-2.5 text-sm font-medium <?php echo $active_tab == 'profile' ? 'text-[#0f2b4a] border-b-2 border-[#0f2b4a]' : 'text-gray-500 hover:text-gray-700'; ?>">
            <i class="fas fa-user mr-2"></i> Profile Information
        </button>
        <button onclick="showTab('password')" id="tabPasswordBtn" class="px-5 py-2.5 text-sm font-medium <?php echo $active_tab == 'password' ? 'text-[#0f2b4a] border-b-2 border-[#0f2b4a]' : 'text-gray-500 hover:text-gray-700'; ?>">
            <i class="fas fa-key mr-2"></i> Change Password
        </button>
    </div>

    <!-- Profile Information Tab -->
    <div id="profileTab" class="<?php echo $active_tab == 'profile' ? '' : 'hidden'; ?>">
        <div class="bg-white rounded-xl border border-gray-200 p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">Personal Information</h3>
            <form method="POST" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="md:col-span-2">
                        <label class="block text-gray-700 text-sm font-medium mb-1">Full Name *</label>
                        <input type="text" name="full_name" value="<?php echo htmlspecialchars($user['full_name']); ?>" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-gray-700 text-sm font-medium mb-1">Email</label>
                        <input type="email" value="<?php echo htmlspecialchars($user['email']); ?>" disabled class="w-full px-4 py-2 border border-gray-200 rounded-lg bg-gray-50 text-gray-500">
                        <p class="text-gray-400 text-xs mt-1">Email cannot be changed</p>
                    </div>
                    <div>
                        <label class="block text-gray-700 text-sm font-medium mb-1">Phone Number</label>
                        <input type="tel" name="phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-gray-700 text-sm font-medium mb-1">Employee ID</label>
                        <input type="text" value="<?php echo htmlspecialchars($user['employee_id'] ?? 'N/A'); ?>" disabled class="w-full px-4 py-2 border border-gray-200 rounded-lg bg-gray-50 text-gray-500">
                    </div>
                    <div>
                        <label class="block text-gray-700 text-sm font-medium mb-1">Department</label>
                        <input type="text" value="<?php echo htmlspecialchars($user['department'] ?? 'N/A'); ?>" disabled class="w-full px-4 py-2 border border-gray-200 rounded-lg bg-gray-50 text-gray-500">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-gray-700 text-sm font-medium mb-1">Address</label>
                        <textarea name="address" rows="3" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none"><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea>
                    </div>
                </div>
                <div class="flex justify-end pt-4">
                    <button type="submit" name="update_profile" class="bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white px-6 py-2 rounded-lg text-sm font-medium hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md">
                        <i class="fas fa-save mr-2"></i> Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Change Password Tab -->
    <div id="passwordTab" class="<?php echo $active_tab == 'password' ? '' : 'hidden'; ?>">
        <div class="bg-white rounded-xl border border-gray-200 p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">Change Password</h3>
            <form method="POST" class="space-y-4 max-w-md">
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Current Password *</label>
                    <input type="password" name="current_password" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                </div>
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">New Password *</label>
                    <input type="password" name="new_password" id="new_password" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                    <p class="text-gray-400 text-xs mt-1">Minimum 6 characters</p>
                </div>
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Confirm New Password *</label>
                    <input type="password" name="confirm_password" id="confirm_password" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                </div>
                <div class="flex justify-end pt-4">
                    <button type="submit" name="change_password" class="bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white px-6 py-2 rounded-lg text-sm font-medium hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md">
                        <i class="fas fa-key mr-2"></i> Change Password
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Account Information Card -->
    <div class="bg-white rounded-xl border border-gray-200 p-6 mt-6">
        <h3 class="text-lg font-semibold text-gray-800 mb-4">Account Information</h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <p class="text-gray-500 text-sm">Username</p>
                <p class="font-medium text-gray-800"><?php echo htmlspecialchars($user['username']); ?></p>
            </div>
            <div>
                <p class="text-gray-500 text-sm">Employee ID</p>
                <p class="font-medium text-gray-800 font-mono"><?php echo htmlspecialchars($user['employee_id'] ?? 'N/A'); ?></p>
            </div>
            <div>
                <p class="text-gray-500 text-sm">Role</p>
                <p class="font-medium text-gray-800"><?php echo ucfirst($user['role']); ?></p>
            </div>
            <div>
                <p class="text-gray-500 text-sm">Status</p>
                <p><span class="px-2 py-1 text-xs rounded-full <?php echo $user['status'] == 'active' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>"><?php echo ucfirst($user['status']); ?></span></p>
            </div>
            <div>
                <p class="text-gray-500 text-sm">Last Login</p>
                <p class="text-gray-800"><?php echo $user['last_login'] ? date('F j, Y H:i', strtotime($user['last_login'])) : 'Never'; ?></p>
            </div>
            <div>
                <p class="text-gray-500 text-sm">Account Created</p>
                <p class="text-gray-800"><?php echo date('F j, Y', strtotime($user['created_at'])); ?></p>
            </div>
        </div>
    </div>
</div>

<!-- Upload Photo Modal -->
<div id="photoModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden items-center justify-center p-4" onclick="closePhotoModal(event)">
    <div class="bg-white rounded-2xl max-w-md w-full" onclick="event.stopPropagation()">
        <div class="border-b border-gray-100 px-6 py-4 flex justify-between items-center">
            <h3 class="text-lg font-semibold text-gray-800">Update Profile Picture</h3>
            <button onclick="closePhotoModal()" class="text-gray-400 hover:text-gray-600 text-2xl">&times;</button>
        </div>
        
        <form method="POST" enctype="multipart/form-data" class="p-6">
            <div class="text-center mb-4">
                <div class="w-32 h-32 rounded-full bg-gray-200 flex items-center justify-center mx-auto overflow-hidden mb-3">
                    <?php 
                    $image_path = "../../uploads/profiles/" . $profile_image;
                    if (file_exists($image_path) && $profile_image != 'default.png') {
                        echo '<img src="' . $image_path . '" alt="Profile" class="w-full h-full object-cover" id="previewImage">';
                        echo '<i class="fas fa-user text-gray-400 text-6xl hidden" id="previewIcon"></i>';
                    } else {
                        echo '<i class="fas fa-user text-gray-400 text-6xl" id="previewIcon"></i>';
                        echo '<img src="" alt="Preview" class="w-full h-full object-cover hidden" id="previewImage">';
                    }
                    ?>
                </div>
                <p class="text-gray-500 text-sm">Upload a new profile picture</p>
                <p class="text-gray-400 text-xs">JPG, PNG, GIF (Max 2MB)</p>
            </div>
            
            <div class="mb-4">
                <label class="block text-gray-700 text-sm font-medium mb-2">Select Image</label>
                <input type="file" name="profile_image" id="profile_image" accept="image/*" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none" onchange="previewImage(this)">
            </div>
            
            <div class="flex gap-3">
                <button type="submit" name="upload_photo" class="flex-1 bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white py-2 rounded-lg text-sm font-medium hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md">Upload</button>
                <button type="button" onclick="closePhotoModal()" class="flex-1 border border-gray-300 text-gray-700 py-2 rounded-lg text-sm font-medium hover:bg-gray-50">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
    function showTab(tab) {
        const profileTab = document.getElementById('profileTab');
        const passwordTab = document.getElementById('passwordTab');
        const profileBtn = document.getElementById('tabProfileBtn');
        const passwordBtn = document.getElementById('tabPasswordBtn');
        
        if (tab === 'profile') {
            profileTab.classList.remove('hidden');
            passwordTab.classList.add('hidden');
            profileBtn.classList.add('text-[#0f2b4a]', 'border-b-2', 'border-[#0f2b4a]');
            profileBtn.classList.remove('text-gray-500');
            passwordBtn.classList.remove('text-[#0f2b4a]', 'border-b-2', 'border-[#0f2b4a]');
            passwordBtn.classList.add('text-gray-500');
            history.pushState(null, '', '?tab=profile');
        } else {
            profileTab.classList.add('hidden');
            passwordTab.classList.remove('hidden');
            passwordBtn.classList.add('text-[#0f2b4a]', 'border-b-2', 'border-[#0f2b4a]');
            passwordBtn.classList.remove('text-gray-500');
            profileBtn.classList.remove('text-[#0f2b4a]', 'border-b-2', 'border-[#0f2b4a]');
            profileBtn.classList.add('text-gray-500');
            history.pushState(null, '', '?tab=password');
        }
    }
    
    function openPhotoModal() {
        document.getElementById('photoModal').classList.remove('hidden');
        document.getElementById('photoModal').classList.add('flex');
    }
    
    function closePhotoModal() {
        document.getElementById('photoModal').classList.remove('flex');
        document.getElementById('photoModal').classList.add('hidden');
        document.getElementById('profile_image').value = '';
    }
    
    function previewImage(input) {
        const previewImage = document.getElementById('previewImage');
        const previewIcon = document.getElementById('previewIcon');
        
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function(e) {
                previewImage.src = e.target.result;
                previewImage.classList.remove('hidden');
                if (previewIcon) previewIcon.classList.add('hidden');
            }
            reader.readAsDataURL(input.files[0]);
        }
    }
    
    // Password confirmation validation
    const newPassword = document.getElementById('new_password');
    const confirmPassword = document.getElementById('confirm_password');
    
    if (confirmPassword && newPassword) {
        function validatePasswordMatch() {
            if (confirmPassword.value && newPassword.value !== confirmPassword.value) {
                confirmPassword.style.borderColor = '#ef4444';
            } else if (confirmPassword.value) {
                confirmPassword.style.borderColor = '#10b981';
            } else {
                confirmPassword.style.borderColor = '#d1d5db';
            }
        }
        newPassword.addEventListener('input', validatePasswordMatch);
        confirmPassword.addEventListener('input', validatePasswordMatch);
    }
    
    // Auto-show tab based on URL parameter
    const urlParams = new URLSearchParams(window.location.search);
    const tabParam = urlParams.get('tab');
    if (tabParam === 'password') {
        showTab('password');
    }
</script>

<?php include '../../includes/footer.php'; ?>