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

$search = $_GET['search'] ?? '';
$cat_filter = $_GET['category'] ?? '';
$status_filter = $_GET['status'] ?? '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_supplier'])) {
    $id = $_POST['supplier_id'] ?? '';
    $name = trim($_POST['supplier_name']);
    $contact = trim($_POST['contact_person']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);
    $category = trim($_POST['category']);
    $terms = trim($_POST['payment_terms']);
    $status = $_POST['status'];
    $notes = trim($_POST['notes']);

    if (empty($name)) { $error = "Supplier name is required."; }
    else {
        try {
            if ($id) {
                $stmt = $db->prepare("UPDATE suppliers SET supplier_name=:name, contact_person=:contact, email=:email, phone=:phone, address=:addr, category=:cat, payment_terms=:terms, status=:stat, notes=:notes WHERE id=:id");
                $stmt->bindParam(":id", $id);
            } else {
                $stmt = $db->prepare("INSERT INTO suppliers (supplier_name, contact_person, email, phone, address, category, payment_terms, status, notes) VALUES (:name, :contact, :email, :phone, :addr, :cat, :terms, :stat, :notes)");
            }
            $stmt->bindParam(":name", $name);
            $stmt->bindParam(":contact", $contact);
            $stmt->bindParam(":email", $email);
            $stmt->bindParam(":phone", $phone);
            $stmt->bindParam(":addr", $address);
            $stmt->bindParam(":cat", $category);
            $stmt->bindParam(":terms", $terms);
            $stmt->bindParam(":stat", $status);
            $stmt->bindParam(":notes", $notes);
            $stmt->execute();
            $success = $id ? "Supplier updated!" : "Supplier added!";
        } catch (PDOException $e) { $error = "Database error: " . $e->getMessage(); }
    }
}

if (isset($_GET['delete'])) {
    $db->prepare("DELETE FROM suppliers WHERE id = ?")->execute([$_GET['delete']]);
    $success = "Supplier deleted.";
}

$query = "SELECT s.*, (SELECT COUNT(*) FROM materials WHERE supplier = s.supplier_name) as material_count FROM suppliers s WHERE 1=1";
$params = [];
if ($search) { $query .= " AND (s.supplier_name LIKE :search OR s.contact_person LIKE :search2 OR s.email LIKE :search3)"; $params[':search'] = "%$search%"; $params[':search2'] = "%$search%"; $params[':search3'] = "%$search%"; }
if ($cat_filter) { $query .= " AND s.category = :cat"; $params[':cat'] = $cat_filter; }
if ($status_filter) { $query .= " AND s.status = :stat"; $params[':stat'] = $status_filter; }
$query .= " ORDER BY s.supplier_name ASC";
$stmt = $db->prepare($query);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->execute();
$suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$edit_supplier = null;
if (isset($_GET['edit'])) {
    $stmt = $db->prepare("SELECT * FROM suppliers WHERE id = :id");
    $stmt->bindParam(":id", $_GET['edit']);
    $stmt->execute();
    $edit_supplier = $stmt->fetch(PDO::FETCH_ASSOC);
}

$categories = $db->query("SELECT DISTINCT category FROM suppliers WHERE category IS NOT NULL AND category != ''")->fetchAll(PDO::FETCH_COLUMN);

include '../../includes/header.php';
include '../../includes/sidebar.php';
?>

