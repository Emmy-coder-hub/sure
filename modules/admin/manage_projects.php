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

// Handle AJAX request for getting project details
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    if (isset($_GET['get_project']) && is_numeric($_GET['get_project'])) {
        $id = $_GET['get_project'];
        $stmt = $db->prepare("SELECT * FROM projects WHERE id = :id");
        $stmt->bindParam(":id", $id);
        $stmt->execute();
        $project = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($project) {
            echo json_encode(['success' => true, 'project' => $project]);
        } else {
            echo json_encode(['success' => false]);
        }
        exit;
    }
}

// Handle Delete Project
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delete_id = $_GET['delete'];
    try {
        $query = "DELETE FROM projects WHERE id = :id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(":id", $delete_id);
        if ($stmt->execute()) {
            $success = "Project deleted successfully!";
        } else {
            $error = "Failed to delete project.";
        }
    } catch (PDOException $e) {
        $error = "Error deleting project: " . $e->getMessage();
    }
}

// Handle Add/Edit Project
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $project_id = $_POST['project_id'] ?? '';
    $project_name = trim($_POST['project_name']);
    $description = trim($_POST['description']);
    $location = trim($_POST['location']);
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    $budget = floatval($_POST['budget']);
    $status = $_POST['status'];
    $manager_id = $_POST['manager_id'] ?? null;
    $is_visible = isset($_POST['is_visible']) ? 1 : 0;
    
    if (empty($project_name) || empty($location)) {
        $error = "Please fill in all required fields.";
    } else {
        try {
            $upload_dir = '../../uploads/projects/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);

            $image_path = null;
            // Handle combined images/videos upload from the big upload zone
            $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'mp4', 'webm', 'mov', 'avi'];
            $images = [];
            if (isset($_FILES['images']) && !empty($_FILES['images']['name'][0])) {
                foreach ($_FILES['images']['name'] as $i => $name) {
                    if ($_FILES['images']['error'][$i] == 0) {
                        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                        if (in_array($ext, $allowed)) {
                            $filename = 'project_' . time() . '_' . mt_rand(100,999) . '_' . $i . '.' . $ext;
                            if (move_uploaded_file($_FILES['images']['tmp_name'][$i], $upload_dir . $filename)) {
                                $path = 'uploads/projects/' . $filename;
                                $images[] = $path;
                                // First file becomes the main image_path
                                if ($image_path === null) {
                                    $image_path = $path;
                                }
                            }
                        }
                    }
                }
            }
            if ($image_path === null && !empty($_POST['image_url'])) {
                $image_path = trim($_POST['image_url']);
            }

            if ($project_id) {
                $query = "UPDATE projects SET project_name=:project_name, description=:description, location=:location, 
                          start_date=:start_date, end_date=:end_date, budget=:budget, status=:status, manager_id=:manager_id, is_visible=:is_visible";
                if ($image_path) $query .= ", image_path=:image_path";
                if (!empty($images)) $query .= ", images=:images";
                $query .= " WHERE id=:id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(":id", $project_id);
            } else {
                $query = "INSERT INTO projects (project_name, description, location, start_date, end_date, budget, status, manager_id, created_by, created_at, is_visible";
                if ($image_path) $query .= ", image_path";
                if (!empty($images)) $query .= ", images";
                $query .= ") VALUES (:project_name, :description, :location, :start_date, :end_date, :budget, :status, :manager_id, :created_by, NOW(), :is_visible";
                if ($image_path) $query .= ", :image_path";
                if (!empty($images)) $query .= ", :images";
                $query .= ")";
                $stmt = $db->prepare($query);
                $stmt->bindParam(":created_by", $_SESSION['user_id']);
            }
            if ($image_path) $stmt->bindParam(":image_path", $image_path);
            if (!empty($images)) {
                $images_json = json_encode($images);
                $stmt->bindParam(":images", $images_json);
            }
            $stmt->bindParam(":is_visible", $is_visible);
            
            $stmt->bindParam(":project_name", $project_name);
            $stmt->bindParam(":description", $description);
            $stmt->bindParam(":location", $location);
            $stmt->bindParam(":start_date", $start_date);
            $stmt->bindParam(":end_date", $end_date);
            $stmt->bindParam(":budget", $budget);
            $stmt->bindParam(":status", $status);
            $stmt->bindParam(":manager_id", $manager_id);
            
            if ($stmt->execute()) {
                $success = $project_id ? "Project updated successfully!" : "Project created successfully!";
            } else {
                $error = "Failed to save project.";
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

// Get all managers for dropdown
$managers = $db->query("SELECT id, full_name FROM users WHERE role = 'manager' AND status = 'active' ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);

// Get all projects with filters
$search = isset($_GET['search']) ? $_GET['search'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';

$query = "SELECT p.*, u.full_name as manager_name 
          FROM projects p 
          LEFT JOIN users u ON p.manager_id = u.id 
          WHERE 1=1";
if (!empty($search)) {
    $query .= " AND (p.project_name LIKE :search OR p.location LIKE :search)";
}
if (!empty($status_filter)) {
    $query .= " AND p.status = :status";
}
$query .= " ORDER BY p.created_at DESC";

$stmt = $db->prepare($query);
if (!empty($search)) {
    $search_param = "%$search%";
    $stmt->bindParam(":search", $search_param);
}
if (!empty($status_filter)) {
    $stmt->bindParam(":status", $status_filter);
}
$stmt->execute();
$projects = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$total_projects = count($projects);
$total_budget = array_sum(array_column($projects, 'budget'));
$ongoing_projects = count(array_filter($projects, function($p) { return $p['status'] == 'ongoing'; }));
$completed_projects = count(array_filter($projects, function($p) { return $p['status'] == 'completed'; }));

include '../../includes/header.php';
include '../../includes/sidebar.php';
?>

<!-- Top Bar -->
<div class="top-bar bg-white border-b border-gray-200 px-5 py-3 flex justify-between items-center sticky top-0 z-10">
    <h1 class="text-lg font-semibold text-gray-800">Manage Projects</h1>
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
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-400 text-xs uppercase">Total Projects</p>
                    <p class="text-2xl font-bold text-gray-800"><?php echo $total_projects; ?></p>
                </div>
                <i class="fas fa-building text-2xl text-gray-400"></i>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-400 text-xs uppercase">Total Budget</p>
                    <p class="text-2xl font-bold text-gray-800"><?php echo number_format($total_budget); ?> RWF</p>
                </div>
                <i class="fas fa-chart-line text-2xl text-gray-400"></i>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-400 text-xs uppercase">Ongoing</p>
                    <p class="text-2xl font-bold text-green-600"><?php echo $ongoing_projects; ?></p>
                </div>
                <i class="fas fa-play-circle text-2xl text-gray-400"></i>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-400 text-xs uppercase">Completed</p>
                    <p class="text-2xl font-bold text-purple-600"><?php echo $completed_projects; ?></p>
                </div>
                <i class="fas fa-check-circle text-2xl text-gray-400"></i>
            </div>
        </div>
    </div>

    <!-- Add Project Button & Filters -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-5">
        <button onclick="openAddModal()" class="bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white px-5 py-2.5 rounded-xl text-sm font-medium flex items-center hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md shadow-[#0f2b4a]/15">
            <i class="fas fa-plus-circle mr-2"></i> Add New Project
        </button>
        
        <div class="flex flex-col sm:flex-row gap-3">
            <form method="GET" class="flex">
                <input type="text" name="search" placeholder="Search projects..." value="<?php echo htmlspecialchars($search); ?>" class="border border-gray-300 rounded-l-xl px-4 py-2 text-sm w-48 focus:outline-none focus:border-gray-400">
                <button type="submit" class="bg-gray-100 border border-l-0 border-gray-300 rounded-r-xl px-4 py-2 text-sm hover:bg-gray-200">
                    <i class="fas fa-search text-gray-500"></i>
                </button>
            </form>
            
            <form method="GET" class="flex">
                <select name="status" class="border border-gray-300 rounded-xl px-4 py-2 text-sm focus:outline-none">
                    <option value="">All Status</option>
                    <option value="planning" <?php echo $status_filter == 'planning' ? 'selected' : ''; ?>>Planning</option>
                    <option value="ongoing" <?php echo $status_filter == 'ongoing' ? 'selected' : ''; ?>>Ongoing</option>
                    <option value="completed" <?php echo $status_filter == 'completed' ? 'selected' : ''; ?>>Completed</option>
                    <option value="on_hold" <?php echo $status_filter == 'on_hold' ? 'selected' : ''; ?>>On Hold</option>
                </select>
                <button type="submit" class="bg-gray-100 border border-l-0 border-gray-300 rounded-r-xl px-4 py-2 text-sm hover:bg-gray-200 ml-1">
                    <i class="fas fa-filter text-gray-500"></i>
                </button>
                <?php if($search || $status_filter): ?>
                <a href="manage_projects.php" class="bg-gray-100 border border-gray-300 rounded-xl px-4 py-2 text-sm hover:bg-gray-200 ml-2">
                    <i class="fas fa-times"></i> Clear
                </a>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <!-- Projects Table -->
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Project Name</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs hide-mobile">Location</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Manager</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Budget</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Status</th>
                        <th class="text-center px-5 py-3 text-gray-600 font-medium text-xs">Visible</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs hide-mobile">Start Date</th>
                        <th class="text-center px-5 py-3 text-gray-600 font-medium text-xs">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(count($projects) > 0): ?>
                        <?php foreach($projects as $project): ?>
                        <tr class="border-b border-gray-100 hover:bg-gray-50">
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-3">
                                    <?php if($project['image_path']): ?>
                                    <img src="<?php echo (strpos($project['image_path'], 'http') === 0) ? $project['image_path'] : ('../../' . $project['image_path']); ?>" class="w-10 h-10 rounded object-cover">
                                    <?php else: ?>
                                    <div class="w-10 h-10 bg-gray-100 rounded flex items-center justify-center">
                                        <i class="fas fa-building text-gray-400"></i>
                                    </div>
                                    <?php endif; ?>
                                    <div>
                                        <p class="font-medium text-gray-800"><?php echo htmlspecialchars($project['project_name']); ?></p>
                                        <p class="text-gray-400 text-xs hide-desktop"><?php echo htmlspecialchars($project['location']); ?></p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-3 text-gray-500 text-xs hide-mobile"><?php echo htmlspecialchars($project['location']); ?></td>
                            <td class="px-5 py-3 text-gray-500 text-xs"><?php echo htmlspecialchars($project['manager_name'] ?? 'Unassigned'); ?></td>
                            <td class="px-5 py-3 text-gray-600 text-xs font-semibold"><?php echo number_format($project['budget'] ?? 0); ?> RWF</td>
                            <td class="px-5 py-3">
                                <span class="px-2 py-1 text-xs rounded-full 
                                    <?php echo $project['status'] == 'ongoing' ? 'bg-green-100 text-green-700' : 
                                        ($project['status'] == 'completed' ? 'bg-purple-100 text-purple-700' : 
                                        ($project['status'] == 'planning' ? 'bg-blue-100 text-blue-700' : 'bg-yellow-100 text-yellow-700')); ?>">
                                    <?php echo ucfirst($project['status'] ?? 'Planning'); ?>
                                </span>
                            </td>
                            <td class="px-5 py-3 text-center">
                                <span class="px-2 py-1 text-xs rounded-full <?php echo ($project['is_visible'] ?? 1) ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500'; ?>">
                                    <?php echo ($project['is_visible'] ?? 1) ? 'Yes' : 'No'; ?>
                                </span>
                            </td>
                            <td class="px-5 py-3 text-gray-400 text-xs hide-mobile"><?php echo date('M d, Y', strtotime($project['start_date'])); ?></td>
                            <td class="px-5 py-3 text-center">
                                <div class="flex items-center justify-center space-x-2">
                                    <button onclick="openEditModal(<?php echo $project['id']; ?>)" class="text-blue-600 hover:text-blue-800 transition" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <a href="?delete=<?php echo $project['id']; ?>" onclick="return confirm('Are you sure you want to delete this project?')" class="text-red-500 hover:text-red-700 transition" title="Delete">
                                        <i class="fas fa-trash-alt"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" class="px-5 py-10 text-center text-gray-400">
                                <i class="fas fa-building text-3xl mb-2 block"></i>
                                <p>No projects found</p>
                                <button onclick="openAddModal()" class="mt-3 text-[#0f2b4a] text-sm hover:underline font-medium">Create your first project</button>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add/Edit Project Modal -->
<div id="projectModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden items-center justify-center p-4" onclick="closeModal(event)">
    <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto" onclick="event.stopPropagation()">
        <div class="sticky top-0 bg-white border-b border-gray-100 px-6 py-4 flex justify-between items-center">
            <h3 id="modalTitle" class="text-lg font-semibold text-gray-800">Add New Project</h3>
            <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600 text-2xl">&times;</button>
        </div>
        
        <form method="POST" class="p-6 space-y-4" id="projectForm" enctype="multipart/form-data">
            <input type="hidden" name="project_id" id="project_id">

            <!-- BIG UPLOAD ZONE AT TOP -->
            <div class="md:col-span-2">
                <label class="block text-gray-700 text-sm font-medium mb-2">Upload Photos & Videos <span class="text-gray-400 font-normal">(drag & drop or click, multiple files allowed)</span></label>
                <div class="upload-zone" id="uploadZone">
                    <div class="upload-zone-icon"><i class="fas fa-cloud-upload-alt"></i></div>
                    <p class="text-base font-medium text-gray-600">Drag & drop files here</p>
                    <p class="text-sm text-gray-400 mt-1">or <span class="browse-link" onclick="document.getElementById('mediaInput').click()">browse files</span></p>
                    <p class="text-xs text-gray-400 mt-2">Supports: JPG, PNG, GIF, WEBP, MP4, WebM, MOV</p>
                    <input type="file" name="images[]" id="mediaInput" accept="image/*,video/*" multiple style="display:none">
                    <input type="hidden" name="image_url" id="image_url" value="">
                </div>
                <div class="preview-grid" id="previewGrid"></div>
                <div id="currentMediaWrap" class="mt-2 hidden">
                    <p class="text-xs text-gray-500 mb-1">Current files:</p>
                    <div id="currentMediaList" class="flex gap-2 flex-wrap"></div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="md:col-span-2">
                    <label class="block text-gray-700 text-sm font-medium mb-1">Project Name *</label>
                    <input type="text" name="project_name" id="project_name" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                </div>
                
                <div class="md:col-span-2">
                    <label class="block text-gray-700 text-sm font-medium mb-1">Description</label>
                    <textarea name="description" id="description" rows="3" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none"></textarea>
                </div>
                
                <div class="md:col-span-2">
                    <label class="block text-gray-700 text-sm font-medium mb-1">Location *</label>
                    <input type="text" name="location" id="location" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Start Date</label>
                    <input type="date" name="start_date" id="start_date" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">End Date</label>
                    <input type="date" name="end_date" id="end_date" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Budget (RWF)</label>
                    <input type="number" name="budget" id="budget" step="0.01" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Status</label>
                    <select name="status" id="status" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                        <option value="planning">Planning</option>
                        <option value="ongoing">Ongoing</option>
                        <option value="completed">Completed</option>
                        <option value="on_hold">On Hold</option>
                    </select>
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Project Manager</label>
                    <select name="manager_id" id="manager_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                        <option value="">Select Manager</option>
                        <?php foreach($managers as $manager): ?>
                        <option value="<?php echo $manager['id']; ?>"><?php echo htmlspecialchars($manager['full_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="md:col-span-2 flex items-center gap-2">
                    <input type="checkbox" name="is_visible" id="is_visible" checked class="w-4 h-4 accent-[#0f2b4a]">
                    <label for="is_visible" class="text-sm text-gray-700">Visible on public website</label>
                </div>
            </div>
            
            <div class="flex gap-3 pt-4">
                <button type="submit" class="flex-1 bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white py-2 rounded-lg text-sm font-medium hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md">Save Project</button>
                <button type="button" onclick="closeModal()" class="flex-1 border border-gray-300 text-gray-700 py-2 rounded-lg text-sm font-medium hover:bg-gray-50">Cancel</button>
            </div>
        </form>
    </div>
</div>

<style>
.upload-zone { border: 2px dashed #d1d5db; border-radius: 12px; padding: 40px 24px; text-align: center; cursor: pointer; transition: all 0.2s; background: #fafafa; }
.upload-zone:hover, .upload-zone.dragover { border-color: #0f2b4a; background: #f0f4ff; }
.upload-zone.has-files { border-color: #22c55e; background: #f0fdf4; padding: 20px 24px; }
.upload-zone-icon { font-size: 48px; color: #94a3b8; margin-bottom: 8px; }
.upload-zone .browse-link { color: #0f2b4a; font-weight: 600; cursor: pointer; }
.preview-grid { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 12px; }
.preview-item { position: relative; width: 120px; height: 120px; border-radius: 10px; overflow: hidden; border: 1px solid #e2e8f0; background: #f8fafc; }
.preview-item img, .preview-item video { width: 100%; height: 100%; object-fit: cover; }
.preview-item .file-type-badge { position: absolute; bottom: 4px; left: 4px; background: rgba(0,0,0,0.65); color: #fff; font-size: 10px; padding: 2px 6px; border-radius: 4px; }
.preview-item .remove-preview { position: absolute; top: 4px; right: 4px; width: 24px; height: 24px; border-radius: 50%; background: rgba(239,68,68,0.9); color: #fff; border: none; cursor: pointer; font-size: 12px; display: flex; align-items: center; justify-content: center; }
.preview-item .play-icon { position: absolute; top: 50%; left: 50%; transform: translate(-50%,-50%); color: #fff; font-size: 28px; opacity: 0.8; text-shadow: 0 2px 8px rgba(0,0,0,0.4); }
</style>

<script>
var pendingFiles = [];
var zone = document.getElementById('uploadZone');
var input = document.getElementById('mediaInput');

zone.addEventListener('click', function(e) {
    if (e.target.tagName !== 'INPUT') input.click();
});
zone.addEventListener('dragover', function(e) { e.preventDefault(); this.classList.add('dragover'); });
zone.addEventListener('dragleave', function() { this.classList.remove('dragover'); });
zone.addEventListener('drop', function(e) {
    e.preventDefault(); this.classList.remove('dragover');
    handleFiles(e.dataTransfer.files);
});
input.addEventListener('change', function() { handleFiles(this.files); this.value = ''; });

function handleFiles(files) {
    for (var i = 0; i < files.length; i++) {
        if (!files[i].type.match('image.*') && !files[i].type.match('video.*')) continue;
        pendingFiles.push(files[i]);
    }
    renderPreviews();
}

function renderPreviews() {
    var grid = document.getElementById('previewGrid');
    grid.innerHTML = '';
    if (pendingFiles.length === 0) { zone.classList.remove('has-files'); return; }
    zone.classList.add('has-files');
    pendingFiles.forEach(function(file, idx) {
        var reader = new FileReader();
        reader.onload = function(e) {
            var div = document.createElement('div');
            div.className = 'preview-item';
            var isVideo = file.type.match('video.*');
            var content = isVideo
                ? '<video src="' + e.target.result + '"></video><div class="play-icon"><i class="fas fa-play-circle"></i></div>'
                : '<img src="' + e.target.result + '" alt="Preview">';
            var ext = file.name.split('.').pop().toUpperCase();
            div.innerHTML = content + '<div class="file-type-badge">' + ext + '</div><button type="button" class="remove-preview" data-idx="' + idx + '"><i class="fas fa-times"></i></button>';
            div.querySelector('.remove-preview').addEventListener('click', function() {
                pendingFiles.splice(parseInt(this.dataset.idx), 1);
                renderPreviews();
                rebuildFileInput();
            });
            grid.appendChild(div);
        };
        reader.readAsDataURL(file);
    });
    rebuildFileInput();
}

function rebuildFileInput() {
    var oldInput = document.getElementById('mediaInput');
    var newInput = document.createElement('input');
    newInput.type = 'file';
    newInput.name = 'images[]';
    newInput.id = 'mediaInput';
    newInput.accept = 'image/*,video/*';
    newInput.multiple = true;
    newInput.style.display = 'none';
    newInput.addEventListener('change', function() { handleFiles(this.files); this.value = ''; });
    oldInput.parentNode.replaceChild(newInput, oldInput);
    var dt = new DataTransfer();
    pendingFiles.forEach(function(f) { if (dt.items) dt.items.add(f); });
    if (dt.files.length > 0) newInput.files = dt.files;
}

function openAddModal() {
    document.getElementById('modalTitle').innerText = 'Add New Project';
    document.getElementById('projectForm').reset();
    document.getElementById('project_id').value = '';
    document.getElementById('currentMediaWrap').classList.add('hidden');
    document.getElementById('is_visible').checked = true;
    pendingFiles = [];
    renderPreviews();
    document.getElementById('projectModal').classList.remove('hidden');
    document.getElementById('projectModal').classList.add('flex');
}

function openEditModal(projectId) {
    pendingFiles = [];
    renderPreviews();
    fetch(`?get_project=${projectId}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            document.getElementById('modalTitle').innerText = 'Edit Project';
            document.getElementById('project_id').value = data.project.id;
            document.getElementById('project_name').value = data.project.project_name;
            document.getElementById('description').value = data.project.description || '';
            document.getElementById('location').value = data.project.location;
            document.getElementById('start_date').value = data.project.start_date;
            document.getElementById('end_date').value = data.project.end_date;
            document.getElementById('budget').value = data.project.budget;
            document.getElementById('status').value = data.project.status;
            document.getElementById('manager_id').value = data.project.manager_id || '';
            document.getElementById('is_visible').checked = data.project.is_visible == 1;
            document.getElementById('image_url').value = data.project.image_path && data.project.image_path.startsWith('http') ? data.project.image_path : '';

            // Show current media files
            var mediaWrap = document.getElementById('currentMediaWrap');
            var mediaList = document.getElementById('currentMediaList');
            mediaList.innerHTML = '';
            var allPaths = [];
            if (data.project.image_path && !data.project.image_path.startsWith('http')) allPaths.push(data.project.image_path);
            if (data.project.images) {
                try {
                    var extra = JSON.parse(data.project.images);
                    extra.forEach(function(p) { if (allPaths.indexOf(p) === -1) allPaths.push(p); });
                } catch(e) {}
            }
            if (allPaths.length > 0) {
                allPaths.forEach(function(p) {
                    var isVid = p.match(/\.(mp4|webm|mov|avi)$/i);
                    var el = isVid ? document.createElement('div') : document.createElement('img');
                    if (isVid) {
                        el.innerHTML = '<video src="' + ('../../' + p) + '" class="w-20 h-16 object-cover rounded border border-gray-200"></video><span style="position:absolute;bottom:2px;left:2px;background:rgba(0,0,0,0.6);color:#fff;font-size:9px;padding:1px 4px;border-radius:3px;">VIDEO</span>';
                        el.className = 'relative';
                    } else {
                        el.src = p.startsWith('http') ? p : ('../../' + p);
                        el.className = 'w-20 h-16 object-cover rounded border border-gray-200';
                    }
                    mediaList.appendChild(el);
                });
                mediaWrap.classList.remove('hidden');
            } else {
                mediaWrap.classList.add('hidden');
            }

            document.getElementById('projectModal').classList.remove('hidden');
            document.getElementById('projectModal').classList.add('flex');
        }
    })
    .catch(error => console.error('Error:', error));
}

function closeModal() {
    document.getElementById('projectModal').classList.remove('flex');
    document.getElementById('projectModal').classList.add('hidden');
}
</script>

<?php include '../../includes/footer.php'; ?>