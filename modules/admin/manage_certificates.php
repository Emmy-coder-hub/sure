<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'owner', 'ceo', 'vice_ceo', 'comptable'])) {
    header("Location: ../../auth/login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

// Create certificates table if not exists
$db->exec("CREATE TABLE IF NOT EXISTS `certificates` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(255) NOT NULL,
    `description` TEXT,
    `image_path` VARCHAR(500),
    `images` TEXT,
    `issued_by` VARCHAR(255),
    `issue_date` DATE,
    `expiry_date` DATE,
    `is_active` TINYINT DEFAULT 1,
    `sort_order` INT DEFAULT 0,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$error = '';
$success = '';
$upload_dir = '../../uploads/certificates/';
if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);

// AJAX get
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    if (isset($_GET['get_certificate']) && is_numeric($_GET['get_certificate'])) {
        $id = $_GET['get_certificate'];
        $stmt = $db->prepare("SELECT * FROM certificates WHERE id = :id");
        $stmt->bindParam(":id", $id);
        $stmt->execute();
        $cert = $stmt->fetch(PDO::FETCH_ASSOC);
        echo json_encode(['success' => !!$cert, 'certificate' => $cert]);
        exit;
    }
}

// Delete - move to trash
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delete_id = $_GET['delete'];
    try {
        $stmt = $db->prepare("SELECT * FROM certificates WHERE id = :id");
        $stmt->bindParam(":id", $delete_id);
        $stmt->execute();
        $old = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($old) {
            $db->exec("CREATE TABLE IF NOT EXISTS deleted_sections (id INT AUTO_INCREMENT PRIMARY KEY, content_type VARCHAR(50) NOT NULL DEFAULT 'homepage', section_key VARCHAR(100) DEFAULT '', title VARCHAR(255) DEFAULT '', subtitle VARCHAR(255) DEFAULT '', description TEXT, image_path VARCHAR(500), button_text VARCHAR(255) DEFAULT '', button_link VARCHAR(500) DEFAULT '', additional_data TEXT, raw_data TEXT, is_active TINYINT(1) DEFAULT 1, sort_order INT DEFAULT 0, original_tab VARCHAR(50) DEFAULT 'certificates', deleted_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $ins = $db->prepare("INSERT INTO deleted_sections (content_type, title, description, image_path, raw_data, is_active, sort_order, original_tab) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $ins->execute(['certificate', $old['title'], $old['description'] ?? '', $old['image_path'] ?? '', json_encode(['images' => $old['images'] ?? '', 'issued_by' => $old['issued_by'] ?? '', 'issue_date' => $old['issue_date'] ?? '', 'expiry_date' => $old['expiry_date'] ?? '']), $old['is_active'] ?? 1, $old['sort_order'] ?? 0, 'certificates']);
            $stmt2 = $db->prepare("DELETE FROM certificates WHERE id = :id");
            $stmt2->bindParam(":id", $delete_id);
            $stmt2->execute();
            $success = "Certificate moved to trash. <a href='manage_homepage.php?tab=deleted' style='color:#fff;text-decoration:underline;'>View Deleted</a>";
        }
    } catch (PDOException $e) {
        $error = "Error deleting: " . $e->getMessage();
    }
}

// Add/Edit
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $cert_id = $_POST['cert_id'] ?? '';
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $issued_by = trim($_POST['issued_by']);
    $issue_date = $_POST['issue_date'] ?? null;
    $expiry_date = $_POST['expiry_date'] ?? null;
    $sort_order = intval($_POST['sort_order'] ?? 0);
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if (empty($title)) {
        $error = "Please enter a certificate title.";
    } else {
        try {
            $image_path = null;
            if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
                $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, $allowed)) {
                    $filename = 'cert_' . time() . '_' . mt_rand(100,999) . '.' . $ext;
                    if (move_uploaded_file($_FILES['image']['tmp_name'], $upload_dir . $filename)) {
                        $image_path = 'uploads/certificates/' . $filename;
                    } else { $error = "Failed to upload image"; }
                } else { $error = "Invalid image format. Allowed: jpg, jpeg, png, gif, webp"; }
            } elseif (!empty($_POST['image_url'])) {
                $image_path = trim($_POST['image_url']);
            }

            $images = [];
            if (isset($_FILES['images']) && !empty($_FILES['images']['name'][0])) {
                $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                foreach ($_FILES['images']['name'] as $i => $name) {
                    if ($_FILES['images']['error'][$i] == 0) {
                        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                        if (in_array($ext, $allowed)) {
                            $filename = 'cert_' . time() . '_' . mt_rand(100,999) . '_' . $i . '.' . $ext;
                            if (move_uploaded_file($_FILES['images']['tmp_name'][$i], $upload_dir . $filename)) {
                                $images[] = 'uploads/certificates/' . $filename;
                            }
                        }
                    }
                }
            }

            if (empty($error)) {
                if ($cert_id) {
                    $query = "UPDATE certificates SET title=:title, description=:description, issued_by=:issued_by, issue_date=:issue_date, expiry_date=:expiry_date, sort_order=:sort_order, is_active=:is_active";
                    if ($image_path) $query .= ", image_path=:image_path";
                    if (!empty($images)) $query .= ", images=:images";
                    $query .= " WHERE id=:id";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(":id", $cert_id);
                } else {
                    $query = "INSERT INTO certificates (title, description, issued_by, issue_date, expiry_date, sort_order, is_active";
                    if ($image_path) $query .= ", image_path";
                    if (!empty($images)) $query .= ", images";
                    $query .= ") VALUES (:title, :description, :issued_by, :issue_date, :expiry_date, :sort_order, :is_active";
                    if ($image_path) $query .= ", :image_path";
                    if (!empty($images)) $query .= ", :images";
                    $query .= ")";
                    $stmt = $db->prepare($query);
                }
                $stmt->bindParam(":title", $title);
                $stmt->bindParam(":description", $description);
                $stmt->bindParam(":issued_by", $issued_by);
                $stmt->bindParam(":issue_date", $issue_date);
                $stmt->bindParam(":expiry_date", $expiry_date);
                $stmt->bindParam(":sort_order", $sort_order);
                $stmt->bindParam(":is_active", $is_active);
                if ($image_path) $stmt->bindParam(":image_path", $image_path);
                if (!empty($images)) {
                    $images_json = json_encode($images);
                    $stmt->bindParam(":images", $images_json);
                }
                if ($stmt->execute()) {
                    $success = $cert_id ? "Certificate updated successfully!" : "Certificate added successfully!";
                } else {
                    $error = "Failed to save certificate.";
                }
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

// Fetch certificates
$search = isset($_GET['search']) ? $_GET['search'] : '';
$query = "SELECT * FROM certificates WHERE 1=1";
if (!empty($search)) {
    $query .= " AND (title LIKE :search OR issued_by LIKE :search OR description LIKE :search)";
}
$query .= " ORDER BY sort_order ASC, created_at DESC";
$stmt = $db->prepare($query);
if (!empty($search)) {
    $search_param = "%$search%";
    $stmt->bindParam(":search", $search_param);
}
$stmt->execute();
$certificates = $stmt->fetchAll(PDO::FETCH_ASSOC);

include '../../includes/header.php';
include '../../includes/sidebar.php';
?>
<style>
.cert-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 12px; }
.cert-thumb { width: 100%; height: 120px; object-fit: cover; border-radius: 8px; border: 1px solid #e2e8f0; cursor: pointer; transition: transform 0.2s; }
.cert-thumb:hover { transform: scale(1.05); }
.upload-zone { border: 2px dashed #d1d5db; border-radius: 12px; padding: 24px; text-align: center; cursor: pointer; transition: all 0.2s; background: #fafafa; }
.upload-zone:hover, .upload-zone.dragover { border-color: #0f2b4a; background: #f0f4ff; }
.upload-zone.has-files { border-color: #22c55e; background: #f0fdf4; }
.upload-zone-icon { font-size: 36px; color: #94a3b8; margin-bottom: 8px; }
.upload-zone p { color: #64748b; font-size: 14px; margin: 0; }
.upload-zone .browse-link { color: #0f2b4a; font-weight: 600; cursor: pointer; }
.preview-grid { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 12px; }
.preview-item { position: relative; width: 100px; height: 100px; border-radius: 8px; overflow: hidden; border: 1px solid #e2e8f0; }
.preview-item img { width: 100%; height: 100%; object-fit: cover; }
.preview-item .remove-preview { position: absolute; top: 2px; right: 2px; width: 22px; height: 22px; border-radius: 50%; background: rgba(239,68,68,0.9); color: #fff; border: none; cursor: pointer; font-size: 12px; display: flex; align-items: center; justify-content: center; }
</style>

<div class="top-bar bg-white border-b border-gray-200 px-5 py-3 flex justify-between items-center sticky top-0 z-10">
    <div class="flex items-center gap-3">
        <a href="manage_homepage.php?tab=certificates" class="inline-flex items-center gap-2 text-sm text-gray-600 hover:text-gray-900 bg-gray-100 hover:bg-gray-200 rounded-lg px-3 py-2 transition"><i class="fas fa-arrow-left"></i> Back</a>
        <h1 class="text-lg font-semibold text-gray-800">Manage Certificates</h1>
    </div>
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

    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-5">
        <button onclick="openAddModal()" class="bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white px-5 py-2.5 rounded-xl text-sm font-medium flex items-center hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md shadow-[#0f2b4a]/15">
            <i class="fas fa-plus-circle mr-2"></i> Add Certificate
        </button>
        <form method="GET" class="flex">
            <input type="text" name="search" placeholder="Search certificates..." value="<?php echo htmlspecialchars($search); ?>" class="border border-gray-300 rounded-l-xl px-4 py-2 text-sm w-48 focus:outline-none focus:border-gray-400">
            <button type="submit" class="bg-gray-100 border border-l-0 border-gray-300 rounded-r-xl px-4 py-2 text-sm hover:bg-gray-200">
                <i class="fas fa-search text-gray-500"></i>
            </button>
            <?php if($search): ?>
            <a href="manage_certificates.php" class="bg-gray-100 border border-gray-300 rounded-xl px-4 py-2 text-sm hover:bg-gray-200 ml-2 flex items-center">
                <i class="fas fa-times"></i>
            </a>
            <?php endif; ?>
        </form>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Certificate</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs hide-mobile">Issued By</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs hide-mobile">Issue Date</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs hide-mobile">Expiry</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Order</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Status</th>
                        <th class="text-center px-5 py-3 text-gray-600 font-medium text-xs">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(count($certificates) > 0): ?>
                        <?php foreach($certificates as $cert): ?>
                        <tr class="border-b border-gray-100 hover:bg-gray-50">
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-3">
                                    <?php if($cert['image_path']): ?>
                                    <img src="<?php echo (strpos($cert['image_path'], 'http') === 0) ? $cert['image_path'] : ('../../' . $cert['image_path']); ?>" class="w-10 h-10 rounded object-cover">
                                    <?php else: ?>
                                    <div class="w-10 h-10 bg-gray-100 rounded flex items-center justify-center">
                                        <i class="fas fa-certificate text-gray-400"></i>
                                    </div>
                                    <?php endif; ?>
                                    <div>
                                        <p class="font-medium text-gray-800"><?php echo htmlspecialchars($cert['title']); ?></p>
                                        <p class="text-gray-400 text-xs hide-desktop"><?php echo htmlspecialchars($cert['issued_by'] ?? ''); ?></p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-3 text-gray-500 text-xs hide-mobile"><?php echo htmlspecialchars($cert['issued_by'] ?? '-'); ?></td>
                            <td class="px-5 py-3 text-gray-400 text-xs hide-mobile"><?php echo $cert['issue_date'] ? date('M d, Y', strtotime($cert['issue_date'])) : '-'; ?></td>
                            <td class="px-5 py-3 text-gray-400 text-xs hide-mobile"><?php echo $cert['expiry_date'] ? date('M d, Y', strtotime($cert['expiry_date'])) : 'No expiry'; ?></td>
                            <td class="px-5 py-3 text-gray-500 text-xs"><?php echo $cert['sort_order']; ?></td>
                            <td class="px-5 py-3">
                                <span class="px-2 py-1 text-xs rounded-full <?php echo $cert['is_active'] ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500'; ?>">
                                    <?php echo $cert['is_active'] ? 'Active' : 'Hidden'; ?>
                                </span>
                            </td>
                            <td class="px-5 py-3 text-center">
                                <div class="flex items-center justify-center space-x-2">
                                    <button onclick="openEditModal(<?php echo $cert['id']; ?>)" class="text-blue-600 hover:text-blue-800 transition" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <a href="?delete=<?php echo $cert['id']; ?>" onclick="return confirm('Delete this certificate?')" class="text-red-500 hover:text-red-700 transition" title="Delete">
                                        <i class="fas fa-trash-alt"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="px-5 py-10 text-center text-gray-400">
                                <i class="fas fa-certificate text-3xl mb-2 block"></i>
                                <p>No certificates found</p>
                                <button onclick="openAddModal()" class="mt-3 text-[#0f2b4a] text-sm hover:underline font-medium">Add your first certificate</button>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add/Edit Modal -->
<div id="certModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden items-center justify-center p-4" onclick="closeModal(event)">
    <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto" onclick="event.stopPropagation()">
        <div class="sticky top-0 bg-white border-b border-gray-100 px-6 py-4 flex justify-between items-center">
            <h3 id="modalTitle" class="text-lg font-semibold text-gray-800">Add Certificate</h3>
            <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600 text-2xl">&times;</button>
        </div>
        <form method="POST" class="p-6 space-y-4" id="certForm" enctype="multipart/form-data">
            <input type="hidden" name="cert_id" id="cert_id">
            <div>
                <label class="block text-gray-700 text-sm font-medium mb-1">Certificate Title *</label>
                <input type="text" name="title" id="title" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
            </div>
            <div>
                <label class="block text-gray-700 text-sm font-medium mb-1">Description</label>
                <textarea name="description" id="description" rows="3" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none"></textarea>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Issued By</label>
                    <input type="text" name="issued_by" id="issued_by" placeholder="e.g. RDB, MININFRA" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                </div>
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Sort Order</label>
                    <input type="number" name="sort_order" id="sort_order" value="0" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                </div>
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Issue Date</label>
                    <input type="date" name="issue_date" id="issue_date" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                </div>
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Expiry Date <span class="text-gray-400 font-normal">(optional)</span></label>
                    <input type="date" name="expiry_date" id="expiry_date" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                </div>
            </div>

            <!-- Main image upload -->
            <div>
                <label class="block text-gray-700 text-sm font-medium mb-1">Certificate Image</label>
                <input type="file" name="image" id="image" accept="image/*" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                <input type="text" name="image_url" id="image_url" placeholder="Or paste image URL..." class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none mt-2">
                <div id="currentImageWrap" class="mt-2 hidden">
                    <img id="currentImagePreview" src="" class="w-32 h-20 object-cover rounded border">
                    <p class="text-xs text-gray-400 mt-1">Current image</p>
                </div>
            </div>

            <!-- Multiple images upload with drag-drop -->
            <div>
                <label class="block text-gray-700 text-sm font-medium mb-1">Additional Images <span class="text-gray-400 font-normal">(drag & drop or click to add)</span></label>
                <div class="upload-zone" id="uploadZone">
                    <div class="upload-zone-icon"><i class="fas fa-cloud-upload-alt"></i></div>
                    <p>Drag & drop images here or <span class="browse-link" onclick="document.getElementById('imagesInput').click()">browse files</span></p>
                    <p class="text-xs text-gray-400 mt-1">JPG, PNG, GIF, WEBP accepted</p>
                    <input type="file" name="images[]" id="imagesInput" accept="image/*" multiple style="display:none">
                </div>
                <div class="preview-grid" id="previewGrid"></div>
                <div id="currentImagesWrap" class="mt-2 hidden">
                    <p class="text-xs text-gray-500 mb-1">Current additional images:</p>
                    <div id="currentImagesList" class="flex gap-2 flex-wrap"></div>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <input type="checkbox" name="is_active" id="is_active" checked class="w-4 h-4 accent-[#0f2b4a]">
                <label for="is_active" class="text-sm text-gray-700">Active / Visible on website</label>
            </div>

            <div class="flex gap-3 pt-4">
                <button type="submit" class="flex-1 bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white py-2 rounded-lg text-sm font-medium hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md">Save Certificate</button>
                <button type="button" onclick="closeModal()" class="flex-1 border border-gray-300 text-gray-700 py-2 rounded-lg text-sm font-medium hover:bg-gray-50">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
var pendingFiles = [];

// Drag & drop
var zone = document.getElementById('uploadZone');
var input = document.getElementById('imagesInput');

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
        if (!files[i].type.match('image.*')) continue;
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
            div.innerHTML = '<img src="' + e.target.result + '" alt="Preview"><button type="button" class="remove-preview" data-idx="' + idx + '"><i class="fas fa-times"></i></button>';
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
    var oldInput = document.getElementById('imagesInput');
    var newInput = document.createElement('input');
    newInput.type = 'file';
    newInput.name = 'images[]';
    newInput.id = 'imagesInput';
    newInput.accept = 'image/*';
    newInput.multiple = true;
    newInput.style.display = 'none';
    newInput.addEventListener('change', function() { handleFiles(this.files); this.value = ''; });
    oldInput.parentNode.replaceChild(newInput, oldInput);
    // Rebuild DataTransfer
    var dt = new DataTransfer();
    pendingFiles.forEach(function(f) { dt.items.add(f); });
    newInput.files = dt.files;
}

function openAddModal() {
    document.getElementById('modalTitle').innerText = 'Add Certificate';
    document.getElementById('certForm').reset();
    document.getElementById('cert_id').value = '';
    document.getElementById('currentImageWrap').classList.add('hidden');
    document.getElementById('currentImagesWrap').classList.add('hidden');
    document.getElementById('is_active').checked = true;
    pendingFiles = [];
    renderPreviews();
    document.getElementById('certModal').classList.remove('hidden');
    document.getElementById('certModal').classList.add('flex');
}

function openEditModal(certId) {
    pendingFiles = [];
    renderPreviews();
    fetch('?get_certificate=' + certId, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.success) {
            document.getElementById('modalTitle').innerText = 'Edit Certificate';
            document.getElementById('cert_id').value = data.certificate.id;
            document.getElementById('title').value = data.certificate.title;
            document.getElementById('description').value = data.certificate.description || '';
            document.getElementById('issued_by').value = data.certificate.issued_by || '';
            document.getElementById('issue_date').value = data.certificate.issue_date || '';
            document.getElementById('expiry_date').value = data.certificate.expiry_date || '';
            document.getElementById('sort_order').value = data.certificate.sort_order || 0;
            document.getElementById('is_active').checked = data.certificate.is_active == 1;

            var imgWrap = document.getElementById('currentImageWrap');
            var imgPreview = document.getElementById('currentImagePreview');
            var isExt = data.certificate.image_path && data.certificate.image_path.indexOf('http') === 0;
            document.getElementById('image_url').value = isExt ? data.certificate.image_path : '';
            if (data.certificate.image_path) {
                imgPreview.src = isExt ? data.certificate.image_path : ('../../' + data.certificate.image_path);
                imgWrap.classList.remove('hidden');
            } else { imgWrap.classList.add('hidden'); }

            var imgsWrap = document.getElementById('currentImagesWrap');
            var imgsList = document.getElementById('currentImagesList');
            imgsList.innerHTML = '';
            if (data.certificate.images) {
                try {
                    var images = JSON.parse(data.certificate.images);
                    if (images.length > 0) {
                        images.forEach(function(img) {
                            var el = document.createElement('img');
                            el.src = img.indexOf('http') === 0 ? img : ('../../' + img);
                            el.className = 'w-16 h-16 object-cover rounded border border-gray-200';
                            imgsList.appendChild(el);
                        });
                        imgsWrap.classList.remove('hidden');
                    } else { imgsWrap.classList.add('hidden'); }
                } catch(e) { imgsWrap.classList.add('hidden'); }
            } else { imgsWrap.classList.add('hidden'); }

            document.getElementById('certModal').classList.remove('hidden');
            document.getElementById('certModal').classList.add('flex');
        }
    });
}

function closeModal() {
    document.getElementById('certModal').classList.remove('flex');
    document.getElementById('certModal').classList.add('hidden');
}
</script>

<?php include '../../includes/footer.php'; ?>
