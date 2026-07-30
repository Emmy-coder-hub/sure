<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../../auth/login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

$db->exec("CREATE TABLE IF NOT EXISTS testimonials (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(200) NOT NULL,
    position VARCHAR(200) DEFAULT '',
    company VARCHAR(200) DEFAULT '',
    content TEXT NOT NULL,
    rating INT DEFAULT 5,
    image_path VARCHAR(500) DEFAULT '',
    sort_order INT DEFAULT 0,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    if (isset($_GET['get_testimonial']) && is_numeric($_GET['get_testimonial'])) {
        $stmt = $db->prepare("SELECT * FROM testimonials WHERE id = ?");
        $stmt->execute([$_GET['get_testimonial']]);
        $t = $stmt->fetch(PDO::FETCH_ASSOC);
        echo json_encode(['success' => !!$t, 't' => $t ?: null]);
        exit;
    }
}

$error = '';
$success = '';

$upload_dir = '../../uploads/testimonials/';
if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = $_GET['delete'];
    $stmt = $db->prepare("SELECT * FROM testimonials WHERE id = ?");
    $stmt->execute([$id]);
    $t = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($t) {
        $db->exec("CREATE TABLE IF NOT EXISTS deleted_sections (id INT AUTO_INCREMENT PRIMARY KEY, content_type VARCHAR(50) NOT NULL DEFAULT 'homepage', section_key VARCHAR(100) DEFAULT '', title VARCHAR(255) DEFAULT '', subtitle VARCHAR(255) DEFAULT '', description TEXT, image_path VARCHAR(500), button_text VARCHAR(255) DEFAULT '', button_link VARCHAR(500) DEFAULT '', additional_data TEXT, raw_data TEXT, is_active TINYINT(1) DEFAULT 1, sort_order INT DEFAULT 0, original_tab VARCHAR(50) DEFAULT 'testimonials', deleted_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $ins = $db->prepare("INSERT INTO deleted_sections (content_type, title, description, image_path, raw_data, is_active, sort_order, original_tab) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $ins->execute(['testimonial', $t['name'], $t['content'], $t['image_path'] ?? '', json_encode(['name' => $t['name'], 'position' => $t['position'] ?? '', 'company' => $t['company'] ?? '', 'rating' => $t['rating'] ?? 5]), $t['is_active'] ?? 1, $t['sort_order'] ?? 0, 'testimonials']);
        $db->prepare("DELETE FROM testimonials WHERE id = ?")->execute([$id]);
        $success = "Testimonial moved to trash. <a href='manage_homepage.php?tab=deleted' style='color:#fff;text-decoration:underline;'>View Deleted</a>";
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_testimonial'])) {
    $tid = $_POST['tid'] ?? '';
    $name = trim($_POST['name']);
    $position = trim($_POST['position']);
    $company = trim($_POST['company']);
    $content = trim($_POST['content']);
    $rating = intval($_POST['rating'] ?? 5);
    $sort_order = intval($_POST['sort_order'] ?? 0);
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if (empty($name) || empty($content)) {
        $error = "Name and content are required.";
    } else {
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $image_path = '';

        if (!empty($_FILES['image']['name']) && $_FILES['image']['error'] == 0) {
            $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, $allowed)) {
                $fn = 'testimonial_' . time() . '_' . rand(100, 999) . '.' . $ext;
                if (move_uploaded_file($_FILES['image']['tmp_name'], $upload_dir . $fn)) {
                    $image_path = 'uploads/testimonials/' . $fn;
                }
            }
        }

        if (!empty($tid)) {
            if ($image_path) {
                $stmt = $db->prepare("SELECT image_path FROM testimonials WHERE id = ?");
                $stmt->execute([$tid]);
                $old = $stmt->fetchColumn();
                if ($old && is_file('../../' . $old)) unlink('../../' . $old);
            }
            if (!$image_path) {
                $stmt = $db->prepare("SELECT image_path FROM testimonials WHERE id = ?");
                $stmt->execute([$tid]);
                $image_path = $stmt->fetchColumn();
            }
            $stmt = $db->prepare("UPDATE testimonials SET name=?, position=?, company=?, content=?, rating=?, image_path=?, sort_order=?, is_active=? WHERE id=?");
            $stmt->execute([$name, $position, $company, $content, $rating, $image_path, $sort_order, $is_active, $tid]);
            $success = "Testimonial updated.";
        } else {
            $stmt = $db->prepare("INSERT INTO testimonials (name, position, company, content, rating, image_path, sort_order, is_active) VALUES (?,?,?,?,?,?,?,?)");
            $stmt->execute([$name, $position, $company, $content, $rating, $image_path, $sort_order, $is_active]);
            $success = "Testimonial added.";
        }
    }
}

