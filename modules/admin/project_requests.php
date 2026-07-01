<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../../auth/login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

// Ensure project_requests table exists
try {
    $db->exec("CREATE TABLE IF NOT EXISTS project_requests (
        id INT AUTO_INCREMENT PRIMARY KEY,
        first_name VARCHAR(100) NOT NULL,
        last_name VARCHAR(100) NOT NULL,
        email VARCHAR(100) NOT NULL,
        phone VARCHAR(50) NOT NULL,
        location VARCHAR(200) NOT NULL,
        project_name VARCHAR(200) NOT NULL,
        budget DECIMAL(15,2) DEFAULT 0,
        description TEXT NOT NULL,
        start_date DATE DEFAULT NULL,
        end_date DATE DEFAULT NULL,
        status ENUM('pending','approved','rejected') DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
    )");
} catch (PDOException $e) {}

$error = '';
$success = '';

// Handle approve/reject
if (isset($_GET['action']) && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $action = $_GET['action'];
    if (in_array($action, ['approved', 'rejected'])) {
        $stmt = $db->prepare("UPDATE project_requests SET status = :status, updated_at = NOW() WHERE id = :id");
        $stmt->bindParam(":status", $action);
        $stmt->bindParam(":id", $id);
        if ($stmt->execute()) {
            $success = "Request " . ($action == 'approved' ? 'approved' : 'rejected') . " successfully!";
            
            // If approved, create a project
            if ($action == 'approved') {
                $req = $db->prepare("SELECT * FROM project_requests WHERE id = :id");
                $req->bindParam(":id", $id);
                $req->execute();
                $request = $req->fetch(PDO::FETCH_ASSOC);
                if ($request) {
                    $pname = $request['project_name'];
                    $desc = "Client: {$request['first_name']} {$request['last_name']} ({$request['email']}, {$request['phone']})\nLocation: {$request['location']}\n\n{$request['description']}";
                    $loc = $request['location'];
                    $budget = $request['budget'];
                    $start = $request['start_date'] ?? date('Y-m-d');
                    $end = $request['end_date'];
                    $ins = $db->prepare("INSERT INTO projects (project_name, description, location, start_date, end_date, budget, status, created_by, created_at) VALUES (:pn, :desc, :loc, :start, :end, :budget, 'active', :cb, NOW())");
                    $uid = $_SESSION['user_id'];
                    $ins->bindParam(":pn", $pname);
                    $ins->bindParam(":desc", $desc);
                    $ins->bindParam(":loc", $loc);
                    $ins->bindParam(":start", $start);
                    $ins->bindParam(":end", $end);
                    $ins->bindParam(":budget", $budget);
                    $ins->bindParam(":cb", $uid);
                    $ins->execute();
                }
            }
        } else {
            $error = "Failed to update request status.";
        }
    }
}

// Handle Delete
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $did = $_GET['delete'];
    $stmt = $db->prepare("DELETE FROM project_requests WHERE id = :id");
    $stmt->bindParam(":id", $did);
    if ($stmt->execute()) {
        $success = "Request deleted.";
    } else {
        $error = "Failed to delete.";
    }
}

