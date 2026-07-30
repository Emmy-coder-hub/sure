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

// Handle AJAX request for getting material details
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    if (isset($_GET['get_material']) && is_numeric($_GET['get_material'])) {
        $id = $_GET['get_material'];
        $stmt = $db->prepare("SELECT * FROM materials WHERE id = :id");
        $stmt->bindParam(":id", $id);
        $stmt->execute();
        $material = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($material) {
            echo json_encode(['success' => true, 'material' => $material]);
        } else {
            echo json_encode(['success' => false]);
        }
        exit;
    }
}

// Handle Delete Material
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delete_id = $_GET['delete'];
    try {
        $query = "DELETE FROM materials WHERE id = :id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(":id", $delete_id);
        if ($stmt->execute()) {
            $success = "Material deleted successfully!";
        } else {
            $error = "Failed to delete material.";
        }
    } catch (PDOException $e) {
        $error = "Error deleting material: " . $e->getMessage();
    }
}

// Handle Add/Edit Material
if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_POST['stock_action'])) {
    $material_id = $_POST['material_id'] ?? '';
    $material_name = trim($_POST['material_name']);
    $category = trim($_POST['category']);
    $unit = trim($_POST['unit']);
    $quantity = floatval($_POST['quantity']);
    $min_stock_level = floatval($_POST['min_stock_level']);
    $unit_price = floatval($_POST['unit_price']);
    $supplier = trim($_POST['supplier']);
    $location = trim($_POST['location']);
    
    // Calculate status based on quantity and min stock level
    if ($quantity <= 0) {
        $status = 'out_of_stock';
    } elseif ($quantity <= $min_stock_level) {
        $status = 'low_stock';
    } else {
        $status = 'in_stock';
    }
    
    if (empty($material_name)) {
        $error = "Please fill in all required fields.";
    } else {
        try {
            if ($material_id) {
                // Update existing material
                $query = "UPDATE materials SET material_name=:material_name, category=:category, unit=:unit, 
                          quantity=:quantity, min_stock_level=:min_stock_level, unit_price=:unit_price, 
                          supplier=:supplier, location=:location, status=:status, last_updated=NOW() 
                          WHERE id=:id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(":id", $material_id);
            } else {
                // Add new material
                $query = "INSERT INTO materials (material_name, category, unit, quantity, min_stock_level, 
                          unit_price, supplier, location, status, last_updated, created_at) 
                          VALUES (:material_name, :category, :unit, :quantity, :min_stock_level, 
                          :unit_price, :supplier, :location, :status, NOW(), NOW())";
                $stmt = $db->prepare($query);
            }
            
            $stmt->bindParam(":material_name", $material_name);
            $stmt->bindParam(":category", $category);
            $stmt->bindParam(":unit", $unit);
            $stmt->bindParam(":quantity", $quantity);
            $stmt->bindParam(":min_stock_level", $min_stock_level);
            $stmt->bindParam(":unit_price", $unit_price);
            $stmt->bindParam(":supplier", $supplier);
            $stmt->bindParam(":location", $location);
            $stmt->bindParam(":status", $status);
            
            if ($stmt->execute()) {
                $success = $material_id ? "Material updated successfully!" : "Material added successfully!";
            } else {
                $error = "Failed to save material.";
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

// Handle Stock Update (add or remove quantity)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['stock_action']) && $_POST['stock_action'] == 'update_stock') {
    $material_id = $_POST['material_id'];
    $adjustment = floatval($_POST['adjustment']);
    $adjustment_type = $_POST['adjustment_type'];
    $notes = trim($_POST['notes']);
    
    try {
        // Get current quantity
        $stmt = $db->prepare("SELECT quantity, material_name FROM materials WHERE id = :id");
        $stmt->bindParam(":id", $material_id);
        $stmt->execute();
        $current = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $new_quantity = $current['quantity'];
        if ($adjustment_type == 'add') {
            $new_quantity += $adjustment;
        } else {
            $new_quantity -= $adjustment;
            if ($new_quantity < 0) $new_quantity = 0;
        }
        
        // Update status
        $min_stock = 5;
        if ($new_quantity <= 0) {
            $status = 'out_of_stock';
        } elseif ($new_quantity <= $min_stock) {
            $status = 'low_stock';
        } else {
            $status = 'in_stock';
        }
        
        $update = $db->prepare("UPDATE materials SET quantity = :quantity, status = :status, last_updated = NOW() WHERE id = :id");
        $update->bindParam(":quantity", $new_quantity);
        $update->bindParam(":status", $status);
        $update->bindParam(":id", $material_id);
        
        if ($update->execute()) {
            $success = "Stock updated successfully! " . $current['material_name'] . " new quantity: " . $new_quantity;
        } else {
            $error = "Failed to update stock.";
        }
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

// Get all materials with filters
$search = isset($_GET['search']) ? $_GET['search'] : '';
$category_filter = isset($_GET['category']) ? $_GET['category'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';

$query = "SELECT * FROM materials WHERE 1=1";
if (!empty($search)) {
    $query .= " AND (material_name LIKE :search OR supplier LIKE :search)";
}
if (!empty($category_filter)) {
    $query .= " AND category = :category";
}
if (!empty($status_filter)) {
    $query .= " AND status = :status";
}
$query .= " ORDER BY created_at DESC";

$stmt = $db->prepare($query);
if (!empty($search)) {
    $search_param = "%$search%";
    $stmt->bindParam(":search", $search_param);
}
if (!empty($category_filter)) {
    $stmt->bindParam(":category", $category_filter);
}
if (!empty($status_filter)) {
    $stmt->bindParam(":status", $status_filter);
}
$stmt->execute();
$materials = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$total_materials = count($materials);
$total_value = 0;
$low_stock_count = 0;
$out_of_stock_count = 0;

foreach($materials as $m) {
    $total_value += $m['quantity'] * $m['unit_price'];
    if($m['status'] == 'low_stock') $low_stock_count++;
    if($m['status'] == 'out_of_stock') $out_of_stock_count++;
}

// Get categories for filter
$categories = $db->query("SELECT DISTINCT category FROM materials WHERE category IS NOT NULL AND category != ''")->fetchAll(PDO::FETCH_COLUMN);

// Get active suppliers for dropdown
$suppliers_list = $db->query("SELECT id, supplier_name FROM suppliers WHERE status = 'active' ORDER BY supplier_name ASC")->fetchAll(PDO::FETCH_ASSOC);

include '../../includes/header.php';
include '../../includes/sidebar.php';
?>

<!-- Top Bar -->
<div class="top-bar bg-white border-b border-gray-200 px-5 py-3 flex justify-between items-center sticky top-0 z-10">
    <h1 class="text-lg font-semibold text-gray-800">Materials Management</h1>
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
                    <p class="text-gray-400 text-xs uppercase">Total Materials</p>
                    <p class="text-2xl font-bold text-gray-800"><?php echo $total_materials; ?></p>
                </div>
                <i class="fas fa-boxes text-2xl text-gray-400"></i>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-400 text-xs uppercase">Total Value</p>
                    <p class="text-2xl font-bold text-green-600"><?php echo number_format($total_value); ?> RWF</p>
                </div>
                <i class="fas fa-chart-line text-2xl text-gray-400"></i>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-400 text-xs uppercase">Low Stock</p>
                    <p class="text-2xl font-bold text-yellow-600"><?php echo $low_stock_count; ?></p>
                </div>
                <i class="fas fa-exclamation-triangle text-2xl text-gray-400"></i>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-400 text-xs uppercase">Out of Stock</p>
                    <p class="text-2xl font-bold text-red-600"><?php echo $out_of_stock_count; ?></p>
                </div>
                <i class="fas fa-times-circle text-2xl text-gray-400"></i>
            </div>
        </div>
    </div>

    <!-- Add Material Button & Filters -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-5">
        <button onclick="openAddModal()" class="bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white px-5 py-2.5 rounded-xl text-sm font-medium flex items-center hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md shadow-[#0f2b4a]/15">
            <i class="fas fa-plus-circle mr-2"></i> Add New Material
        </button>
        
        <div class="flex flex-col sm:flex-row gap-3">
            <form method="GET" class="flex">
                <input type="text" name="search" placeholder="Search materials..." value="<?php echo htmlspecialchars($search); ?>" class="border border-gray-300 rounded-l-xl px-4 py-2 text-sm w-48 focus:outline-none focus:border-gray-400">
                <button type="submit" class="bg-gray-100 border border-l-0 border-gray-300 rounded-r-xl px-4 py-2 text-sm hover:bg-gray-200">
                    <i class="fas fa-search text-gray-500"></i>
                </button>
            </form>
            
            <form method="GET" class="flex gap-2">
                <select name="category" class="border border-gray-300 rounded-xl px-4 py-2 text-sm focus:outline-none">
                    <option value="">All Categories</option>
                    <?php foreach($categories as $cat): ?>
                    <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo $category_filter == $cat ? 'selected' : ''; ?>><?php echo ucfirst($cat); ?></option>
                    <?php endforeach; ?>
                </select>
                
                <select name="status" class="border border-gray-300 rounded-xl px-4 py-2 text-sm focus:outline-none">
                    <option value="">All Status</option>
                    <option value="in_stock" <?php echo $status_filter == 'in_stock' ? 'selected' : ''; ?>>In Stock</option>
                    <option value="low_stock" <?php echo $status_filter == 'low_stock' ? 'selected' : ''; ?>>Low Stock</option>
                    <option value="out_of_stock" <?php echo $status_filter == 'out_of_stock' ? 'selected' : ''; ?>>Out of Stock</option>
                </select>
                
                <button type="submit" class="bg-gray-100 border border-gray-300 rounded-xl px-4 py-2 text-sm hover:bg-gray-200">
                    <i class="fas fa-filter text-gray-500"></i>
                </button>
                <?php if($search || $category_filter || $status_filter): ?>
                <a href="manage_materials.php" class="bg-gray-100 border border-gray-300 rounded-xl px-4 py-2 text-sm hover:bg-gray-200">
                    <i class="fas fa-times"></i> Clear
                </a>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <!-- Materials Table -->
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Material</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs hide-mobile">Category</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Quantity</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs hide-mobile">Unit</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Price</th>
                        <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Status</th>
                        <th class="text-center px-5 py-3 text-gray-600 font-medium text-xs">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(count($materials) > 0): ?>
                        <?php foreach($materials as $material): ?>
                        <tr class="border-b border-gray-100 hover:bg-gray-50">
                            <td class="px-5 py-3">
                                <div>
                                    <p class="font-medium text-gray-800"><?php echo htmlspecialchars($material['material_name']); ?></p>
                                    <p class="text-gray-400 text-xs hide-desktop"><?php echo ucfirst($material['category'] ?? 'General'); ?></p>
                                </div>
                            </td>
                            <td class="px-5 py-3 text-gray-500 text-xs hide-mobile"><?php echo ucfirst($material['category'] ?? 'General'); ?></td>
                            <td class="px-5 py-3">
                                <div class="flex items-center space-x-2">
                                    <span class="font-semibold <?php echo $material['quantity'] <= $material['min_stock_level'] ? 'text-red-600' : 'text-gray-800'; ?>">
                                        <?php echo number_format($material['quantity']); ?>
                                    </span>
                                    <?php if($material['quantity'] <= $material['min_stock_level'] && $material['quantity'] > 0): ?>
                                        <span class="px-1.5 py-0.5 text-xs rounded-full bg-yellow-100 text-yellow-700">Low</span>
                                    <?php elseif($material['quantity'] <= 0): ?>
                                        <span class="px-1.5 py-0.5 text-xs rounded-full bg-red-100 text-red-700">Out</span>
                                    <?php endif; ?>
                                </div>
                                <div class="w-full bg-gray-200 rounded-full h-1 mt-1">
                                    <?php $percent = $material['min_stock_level'] > 0 ? min(100, ($material['quantity'] / $material['min_stock_level']) * 100) : 0; ?>
                                    <div class="bg-blue-600 rounded-full h-1" style="width: <?php echo $percent; ?>%"></div>
                                </div>
                            </td>
                            <td class="px-5 py-3 text-gray-500 text-xs hide-mobile"><?php echo htmlspecialchars($material['unit']); ?></td>
                            <td class="px-5 py-3 text-gray-600 text-xs"><?php echo number_format($material['unit_price']); ?> RWF</td>
                            <td class="px-5 py-3">
                                <span class="px-2 py-1 text-xs rounded-full 
                                    <?php echo $material['status'] == 'in_stock' ? 'bg-green-100 text-green-700' : 
                                        ($material['status'] == 'low_stock' ? 'bg-yellow-100 text-yellow-700' : 'bg-red-100 text-red-700'); ?>">
                                    <?php echo str_replace('_', ' ', ucfirst($material['status'])); ?>
                                </span>
                            </td>
                            <td class="px-5 py-3 text-center">
                                <div class="flex items-center justify-center space-x-2">
                                    <button onclick="openStockModal(<?php echo $material['id']; ?>, '<?php echo htmlspecialchars($material['material_name']); ?>', <?php echo $material['quantity']; ?>)" class="text-blue-600 hover:text-blue-800 transition" title="Update Stock">
                                        <i class="fas fa-cubes"></i>
                                    </button>
                                    <button onclick="openEditModal(<?php echo $material['id']; ?>)" class="text-green-600 hover:text-green-800 transition" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <a href="?delete=<?php echo $material['id']; ?>" onclick="return confirm('Are you sure you want to delete this material?')" class="text-red-500 hover:text-red-700 transition" title="Delete">
                                        <i class="fas fa-trash-alt"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="px-5 py-10 text-center text-gray-400">
                                <i class="fas fa-boxes text-3xl mb-2 block"></i>
                                <p>No materials found</p>
                                <button onclick="openAddModal()" class="mt-3 text-[#0f2b4a] text-sm hover:underline">Add your first material</button>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add/Edit Material Modal -->
<div id="materialModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden items-center justify-center p-4" onclick="closeModal(event)">
    <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto" onclick="event.stopPropagation()">
        <div class="sticky top-0 bg-white border-b border-gray-100 px-6 py-4 flex justify-between items-center">
            <h3 id="modalTitle" class="text-lg font-semibold text-gray-800">Add New Material</h3>
            <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600 text-2xl">&times;</button>
        </div>
        
        <form method="POST" class="p-6 space-y-4">
            <input type="hidden" name="material_id" id="material_id">
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="md:col-span-2">
                    <label class="block text-gray-700 text-sm font-medium mb-1">Material Name *</label>
                    <input type="text" name="material_name" id="material_name" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Category</label>
                    <select name="category" id="category" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                        <option value="">Select Category</option>
                        <option value="building">Building Materials</option>
                        <option value="electrical">Electrical</option>
                        <option value="plumbing">Plumbing</option>
                        <option value="painting">Painting</option>
                        <option value="tools">Tools & Equipment</option>
                        <option value="safety">Safety Gear</option>
                    </select>
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Unit</label>
                    <select name="unit" id="unit" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                        <option value="">Select Unit</option>
                        <option value="pcs">Pieces (pcs)</option>
                        <option value="kg">Kilograms (kg)</option>
                        <option value="tons">Tons</option>
                        <option value="bags">Bags</option>
                        <option value="rolls">Rolls</option>
                        <option value="liters">Liters</option>
                        <option value="boxes">Boxes</option>
                    </select>
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Quantity *</label>
                    <input type="number" name="quantity" id="quantity" step="0.01" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Min Stock Level</label>
                    <input type="number" name="min_stock_level" id="min_stock_level" step="0.01" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Unit Price (RWF)</label>
                    <input type="number" name="unit_price" id="unit_price" step="100" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Supplier</label>
                    <select name="supplier" id="supplier" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
                        <option value="">Select Supplier</option>
                        <?php foreach($suppliers_list as $sup): ?>
                        <option value="<?php echo htmlspecialchars($sup['supplier_name']); ?>"><?php echo htmlspecialchars($sup['supplier_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div>
                    <label class="block text-gray-700 text-sm font-medium mb-1">Storage Location</label>
                    <input type="text" name="location" id="location" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none" placeholder="Warehouse A, Shelf 1">
                </div>
            </div>
            
            <div class="flex gap-3 pt-4">
                <button type="submit" class="flex-1 bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white py-2 rounded-lg text-sm font-medium hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md">Save Material</button>
                <button type="button" onclick="closeModal()" class="flex-1 border border-gray-300 text-gray-700 py-2 rounded-lg text-sm font-medium hover:bg-gray-50">Cancel</button>
            </div>
        </form>
    </div>
</div>

<!-- Update Stock Modal -->
<div id="stockModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden items-center justify-center p-4" onclick="closeStockModal(event)">
    <div class="bg-white rounded-2xl max-w-md w-full" onclick="event.stopPropagation()">
        <div class="border-b border-gray-100 px-6 py-4 flex justify-between items-center">
            <h3 class="text-lg font-semibold text-gray-800">Update Stock</h3>
            <button onclick="closeStockModal()" class="text-gray-400 hover:text-gray-600 text-2xl">&times;</button>
        </div>
        
        <form method="POST" class="p-6 space-y-4">
            <input type="hidden" name="stock_action" value="update_stock">
            <input type="hidden" name="material_id" id="stock_material_id">
            
            <div id="stockMaterialInfo" class="bg-gray-50 p-3 rounded-lg">
                <p class="text-sm text-gray-600">Material: <span id="stock_material_name" class="font-bold text-gray-800"></span></p>
                <p class="text-sm text-gray-600">Current Stock: <span id="current_quantity" class="font-bold text-gray-800">0</span></p>
            </div>
            
            <div>
                <label class="block text-gray-700 text-sm font-medium mb-1">Adjustment Type</label>
                <div class="flex gap-4">
                    <label class="flex items-center cursor-pointer">
                        <input type="radio" name="adjustment_type" value="add" checked class="mr-2"> Add Stock
                    </label>
                    <label class="flex items-center cursor-pointer">
                        <input type="radio" name="adjustment_type" value="remove" class="mr-2"> Remove Stock
                    </label>
                </div>
            </div>
            
            <div>
                <label class="block text-gray-700 text-sm font-medium mb-1">Quantity</label>
                <input type="number" name="adjustment" id="adjustment" step="0.01" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none">
            </div>
            
            <div>
                <label class="block text-gray-700 text-sm font-medium mb-1">Notes</label>
                <textarea name="notes" rows="2" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-gray-400 focus:outline-none" placeholder="Reason for stock update..."></textarea>
            </div>
            
            <div class="flex gap-3 pt-4">
                <button type="submit" class="flex-1 bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] text-white py-2 rounded-lg text-sm font-medium hover:from-[#0a1f38] hover:to-[#0f2b4a] transition shadow-md">Update Stock</button>
                <button type="button" onclick="closeStockModal()" class="flex-1 border border-gray-300 text-gray-700 py-2 rounded-lg text-sm font-medium hover:bg-gray-50">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openAddModal() {
        document.getElementById('modalTitle').innerText = 'Add New Material';
        document.getElementById('material_id').value = '';
        document.getElementById('material_name').value = '';
        document.getElementById('category').value = '';
        document.getElementById('unit').value = '';
        document.getElementById('quantity').value = '';
        document.getElementById('min_stock_level').value = '';
        document.getElementById('unit_price').value = '';
        document.getElementById('supplier').value = '';
        document.getElementById('location').value = '';
        document.getElementById('materialModal').classList.remove('hidden');
        document.getElementById('materialModal').classList.add('flex');
    }
    
    function openEditModal(materialId) {
        fetch(`?get_material=${materialId}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                document.getElementById('modalTitle').innerText = 'Edit Material';
                document.getElementById('material_id').value = data.material.id;
                document.getElementById('material_name').value = data.material.material_name;
                document.getElementById('category').value = data.material.category || '';
                document.getElementById('unit').value = data.material.unit || '';
                document.getElementById('quantity').value = data.material.quantity;
                document.getElementById('min_stock_level').value = data.material.min_stock_level;
                document.getElementById('unit_price').value = data.material.unit_price;
                document.getElementById('supplier').value = data.material.supplier || '';
                document.getElementById('location').value = data.material.location || '';
                document.getElementById('materialModal').classList.remove('hidden');
                document.getElementById('materialModal').classList.add('flex');
            }
        })
        .catch(error => console.error('Error:', error));
    }
    
    function openStockModal(materialId, materialName, currentQuantity) {
        document.getElementById('stock_material_id').value = materialId;
        document.getElementById('stock_material_name').innerHTML = materialName;
        document.getElementById('current_quantity').innerHTML = currentQuantity;
        document.getElementById('adjustment').value = '';
        document.getElementById('stockModal').classList.remove('hidden');
        document.getElementById('stockModal').classList.add('flex');
    }
    
    function closeModal() {
        document.getElementById('materialModal').classList.remove('flex');
        document.getElementById('materialModal').classList.add('hidden');
    }
    
    function closeStockModal() {
        document.getElementById('stockModal').classList.remove('flex');
        document.getElementById('stockModal').classList.add('hidden');
    }
    
    // Auto-open edit modal if edit parameter is present
    <?php if(isset($_GET['edit'])): ?>
    document.addEventListener('DOMContentLoaded', function() {
        openEditModal(<?php echo intval($_GET['edit']); ?>);
    });
    <?php endif; ?>
</script>

<?php include '../../includes/footer.php'; ?>