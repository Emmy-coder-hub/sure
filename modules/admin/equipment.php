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
$category_filter = $_GET['category'] ?? '';
$status_filter = $_GET['status'] ?? '';

// Handle add/edit
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_equipment'])) {
    $id = $_POST['equipment_id'] ?? '';
    $name = trim($_POST['equipment_name']);
    $category = trim($_POST['category']);
    $brand = trim($_POST['brand']);
    $model = trim($_POST['model']);
    $serial = trim($_POST['serial_number']);
    $purchase_date = $_POST['purchase_date'] ?: null;
    $purchase_cost = floatval($_POST['purchase_cost']);
    $condition = $_POST['condition_status'];
    $status = $_POST['status'];
    $assigned_to = $_POST['assigned_to'] ?: null;
    $location = trim($_POST['location']);
    $notes = trim($_POST['notes']);

    if (empty($name)) {
        $error = "Equipment name is required.";
    } else {
        try {
            if ($id) {
                $stmt = $db->prepare("UPDATE equipment SET equipment_name=:name, category=:cat, brand=:brand, model=:model, serial_number=:serial, purchase_date=:pdate, purchase_cost=:pcost, condition_status=:cond, status=:stat, assigned_to=:assigned, location=:loc, notes=:notes WHERE id=:id");
                $stmt->bindParam(":id", $id);
            } else {
                $stmt = $db->prepare("INSERT INTO equipment (equipment_name, category, brand, model, serial_number, purchase_date, purchase_cost, condition_status, status, assigned_to, location, notes) VALUES (:name, :cat, :brand, :model, :serial, :pdate, :pcost, :cond, :stat, :assigned, :loc, :notes)");
            }
            $stmt->bindParam(":name", $name);
            $stmt->bindParam(":cat", $category);
            $stmt->bindParam(":brand", $brand);
            $stmt->bindParam(":model", $model);
            $stmt->bindParam(":serial", $serial);
            $stmt->bindParam(":pdate", $purchase_date);
            $stmt->bindParam(":pcost", $purchase_cost);
            $stmt->bindParam(":cond", $condition);
            $stmt->bindParam(":stat", $status);
            $stmt->bindParam(":assigned", $assigned_to);
            $stmt->bindParam(":loc", $location);
            $stmt->bindParam(":notes", $notes);
            $stmt->execute();
            $success = $id ? "Equipment updated!" : "Equipment added!";
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

// Handle delete
if (isset($_GET['delete'])) {
    $db->prepare("DELETE FROM equipment WHERE id = ?")->execute([$_GET['delete']]);
    $success = "Equipment deleted.";
}

// Build query
$query = "SELECT e.*, u.full_name as assigned_name FROM equipment e LEFT JOIN users u ON e.assigned_to = u.id WHERE 1=1";
$params = [];
if ($search) { $query .= " AND (e.equipment_name LIKE :search OR e.brand LIKE :search2 OR e.serial_number LIKE :search3)"; $params[':search'] = "%$search%"; $params[':search2'] = "%$search%"; $params[':search3'] = "%$search%"; }
if ($category_filter) { $query .= " AND e.category = :cat"; $params[':cat'] = $category_filter; }
if ($status_filter) { $query .= " AND e.status = :stat"; $params[':stat'] = $status_filter; }
$query .= " ORDER BY e.created_at DESC";
$stmt = $db->prepare($query);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->execute();
$equipment = $stmt->fetchAll(PDO::FETCH_ASSOC);

// For edit modal
$edit_equipment = null;
if (isset($_GET['edit'])) {
    $stmt = $db->prepare("SELECT * FROM equipment WHERE id = :id");
    $stmt->bindParam(":id", $_GET['edit']);
    $stmt->execute();
    $edit_equipment = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Auto-generate serial number for new equipment
$next_id = $db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM equipment")->fetchColumn();
$auto_serial = 'EQ-' . date('Y') . '-' . str_pad($next_id, 4, '0', STR_PAD_LEFT);

$categories = $db->query("SELECT DISTINCT category FROM equipment WHERE category IS NOT NULL AND category != ''")->fetchAll(PDO::FETCH_COLUMN);
$workers = $db->query("SELECT id, full_name FROM users WHERE role IN ('worker','supervisor') ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);

$total_value = array_sum(array_column($equipment, 'purchase_cost'));
$total_count = count($equipment);
$in_use = count(array_filter($equipment, fn($e) => $e['status'] == 'in_use'));
$available = count(array_filter($equipment, fn($e) => $e['status'] == 'available'));
$maintenance = count(array_filter($equipment, fn($e) => $e['status'] == 'under_maintenance'));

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
            <h1 class="text-2xl font-bold text-gray-800">Equipment</h1>
            <p class="text-gray-500">Manage construction equipment and machinery</p>
        </div>
        <button onclick="openModal()" class="btn-primary flex items-center gap-2"><i class="fas fa-plus"></i> Add Equipment</button>
    </div>

    <?php if($success): ?>
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4"><?php echo $success; ?></div>
    <?php endif; ?>
    <?php if($error): ?>
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4"><?php echo $error; ?></div>
    <?php endif; ?>

    <!-- Stats -->
    <div class="grid grid-cols-1 md:grid-cols-5 gap-4 mb-6">
        <div class="stat-card"><p class="text-gray-500 text-xs">Total Items</p><p class="text-2xl font-bold text-gray-800"><?php echo $total_count; ?></p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">Available</p><p class="text-2xl font-bold text-green-600"><?php echo $available; ?></p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">In Use</p><p class="text-2xl font-bold text-blue-600"><?php echo $in_use; ?></p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">Under Maintenance</p><p class="text-2xl font-bold text-yellow-600"><?php echo $maintenance; ?></p></div>
        <div class="stat-card"><p class="text-gray-500 text-xs">Total Value</p><p class="text-2xl font-bold text-purple-600"><?php echo number_format($total_value); ?> RWF</p></div>
    </div>

    <!-- Filters -->
    <div class="bg-white rounded-xl border border-gray-200 p-4 mb-6">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <div>
                <label class="block text-xs text-gray-500 mb-1">Search</label>
                <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Name, brand, serial..." class="filter-input w-48">
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Category</label>
                <select name="category" class="filter-input">
                    <option value="">All</option>
                    <?php foreach($categories as $c): ?>
                    <option value="<?php echo htmlspecialchars($c); ?>" <?php echo $category_filter == $c ? 'selected' : ''; ?>><?php echo htmlspecialchars($c); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Status</label>
                <select name="status" class="filter-input">
                    <option value="">All</option>
                    <option value="available" <?php echo $status_filter == 'available' ? 'selected' : ''; ?>>Available</option>
                    <option value="in_use" <?php echo $status_filter == 'in_use' ? 'selected' : ''; ?>>In Use</option>
                    <option value="under_maintenance" <?php echo $status_filter == 'under_maintenance' ? 'selected' : ''; ?>>Under Maintenance</option>
                    <option value="retired" <?php echo $status_filter == 'retired' ? 'selected' : ''; ?>>Retired</option>
                </select>
            </div>
            <button type="submit" class="btn-primary">Filter</button>
            <a href="equipment.php" class="btn-secondary">Reset</a>
        </form>
    </div>

    <!-- Equipment Table -->
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50">
                    <tr class="border-b">
                        <th class="px-4 py-3 text-left">Equipment</th>
                        <th class="px-4 py-3 text-left">Category</th>
                        <th class="px-4 py-3 text-left">Brand / Model</th>
                        <th class="px-4 py-3 text-left">Serial #</th>
                        <th class="px-4 py-3 text-left">Condition</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-left">Assigned To</th>
                        <th class="px-4 py-3 text-right">Cost</th>
                        <th class="px-4 py-3 text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(count($equipment) > 0): ?>
                        <?php foreach($equipment as $eq): ?>
                        <tr class="border-b hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <div>
                                    <p class="font-medium text-gray-800"><?php echo htmlspecialchars($eq['equipment_name']); ?></p>
                                    <p class="text-xs text-gray-400"><?php echo htmlspecialchars($eq['location'] ?? '-'); ?></p>
                                </div>
                            </td>
                            <td class="px-4 py-3"><span class="px-2 py-1 text-xs rounded-full bg-gray-100 text-gray-600"><?php echo htmlspecialchars($eq['category'] ?? 'General'); ?></span></td>
                            <td class="px-4 py-3 text-gray-600"><?php echo htmlspecialchars(($eq['brand'] ?? '') . ' ' . ($eq['model'] ?? '')); ?></td>
                            <td class="px-4 py-3 text-gray-500 text-xs"><?php echo htmlspecialchars($eq['serial_number'] ?? '-'); ?></td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-1 text-xs rounded-full 
                                    <?php echo $eq['condition_status'] == 'new' ? 'bg-green-100 text-green-700' : ($eq['condition_status'] == 'good' ? 'bg-blue-100 text-blue-700' : ($eq['condition_status'] == 'fair' ? 'bg-yellow-100 text-yellow-700' : 'bg-red-100 text-red-700')); ?>">
                                    <?php echo ucfirst($eq['condition_status']); ?>
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-1 text-xs rounded-full
                                    <?php echo $eq['status'] == 'available' ? 'bg-green-100 text-green-700' : ($eq['status'] == 'in_use' ? 'bg-blue-100 text-blue-700' : ($eq['status'] == 'under_maintenance' ? 'bg-yellow-100 text-yellow-700' : 'bg-red-100 text-red-700')); ?>">
                                    <?php echo ucfirst(str_replace('_', ' ', $eq['status'])); ?>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-gray-600"><?php echo htmlspecialchars($eq['assigned_name'] ?? '-'); ?></td>
                            <td class="px-4 py-3 text-right font-medium"><?php echo number_format($eq['purchase_cost']); ?></td>
                            <td class="px-4 py-3 text-center">
                                <div class="flex items-center justify-center gap-2">
                                    <a href="?edit=<?php echo $eq['id']; ?>" class="text-blue-600 hover:text-blue-800 text-xs" onclick="event.preventDefault(); openModal(<?php echo htmlspecialchars(json_encode($eq)); ?>)"><i class="fas fa-edit"></i></a>
                                    <a href="?delete=<?php echo $eq['id']; ?>" onclick="return confirm('Delete this equipment?')" class="text-red-500 hover:text-red-700 text-xs"><i class="fas fa-trash"></i></a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                    <tr><td colspan="9" class="text-center py-10 text-gray-400">No equipment found</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add/Edit Modal -->
<div id="equipmentModal" class="modal-overlay" style="display:none;" onclick="this.style.display='none'">
    <div class="modal-content" onclick="event.stopPropagation()">
        <div class="sticky top-0 bg-white border-b px-6 py-4 flex justify-between items-center">
            <h3 class="text-lg font-semibold" id="modalTitle">Add Equipment</h3>
            <button onclick="closeModal()" class="text-gray-400 text-2xl">&times;</button>
        </div>
        <form method="POST" class="p-6">
            <input type="hidden" name="save_equipment" value="1">
            <input type="hidden" name="equipment_id" id="eq_id" value="<?php echo $edit_equipment['id'] ?? ''; ?>">
            <div class="grid grid-cols-2 gap-4 mb-4">
                <div class="col-span-2">
                    <label class="block text-sm font-medium mb-1">Equipment Name *</label>
                    <input type="text" name="equipment_name" id="eq_name" required class="w-full border rounded-lg px-3 py-2 text-sm" value="<?php echo htmlspecialchars($edit_equipment['equipment_name'] ?? ''); ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Category</label>
                    <input type="text" name="category" id="eq_category" class="w-full border rounded-lg px-3 py-2 text-sm" value="<?php echo htmlspecialchars($edit_equipment['category'] ?? ''); ?>" list="cat-list">
                    <datalist id="cat-list">
                        <option value="Heavy Machinery"><option value="Light Equipment"><option value="Power Tools"><option value="Fabrication"><option value="Vehicles"><option value="Safety Equipment">
                    </datalist>
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Brand</label>
                    <input type="text" name="brand" id="eq_brand" class="w-full border rounded-lg px-3 py-2 text-sm" value="<?php echo htmlspecialchars($edit_equipment['brand'] ?? ''); ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Model</label>
                    <input type="text" name="model" id="eq_model" class="w-full border rounded-lg px-3 py-2 text-sm" value="<?php echo htmlspecialchars($edit_equipment['model'] ?? ''); ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Serial Number</label>
                    <input type="text" name="serial_number" id="eq_serial" class="w-full border rounded-lg px-3 py-2 text-sm bg-gray-50" value="<?php echo htmlspecialchars($edit_equipment['serial_number'] ?? $auto_serial); ?>" readonly>
                    <p class="text-xs text-gray-400 mt-1">Auto-generated</p>
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Purchase Date</label>
                    <input type="date" name="purchase_date" id="eq_pdate" class="w-full border rounded-lg px-3 py-2 text-sm" value="<?php echo $edit_equipment['purchase_date'] ?? ''; ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Purchase Cost (RWF)</label>
                    <input type="number" name="purchase_cost" id="eq_cost" step="1000" min="0" class="w-full border rounded-lg px-3 py-2 text-sm" value="<?php echo $edit_equipment['purchase_cost'] ?? 0; ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Condition</label>
                    <select name="condition_status" id="eq_condition" class="w-full border rounded-lg px-3 py-2 text-sm">
                        <option value="new" <?php echo ($edit_equipment['condition_status'] ?? '') == 'new' ? 'selected' : ''; ?>>New</option>
                        <option value="good" <?php echo ($edit_equipment['condition_status'] ?? '') == 'good' ? 'selected' : ''; ?>>Good</option>
                        <option value="fair" <?php echo ($edit_equipment['condition_status'] ?? '') == 'fair' ? 'selected' : ''; ?>>Fair</option>
                        <option value="poor" <?php echo ($edit_equipment['condition_status'] ?? '') == 'poor' ? 'selected' : ''; ?>>Poor</option>
                        <option value="damaged" <?php echo ($edit_equipment['condition_status'] ?? '') == 'damaged' ? 'selected' : ''; ?>>Damaged</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Status</label>
                    <select name="status" id="eq_status" class="w-full border rounded-lg px-3 py-2 text-sm">
                        <option value="available" <?php echo ($edit_equipment['status'] ?? '') == 'available' ? 'selected' : ''; ?>>Available</option>
                        <option value="in_use" <?php echo ($edit_equipment['status'] ?? '') == 'in_use' ? 'selected' : ''; ?>>In Use</option>
                        <option value="under_maintenance" <?php echo ($edit_equipment['status'] ?? '') == 'under_maintenance' ? 'selected' : ''; ?>>Under Maintenance</option>
                        <option value="retired" <?php echo ($edit_equipment['status'] ?? '') == 'retired' ? 'selected' : ''; ?>>Retired</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Assigned To</label>
                    <select name="assigned_to" id="eq_assigned" class="w-full border rounded-lg px-3 py-2 text-sm">
                        <option value="">-- None --</option>
                        <?php foreach($workers as $w): ?>
                        <option value="<?php echo $w['id']; ?>" <?php echo ($edit_equipment['assigned_to'] ?? '') == $w['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($w['full_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Location</label>
                    <input type="text" name="location" id="eq_location" class="w-full border rounded-lg px-3 py-2 text-sm" value="<?php echo htmlspecialchars($edit_equipment['location'] ?? ''); ?>">
                </div>
                <div class="col-span-2">
                    <label class="block text-sm font-medium mb-1">Notes</label>
                    <textarea name="notes" id="eq_notes" rows="2" class="w-full border rounded-lg px-3 py-2 text-sm"><?php echo htmlspecialchars($edit_equipment['notes'] ?? ''); ?></textarea>
                </div>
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
    const isEdit = !!data;
    document.getElementById('modalTitle').textContent = isEdit ? 'Edit Equipment' : 'Add Equipment';
    document.getElementById('eq_id').value = data?.id ?? '';
    document.getElementById('eq_name').value = data?.equipment_name ?? '';
    document.getElementById('eq_category').value = data?.category ?? '';
    document.getElementById('eq_brand').value = data?.brand ?? '';
    document.getElementById('eq_model').value = data?.model ?? '';
    document.getElementById('eq_serial').value = isEdit ? (data?.serial_number ?? '') : '<?php echo $auto_serial; ?>';
    document.getElementById('eq_serial').readOnly = !isEdit;
    document.getElementById('eq_serial').classList.toggle('bg-gray-50', !isEdit);
    document.getElementById('eq_pdate').value = data?.purchase_date ?? '';
    document.getElementById('eq_cost').value = data?.purchase_cost ?? 0;
    document.getElementById('eq_condition').value = data?.condition_status ?? 'good';
    document.getElementById('eq_status').value = data?.status ?? 'available';
    document.getElementById('eq_assigned').value = data?.assigned_to ?? '';
    document.getElementById('eq_location').value = data?.location ?? '';
    document.getElementById('eq_notes').value = data?.notes ?? '';
    document.getElementById('equipmentModal').style.display = 'flex';
}

function closeModal() {
    document.getElementById('equipmentModal').style.display = 'none';
}

<?php if ($edit_equipment): ?>
document.addEventListener('DOMContentLoaded', function() {
    openModal(<?php echo json_encode($edit_equipment); ?>);
});
<?php endif; ?>
</script>

<?php include '../../includes/footer.php'; ?>
