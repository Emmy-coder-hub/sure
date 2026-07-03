<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';
redirectIfNotAuthorized(['manager']);

$database = new Database();
$db = $database->getConnection();

$manager_id = $_SESSION['user_id'];
$error = '';
$success = '';

if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    if (isset($_GET['get_project']) && is_numeric($_GET['get_project'])) {
        $id = $_GET['get_project'];
        $stmt = $db->prepare("SELECT * FROM projects WHERE id = :id AND manager_id = :mid");
        $stmt->bindParam(":id", $id);
        $stmt->bindParam(":mid", $manager_id);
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

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delete_id = $_GET['delete'];
    try {
        $stmt = $db->prepare("DELETE FROM projects WHERE id = :id AND manager_id = :mid");
        $stmt->bindParam(":id", $delete_id);
        $stmt->bindParam(":mid", $manager_id);
        if ($stmt->execute()) {
            $success = "Project deleted successfully!";
        } else {
            $error = "Failed to delete project.";
        }
    } catch (PDOException $e) {
        $error = "Error deleting project: " . $e->getMessage();
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $project_id = $_POST['project_id'] ?? '';
    $project_name = trim($_POST['project_name']);
    $description = trim($_POST['description']);
    $location = trim($_POST['location']);
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    $budget = floatval($_POST['budget']);
    $status = $_POST['status'];

    if (empty($project_name) || empty($location)) {
        $error = "Please fill in all required fields.";
    } else {
        try {
            $upload_dir = '../../uploads/projects/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);

            $image_path = null;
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
                          start_date=:start_date, end_date=:end_date, budget=:budget, status=:status";
                if ($image_path) $query .= ", image_path=:image_path";
                if (!empty($images)) $query .= ", images=:images";
                $query .= " WHERE id=:id AND manager_id=:mid";
                $stmt = $db->prepare($query);
                $stmt->bindParam(":id", $project_id);
                $stmt->bindParam(":mid", $manager_id);
            } else {
                $query = "INSERT INTO projects (project_name, description, location, start_date, end_date, budget, status, manager_id, created_by, created_at";
                if ($image_path) $query .= ", image_path";
                if (!empty($images)) $query .= ", images";
                $query .= ") VALUES (:project_name, :description, :location, :start_date, :end_date, :budget, :status, :manager_id, :created_by, NOW()";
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

$search = isset($_GET['search']) ? $_GET['search'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';

$query = "SELECT p.*, u.full_name as manager_name 
          FROM projects p 
          LEFT JOIN users u ON p.manager_id = u.id 
          WHERE p.manager_id = :manager_id";
if (!empty($search)) {
    $query .= " AND (p.project_name LIKE :search OR p.location LIKE :search)";
}
if (!empty($status_filter)) {
    $query .= " AND p.status = :status";
}
$query .= " ORDER BY p.created_at DESC";

$stmt = $db->prepare($query);
$stmt->bindParam(":manager_id", $manager_id);
if (!empty($search)) {
    $search_param = "%$search%";
    $stmt->bindParam(":search", $search_param);
}
if (!empty($status_filter)) {
    $stmt->bindParam(":status", $status_filter);
}
$stmt->execute();
$projects = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_projects = count($projects);
$total_budget = array_sum(array_column($projects, 'budget'));
$ongoing_projects = count(array_filter($projects, function($p) { return $p['status'] == 'ongoing'; }));
$completed_projects = count(array_filter($projects, function($p) { return $p['status'] == 'completed'; }));
?>
<div class="px-4 sm:px-6 lg:px-8 py-8 w-full max-w-7xl mx-auto">
    <?php if($success): ?>
    <div class="bg-green-50 border border-green-200 rounded-xl p-4 mb-6">
        <p class="text-green-700 text-sm font-medium"><?php echo $success; ?></p>
    </div>
    <?php endif; ?>
    <?php if($error): ?>
    <div class="bg-red-50 border border-red-200 rounded-xl p-4 mb-6">
        <p class="text-red-700 text-sm font-medium"><?php echo $error; ?></p>
    </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
        <div class="bg-white rounded-xl border border-gray-200 p-5 shadow-sm">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-400 text-xs uppercase tracking-wide font-semibold">Total Projects</p>
                    <p class="text-2xl font-bold text-gray-800 mt-1"><?php echo $total_projects; ?></p>
                </div>
                <div class="w-12 h-12 bg-blue-50 rounded-xl flex items-center justify-center">
                    <i class="fas fa-building text-blue-500 text-xl"></i>
                </div>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-5 shadow-sm">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-400 text-xs uppercase tracking-wide font-semibold">Total Budget</p>
                    <p class="text-2xl font-bold text-gray-800 mt-1"><?php echo number_format($total_budget); ?> RWF</p>
                </div>
                <div class="w-12 h-12 bg-green-50 rounded-xl flex items-center justify-center">
                    <i class="fas fa-chart-line text-green-500 text-xl"></i>
                </div>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-5 shadow-sm">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-400 text-xs uppercase tracking-wide font-semibold">Ongoing</p>
                    <p class="text-2xl font-bold text-green-600 mt-1"><?php echo $ongoing_projects; ?></p>
                </div>
                <div class="w-12 h-12 bg-teal-50 rounded-xl flex items-center justify-center">
                    <i class="fas fa-play-circle text-teal-500 text-xl"></i>
                </div>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-5 shadow-sm">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-400 text-xs uppercase tracking-wide font-semibold">Completed</p>
                    <p class="text-2xl font-bold text-purple-600 mt-1"><?php echo $completed_projects; ?></p>
                </div>
                <div class="w-12 h-12 bg-purple-50 rounded-xl flex items-center justify-center">
                    <i class="fas fa-check-circle text-purple-500 text-xl"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-6">
        <button onclick="openAddModal()" class="bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white px-5 py-2.5 rounded-xl text-sm font-medium flex items-center hover:from-[#0a1f38] hover:to-[#0f2b4a] transition-all shadow-md shadow-[#0f2b4a]/15 hover:shadow-lg">
            <i class="fas fa-plus-circle mr-2"></i> Add New Project
        </button>
        <div class="flex flex-col sm:flex-row gap-3">
            <form method="GET" class="flex">
                <input type="text" name="search" placeholder="Search projects..." value="<?php echo htmlspecialchars($search); ?>" class="border border-gray-300 rounded-l-xl px-4 py-2 text-sm w-48 focus:outline-none focus:border-gray-400">
                <button type="submit" class="bg-gray-100 border border-l-0 border-gray-300 rounded-r-xl px-4 py-2 text-sm hover:bg-gray-200 transition">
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
                <button type="submit" class="bg-gray-100 border border-l-0 border-gray-300 rounded-r-xl px-4 py-2 text-sm hover:bg-gray-200 transition ml-1">
                    <i class="fas fa-filter text-gray-500"></i>
                </button>
                <?php if($search || $status_filter): ?>
                <a href="index.php?page=projects" class="bg-gray-100 border border-gray-300 rounded-xl px-4 py-2 text-sm hover:bg-gray-200 transition ml-2">
                    <i class="fas fa-times"></i> Clear
                </a>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="text-left px-5 py-3 text-gray-600 font-semibold text-xs uppercase tracking-wider">Project Name</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-semibold text-xs uppercase tracking-wider hide-mobile">Location</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-semibold text-xs uppercase tracking-wider">Budget</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-semibold text-xs uppercase tracking-wider">Status</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-semibold text-xs uppercase tracking-wider hide-mobile">Start Date</th>
                        <th class="text-center px-5 py-3 text-gray-600 font-semibold text-xs uppercase tracking-wider">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(count($projects) > 0): ?>
                        <?php foreach($projects as $project): ?>
                        <tr class="border-b border-gray-100 hover:bg-gray-50 transition">
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-3">
                                    <?php if($project['image_path']): ?>
                                    <img src="<?php echo (strpos($project['image_path'], 'http') === 0) ? $project['image_path'] : ('../../' . $project['image_path']); ?>" class="w-10 h-10 rounded-lg object-cover shadow-sm">
                                    <?php else: ?>
                                    <div class="w-10 h-10 bg-gray-100 rounded-lg flex items-center justify-center">
                                        <i class="fas fa-building text-gray-400"></i>
                                    </div>
                                    <?php endif; ?>
                                    <div>
                                        <p class="font-semibold text-gray-800"><?php echo htmlspecialchars($project['project_name']); ?></p>
                                        <p class="text-gray-400 text-xs hide-desktop"><?php echo htmlspecialchars($project['location']); ?></p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-3 text-gray-500 hide-mobile"><?php echo htmlspecialchars($project['location']); ?></td>
                            <td class="px-5 py-3 text-gray-700 font-semibold"><?php echo number_format($project['budget'] ?? 0); ?> RWF</td>
                            <td class="px-5 py-3">
                                <span class="px-2.5 py-1 text-xs rounded-full font-medium 
                                    <?php echo $project['status'] == 'ongoing' ? 'bg-green-100 text-green-700' : 
                                        ($project['status'] == 'completed' ? 'bg-purple-100 text-purple-700' : 
                                        ($project['status'] == 'planning' ? 'bg-blue-100 text-blue-700' : 'bg-yellow-100 text-yellow-700')); ?>">
                                    <?php echo ucfirst($project['status'] ?? 'Planning'); ?>
                                </span>
                            </td>
                            <td class="px-5 py-3 text-gray-400 hide-mobile"><?php echo date('M d, Y', strtotime($project['start_date'])); ?></td>
                            <td class="px-5 py-3 text-center">
                                <div class="flex items-center justify-center space-x-3">
                                    <button onclick="openEditModal(<?php echo $project['id']; ?>)" class="text-blue-600 hover:text-blue-800 transition" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <a href="index.php?page=projects&delete=<?php echo $project['id']; ?>" onclick="return confirm('Are you sure you want to delete this project?')" class="text-red-500 hover:text-red-700 transition" title="Delete">
                                        <i class="fas fa-trash-alt"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="px-5 py-16 text-center text-gray-400">
                                <div class="w-16 h-16 bg-gray-50 rounded-xl flex items-center justify-center mx-auto mb-4">
                                    <i class="fas fa-building text-3xl text-gray-300"></i>
                                </div>
                                <p class="text-lg font-medium text-gray-500 mb-1">No projects yet</p>
                                <p class="text-sm text-gray-400 mb-4">Create your first project to get started</p>
                                <button onclick="openAddModal()" class="bg-[#0f2b4a] text-white px-5 py-2 rounded-xl text-sm font-medium hover:bg-[#0a1f38] transition shadow-md">
                                    <i class="fas fa-plus-circle mr-1"></i> Create Project
                                </button>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div id="projectModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden items-center justify-center p-4" onclick="closeModal(event)">
    <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto shadow-2xl" onclick="event.stopPropagation()">
        <div class="sticky top-0 bg-white border-b border-gray-100 px-6 py-4 flex justify-between items-center rounded-t-2xl">
            <h3 id="modalTitle" class="text-lg font-semibold text-gray-800">Add New Project</h3>
            <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600 text-2xl leading-none">&times;</button>
        </div>
        <form method="POST" class="p-6 space-y-5" id="projectForm" enctype="multipart/form-data">
            <input type="hidden" name="project_id" id="project_id">

            <div>
                <label class="block text-gray-700 text-sm font-medium mb-2">Upload Photos & Videos <span class="text-gray-400 font-normal">(multiple files allowed)</span></label>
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

            <div>
                <label class="block text-gray-700 text-sm font-medium mb-1">Project Name *</label>
                <input type="text" name="project_name" id="project_name" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl focus:border-gray-400 focus:outline-none transition">
            </div>

            <div>
                <label class="block text-gray-700 text-sm font-medium mb-1">Description</label>
                <textarea name="description" id="description" rows="3" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl focus:border-gray-400 focus:outline-none transition"></textarea>
            </div>

            <div>
                <label class="block text-gray-700 text-sm font-medium mb-1">Location *</label>
                <input type="text" name="location" id="location" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl focus:border-gray-400 focus:outline-none transition">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Start Date</label>
                    <input type="date" name="start_date" id="start_date" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl focus:border-gray-400 focus:outline-none transition">
                </div>
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">End Date</label>
                    <input type="date" name="end_date" id="end_date" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl focus:border-gray-400 focus:outline-none transition">
                </div>
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Budget (RWF)</label>
                    <input type="number" name="budget" id="budget" step="0.01" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl focus:border-gray-400 focus:outline-none transition">
                </div>
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Status</label>
                    <select name="status" id="status" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl focus:border-gray-400 focus:outline-none transition">
                        <option value="planning">Planning</option>
                        <option value="ongoing">Ongoing</option>
                        <option value="completed">Completed</option>
                        <option value="on_hold">On Hold</option>
                    </select>
                </div>
            </div>

            <div class="flex gap-3 pt-2">
                <button type="submit" class="flex-1 bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white py-2.5 rounded-xl text-sm font-medium hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md">Save Project</button>
                <button type="button" onclick="closeModal()" class="flex-1 border border-gray-300 text-gray-700 py-2.5 rounded-xl text-sm font-medium hover:bg-gray-50 transition">Cancel</button>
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
.hide-mobile { display: none; }
@media (min-width: 640px) { .hide-mobile { display: table-cell; } .hide-desktop { display: none; } }
</style>

<script>
var pendingFiles = [];
var zone = document.getElementById('uploadZone');
var input = document.getElementById('mediaInput');

if (zone) {
    zone.addEventListener('click', function(e) {
        if (e.target.tagName !== 'INPUT') input.click();
    });
    zone.addEventListener('dragover', function(e) { e.preventDefault(); this.classList.add('dragover'); });
    zone.addEventListener('dragleave', function() { this.classList.remove('dragover'); });
    zone.addEventListener('drop', function(e) {
        e.preventDefault(); this.classList.remove('dragover');
        handleFiles(e.dataTransfer.files);
    });
}
if (input) {
    input.addEventListener('change', function() { handleFiles(this.files); this.value = ''; });
}

function handleFiles(files) {
    for (var i = 0; i < files.length; i++) {
        if (!files[i].type.match('image.*') && !files[i].type.match('video.*')) continue;
        pendingFiles.push(files[i]);
    }
    renderPreviews();
}

function renderPreviews() {
    var grid = document.getElementById('previewGrid');
    if (!grid) return;
    grid.innerHTML = '';
    if (pendingFiles.length === 0) { if (zone) zone.classList.remove('has-files'); return; }
    if (zone) zone.classList.add('has-files');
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
    if (!oldInput) return;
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
    pendingFiles = [];
    renderPreviews();
    document.getElementById('projectModal').classList.remove('hidden');
    document.getElementById('projectModal').classList.add('flex');
}

function openEditModal(projectId) {
    pendingFiles = [];
    renderPreviews();
    fetch('index.php?page=projects&get_project=' + projectId, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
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
            document.getElementById('image_url').value = data.project.image_path && data.project.image_path.startsWith('http') ? data.project.image_path : '';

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
                    if (isVid) {
                        var el = document.createElement('div');
                        el.innerHTML = '<video src="' + ('../../' + p) + '" class="w-20 h-16 object-cover rounded border border-gray-200"></video><span style="position:absolute;bottom:2px;left:2px;background:rgba(0,0,0,0.6);color:#fff;font-size:9px;padding:1px 4px;border-radius:3px;">VIDEO</span>';
                        el.className = 'relative inline-block';
                        mediaList.appendChild(el);
                    } else {
                        var img = document.createElement('img');
                        img.src = p.startsWith('http') ? p : ('../../' + p);
                        img.className = 'w-20 h-16 object-cover rounded border border-gray-200';
                        mediaList.appendChild(img);
                    }
                });
                mediaWrap.classList.remove('hidden');
            } else {
                mediaWrap.classList.add('hidden');
            }

            document.getElementById('projectModal').classList.remove('hidden');
            document.getElementById('projectModal').classList.add('flex');
        } else {
            alert('Project not found or access denied.');
        }
    })
    .catch(function(err) { console.error('Error:', err); });
}

function closeModal() {
    var modal = document.getElementById('projectModal');
    if (modal) {
        modal.classList.remove('flex');
        modal.classList.add('hidden');
    }
}
</script>
