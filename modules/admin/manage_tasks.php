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

// Handle AJAX request for getting task details
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    if (isset($_GET['get_task']) && is_numeric($_GET['get_task'])) {
        $id = $_GET['get_task'];
        $stmt = $db->prepare("SELECT * FROM tasks WHERE id = :id");
        $stmt->bindParam(":id", $id);
        $stmt->execute();
        $task = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($task) {
            echo json_encode(['success' => true, 'task' => $task]);
        } else {
            echo json_encode(['success' => false]);
        }
        exit;
    }
}

// Handle Delete Task
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delete_id = $_GET['delete'];
    try {
        $query = "DELETE FROM tasks WHERE id = :id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(":id", $delete_id);
        if ($stmt->execute()) {
            $success = "Task deleted successfully!";
        } else {
            $error = "Failed to delete task.";
        }
    } catch (PDOException $e) {
        $error = "Error deleting task: " . $e->getMessage();
    }
}

// Handle Add/Edit Task
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $task_id = $_POST['task_id'] ?? '';
    $task_name = trim($_POST['task_name']);
    $description = trim($_POST['description']);
    $project_id = $_POST['project_id'] ?? null;
    $assigned_to = $_POST['assigned_to'] ?? null;
    $priority = $_POST['priority'];
    $status = $_POST['status'];
    $start_date = $_POST['start_date'];
    $due_date = $_POST['due_date'];
    $hours_worked = floatval($_POST['hours_worked'] ?? 0);
    
    if (empty($task_name)) {
        $error = "Please fill in all required fields.";
    } else {
        try {
            if ($task_id) {
                // Update existing task
                $query = "UPDATE tasks SET task_name=:task_name, description=:description, project_id=:project_id, 
                          assigned_to=:assigned_to, priority=:priority, status=:status, 
                          start_date=:start_date, due_date=:due_date, hours_worked=:hours_worked 
                          WHERE id=:id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(":id", $task_id);
            } else {
                // Add new task
                $query = "INSERT INTO tasks (task_name, description, project_id, assigned_to, assigned_by, priority, status, start_date, due_date, hours_worked, created_at) 
                          VALUES (:task_name, :description, :project_id, :assigned_to, :assigned_by, :priority, :status, :start_date, :due_date, :hours_worked, NOW())";
                $stmt = $db->prepare($query);
                $stmt->bindParam(":assigned_by", $_SESSION['user_id']);
            }
            
            $stmt->bindParam(":task_name", $task_name);
            $stmt->bindParam(":description", $description);
            $stmt->bindParam(":project_id", $project_id);
            $stmt->bindParam(":assigned_to", $assigned_to);
            $stmt->bindParam(":priority", $priority);
            $stmt->bindParam(":status", $status);
            $stmt->bindParam(":start_date", $start_date);
            $stmt->bindParam(":due_date", $due_date);
            $stmt->bindParam(":hours_worked", $hours_worked);
            
            if ($stmt->execute()) {
                $success = $task_id ? "Task updated successfully!" : "Task created successfully!";
                if (!$task_id && $assigned_to) {
                    try {
                        $notif = $db->prepare("INSERT INTO notifications (user_id, title, message, type, link, created_at) VALUES (?, 'Task Assigned', ?, 'info', 'tasks.php', NOW())");
                        $notif->execute([$assigned_to, "You have been assigned a new task: $task_name"]);
                    } catch (Exception $e) {}
                }
            } else {
                $error = "Failed to save task.";
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

// Get projects for dropdown (filter by manager if applicable)
if (!empty($_SESSION['managed_by'])) {
    $stmt = $db->prepare("SELECT id, project_name FROM projects WHERE manager_id = :mid ORDER BY project_name");
    $stmt->bindParam(":mid", $_SESSION['managed_by']);
    $stmt->execute();
    $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $projects = $db->query("SELECT id, project_name FROM projects ORDER BY project_name")->fetchAll(PDO::FETCH_ASSOC);
}

// Get workers for dropdown
$workers = $db->query("SELECT id, full_name FROM users WHERE role IN ('worker', 'supervisor') AND status = 'active' ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);

// Get all tasks with filters
$search = isset($_GET['search']) ? $_GET['search'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$priority_filter = isset($_GET['priority']) ? $_GET['priority'] : '';
$project_filter = isset($_GET['project_id']) ? $_GET['project_id'] : '';

$query = "SELECT t.*, p.project_name, u.full_name as assigned_to_name, assigned.full_name as assigned_by_name
          FROM tasks t 
          LEFT JOIN projects p ON t.project_id = p.id 
          LEFT JOIN users u ON t.assigned_to = u.id
          LEFT JOIN users assigned ON t.assigned_by = assigned.id
          WHERE 1=1";
if (!empty($_SESSION['managed_by'])) {
    $query .= " AND p.manager_id = :managed_by";
}
if (!empty($search)) {
    $query .= " AND (t.task_name LIKE :search OR t.description LIKE :search)";
}
if (!empty($status_filter)) {
    $query .= " AND t.status = :status";
}
if (!empty($priority_filter)) {
    $query .= " AND t.priority = :priority";
}
if (!empty($project_filter)) {
    $query .= " AND t.project_id = :project_id";
}
$query .= " ORDER BY t.created_at DESC";

$stmt = $db->prepare($query);
if (!empty($_SESSION['managed_by'])) {
    $stmt->bindParam(":managed_by", $_SESSION['managed_by']);
}
if (!empty($search)) {
    $search_param = "%$search%";
    $stmt->bindParam(":search", $search_param);
}
if (!empty($status_filter)) {
    $stmt->bindParam(":status", $status_filter);
}
if (!empty($priority_filter)) {
    $stmt->bindParam(":priority", $priority_filter);
}
if (!empty($project_filter)) {
    $stmt->bindParam(":project_id", $project_filter);
}
$stmt->execute();
$tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$total_tasks = count($tasks);
$pending_tasks = count(array_filter($tasks, function($t) { return $t['status'] == 'pending'; }));
$in_progress_tasks = count(array_filter($tasks, function($t) { return $t['status'] == 'in_progress'; }));
$completed_tasks = count(array_filter($tasks, function($t) { return $t['status'] == 'completed'; }));
$high_priority_tasks = count(array_filter($tasks, function($t) { return $t['priority'] == 'high' || $t['priority'] == 'urgent'; }));

include '../../includes/header.php';
include '../../includes/sidebar.php';
?>

<!-- Top Bar -->
<div class="top-bar bg-white border-b border-gray-200 px-5 py-3 flex justify-between items-center sticky top-0 z-10">
    <h1 class="text-lg font-semibold text-gray-800">Manage Tasks</h1>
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
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 mb-6">
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-400 text-xs uppercase">Total Tasks</p>
                    <p class="text-2xl font-bold text-gray-800"><?php echo $total_tasks; ?></p>
                </div>
                <i class="fas fa-tasks text-2xl text-gray-400"></i>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-400 text-xs uppercase">Pending</p>
                    <p class="text-2xl font-bold text-yellow-600"><?php echo $pending_tasks; ?></p>
                </div>
                <i class="fas fa-clock text-2xl text-gray-400"></i>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-400 text-xs uppercase">In Progress</p>
                    <p class="text-2xl font-bold text-blue-600"><?php echo $in_progress_tasks; ?></p>
                </div>
                <i class="fas fa-spinner text-2xl text-gray-400"></i>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-400 text-xs uppercase">Completed</p>
                    <p class="text-2xl font-bold text-green-600"><?php echo $completed_tasks; ?></p>
                </div>
                <i class="fas fa-check-circle text-2xl text-gray-400"></i>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-400 text-xs uppercase">High Priority</p>
                    <p class="text-2xl font-bold text-red-600"><?php echo $high_priority_tasks; ?></p>
                </div>
                <i class="fas fa-exclamation-triangle text-2xl text-gray-400"></i>
            </div>
        </div>
    </div>

    <!-- Add Task Button & Filters -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-5">
        <button onclick="openAddModal()" class="bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white px-5 py-2.5 rounded-xl text-sm font-medium flex items-center hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md shadow-[#0f2b4a]/15">
            <i class="fas fa-plus-circle mr-2"></i> Add New Task
        </button>
        
        <div class="flex flex-col sm:flex-row gap-3">
            <form method="GET" class="flex">
                <input type="text" name="search" placeholder="Search tasks..." value="<?php echo htmlspecialchars($search); ?>" class="border border-gray-300 rounded-l-xl px-4 py-2 text-sm w-48 focus:outline-none focus:border-gray-400">
                <button type="submit" class="bg-gray-100 border border-l-0 border-gray-300 rounded-r-xl px-4 py-2 text-sm hover:bg-gray-200">
                    <i class="fas fa-search text-gray-500"></i>
                </button>
            </form>
            
            <form method="GET" class="flex gap-2">
                <select name="project_id" class="border border-gray-300 rounded-xl px-4 py-2 text-sm focus:outline-none">
                    <option value="">All Projects</option>
                    <?php foreach($projects as $project): ?>
                    <option value="<?php echo $project['id']; ?>" <?php echo $project_filter == $project['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($project['project_name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="status" class="border border-gray-300 rounded-xl px-4 py-2 text-sm focus:outline-none">
                    <option value="">All Status</option>
                    <option value="pending" <?php echo $status_filter == 'pending' ? 'selected' : ''; ?>>Pending</option>
                    <option value="in_progress" <?php echo $status_filter == 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                    <option value="completed" <?php echo $status_filter == 'completed' ? 'selected' : ''; ?>>Completed</option>
                    <option value="cancelled" <?php echo $status_filter == 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                </select>
                
                <select name="priority" class="border border-gray-300 rounded-xl px-4 py-2 text-sm focus:outline-none">
                    <option value="">All Priority</option>
                    <option value="low" <?php echo $priority_filter == 'low' ? 'selected' : ''; ?>>Low</option>
                    <option value="medium" <?php echo $priority_filter == 'medium' ? 'selected' : ''; ?>>Medium</option>
                    <option value="high" <?php echo $priority_filter == 'high' ? 'selected' : ''; ?>>High</option>
                    <option value="urgent" <?php echo $priority_filter == 'urgent' ? 'selected' : ''; ?>>Urgent</option>
                </select>
                
                <button type="submit" class="bg-gray-100 border border-gray-300 rounded-xl px-4 py-2 text-sm hover:bg-gray-200">
                    <i class="fas fa-filter text-gray-500"></i>
                </button>
                <?php if($search || $status_filter || $priority_filter || $project_filter): ?>
                <a href="manage_tasks.php" class="bg-gray-100 border border-gray-300 rounded-xl px-4 py-2 text-sm hover:bg-gray-200">
                    <i class="fas fa-times"></i> Clear
                </a>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <!-- Tasks Table -->
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Task Name</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs hide-mobile">Project</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Assigned To</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Priority</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Status</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs hide-mobile">Due Date</th>
                        <th class="text-center px-5 py-3 text-gray-600 font-medium text-xs">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(count($tasks) > 0): ?>
                        <?php foreach($tasks as $task): ?>
                        <tr class="border-b border-gray-100 hover:bg-gray-50">
                            <td class="px-5 py-3">
                                <div>
                                    <p class="font-medium text-gray-800"><?php echo htmlspecialchars($task['task_name']); ?></p>
                                    <p class="text-gray-400 text-xs hide-desktop"><?php echo htmlspecialchars($task['project_name'] ?? 'No Project'); ?></p>
                                </div>
                            </td>
                            <td class="px-5 py-3 text-gray-500 text-xs hide-mobile"><?php echo htmlspecialchars($task['project_name'] ?? 'No Project'); ?></td>
                            <td class="px-5 py-3 text-gray-500 text-xs"><?php echo htmlspecialchars($task['assigned_to_name'] ?? 'Unassigned'); ?></td>
                            <td class="px-5 py-3">
                                <span class="px-2 py-1 text-xs rounded-full 
                                    <?php echo $task['priority'] == 'urgent' ? 'bg-red-100 text-red-700' : 
                                        ($task['priority'] == 'high' ? 'bg-orange-100 text-orange-700' : 
                                        ($task['priority'] == 'medium' ? 'bg-yellow-100 text-yellow-700' : 'bg-gray-100 text-gray-700')); ?>">
                                    <?php echo ucfirst($task['priority']); ?>
                                </span>
                            </td>
                            <td class="px-5 py-3">
                                <span class="px-2 py-1 text-xs rounded-full 
                                    <?php echo $task['status'] == 'completed' ? 'bg-green-100 text-green-700' : 
                                        ($task['status'] == 'in_progress' ? 'bg-blue-100 text-blue-700' : 
                                        ($task['status'] == 'pending' ? 'bg-yellow-100 text-yellow-700' : 'bg-red-100 text-red-700')); ?>">
                                    <?php echo str_replace('_', ' ', ucfirst($task['status'])); ?>
                                </span>
                            </td>
                            <td class="px-5 py-3 text-gray-400 text-xs hide-mobile">
                                <?php 
                                if($task['due_date']) {
                                    $due_date = new DateTime($task['due_date']);
                                    $today = new DateTime();
                                    if($due_date < $today && $task['status'] != 'completed') {
                                        echo '<span class="text-red-500">Overdue</span>';
                                    } else {
                                        echo date('M d, Y', strtotime($task['due_date']));
                                    }
                                } else {
                                    echo 'No date';
                                }
                                ?>
                            </td>
                            <td class="px-5 py-3 text-center">
                                <div class="flex items-center justify-center space-x-2">
                                    <button onclick="openEditModal(<?php echo $task['id']; ?>)" class="text-blue-600 hover:text-blue-800 transition" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <a href="?delete=<?php echo $task['id']; ?>" onclick="return confirm('Are you sure you want to delete this task?')" class="text-red-500 hover:text-red-700 transition" title="Delete">
                                        <i class="fas fa-trash-alt"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="px-5 py-10 text-center text-gray-400">
                                <i class="fas fa-tasks text-3xl mb-2 block"></i>
                                <p>No tasks found</p>
                                <button onclick="openAddModal()" class="mt-3 text-[#0f2b4a] text-sm hover:underline">Create your first task</button>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add/Edit Task Modal -->
<div id="taskModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden items-center justify-center p-4" onclick="closeModal(event)">
    <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto" onclick="event.stopPropagation()">
        <div class="sticky top-0 bg-white border-b border-gray-100 px-6 py-4 flex justify-between items-center">
            <h3 id="modalTitle" class="text-lg font-semibold text-gray-800">Add New Task</h3>
            <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600 text-2xl">&times;</button>
        </div>
        
        <form method="POST" class="p-6 space-y-4" id="taskForm">
            <input type="hidden" name="task_id" id="task_id">
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="md:col-span-2">
                    <label class="block text-gray-700 text-sm font-medium mb-1">Task Name *</label>
                    <input type="text" name="task_name" id="task_name" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                </div>
                
                <div class="md:col-span-2">
                    <label class="block text-gray-700 text-sm font-medium mb-1">Description</label>
                    <textarea name="description" id="description" rows="3" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none"></textarea>
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Project</label>
                    <select name="project_id" id="project_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                        <option value="">Select Project</option>
                        <?php foreach($projects as $project): ?>
                        <option value="<?php echo $project['id']; ?>"><?php echo htmlspecialchars($project['project_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Assign To</label>
                    <select name="assigned_to" id="assigned_to" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                        <option value="">Select Worker</option>
                        <?php foreach($workers as $worker): ?>
                        <option value="<?php echo $worker['id']; ?>"><?php echo htmlspecialchars($worker['full_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Priority</label>
                    <select name="priority" id="priority" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                        <option value="low">Low</option>
                        <option value="medium">Medium</option>
                        <option value="high">High</option>
                        <option value="urgent">Urgent</option>
                    </select>
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Status</label>
                    <select name="status" id="status" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                        <option value="pending">Pending</option>
                        <option value="in_progress">In Progress</option>
                        <option value="completed">Completed</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Start Date</label>
                    <input type="date" name="start_date" id="start_date" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Due Date</label>
                    <input type="date" name="due_date" id="due_date" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Hours Worked</label>
                    <input type="number" name="hours_worked" id="hours_worked" step="0.5" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                </div>
            </div>
            
            <div class="flex gap-3 pt-4">
                <button type="submit" class="flex-1 bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white py-2 rounded-lg text-sm font-medium hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md">Save Task</button>
                <button type="button" onclick="closeModal()" class="flex-1 border border-gray-300 text-gray-700 py-2 rounded-lg text-sm font-medium hover:bg-gray-50">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openAddModal() {
        document.getElementById('modalTitle').innerText = 'Add New Task';
        document.getElementById('taskForm').reset();
        document.getElementById('task_id').value = '';
        document.getElementById('taskModal').classList.remove('hidden');
        document.getElementById('taskModal').classList.add('flex');
    }
    
    function openEditModal(taskId) {
        fetch(`?get_task=${taskId}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                document.getElementById('modalTitle').innerText = 'Edit Task';
                document.getElementById('task_id').value = data.task.id;
                document.getElementById('task_name').value = data.task.task_name;
                document.getElementById('description').value = data.task.description || '';
                document.getElementById('project_id').value = data.task.project_id || '';
                document.getElementById('assigned_to').value = data.task.assigned_to || '';
                document.getElementById('priority').value = data.task.priority;
                document.getElementById('status').value = data.task.status;
                document.getElementById('start_date').value = data.task.start_date;
                document.getElementById('due_date').value = data.task.due_date;
                document.getElementById('hours_worked').value = data.task.hours_worked || 0;
                document.getElementById('taskModal').classList.remove('hidden');
                document.getElementById('taskModal').classList.add('flex');
            }
        })
        .catch(error => console.error('Error:', error));
    }
    
    function closeModal() {
        document.getElementById('taskModal').classList.remove('flex');
        document.getElementById('taskModal').classList.add('hidden');
    }
</script>

<?php include '../../includes/footer.php'; ?>