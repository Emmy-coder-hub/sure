<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';
redirectIfNotAuthorized(['worker']);

$database = new Database();
$db = $database->getConnection();

$user_id = $_SESSION['user_id'];

$projects = [];

// Try project_assignments via workers table
try {
    $stmt = $db->prepare("SELECT p.*, u.full_name as manager_name
        FROM projects p
        JOIN project_assignments pa ON p.id = pa.project_id
        JOIN workers w ON pa.worker_id = w.id
        LEFT JOIN users u ON p.manager_id = u.id
        WHERE w.user_id = :uid AND pa.status = 'active'
        ORDER BY p.created_at DESC");
    $stmt->bindParam(":uid", $user_id);
    $stmt->execute();
    $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

// Fallback: try project_workers table
if (empty($projects)) {
    try {
        $stmt = $db->prepare("SELECT p.*, u.full_name as manager_name
            FROM projects p
            JOIN project_workers pw ON p.id = pw.project_id
            LEFT JOIN users u ON p.manager_id = u.id
            WHERE pw.user_id = :uid
            ORDER BY p.created_at DESC");
        $stmt->bindParam(":uid", $user_id);
        $stmt->execute();
        $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}
}

include '../../includes/header.php';
include 'sidebar.php';
?>

<div class="px-4 sm:px-6 lg:px-8 py-8 w-full">
    <div class="top-bar bg-white border-b border-gray-200 px-5 py-3 flex justify-between items-center sticky top-0 z-10" style="margin: -32px -1.5rem 1.5rem -1.5rem; padding: 0.75rem 1.5rem;">
        <h1 class="text-lg font-semibold text-gray-800">My Projects</h1>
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

    <?php if (count($projects) > 0): ?>
        <div class="grid gap-6">
            <?php foreach ($projects as $proj): ?>
            <div class="bg-white rounded-xl shadow-md overflow-hidden hover:shadow-lg transition">
                <div class="p-6">
                    <div class="flex items-start justify-between">
                        <div class="flex-1 min-w-0">
                            <h3 class="text-lg font-bold text-gray-800"><?php echo htmlspecialchars($proj['project_name']); ?></h3>
                            <p class="text-sm text-gray-500 mt-1"><?php echo htmlspecialchars($proj['location'] ?? ''); ?></p>
                        </div>
                        <span class="ml-3 px-3 py-1 rounded-full text-xs font-medium
                            <?php echo $proj['status'] == 'completed' ? 'bg-green-100 text-green-700' :
                                ($proj['status'] == 'ongoing' ? 'bg-blue-100 text-blue-700' :
                                ($proj['status'] == 'planning' ? 'bg-yellow-100 text-yellow-700' :
                                'bg-red-100 text-red-700')); ?>">
                            <?php echo ucfirst(str_replace('_', ' ', $proj['status'])); ?>
                        </span>
                    </div>
                    <p class="text-sm text-gray-600 mt-3"><?php echo nl2br(htmlspecialchars($proj['description'] ?? '')); ?></p>
                    <div class="flex items-center gap-4 mt-4 text-xs text-gray-500">
                        <?php if ($proj['manager_name']): ?>
                        <span><i class="fas fa-user text-blue-500 mr-1"></i>Manager: <?php echo htmlspecialchars($proj['manager_name']); ?></span>
                        <?php endif; ?>
                        <?php if ($proj['start_date']): ?>
                        <span><i class="fas fa-calendar text-blue-500 mr-1"></i><?php echo date('M d, Y', strtotime($proj['start_date'])); ?></span>
                        <?php endif; ?>
                        <?php if ($proj['end_date']): ?>
                        <span><i class="fas fa-calendar-check text-blue-500 mr-1"></i><?php echo date('M d, Y', strtotime($proj['end_date'])); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="bg-white rounded-xl shadow-md p-12 text-center">
            <i class="fas fa-building text-gray-300 text-5xl mb-4"></i>
            <p class="text-gray-500">You are not assigned to any projects yet.</p>
        </div>
    <?php endif; ?>
</div>

<?php include '../../includes/footer.php'; ?>
