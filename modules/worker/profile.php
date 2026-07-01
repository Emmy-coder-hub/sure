<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';
redirectIfNotAuthorized(['worker']);

$database = new Database();
$db = $database->getConnection();

$user_id = $_SESSION['user_id'];
$success = '';
$error = '';

// Get current user data
$stmt = $db->prepare("SELECT * FROM users WHERE id = :id");
$stmt->bindParam(":id", $user_id);
$stmt->execute();
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    header("Location: ../../auth/login.php");
    exit();
}

// Get worker extra info
try {
    $stmt = $db->prepare("SELECT * FROM workers WHERE user_id = :uid");
    $stmt->bindParam(":uid", $user_id);
    $stmt->execute();
    $worker_info = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $worker_info = null;
}

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);

    if (empty($full_name)) {
        $error = "Full name is required.";
    } else {
        try {
            $stmt = $db->prepare("UPDATE users SET full_name = :fn, phone = :ph, address = :ad WHERE id = :id");
            $stmt->bindParam(":fn", $full_name);
            $stmt->bindParam(":ph", $phone);
            $stmt->bindParam(":ad", $address);
            $stmt->bindParam(":id", $user_id);
            if ($stmt->execute()) {
                $_SESSION['full_name'] = $full_name;
                $success = "Profile updated successfully!";
                $user['full_name'] = $full_name;
                $user['phone'] = $phone;
                $user['address'] = $address;
            } else {
                $error = "Failed to update profile.";
            }
        } catch (Exception $e) {
            $error = "Error: " . $e->getMessage();
        }
    }
}

include '../../includes/header.php';
include 'sidebar.php';
?>

<div class="px-4 sm:px-6 lg:px-8 py-8 w-full">
    <div class="top-bar bg-white border-b border-gray-200 px-5 py-3 flex justify-between items-center sticky top-0 z-10" style="margin: -32px -1.5rem 1.5rem -1.5rem; padding: 0.75rem 1.5rem;">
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

    <?php if ($success): ?>
    <div class="bg-green-50 border border-green-200 rounded-xl p-3 mb-4">
        <p class="text-green-700 text-sm"><?php echo $success; ?></p>
    </div>
    <?php endif; ?>
    <?php if ($error): ?>
    <div class="bg-red-50 border border-red-200 rounded-xl p-3 mb-4">
        <p class="text-red-700 text-sm"><?php echo $error; ?></p>
    </div>
    <?php endif; ?>

    <div class="grid lg:grid-cols-3 gap-8">
        <!-- Profile Card -->
        <div class="lg:col-span-1">
            <div class="bg-white rounded-xl shadow-md p-6 text-center">
                <div class="w-24 h-24 bg-blue-100 rounded-full flex items-center justify-center mx-auto">
                    <i class="fas fa-user text-blue-500 text-4xl"></i>
                </div>
                <h2 class="text-xl font-bold text-gray-800 mt-4"><?php echo htmlspecialchars($user['full_name']); ?></h2>
                <p class="text-sm text-blue-600 font-medium"><?php echo ucfirst($user['role']); ?></p>
                <p class="text-xs text-gray-500 mt-1"><?php echo htmlspecialchars($user['employee_id'] ?? ''); ?></p>
                <div class="mt-4 pt-4 border-t border-gray-100 text-left text-sm space-y-2">
                    <div><span class="text-gray-500">Department:</span> <span class="text-gray-800 font-medium"><?php echo htmlspecialchars(ucfirst($user['department'] ?? 'N/A')); ?></span></div>
                    <div><span class="text-gray-500">Status:</span>
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium <?php echo $user['status'] == 'active' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>">
                            <?php echo ucfirst($user['status']); ?>
                        </span>
                    </div>
                    <?php if ($worker_info && $worker_info['daily_rate']): ?>
                    <div><span class="text-gray-500">Daily Rate:</span> <span class="text-gray-800 font-medium"><?php echo number_format($worker_info['daily_rate']); ?> RWF</span></div>
                    <?php endif; ?>
                    <div><span class="text-gray-500">Member Since:</span> <span class="text-gray-800 font-medium"><?php echo date('M d, Y', strtotime($user['created_at'])); ?></span></div>
                </div>
            </div>
        </div>

        <!-- Edit Form -->
        <div class="lg:col-span-2">
            <div class="bg-white rounded-xl shadow-md p-6">
                <h3 class="text-lg font-semibold text-gray-800 mb-6">Edit Profile</h3>
                <form method="POST">
                    <div class="grid sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Full Name</label>
                            <input type="text" name="full_name" value="<?php echo htmlspecialchars($user['full_name']); ?>" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                            <input type="email" value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" disabled class="w-full px-4 py-2 border border-gray-200 rounded-lg bg-gray-50 text-gray-500 cursor-not-allowed">
                            <p class="text-xs text-gray-400 mt-1">Email cannot be changed</p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Phone</label>
                            <input type="text" name="phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Employee ID</label>
                            <input type="text" value="<?php echo htmlspecialchars($user['employee_id'] ?? ''); ?>" disabled class="w-full px-4 py-2 border border-gray-200 rounded-lg bg-gray-50 text-gray-500 cursor-not-allowed">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-sm font-medium text-gray-700 mb-1">Address</label>
                            <textarea name="address" rows="2" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none"><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea>
                        </div>
                    </div>
                    <div class="mt-6">
                        <button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded-lg text-sm font-medium hover:bg-blue-700 transition">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