$testimonials = $db->query("SELECT * FROM testimonials ORDER BY sort_order, created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
$page_title = 'Manage Testimonials';
include '../../includes/header.php';
include '../../includes/sidebar.php';
?>
<style>
:root { --primary: #0f2b4a; --primary-light: #1a3f5c; --bg: #f0f2f5; --card-bg: #fff; --text: #1e293b; --text-light: #64748b; --border: #e2e8f0; --success: #10b981; --danger: #ef4444; --warning: #f59e0b; }
* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'Inter', -apple-system, sans-serif; background: var(--bg); color: var(--text); }
.main-content { margin-left: 280px; transition: margin 0.3s; min-height: 100vh; }
.page-header { background: linear-gradient(135deg, var(--primary), var(--primary-light)); padding: 24px 32px; color: #fff; }
.page-header h1 { font-size: 24px; font-weight: 700; }
.page-header p { color: rgba(255,255,255,0.7); font-size: 14px; margin-top: 4px; }
.container { padding: 24px; }
.card { background: var(--card-bg); border-radius: 16px; box-shadow: 0 1px 3px rgba(0,0,0,0.06); border: 1px solid var(--border); overflow: hidden; }
.card-header { padding: 20px 24px; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; }
.card-header h3 { font-size: 16px; font-weight: 600; }
.card-body { padding: 24px; }
.form-group { margin-bottom: 16px; }
.form-group label { display: block; font-size: 13px; font-weight: 500; color: #374151; margin-bottom: 6px; }
.form-control { width: 100%; padding: 10px 14px; border: 1px solid var(--border); border-radius: 8px; font-size: 14px; transition: border-color 0.2s; }
.form-control:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(15,43,74,0.1); }
textarea.form-control { min-height: 100px; resize: vertical; }
select.form-control { appearance: auto; }
.btn { padding: 10px 20px; border-radius: 8px; font-size: 14px; font-weight: 500; border: none; cursor: pointer; transition: all 0.2s; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; }
.btn-primary { background: var(--primary); color: #fff; }
.btn-primary:hover { background: var(--primary-light); }
.btn-danger { background: var(--danger); color: #fff; }
.btn-danger:hover { background: #dc2626; }
.btn-success { background: var(--success); color: #fff; }
.btn-success:hover { background: #059669; }
.btn-sm { padding: 6px 12px; font-size: 12px; }
.alert { padding: 14px 18px; border-radius: 10px; font-size: 14px; margin-bottom: 20px; display: flex; align-items: center; gap: 8px; }
.alert-success { background: #d1fae5; color: #065f46; border: 1px solid #a7f3d0; }
.alert-error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
.table-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 14px; }
th { text-align: left; padding: 12px 16px; background: #f8fafc; color: var(--text-light); font-weight: 600; font-size: 12px; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 2px solid var(--border); }
td { padding: 12px 16px; border-bottom: 1px solid var(--border); vertical-align: middle; }
tr:hover td { background: #f8fafc; }
.modal-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 1000; align-items: center; justify-content: center; }
.modal-overlay.open { display: flex; }
.modal { background: #fff; border-radius: 16px; width: 100%; max-width: 600px; max-height: 90vh; overflow-y: auto; box-shadow: 0 25px 50px rgba(0,0,0,0.2); }
.modal-header { padding: 20px 24px; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; }
.modal-header h3 { font-size: 18px; font-weight: 600; }
.modal-header .close-btn { background: none; border: none; font-size: 24px; cursor: pointer; color: var(--text-light); }
.modal-body { padding: 24px; }
.badge { display: inline-block; padding: 3px 10px; border-radius: 50px; font-size: 11px; font-weight: 600; }
.badge-active { background: #d1fae5; color: #065f46; }
.badge-inactive { background: #fee2e2; color: #991b1b; }
.grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
@media (max-width: 768px) { .main-content { margin-left: 0; } .grid-2 { grid-template-columns: 1fr; } }
</style>

<div class="main-content">
    <div class="page-header">
        <div style="display:flex; align-items:center; gap:12px;">
            <a href="manage_homepage.php?tab=testimonials" style="display:inline-flex; align-items:center; gap:6px; font-size:14px; color:#fff; background:rgba(255,255,255,0.2); padding:6px 14px; border-radius:8px; text-decoration:none; transition:background 0.15s;"><i class="fas fa-arrow-left"></i> Back</a>
            <h1><i class="fas fa-star mr-2"></i>Manage Testimonials</h1>
        </div>
        <p>Client testimonials shown on the homepage</p>
    </div>
    <div class="container">
        <?php if ($error): ?><div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?></div><?php endif; ?>
        <?php if ($success): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?></div><?php endif; ?>

        <div class="card" style="margin-bottom:24px;">
            <div class="card-header">
                <h3><i class="fas fa-list mr-2" style="color:var(--primary);"></i> All Testimonials</h3>
                <button class="btn btn-primary btn-sm" onclick="openModal()"><i class="fas fa-plus"></i> Add Testimonial</button>
            </div>
            <div class="card-body">
                <?php if (empty($testimonials)): ?>
                <p style="text-align:center;padding:40px 0;color:var(--text-light);"><i class="fas fa-star" style="font-size:48px;display:block;margin-bottom:16px;opacity:0.3;"></i> No testimonials yet. Click "Add Testimonial" to create one.</p>
                <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Name</th><th>Rating</th><th>Content</th><th>Active</th><th style="width:120px;">Actions</th></tr></thead>
                        <tbody>
                            <?php foreach($testimonials as $t): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($t['name']); ?></strong><?php if($t['position']): ?><br><span style="font-size:12px;color:var(--text-light);"><?php echo htmlspecialchars($t['position']); ?><?php if($t['company']): ?>, <?php echo htmlspecialchars($t['company']); ?><?php endif; ?></span><?php endif; ?></td>
                                <td><?php echo str_repeat('<i class="fas fa-star" style="color:#f59e0b;font-size:12px;"></i> ', $t['rating']); ?></td>
                                <td style="max-width:300px;"><p style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?php echo htmlspecialchars($t['content']); ?></p></td>
                                <td><span class="badge <?php echo $t['is_active'] ? 'badge-active' : 'badge-inactive'; ?>"><?php echo $t['is_active'] ? 'Active' : 'Inactive'; ?></span></td>
                                <td>
                                    <button class="btn btn-sm btn-primary" onclick="editTestimonial(<?php echo $t['id']; ?>)"><i class="fas fa-edit"></i></button>
                                    <a href="?delete=<?php echo $t['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this testimonial?')"><i class="fas fa-trash"></i></a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="modal-overlay" id="testimonialModal">
    <div class="modal">
        <div class="modal-header">
            <h3 id="modalTitle">Add Testimonial</h3>
            <button class="close-btn" onclick="closeModal()">&times;</button>
        </div>
        <div class="modal-body">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="tid" id="tid" value="">
                <div class="form-group">
                    <label>Name *</label>
                    <input type="text" name="name" id="t_name" class="form-control" required>
                </div>
                <div class="grid-2">
                    <div class="form-group">
                        <label>Position</label>
                        <input type="text" name="position" id="t_position" class="form-control" placeholder="e.g. CEO">
                    </div>
                    <div class="form-group">
                        <label>Company</label>
                        <input type="text" name="company" id="t_company" class="form-control" placeholder="e.g. Company Name">
                    </div>
                </div>
                <div class="form-group">
                    <label>Content *</label>
                    <textarea name="content" id="t_content" class="form-control" required></textarea>
                </div>
                <div class="grid-2">
                    <div class="form-group">
                        <label>Rating</label>
                        <select name="rating" id="t_rating" class="form-control">
                            <?php for($i=5;$i>=1;$i--): ?>
                            <option value="<?php echo $i; ?>"><?php echo $i; ?> Star<?php echo $i>1?'s':''; ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Sort Order</label>
                        <input type="number" name="sort_order" id="t_sort" class="form-control" value="0">
                    </div>
                </div>
                <div class="form-group">
                    <label>Photo</label>
                    <input type="file" name="image" accept="image/*" class="form-control">
                    <p style="font-size:12px;color:var(--text-light);margin-top:4px;">Leave empty to keep existing photo.</p>
                </div>
                <div class="form-group">
                    <label class="flex items-center gap-2" style="cursor:pointer;">
                        <input type="checkbox" name="is_active" id="t_active" checked>
                        <span>Active</span>
                    </label>
                </div>
                <div class="flex gap-2" style="margin-top:20px;">
                    <button type="submit" name="save_testimonial" class="btn btn-success"><i class="fas fa-save"></i> Save Testimonial</button>
                    <button type="button" class="btn" style="background:#e2e8f0;color:#475569;" onclick="closeModal()">Cancel</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openModal() {
    document.getElementById('modalTitle').textContent = 'Add Testimonial';
    document.getElementById('tid').value = '';
    document.getElementById('t_name').value = '';
    document.getElementById('t_position').value = '';
    document.getElementById('t_company').value = '';
    document.getElementById('t_content').value = '';
    document.getElementById('t_rating').value = '5';
    document.getElementById('t_sort').value = '0';
    document.getElementById('t_active').checked = true;
    document.getElementById('testimonialModal').classList.add('open');
}

function closeModal() {
    document.getElementById('testimonialModal').classList.remove('open');
}

function editTestimonial(id) {
    fetch('?get_testimonial=' + id, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                document.getElementById('modalTitle').textContent = 'Edit Testimonial';
                document.getElementById('tid').value = d.t.id;
                document.getElementById('t_name').value = d.t.name || '';
                document.getElementById('t_position').value = d.t.position || '';
                document.getElementById('t_company').value = d.t.company || '';
                document.getElementById('t_content').value = d.t.content || '';
                document.getElementById('t_rating').value = d.t.rating || 5;
                document.getElementById('t_sort').value = d.t.sort_order || 0;
                document.getElementById('t_active').checked = d.t.is_active == 1;
                document.getElementById('testimonialModal').classList.add('open');
            }
        });
}
</script>

<?php include '../../includes/footer.php'; ?>