// Mark notifications as read
$db->exec("UPDATE notifications SET is_read = 1 WHERE type = 'project' AND link = 'project_requests.php' AND is_read = 0");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Project Requests | Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>* { font-family: 'Inter', sans-serif; }</style>
</head>
<body class="bg-gray-50">
    <div class="flex h-screen overflow-hidden">
        <?php include_once '../../includes/sidebar.php'; ?>
        <div class="flex-1 flex flex-col overflow-hidden">
            <?php include_once '../../includes/header.php'; ?>
            <main class="flex-1 overflow-y-auto p-6">
                <div class="max-w-7xl mx-auto">
                    <div class="flex items-center justify-between mb-6">
                        <div>
                            <h1 class="text-2xl font-bold text-gray-800">Project Requests</h1>
                            <p class="text-gray-500 text-sm mt-1">Manage client project inquiries</p>
                        </div>
                    </div>

                    <?php if ($error): ?>
                    <div class="bg-red-100 border border-red-300 text-red-700 px-4 py-3 rounded-lg mb-4"><?php echo htmlspecialchars($error); ?></div>
                    <?php endif; ?>
                    <?php if ($success): ?>
                    <div class="bg-green-100 border border-green-300 text-green-700 px-4 py-3 rounded-lg mb-4"><?php echo htmlspecialchars($success); ?></div>
                    <?php endif; ?>

                    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                        <div class="p-4 border-b border-gray-100 bg-gray-50 flex items-center gap-4">
                            <a href="?status=pending" class="text-sm font-medium <?php echo (!isset($_GET['status']) || $_GET['status'] == 'pending') ? 'text-blue-600 border-b-2 border-blue-600' : 'text-gray-500 hover:text-gray-700'; ?> pb-2">Pending</a>
                            <a href="?status=approved" class="text-sm font-medium <?php echo (isset($_GET['status']) && $_GET['status'] == 'approved') ? 'text-blue-600 border-b-2 border-blue-600' : 'text-gray-500 hover:text-gray-700'; ?> pb-2">Approved</a>
                            <a href="?status=rejected" class="text-sm font-medium <?php echo (isset($_GET['status']) && $_GET['status'] == 'rejected') ? 'text-blue-600 border-b-2 border-blue-600' : 'text-gray-500 hover:text-gray-700'; ?> pb-2">Rejected</a>
                            <a href="?status=all" class="text-sm font-medium <?php echo (isset($_GET['status']) && $_GET['status'] == 'all') ? 'text-blue-600 border-b-2 border-blue-600' : 'text-gray-500 hover:text-gray-700'; ?> pb-2">All</a>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="text-left px-4 py-3 font-semibold text-gray-600">Client</th>
                                        <th class="text-left px-4 py-3 font-semibold text-gray-600">Contact</th>
                                        <th class="text-left px-4 py-3 font-semibold text-gray-600">Project</th>
                                        <th class="text-left px-4 py-3 font-semibold text-gray-600">Location</th>
                                        <th class="text-left px-4 py-3 font-semibold text-gray-600">Budget</th>
                                        <th class="text-left px-4 py-3 font-semibold text-gray-600">Date</th>
                                        <th class="text-left px-4 py-3 font-semibold text-gray-600">Status</th>
                                        <th class="text-left px-4 py-3 font-semibold text-gray-600">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
<?php
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'pending';
$where = '';
if ($status_filter != 'all') {
    $where = "WHERE status = :status";
}
$query = "SELECT * FROM project_requests $where ORDER BY created_at DESC";
$stmt = $db->prepare($query);
if ($status_filter != 'all') {
    $stmt->bindParam(":status", $status_filter);
}
$stmt->execute();
$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (count($requests) == 0): ?>
                                    <tr><td colspan="8" class="text-center py-8 text-gray-400">No project requests found.</td></tr>
<?php else:
foreach ($requests as $req): 
    $status_class = $req['status'] == 'approved' ? 'bg-green-100 text-green-700' : ($req['status'] == 'rejected' ? 'bg-red-100 text-red-700' : 'bg-yellow-100 text-yellow-700');
