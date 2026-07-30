<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'owner', 'ceo', 'vice_ceo', 'manager'])) {
    header("Location: ../../auth/login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

try {
    $db->exec("CREATE TABLE IF NOT EXISTS blogs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        excerpt TEXT,
        content LONGTEXT,
        category VARCHAR(100),
        author VARCHAR(255),
        image_path VARCHAR(500),
        images TEXT,
        is_active TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (PDOException $e) {}

$error = '';
$success = '';

$upload_dir = '../../uploads/blogs/';
if (!is_dir($upload_dir)) @mkdir($upload_dir, 0777, true);

if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    if (isset($_GET['get_blog']) && is_numeric($_GET['get_blog'])) {
        $id = $_GET['get_blog'];
        $stmt = $db->prepare("SELECT * FROM blogs WHERE id = :id");
        $stmt->bindParam(":id", $id);
        $stmt->execute();
        $blog = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($blog) {
            echo json_encode(['success' => true, 'blog' => $blog]);
        } else {
            echo json_encode(['success' => false]);
        }
        exit;
    }
}

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delete_id = $_GET['delete'];
    try {
        $sel = $db->prepare("SELECT * FROM blogs WHERE id = ?");
        $sel->execute([$delete_id]);
        $blog = $sel->fetch(PDO::FETCH_ASSOC);
        if ($blog) {
            if ($blog['image_path'] && file_exists('../../' . $blog['image_path'])) {
                @unlink('../../' . $blog['image_path']);
            }
            $stmt = $db->prepare("DELETE FROM blogs WHERE id = :id");
            $stmt->bindParam(":id", $delete_id);
            $stmt->execute();
            $success = "Blog deleted successfully.";
        }
    } catch (PDOException $e) {
        $error = "Error deleting blog: " . $e->getMessage();
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $blog_id = $_POST['blog_id'] ?? '';
    $title = trim($_POST['title'] ?? '');
    $excerpt = trim($_POST['excerpt'] ?? '');
    $content = trim($_POST['content'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $author = trim($_POST['author'] ?? '');
    $sort_order = intval($_POST['sort_order'] ?? 0);
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if (empty($title)) {
        $error = "Please fill in the blog title.";
    } else {
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $image_path = null;
        $images = [];

        if (isset($_FILES['images']) && !empty($_FILES['images']['name'][0])) {
            foreach ($_FILES['images']['name'] as $i => $name) {
                if ($_FILES['images']['error'][$i] == 0) {
                    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                    if (in_array($ext, $allowed)) {
                        $filename = 'blog_' . time() . '_' . mt_rand(100,999) . '_' . $i . '.' . $ext;
                        if (move_uploaded_file($_FILES['images']['tmp_name'][$i], $upload_dir . $filename)) {
                            $path = 'uploads/blogs/' . $filename;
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

        try {
            if ($blog_id) {
                $query = "UPDATE blogs SET title=:title, excerpt=:excerpt, content=:content, category=:category, author=:author, is_active=:is_active";
                if ($image_path) $query .= ", image_path=:image_path";
                if (!empty($images)) $query .= ", images=:images";
                $query .= " WHERE id=:id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(":id", $blog_id);
            } else {
                $query = "INSERT INTO blogs (title, excerpt, content, category, author, is_active";
                if ($image_path) $query .= ", image_path";
                if (!empty($images)) $query .= ", images";
                $query .= ") VALUES (:title, :excerpt, :content, :category, :author, :is_active";
                if ($image_path) $query .= ", :image_path";
                if (!empty($images)) $query .= ", :images";
                $query .= ")";
                $stmt = $db->prepare($query);
            }

            $stmt->bindParam(":title", $title);
            $stmt->bindParam(":excerpt", $excerpt);
            $stmt->bindParam(":content", $content);
            $stmt->bindParam(":category", $category);
            $stmt->bindParam(":author", $author);
            $stmt->bindParam(":is_active", $is_active);
            if ($image_path) $stmt->bindParam(":image_path", $image_path);
            if (!empty($images)) {
                $images_json = json_encode($images);
                $stmt->bindParam(":images", $images_json);
            }

            if ($stmt->execute()) {
                $success = $blog_id ? "Blog updated successfully!" : "Blog created successfully!";
            } else {
                $error = "Failed to save blog.";
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

$search = isset($_GET['search']) ? $_GET['search'] : '';
$query = "SELECT * FROM blogs WHERE 1=1";
if (!empty($search)) {
    $query .= " AND (title LIKE :search OR excerpt LIKE :search OR category LIKE :search)";
}
$query .= " ORDER BY created_at DESC";
$stmt = $db->prepare($query);
if (!empty($search)) {
    $search_param = "%$search%";
    $stmt->bindParam(":search", $search_param);
}
$stmt->execute();
$blogs = $stmt->fetchAll(PDO::FETCH_ASSOC);

include '../../includes/header.php';
include '../../includes/sidebar.php';
?>
<div class="top-bar bg-white border-b border-gray-200 px-5 py-3 flex justify-between items-center sticky top-0 z-10">
    <div class="flex items-center gap-3">
        <a href="manage_homepage.php?tab=blogs" class="inline-flex items-center gap-2 text-sm text-gray-600 hover:text-gray-900 bg-gray-100 hover:bg-gray-200 rounded-lg px-3 py-2 transition"><i class="fas fa-arrow-left"></i> Back</a>
        <h1 class="text-lg font-semibold text-gray-800">Manage Blogs</h1>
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
            <i class="fas fa-plus-circle mr-2"></i> Add New Blog
        </button>
        <form method="GET" class="flex">
            <input type="text" name="search" placeholder="Search blogs..." value="<?php echo htmlspecialchars($search); ?>" class="border border-gray-300 rounded-l-xl px-4 py-2 text-sm w-48 focus:outline-none focus:border-gray-400">
            <button type="submit" class="bg-gray-100 border border-l-0 border-gray-300 rounded-r-xl px-4 py-2 text-sm hover:bg-gray-200">
                <i class="fas fa-search text-gray-500"></i>
            </button>
            <?php if($search): ?>
            <a href="manage_blogs.php" class="bg-gray-100 border border-gray-300 rounded-xl px-4 py-2 text-sm hover:bg-gray-200 ml-2 flex items-center">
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
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Blog</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs hide-mobile">Category</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs hide-mobile">Author</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Status</th>
                        <th class="text-center px-5 py-3 text-gray-600 font-medium text-xs">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(count($blogs) > 0): ?>
                        <?php foreach($blogs as $blg): ?>
                        <tr class="border-b border-gray-100 hover:bg-gray-50">
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-3">
                                    <?php if($blg['image_path']): ?>
                                    <img src="<?php echo (strpos($blg['image_path'], 'http') === 0) ? $blg['image_path'] : ('../../' . $blg['image_path']); ?>" class="w-10 h-10 rounded object-cover">
                                    <?php else: ?>
                                    <div class="w-10 h-10 bg-gray-100 rounded flex items-center justify-center">
                                        <i class="fas fa-newspaper text-gray-400"></i>
                                    </div>
                                    <?php endif; ?>
                                    <div>
                                        <p class="font-medium text-gray-800"><?php echo htmlspecialchars($blg['title']); ?></p>
                                        <p class="text-gray-400 text-xs"><?php echo date('M d, Y', strtotime($blg['created_at'])); ?></p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-3 hide-mobile">
                                <?php if($blg['category']): ?>
                                <span class="inline-block bg-gray-100 text-gray-600 text-xs font-medium px-2.5 py-1 rounded-full"><?php echo htmlspecialchars($blg['category']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-3 text-gray-500 text-xs hide-mobile"><?php echo htmlspecialchars($blg['author'] ?: '-'); ?></td>
                            <td class="px-5 py-3">
                                <span class="px-2 py-1 text-xs rounded-full <?php echo $blg['is_active'] ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500'; ?>">
                                    <?php echo $blg['is_active'] ? 'Published' : 'Draft'; ?>
                                </span>
                            </td>
                            <td class="px-5 py-3 text-center">
                                <div class="flex items-center justify-center space-x-2">
                                    <button onclick="openEditModal(<?php echo $blg['id']; ?>)" class="text-blue-600 hover:text-blue-800 transition" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <a href="?delete=<?php echo $blg['id']; ?>" onclick="return confirm('Are you sure you want to delete this blog?')" class="text-red-500 hover:text-red-700 transition" title="Delete">
                                        <i class="fas fa-trash-alt"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="px-5 py-10 text-center text-gray-400">
                                <i class="fas fa-newspaper text-3xl mb-2 block"></i>
                                <p>No blogs found</p>
                                <button onclick="openAddModal()" class="mt-3 text-[#0f2b4a] text-sm hover:underline">Write your first blog</button>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div id="blogModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden items-center justify-center p-4" onclick="closeModal(event)">
    <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto" onclick="event.stopPropagation()">
        <div class="sticky top-0 bg-white border-b border-gray-100 px-6 py-4 flex justify-between items-center">
            <h3 id="modalTitle" class="text-lg font-semibold text-gray-800">Add New Blog</h3>
            <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600 text-2xl">&times;</button>
        </div>
        <form method="POST" class="p-6 space-y-4" id="blogForm" enctype="multipart/form-data">
            <input type="hidden" name="blog_id" id="blog_id">

            <div>
                <label class="block text-gray-700 text-sm font-medium mb-2">Featured Image</label>
                <div class="upload-zone" id="uploadZone">
                    <div class="upload-zone-icon"><i class="fas fa-cloud-upload-alt"></i></div>
                    <p class="text-base font-medium text-gray-600">Drag & drop image here</p>
                    <p class="text-sm text-gray-400 mt-1">or <span class="browse-link" onclick="document.getElementById('mediaInput').click()">browse files</span></p>
                    <p class="text-xs text-gray-400 mt-2">Supports: JPG, PNG, GIF, WEBP</p>
                    <input type="file" name="images[]" id="mediaInput" accept="image/*" multiple style="display:none">
                    <input type="hidden" name="image_url" id="image_url" value="">
                </div>
                <div class="preview-grid" id="previewGrid"></div>
                <div id="currentMediaWrap" class="mt-2 hidden">
                    <p class="text-xs text-gray-500 mb-1">Current image:</p>
                    <div id="currentMediaList" class="flex gap-2 flex-wrap"></div>
                </div>
            </div>

            <div>
                <label class="block text-gray-700 text-sm font-medium mb-1">Title *</label>
                <input type="text" name="title" id="title" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
            </div>
            <div>
                <label class="block text-gray-700 text-sm font-medium mb-1">Excerpt</label>
                <textarea name="excerpt" id="excerpt" rows="2" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none" placeholder="Short summary of the blog post..."></textarea>
            </div>
            <div>
                <label class="block text-gray-700 text-sm font-medium mb-1">Content *</label>
                <textarea name="content" id="content" rows="10" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none" placeholder="Write your blog content here..."></textarea>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Category</label>
                    <input type="text" name="category" id="category" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none" placeholder="e.g. Construction Tips">
                </div>
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Author</label>
                    <input type="text" name="author" id="author" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none" placeholder="e.g. John Doe">
                </div>
            </div>
            <div class="flex items-center gap-2">
                <input type="checkbox" name="is_active" id="is_active" checked class="w-4 h-4 accent-[#0f2b4a]">
                <label for="is_active" class="text-sm text-gray-700">Published</label>
            </div>
            <div class="flex gap-3 pt-4">
                <button type="submit" class="flex-1 bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white py-2 rounded-lg text-sm font-medium hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md">Save Blog</button>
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
.preview-item img { width: 100%; height: 100%; object-fit: cover; }
.preview-item .remove-preview { position: absolute; top: 4px; right: 4px; width: 24px; height: 24px; border-radius: 50%; background: rgba(239,68,68,0.9); color: #fff; border: none; cursor: pointer; font-size: 12px; display: flex; align-items: center; justify-content: center; }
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
    var oldInput = document.getElementById('mediaInput');
    var newInput = document.createElement('input');
    newInput.type = 'file';
    newInput.name = 'images[]';
    newInput.id = 'mediaInput';
    newInput.accept = 'image/*';
    newInput.multiple = true;
    newInput.style.display = 'none';
    newInput.addEventListener('change', function() { handleFiles(this.files); this.value = ''; });
    oldInput.parentNode.replaceChild(newInput, oldInput);
    var dt = new DataTransfer();
    pendingFiles.forEach(function(f) { if (dt.items) dt.items.add(f); });
    if (dt.files.length > 0) newInput.files = dt.files;
}

function openAddModal() {
    document.getElementById('modalTitle').innerText = 'Add New Blog';
    document.getElementById('blogForm').reset();
    document.getElementById('blog_id').value = '';
    document.getElementById('currentMediaWrap').classList.add('hidden');
    document.getElementById('is_active').checked = true;
    pendingFiles = [];
    renderPreviews();
    document.getElementById('blogModal').classList.remove('hidden');
    document.getElementById('blogModal').classList.add('flex');
}

function openEditModal(blogId) {
    pendingFiles = [];
    renderPreviews();
    fetch('?get_blog=' + blogId, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            document.getElementById('modalTitle').innerText = 'Edit Blog';
            document.getElementById('blog_id').value = data.blog.id;
            document.getElementById('title').value = data.blog.title;
            document.getElementById('excerpt').value = data.blog.excerpt || '';
            document.getElementById('content').value = data.blog.content || '';
            document.getElementById('category').value = data.blog.category || '';
            document.getElementById('author').value = data.blog.author || '';
            document.getElementById('is_active').checked = data.blog.is_active == 1;
            document.getElementById('image_url').value = data.blog.image_path && data.blog.image_path.startsWith('http') ? data.blog.image_path : '';

            var mediaWrap = document.getElementById('currentMediaWrap');
            var mediaList = document.getElementById('currentMediaList');
            mediaList.innerHTML = '';
            if (data.blog.image_path) {
                var img = document.createElement('img');
                img.src = data.blog.image_path.startsWith('http') ? data.blog.image_path : ('../../' + data.blog.image_path);
                img.className = 'w-20 h-16 object-cover rounded border border-gray-200';
                mediaList.appendChild(img);
                mediaWrap.classList.remove('hidden');
            } else {
                mediaWrap.classList.add('hidden');
            }

            document.getElementById('blogModal').classList.remove('hidden');
            document.getElementById('blogModal').classList.add('flex');
        }
    })
    .catch(error => console.error('Error:', error));
}

function closeModal() {
    document.getElementById('blogModal').classList.remove('flex');
    document.getElementById('blogModal').classList.add('hidden');
}
</script>

<?php include '../../includes/footer.php'; ?>