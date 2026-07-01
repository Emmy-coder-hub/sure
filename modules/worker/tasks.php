<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';
redirectIfNotAuthorized(['worker']);

$database = new Database();
$db = $database->getConnection();

$user_id = $_SESSION['user_id'];
$success = '';
$error = '';

// Handle status update via AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $task_id = intval($_POST['task_id']);
    $new_status = $_POST['status'];
    $allowed = ['pending', 'in_progress', 'completed'];
    if (in_array($new_status, $allowed)) {
        try {
            $hours_worked = floatval($_POST['hours_worked'] ?? 0);
            $stmt = $db->prepare("UPDATE tasks SET status = :status, hours_worked = hours_worked + :hw WHERE id = :id AND assigned_to = :uid");
            $stmt->bindParam(":status", $new_status);
            $stmt->bindParam(":hw", $hours_worked);
            $stmt->bindParam(":id", $task_id);
            $stmt->bindParam(":uid", $user_id);
            if ($stmt->execute()) {
                $success = "Task status updated!";
            } else {
                $error = "Failed to update task.";
            }
        } catch (Exception $e) {
            $error = "Error: " . $e->getMessage();
        }
    } else {
        $error = "Invalid status.";
    }
}

// Get tasks
$status_filter = $_GET['status'] ?? '';

$query = "SELECT t.*, p.project_name, u.full_name as assigned_by_name
    FROM tasks t
    LEFT JOIN projects p ON t.project_id = p.id
    LEFT JOIN users u ON t.assigned_by = u.id
    WHERE t.assigned_to = :uid";
$params = [':uid' => $user_id];

if (!empty($status_filter)) {
    $query .= " AND t.status = :status";
    $params[':status'] = $status_filter;
}
$query .= " ORDER BY t.created_at DESC";

$stmt = $db->prepare($query);
foreach ($params as $key => &$val) {
    $stmt->bindParam($key, $val);
}
$stmt->execute();
$tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_tasks = count($tasks);
$pending_count = count(array_filter($tasks, fn($t) => $t['status'] == 'pending'));
$in_progress_count = count(array_filter($tasks, fn($t) => $t['status'] == 'in_progress'));
$completed_count = count(array_filter($tasks, fn($t) => $t['status'] == 'completed'));

include '../../includes/header.php';
include 'sidebar.php';
?>