<style>
    .stat-card { background: white; border-radius: 12px; border: 1px solid #e2e8f0; padding: 15px; transition: all 0.2s; }
    .stat-card:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
    .btn-primary { background: #1A3C5E; color: white; padding: 8px 16px; border-radius: 8px; border: none; cursor: pointer; }
    .btn-primary:hover { background: #0F2A44; }
    .btn-secondary { background: #e2e8f0; color: #333; padding: 8px 16px; border-radius: 8px; border: none; cursor: pointer; }
    .filter-input { border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 12px; font-size: 13px; }
    .modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 1000; display: flex; align-items: center; justify-content: center; }
    .modal-content { background: white; border-radius: 16px; max-width: 90%; width: 600px; max-height: 90vh; overflow-y: auto; }
</style>

<div class="p-6">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Suppliers</h1>
            <p class="text-gray-500">Manage material and equipment suppliers</p>
        </div>
        <button onclick="openModal()" class="btn-primary flex items-center gap-2"><i class="fas fa-plus"></i> Add Supplier</button>
    </div>

    <?php if($success): ?><div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4"><?php echo $success; ?></div><?php endif; ?>
    <?php if($error): ?><div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4"><?php echo $error; ?></div><?php endif; ?>

    <!-- Stats -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
        <div class="stat-card"><p class="text-gray-500 text-xs">Total Suppliers</p><p class="text-2xl font-bold text-gray-800"><?php echo count($suppliers); ?></p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">Active</p><p class="text-2xl font-bold text-green-600"><?php echo count(array_filter($suppliers, fn($s) => $s['status'] == 'active')); ?></p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">Categories</p><p class="text-2xl font-bold text-blue-600"><?php echo count($categories); ?></p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">With Materials</p><p class="text-2xl font-bold text-purple-600"><?php echo count(array_filter($suppliers, fn($s) => $s['material_count'] > 0)); ?></p></div>
    </div>

    <!-- Filters -->
    <div class="bg-white rounded-xl border border-gray-200 p-4 mb-6">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <div><label class="block text-xs text-gray-500 mb-1">Search</label><input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Name, contact, email..." class="filter-input w-48"></div>
            <div><label class="block text-xs text-gray-500 mb-1">Category</label>
                <select name="category" class="filter-input">
                    <option value="">All</option>
                    <?php foreach($categories as $c): ?>
                    <option value="<?php echo htmlspecialchars($c); ?>" <?php echo $cat_filter == $c ? 'selected' : ''; ?>><?php echo htmlspecialchars($c); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div><label class="block text-xs text-gray-500 mb-1">Status</label>
                <select name="status" class="filter-input">
                    <option value="">All</option>
                    <option value="active" <?php echo $status_filter == 'active' ? 'selected' : ''; ?>>Active</option>
                    <option value="inactive" <?php echo $status_filter == 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-primary">Filter</button>
            <a href="suppliers.php" class="btn-secondary">Reset</a>
        </form>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50">
                    <tr class="border-b">
                        <th class="px-4 py-3 text-left">Supplier</th>
                        <th class="px-4 py-3 text-left">Contact</th>
                        <th class="px-4 py-3 text-left">Phone / Email</th>
                        <th class="px-4 py-3 text-left">Category</th>
                        <th class="px-4 py-3 text-left">Payment Terms</th>
                        <th class="px-4 py-3 text-center">Materials</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(count($suppliers) > 0): ?>
                        <?php foreach($suppliers as $s): ?>
                        <tr class="border-b hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <p class="font-medium text-gray-800"><?php echo htmlspecialchars($s['supplier_name']); ?></p>
                                <p class="text-xs text-gray-400"><?php echo htmlspecialchars($s['address'] ?? ''); ?></p>
                            </td>
                            <td class="px-4 py-3 text-gray-600"><?php echo htmlspecialchars($s['contact_person'] ?? '-'); ?></td>
                            <td class="px-4 py-3">
                                <p class="text-gray-600"><?php echo htmlspecialchars($s['phone'] ?? ''); ?></p>
                                <p class="text-xs text-gray-400"><?php echo htmlspecialchars($s['email'] ?? ''); ?></p>
                            </td>
                            <td class="px-4 py-3"><span class="px-2 py-1 text-xs rounded-full bg-gray-100 text-gray-600"><?php echo htmlspecialchars($s['category'] ?? 'General'); ?></span></td>
                            <td class="px-4 py-3 text-gray-600"><?php echo htmlspecialchars($s['payment_terms'] ?? '-'); ?></td>
                            <td class="px-4 py-3 text-center"><?php echo $s['material_count']; ?></td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-1 text-xs rounded-full <?php echo $s['status'] == 'active' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>"><?php echo ucfirst($s['status']); ?></span>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <div class="flex items-center justify-center gap-2">
                                    <a href="?edit=<?php echo $s['id']; ?>" class="text-blue-600 hover:text-blue-800 text-xs" onclick="event.preventDefault(); openModal(<?php echo htmlspecialchars(json_encode($s)); ?>)"><i class="fas fa-edit"></i></a>
                                    <a href="?delete=<?php echo $s['id']; ?>" onclick="return confirm('Delete this supplier?')" class="text-red-500 hover:text-red-700 text-xs"><i class="fas fa-trash"></i></a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                    <tr><td colspan="8" class="text-center py-10 text-gray-400">No suppliers found</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal -->
<div id="supplierModal" class="modal-overlay" style="display:none;" onclick="this.style.display='none'">
    <div class="modal-content" onclick="event.stopPropagation()">
        <div class="sticky top-0 bg-white border-b px-6 py-4 flex justify-between items-center">
            <h3 class="text-lg font-semibold" id="modalTitle">Add Supplier</h3>
            <button onclick="closeModal()" class="text-gray-400 text-2xl">&times;</button>
        </div>
        <form method="POST" class="p-6">
            <input type="hidden" name="save_supplier" value="1">
            <input type="hidden" name="supplier_id" id="sup_id">
            <div class="grid grid-cols-2 gap-4 mb-4">
                <div class="col-span-2"><label class="block text-sm font-medium mb-1">Supplier Name *</label><input type="text" name="supplier_name" id="sup_name" required class="w-full border rounded-lg px-3 py-2 text-sm"></div>
                <div><label class="block text-sm font-medium mb-1">Contact Person</label><input type="text" name="contact_person" id="sup_contact" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
                <div><label class="block text-sm font-medium mb-1">Email</label><input type="email" name="email" id="sup_email" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
                <div><label class="block text-sm font-medium mb-1">Phone</label><input type="text" name="phone" id="sup_phone" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
                <div><label class="block text-sm font-medium mb-1">Category</label>
                    <select name="category" id="sup_category" class="w-full border rounded-lg px-3 py-2 text-sm">
                        <option value="">-- Select --</option>
                        <option value="Materials">Materials</option>
                        <option value="Equipment">Equipment</option>
                        <option value="Transport">Transport</option>
                        <option value="Safety Equipment">Safety Equipment</option>
                        <option value="Services">Services</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div><label class="block text-sm font-medium mb-1">Payment Terms</label><input type="text" name="payment_terms" id="sup_terms" class="w-full border rounded-lg px-3 py-2 text-sm" placeholder="e.g. Net 30"></div>
                <div><label class="block text-sm font-medium mb-1">Status</label>
                    <select name="status" id="sup_status" class="w-full border rounded-lg px-3 py-2 text-sm">
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
                <div class="col-span-2"><label class="block text-sm font-medium mb-1">Address</label><textarea name="address" id="sup_address" rows="2" class="w-full border rounded-lg px-3 py-2 text-sm"></textarea></div>
                <div class="col-span-2"><label class="block text-sm font-medium mb-1">Notes</label><textarea name="notes" id="sup_notes" rows="2" class="w-full border rounded-lg px-3 py-2 text-sm"></textarea></div>
            </div>
            <div class="flex gap-3">
                <button type="submit" class="btn-primary flex-1">Save</button>
                <button type="button" onclick="closeModal()" class="btn-secondary flex-1">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
function openModal(data) {
    document.getElementById('modalTitle').textContent = data ? 'Edit Supplier' : 'Add Supplier';
    document.getElementById('sup_id').value = data?.id ?? '';
    document.getElementById('sup_name').value = data?.supplier_name ?? '';
    document.getElementById('sup_contact').value = data?.contact_person ?? '';
    document.getElementById('sup_email').value = data?.email ?? '';
    document.getElementById('sup_phone').value = data?.phone ?? '';
    document.getElementById('sup_category').value = data?.category ?? '';
    document.getElementById('sup_terms').value = data?.payment_terms ?? '';
    document.getElementById('sup_status').value = data?.status ?? 'active';
    document.getElementById('sup_address').value = data?.address ?? '';
    document.getElementById('sup_notes').value = data?.notes ?? '';
    document.getElementById('supplierModal').style.display = 'flex';
}

function closeModal() {
    document.getElementById('supplierModal').style.display = 'none';
}

<?php if ($edit_supplier): ?>
document.addEventListener('DOMContentLoaded', function() { openModal(<?php echo json_encode($edit_supplier); ?>); });
<?php endif; ?>
</script>

<?php include '../../includes/footer.php'; ?>