?>
                                    <tr class="border-t border-gray-100 hover:bg-gray-50">
                                        <td class="px-4 py-3">
                                            <div class="font-medium text-gray-800"><?php echo htmlspecialchars($req['first_name'] . ' ' . $req['last_name']); ?></div>
                                        </td>
                                        <td class="px-4 py-3 text-gray-600">
                                            <div><?php echo htmlspecialchars($req['email']); ?></div>
                                            <div class="text-xs text-gray-400"><?php echo htmlspecialchars($req['phone']); ?></div>
                                        </td>
                                        <td class="px-4 py-3 font-medium text-gray-800"><?php echo htmlspecialchars($req['project_name']); ?></td>
                                        <td class="px-4 py-3 text-gray-600"><?php echo htmlspecialchars($req['location']); ?></td>
                                        <td class="px-4 py-3 text-gray-800"><?php echo $req['budget'] ? number_format($req['budget']) . ' RWF' : '-'; ?></td>
                                        <td class="px-4 py-3 text-gray-500 text-xs"><?php echo date('M d, Y', strtotime($req['created_at'])); ?></td>
                                        <td class="px-4 py-3">
                                            <span class="px-2 py-1 rounded-full text-xs font-medium <?php echo $status_class; ?>"><?php echo ucfirst($req['status']); ?></span>
                                        </td>
                                        <td class="px-4 py-3">
                                            <div class="flex items-center gap-2">
                                                <button onclick="viewRequest(<?php echo $req['id']; ?>)" class="text-blue-600 hover:text-blue-800 text-sm"><i class="fas fa-eye"></i></button>
                                                <?php if ($req['status'] == 'pending'): ?>
                                                <a href="?action=approved&id=<?php echo $req['id']; ?>" class="text-green-600 hover:text-green-800 text-sm" onclick="return confirm('Approve this request? A new project will be created.');"><i class="fas fa-check"></i></a>
                                                <a href="?action=rejected&id=<?php echo $req['id']; ?>" class="text-red-600 hover:text-red-800 text-sm" onclick="return confirm('Reject this request?');"><i class="fas fa-times"></i></a>
                                                <?php endif; ?>
                                                <a href="?delete=<?php echo $req['id']; ?>" class="text-gray-400 hover:text-red-600 text-sm" onclick="return confirm('Delete this request?');"><i class="fas fa-trash"></i></a>
                                            </div>
                                        </td>
                                    </tr>
<?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- View Modal -->
    <div id="viewModal" class="fixed inset-0 bg-black/50 flex items-center justify-center hidden z-50">
        <div class="bg-white rounded-2xl p-6 max-w-lg w-full mx-4 max-h-[80vh] overflow-y-auto">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-bold text-gray-800">Request Details</h3>
                <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <div id="requestDetail" class="space-y-3 text-sm">
                <p class="text-gray-500">Loading...</p>
            </div>
        </div>
    </div>

    <script>
    function viewRequest(id) {
        fetch('project_requests_ajax.php?id=' + id)
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    const r = data.request;
                    document.getElementById('requestDetail').innerHTML = `
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="text-xs text-gray-400">Name</label><p class="text-gray-800 font-medium">${r.first_name} ${r.last_name}</p></div>
                            <div><label class="text-xs text-gray-400">Phone</label><p class="text-gray-800">${r.phone}</p></div>
                            <div class="col-span-2"><label class="text-xs text-gray-400">Email</label><p class="text-gray-800">${r.email}</p></div>
                            <div class="col-span-2"><label class="text-xs text-gray-400">Project Name</label><p class="text-gray-800 font-semibold">${r.project_name}</p></div>
                            <div class="col-span-2"><label class="text-xs text-gray-400">Location</label><p class="text-gray-800">${r.location}</p></div>
                            <div><label class="text-xs text-gray-400">Budget</label><p class="text-gray-800">${r.budget ? Number(r.budget).toLocaleString() + ' RWF' : 'Not specified'}</p></div>
                            <div><label class="text-xs text-gray-400">Timeline</label><p class="text-gray-800">${r.start_date || 'N/A'} - ${r.end_date || 'N/A'}</p></div>
                            <div class="col-span-2"><label class="text-xs text-gray-400">Description</label><p class="text-gray-700 bg-gray-50 p-3 rounded-lg mt-1">${r.description}</p></div>
                            <div class="col-span-2"><label class="text-xs text-gray-400">Submitted</label><p class="text-gray-500">${new Date(r.created_at).toLocaleString()}</p></div>
                        </div>
                    `;
                    document.getElementById('viewModal').classList.remove('hidden');
                }
            });
    }
    function closeModal() {
        document.getElementById('viewModal').classList.add('hidden');
    }
    document.getElementById('viewModal').addEventListener('click', function(e) {
        if (e.target === this) closeModal();
    });
    </script>
</body>
</html>