<div class="px-4 sm:px-6 lg:px-8 py-8 w-full">
    <div class="top-bar bg-white border-b border-gray-200 px-5 py-3 flex justify-between items-center sticky top-0 z-10" style="margin: -32px -1.5rem 1.5rem -1.5rem; padding: 0.75rem 1.5rem;">
        <h1 class="text-lg font-semibold text-gray-800">My Tasks</h1>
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

    <!-- Stats -->
    <div class="grid grid-cols-1 sm:grid-cols-4 gap-4 mb-6">
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-gray-400 text-xs uppercase">Total</p>
            <p class="text-2xl font-bold text-gray-800"><?php echo $total_tasks; ?></p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-gray-400 text-xs uppercase">Pending</p>
            <p class="text-2xl font-bold text-yellow-600"><?php echo $pending_count; ?></p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-gray-400 text-xs uppercase">In Progress</p>
            <p class="text-2xl font-bold text-blue-600"><?php echo $in_progress_count; ?></p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-gray-400 text-xs uppercase">Completed</p>
            <p class="text-2xl font-bold text-green-600"><?php echo $completed_count; ?></p>
        </div>
    </div>

    <!-- Status filter tabs -->
    <div class="flex gap-2 mb-4">
        <a href="tasks.php" class="px-4 py-2 rounded-lg text-sm font-medium <?php echo empty($status_filter) ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'; ?>">All</a>
        <a href="tasks.php?status=pending" class="px-4 py-2 rounded-lg text-sm font-medium <?php echo $status_filter == 'pending' ? 'bg-yellow-500 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'; ?>">Pending</a>
        <a href="tasks.php?status=in_progress" class="px-4 py-2 rounded-lg text-sm font-medium <?php echo $status_filter == 'in_progress' ? 'bg-blue-500 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'; ?>">In Progress</a>
        <a href="tasks.php?status=completed" class="px-4 py-2 rounded-lg text-sm font-medium <?php echo $status_filter == 'completed' ? 'bg-green-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'; ?>">Completed</a>
    </div>

    <?php if (count($tasks) > 0): ?>
    <div class="space-y-4">
        <?php foreach ($tasks as $task): ?>
        <?php $due_date = $task['due_date'] ? strtotime($task['due_date']) : null; $overdue = $due_date && $due_date < time() && $task['status'] != 'completed'; ?>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 <?php echo $overdue ? 'border-l-4 border-l-red-500' : ''; ?>">
            <div class="flex items-start justify-between">
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2">
                        <h3 class="text-base font-semibold text-gray-800"><?php echo htmlspecialchars($task['task_name']); ?></h3>
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium
                            <?php echo $task['priority'] == 'urgent' ? 'bg-red-100 text-red-700' :
                                ($task['priority'] == 'high' ? 'bg-orange-100 text-orange-700' :
                                ($task['priority'] == 'medium' ? 'bg-yellow-100 text-yellow-700' :
                                'bg-gray-100 text-gray-700')); ?>">
                            <?php echo ucfirst($task['priority']); ?>
                        </span>
                    </div>
                    <p class="text-sm text-gray-500 mt-1"><?php echo nl2br(htmlspecialchars($task['description'] ?? '')); ?></p>
                    <div class="flex flex-wrap items-center gap-4 mt-2 text-xs text-gray-500">
                        <?php if ($task['project_name']): ?>
                        <span><i class="fas fa-building text-gray-400 mr-1"></i><?php echo htmlspecialchars($task['project_name']); ?></span>
                        <?php endif; ?>
                        <?php if ($task['assigned_by_name']): ?>
                        <span><i class="fas fa-user text-gray-400 mr-1"></i>By: <?php echo htmlspecialchars($task['assigned_by_name']); ?></span>
                        <?php endif; ?>
                        <?php if ($task['due_date']): ?>
                        <span class="<?php echo $overdue ? 'text-red-600 font-medium' : ''; ?>">
                            <i class="fas fa-calendar-alt mr-1"></i>Due: <?php echo date('M d, Y', strtotime($task['due_date'])); ?>
                            <?php if ($overdue): ?><span class="text-red-600">(Overdue)</span><?php endif; ?>
                        </span>
                        <?php endif; ?>
                        <?php if ($task['hours_worked'] > 0): ?>
                        <span><i class="fas fa-clock text-gray-400 mr-1"></i><?php echo $task['hours_worked']; ?> hrs</span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="ml-4 flex flex-col items-end gap-2">
                    <span class="px-3 py-1 rounded-full text-xs font-medium whitespace-nowrap
                        <?php echo $task['status'] == 'completed' ? 'bg-green-100 text-green-700' :
                            ($task['status'] == 'in_progress' ? 'bg-blue-100 text-blue-700' :
                            'bg-yellow-100 text-yellow-700'); ?>">
                        <?php echo ucfirst(str_replace('_', ' ', $task['status'])); ?>
                    </span>
                    <?php if ($task['status'] != 'completed'): ?>
                    <button onclick="openUpdateModal(<?php echo $task['id']; ?>, '<?php echo $task['status']; ?>')" class="text-xs text-blue-600 hover:underline">Update Status</button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="bg-white rounded-xl shadow-md p-12 text-center">
        <i class="fas fa-tasks text-gray-300 text-5xl mb-4"></i>
        <p class="text-gray-500">No tasks assigned to you yet.</p>
    </div>
    <?php endif; ?>
</div>

<!-- Update Status Modal -->
<div id="updateModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full p-6">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-semibold text-gray-800">Update Task Status</h3>
            <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600 text-2xl">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="task_id" id="update_task_id">
            <input type="hidden" name="update_status" value="1">
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                <select name="status" id="update_status" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                    <option value="pending">Pending</option>
                    <option value="in_progress">In Progress</option>
                    <option value="completed">Completed</option>
                </select>
            </div>
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-2">Hours Worked (optional)</label>
                <input type="number" name="hours_worked" step="0.5" min="0" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none" placeholder="e.g. 4">
            </div>
            <button type="submit" class="w-full bg-blue-600 text-white py-2 rounded-lg text-sm font-medium hover:bg-blue-700 transition">Update</button>
        </form>
    </div>
</div>

<script>
function openUpdateModal(taskId, currentStatus) {
    document.getElementById('update_task_id').value = taskId;
    document.getElementById('update_status').value = currentStatus;
    document.getElementById('updateModal').classList.remove('hidden');
    document.getElementById('updateModal').classList.add('flex');
}
function closeModal() {
    document.getElementById('updateModal').classList.remove('flex');
    document.getElementById('updateModal').classList.add('hidden');
}
document.getElementById('updateModal')?.addEventListener('click', function(e) {
    if (e.target === this) closeModal();
});
</script>

<?php include '../../includes/footer.php'; ?>
