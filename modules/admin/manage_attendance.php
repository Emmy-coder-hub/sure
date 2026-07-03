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

// Ensure attendance table exists
try {
    $db->exec("CREATE TABLE IF NOT EXISTS attendance (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        date DATE NOT NULL,
        status ENUM('present','absent','late','half_day','holiday') DEFAULT 'present',
        check_in TIME DEFAULT NULL,
        check_out TIME DEFAULT NULL,
        total_hours DECIMAL(5,2) DEFAULT 0,
        daily_rate DECIMAL(10,2) DEFAULT NULL,
        total_wage DECIMAL(12,2) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_attendance (user_id, date),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");
} catch (PDOException $e) {
    // Table might already exist
}
// Add daily_rate and total_wage columns if missing (existing tables)
try { $db->exec("ALTER TABLE attendance ADD COLUMN daily_rate DECIMAL(10,2) DEFAULT NULL AFTER total_hours"); } catch (PDOException $e) {}
try { $db->exec("ALTER TABLE attendance ADD COLUMN total_wage DECIMAL(12,2) DEFAULT NULL AFTER daily_rate"); } catch (PDOException $e) {}

// Handle AJAX: Get worker attendance for a date range
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    header('Content-Type: application/json');

    if (isset($_GET['get_worker_attendance']) && is_numeric($_GET['get_worker_attendance'])) {
        $worker_id = $_GET['get_worker_attendance'];
        $month = $_GET['month'] ?? date('Y-m');

        $stmt = $db->prepare("SELECT a.*, u.full_name FROM attendance a JOIN users u ON a.user_id = u.id WHERE a.user_id = :id AND a.date LIKE :month ORDER BY a.date DESC");
        $stmt->bindParam(":id", $worker_id);
        $stmt->bindValue(":month", $month . '%');
        $stmt->execute();
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode(['success' => true, 'records' => $records]);
        exit;
    }

    if (isset($_GET['get_stats'])) {
        $date = $_GET['date'] ?? date('Y-m-d');
        $month = substr($date, 0, 7);

        $stmt = $db->prepare("SELECT
            COUNT(DISTINCT CASE WHEN a.date = :date1 AND a.status = 'present' THEN a.user_id END) as today_present,
            COUNT(DISTINCT CASE WHEN a.date = :date2 AND a.status = 'absent' THEN a.user_id END) as today_absent,
            COUNT(DISTINCT CASE WHEN a.date = :date3 AND a.status = 'late' THEN a.user_id END) as today_late,
            COUNT(DISTINCT CASE WHEN a.date = :date4 AND a.status = 'half_day' THEN a.user_id END) as today_half
        FROM attendance a");
        $stmt->bindValue(":date1", $date);
        $stmt->bindValue(":date2", $date);
        $stmt->bindValue(":date3", $date);
        $stmt->bindValue(":date4", $date);
        $stmt->execute();
        $today_stats = $stmt->fetch(PDO::FETCH_ASSOC);

        $stmt2 = $db->prepare("SELECT
            COUNT(DISTINCT CASE WHEN a.status = 'present' THEN a.user_id END) as month_present,
            COUNT(DISTINCT CASE WHEN a.status = 'absent' THEN a.user_id END) as month_absent,
            COUNT(DISTINCT CASE WHEN a.status = 'late' THEN a.user_id END) as month_late,
            COUNT(DISTINCT a.user_id) as total_marked
        FROM attendance a WHERE a.date LIKE :month");
        $stmt2->bindValue(":month", $month . '%');
        $stmt2->execute();
        $month_stats = $stmt2->fetch(PDO::FETCH_ASSOC);

        echo json_encode(['success' => true, 'today' => $today_stats, 'month' => $month_stats]);
        exit;
    }

    exit;
}

// Handle Mark Attendance
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['mark_attendance'])) {
    $date = $_POST['date'] ?? date('Y-m-d');
    $workers = $_POST['workers'] ?? [];

    if (empty($date)) {
        $error = "Please select a date";
    } elseif (empty($workers)) {
        $error = "No workers selected";
    } else {
        try {
            $marked = 0;
            foreach ($workers as $worker_id => $data) {
                $status = $data['status'] ?? 'present';
                $check_in = !empty($data['check_in']) ? $data['check_in'] : null;
                $check_out = !empty($data['check_out']) ? $data['check_out'] : null;

                $total_hours = 0;
                if (in_array($status, ['absent', 'holiday'])) {
                    $total_hours = 0;
                } elseif ($status == 'half_day') {
                    $in = strtotime($check_in);
                    $out = strtotime($check_out);
                    if ($check_in && $check_out && $out > $in) {
                        $total_hours = round(($out - $in) / 3600 / 2, 2);
                    } else {
                        $total_hours = 4;
                    }
                } elseif ($check_in && $check_out) {
                    $in = strtotime($check_in);
                    $out = strtotime($check_out);
                    if ($out > $in) {
                        $total_hours = round(($out - $in) / 3600, 2);
                    }
                }

                // Get worker's current daily rate (used for new attendance records)
                $rate_stmt = $db->prepare("SELECT COALESCE(daily_rate, 25000) FROM workers WHERE user_id = ?");
                $rate_stmt->execute([$worker_id]);
                $daily_rate_val = $rate_stmt->fetchColumn();
                if (!$daily_rate_val) $daily_rate_val = 25000;

                // Calculate wage based on status
                $day_factor = in_array($status, ['present', 'late']) ? 1 : ($status == 'half_day' ? 0.5 : 0);
                $total_wage_val = $daily_rate_val * $day_factor;

                $stmt = $db->prepare("INSERT INTO attendance (user_id, date, status, check_in, check_out, total_hours, daily_rate, total_wage, created_at)
                    VALUES (:user_id, :date, :status, :check_in, :check_out, :total_hours, :daily_rate, :total_wage, NOW())
                    ON DUPLICATE KEY UPDATE status = :status2, check_in = :check_in2, check_out = :check_out2, total_hours = :total_hours2, total_wage = :total_wage2");
                $stmt->bindParam(":user_id", $worker_id);
                $stmt->bindParam(":date", $date);
                $stmt->bindParam(":status", $status);
                $stmt->bindParam(":check_in", $check_in);
                $stmt->bindParam(":check_out", $check_out);
                $stmt->bindParam(":total_hours", $total_hours);
                $stmt->bindParam(":daily_rate", $daily_rate_val);
                $stmt->bindParam(":total_wage", $total_wage_val);
                $stmt->bindParam(":status2", $status);
                $stmt->bindParam(":check_in2", $check_in);
                $stmt->bindParam(":check_out2", $check_out);
                $stmt->bindParam(":total_hours2", $total_hours);
                $stmt->bindParam(":total_wage2", $total_wage_val);
                $stmt->execute();

                $marked++;
            }
            $success = "Attendance marked for $marked worker(s) on $date!";
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

// Handle Update Attendance Record
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_attendance'])) {
    $record_id = $_POST['record_id'] ?? 0;
    $status = $_POST['status'] ?? 'present';
    $check_in = $_POST['check_in'] ?? null;
    $check_out = $_POST['check_out'] ?? null;
    $total_hours = floatval($_POST['total_hours'] ?? 0);

    if ($record_id) {
        try {
            // Keep the original daily_rate snapshot, recalculate total_wage
            $orig = $db->prepare("SELECT COALESCE(daily_rate, 25000) FROM attendance WHERE id = ?");
            $orig->execute([$record_id]);
            $daily_rate_val = $orig->fetchColumn();
            if (!$daily_rate_val) $daily_rate_val = 25000;

            $day_factor = in_array($status, ['present', 'late']) ? 1 : ($status == 'half_day' ? 0.5 : 0);
            $total_wage_val = $daily_rate_val * $day_factor;

            $stmt = $db->prepare("UPDATE attendance SET status = :status, check_in = :check_in, check_out = :check_out, total_hours = :total_hours, total_wage = :total_wage WHERE id = :id");
            $stmt->bindParam(":status", $status);
            $stmt->bindParam(":check_in", $check_in);
            $stmt->bindParam(":check_out", $check_out);
            $stmt->bindParam(":total_hours", $total_hours);
            $stmt->bindParam(":total_wage", $total_wage_val);
            $stmt->bindParam(":id", $record_id);
            if ($stmt->execute()) {
                $success = "Attendance record updated successfully!";
            } else {
                $error = "Failed to update attendance record.";
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    } else {
        $error = "Invalid attendance record.";
    }
}

// Handle Delete Attendance Record
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    try {
        $stmt = $db->prepare("DELETE FROM attendance WHERE id = :id");
        $stmt->bindParam(":id", $_GET['delete']);
        if ($stmt->execute()) {
            $success = "Attendance record deleted successfully!";
        }
    } catch (PDOException $e) {
        $error = "Error deleting record: " . $e->getMessage();
    }
}

// Filters
$filter_date = $_GET['date'] ?? date('Y-m-d');
$filter_worker = $_GET['worker_id'] ?? '';
$filter_status = $_GET['status'] ?? '';

// Get all workers
$workers_query = "SELECT u.id, u.full_name, u.employee_id, COALESCE(w.daily_rate, 25000) as daily_rate
                  FROM users u
                  LEFT JOIN workers w ON w.user_id = u.id
                  WHERE " . staffRoleFilter('u') . " AND u.status = 'active'
                  ORDER BY u.full_name ASC";
$workers_stmt = $db->prepare($workers_query);
$workers_stmt->execute();
$workers = $workers_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get attendance records with filters
$query = "SELECT a.*, u.full_name, u.employee_id, u.department
          FROM attendance a
          JOIN users u ON a.user_id = u.id
          WHERE " . staffRoleFilter('u');
$params = [];

if (!empty($filter_date)) {
    $query .= " AND a.date = :date";
    $params[':date'] = $filter_date;
}
if (!empty($filter_worker)) {
    $query .= " AND a.user_id = :worker_id";
    $params[':worker_id'] = $filter_worker;
}
if (!empty($filter_status)) {
    $query .= " AND a.status = :status";
    $params[':status'] = $filter_status;
}

$query .= " ORDER BY a.date DESC, u.full_name ASC";

$stmt = $db->prepare($query);
foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val);
}
$stmt->execute();
$attendance_records = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate today's stats
$today_date = date('Y-m-d');
$current_month = substr($today_date, 0, 7);

$today_present = 0;
$today_absent = 0;
$today_late = 0;
$today_half = 0;
$total_workers = count($workers);

foreach ($attendance_records as $rec) {
    if ($rec['date'] == $today_date) {
        switch ($rec['status']) {
            case 'present': $today_present++; break;
            case 'absent': $today_absent++; break;
            case 'late': $today_late++; break;
            case 'half_day': $today_half++; break;
        }
    }
}

$monthly_stmt = $db->prepare("SELECT
    COUNT(DISTINCT CASE WHEN status = 'present' THEN user_id END) as month_present,
    COUNT(DISTINCT CASE WHEN status = 'absent' THEN user_id END) as month_absent,
    COUNT(DISTINCT CASE WHEN status = 'late' THEN user_id END) as month_late,
    COUNT(DISTINCT CASE WHEN status = 'half_day' THEN user_id END) as month_half,
    COUNT(DISTINCT user_id) as total_marked
FROM attendance WHERE date LIKE :month");
$monthly_stmt->bindValue(":month", $current_month . '%');
$monthly_stmt->execute();
$monthly_stats = $monthly_stmt->fetch(PDO::FETCH_ASSOC);

include '../../includes/header.php';
include '../../includes/sidebar.php';
?>

<style>
    .stat-card { background: white; border-radius: 12px; border: 1px solid #e2e8f0; padding: 15px; transition: all 0.2s; }
    .stat-card:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
    .btn-primary { background: #1A3C5E; color: white; padding: 8px 16px; border-radius: 8px; border: none; cursor: pointer; transition: background 0.2s; }
    .btn-primary:hover { background: #0F2A44; }
    .btn-secondary { background: #e2e8f0; color: #333; padding: 8px 16px; border-radius: 8px; border: none; cursor: pointer; }
    .btn-success { background: #10b981; color: white; padding: 4px 10px; border-radius: 6px; border: none; cursor: pointer; font-size: 12px; }
    .btn-danger { background: #ef4444; color: white; padding: 4px 10px; border-radius: 6px; border: none; cursor: pointer; font-size: 12px; }
    .btn-warning { background: #f59e0b; color: white; padding: 4px 10px; border-radius: 6px; border: none; cursor: pointer; font-size: 12px; }
    .btn-info { background: #3b82f6; color: white; padding: 4px 10px; border-radius: 6px; border: none; cursor: pointer; font-size: 12px; }
    .modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 1000; display: flex; align-items: center; justify-content: center; }
    .modal-content { background: white; border-radius: 16px; max-width: 90%; width: 700px; max-height: 90vh; overflow-y: auto; }
    .status-badge { display: inline-block; padding: 3px 10px; border-radius: 20px; font-size: 12px; font-weight: 500; }
    .status-present { background: #d1fae5; color: #065f46; }
    .status-absent { background: #fee2e2; color: #991b1b; }
    .status-late { background: #fef3c7; color: #92400e; }
    .status-half_day { background: #dbeafe; color: #1e40af; }
    .status-holiday { background: #f3e8ff; color: #6b21a8; }
    .worker-checkbox-list { max-height: 400px; overflow-y: auto; }
    .worker-item { padding: 8px 12px; border-bottom: 1px solid #f0f0f0; display: flex; align-items: center; gap: 12px; }
    .worker-item:hover { background: #f9fafb; }
    .filter-select { border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 12px; font-size: 14px; }
</style>

<div class="p-6">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-800">Attendance Management</h1>
        <p class="text-gray-500">Track and manage worker attendance</p>
    </div>

    <?php if($success): ?>
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4"><?php echo $success; ?></div>
    <?php endif; ?>

    <?php if($error): ?>
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4"><?php echo $error; ?></div>
    <?php endif; ?>

    <!-- Statistics Cards -->
    <div class="grid grid-cols-1 md:grid-cols-5 gap-4 mb-6">
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-500 text-xs">Total Workers</p>
                    <p class="text-2xl font-bold text-gray-800"><?php echo $total_workers; ?></p>
                </div>
                <div class="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center"><i class="fas fa-users text-blue-600"></i></div>
            </div>
        </div>
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-500 text-xs">Today Present</p>
                    <p class="text-2xl font-bold text-green-600"><?php echo $today_present; ?></p>
                </div>
                <div class="w-10 h-10 bg-green-100 rounded-full flex items-center justify-center"><i class="fas fa-check-circle text-green-600"></i></div>
            </div>
        </div>
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-500 text-xs">Today Absent</p>
                    <p class="text-2xl font-bold text-red-600"><?php echo $today_absent; ?></p>
                </div>
                <div class="w-10 h-10 bg-red-100 rounded-full flex items-center justify-center"><i class="fas fa-times-circle text-red-600"></i></div>
            </div>
        </div>
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-500 text-xs">Today Late</p>
                    <p class="text-2xl font-bold text-yellow-600"><?php echo $today_late; ?></p>
                </div>
                <div class="w-10 h-10 bg-yellow-100 rounded-full flex items-center justify-center"><i class="fas fa-clock text-yellow-600"></i></div>
            </div>
        </div>
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-500 text-xs">Month Present %</p>
                    <p class="text-2xl font-bold text-purple-600"><?php
                        $total_marked = $monthly_stats['total_marked'] ?? 0;
                        $month_present = $monthly_stats['month_present'] ?? 0;
                        echo $total_marked > 0 ? round(($month_present / $total_marked) * 100) . '%' : '0%';
                    ?></p>
                </div>
                <div class="w-10 h-10 bg-purple-100 rounded-full flex items-center justify-center"><i class="fas fa-chart-bar text-purple-600"></i></div>
            </div>
        </div>
    </div>

    <!-- Mark Attendance Button & Filters -->
    <div class="flex flex-wrap justify-between items-center gap-4 mb-5">
        <button onclick="openMarkModal()" class="btn-primary flex items-center gap-2">
            <i class="fas fa-calendar-check"></i> Mark Attendance
        </button>

        <div class="flex flex-wrap gap-3">
            <form method="GET" class="flex flex-wrap items-center gap-2">
                <input type="date" name="date" value="<?php echo $filter_date; ?>" class="filter-select">
                <select name="worker_id" class="filter-select">
                    <option value="">All Workers</option>
                    <?php foreach($workers as $w): ?>
                        <option value="<?php echo $w['id']; ?>" <?php echo $filter_worker == $w['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($w['full_name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="status" class="filter-select">
                    <option value="">All Status</option>
                    <option value="present" <?php echo $filter_status == 'present' ? 'selected' : ''; ?>>Present</option>
                    <option value="absent" <?php echo $filter_status == 'absent' ? 'selected' : ''; ?>>Absent</option>
                    <option value="late" <?php echo $filter_status == 'late' ? 'selected' : ''; ?>>Late</option>
                    <option value="half_day" <?php echo $filter_status == 'half_day' ? 'selected' : ''; ?>>Half Day</option>
                    <option value="holiday" <?php echo $filter_status == 'holiday' ? 'selected' : ''; ?>>Holiday</option>
                </select>
                <button type="submit" class="bg-gray-100 border rounded-lg px-3 py-2"><i class="fas fa-filter"></i></button>
                <?php if($filter_date != date('Y-m-d') || $filter_worker || $filter_status): ?>
                    <a href="manage_attendance.php" class="bg-gray-100 border rounded-lg px-3 py-2 text-sm">Clear</a>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <!-- Attendance Table -->
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50">
                    <tr class="border-b">
                        <th class="px-4 py-3 text-left">Date</th>
                        <th class="px-4 py-3 text-left">Worker</th>
                        <th class="px-4 py-3 text-left">Department</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-left">Check In</th>
                        <th class="px-4 py-3 text-left">Check Out</th>
                        <th class="px-4 py-3 text-left">Hours</th>
                        <th class="px-4 py-3 text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(count($attendance_records) > 0): ?>
                        <?php foreach($attendance_records as $rec): ?>
                        <tr class="border-b hover:bg-gray-50">
                            <td class="px-4 py-3 text-gray-600"><?php echo date('d M Y', strtotime($rec['date'])); ?></td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2">
                                    <div class="w-8 h-8 bg-gray-200 rounded-full flex items-center justify-center"><i class="fas fa-user text-gray-500 text-xs"></i></div>
                                    <span class="font-medium text-gray-800"><?php echo htmlspecialchars($rec['full_name']); ?></span>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-gray-500"><?php echo ucfirst($rec['department'] ?? 'General'); ?></td>
                            <td class="px-4 py-3">
                                <span class="status-badge status-<?php echo $rec['status']; ?>">
                                    <?php echo ucfirst(str_replace('_', ' ', $rec['status'])); ?>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-gray-600"><?php echo $rec['check_in'] ? date('h:i A', strtotime($rec['check_in'])) : '-'; ?></td>
                            <td class="px-4 py-3 text-gray-600"><?php echo $rec['check_out'] ? date('h:i A', strtotime($rec['check_out'])) : '-'; ?></td>
                            <td class="px-4 py-3 text-gray-600"><?php echo $rec['total_hours'] ? $rec['total_hours'] . 'h' : '-'; ?></td>
                            <td class="px-4 py-3 text-center">
                                <div class="flex items-center justify-center gap-2">
                                    <button onclick="editAttendance(<?php echo $rec['id']; ?>)" class="text-blue-600 hover:text-blue-800" title="Edit"><i class="fas fa-edit"></i></button>
                                    <a href="?delete=<?php echo $rec['id']; ?>&date=<?php echo $filter_date; ?>" onclick="return confirm('Delete this attendance record?')" class="text-red-500 hover:text-red-700" title="Delete"><i class="fas fa-trash"></i></a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="8" class="text-center py-10 text-gray-400">No attendance records found for the selected filters</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Mark Attendance Modal -->
<div id="markModal" class="modal-overlay" style="display: none;">
    <div class="modal-content" style="max-width: 800px;" onclick="event.stopPropagation()">
        <div class="sticky top-0 bg-white border-b px-6 py-4 flex justify-between items-center">
            <h3 class="text-lg font-semibold">Mark Attendance</h3>
            <button onclick="closeModal('markModal')" class="text-gray-400 text-2xl">&times;</button>
        </div>
        <form method="POST" class="p-6">
            <input type="hidden" name="mark_attendance" value="1">
            <div class="mb-4">
                <label class="block text-sm font-medium mb-1">Date</label>
                <input type="date" name="date" value="<?php echo date('Y-m-d'); ?>" class="w-full border rounded-lg px-3 py-2" required>
            </div>
            <div class="mb-2 flex items-center justify-between">
                <label class="block text-sm font-medium">Workers</label>
                <div class="flex gap-2">
                    <button type="button" onclick="toggleAllWorkers(true)" class="text-xs text-blue-600 hover:underline">Select All</button>
                    <button type="button" onclick="toggleAllWorkers(false)" class="text-xs text-gray-600 hover:underline">Deselect All</button>
                    <button type="button" onclick="setAllStatus('present')" class="text-xs text-green-600 hover:underline">All Present</button>
                    <button type="button" onclick="setAllStatus('absent')" class="text-xs text-red-600 hover:underline">All Absent</button>
                </div>
            </div>
            <div class="worker-checkbox-list border rounded-lg">
                <?php if(count($workers) > 0): ?>
                    <?php foreach($workers as $worker): ?>
                    <div class="worker-item">
                        <input type="checkbox" class="worker-select" name="workers[<?php echo $worker['id']; ?>][selected]" value="1" checked>
                        <div class="flex-1">
                            <span class="font-medium text-sm"><?php echo htmlspecialchars($worker['full_name']); ?></span>
                            <span class="text-xs text-gray-400 ml-2"><?php echo htmlspecialchars($worker['employee_id'] ?? ''); ?></span>
                        </div>
                        <select name="workers[<?php echo $worker['id']; ?>][status]" class="border rounded px-2 py-1 text-xs">
                            <option value="present">Present</option>
                            <option value="absent">Absent</option>
                            <option value="late">Late</option>
                            <option value="half_day">Half Day</option>
                            <option value="holiday">Holiday</option>
                        </select>
                        <input type="time" name="workers[<?php echo $worker['id']; ?>][check_in]" placeholder="In" class="border rounded px-2 py-1 text-xs w-20" value="08:00">
                        <input type="time" name="workers[<?php echo $worker['id']; ?>][check_out]" placeholder="Out" class="border rounded px-2 py-1 text-xs w-20" value="17:00">
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="text-center py-6 text-gray-400">No active workers found. <a href="manage_workers.php" class="text-blue-600">Add workers first</a>.</div>
                <?php endif; ?>
            </div>
            <div class="flex gap-3 mt-6">
                <button type="submit" class="btn-primary flex-1" <?php echo count($workers) == 0 ? 'disabled' : ''; ?>>Save Attendance</button>
                <button type="button" onclick="closeModal('markModal')" class="btn-secondary flex-1">Cancel</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Attendance Modal -->
<div id="editModal" class="modal-overlay" style="display: none;">
    <div class="modal-content" style="max-width: 500px;" onclick="event.stopPropagation()">
        <div class="sticky top-0 bg-white border-b px-6 py-4 flex justify-between items-center">
            <h3 class="text-lg font-semibold">Edit Attendance</h3>
            <button onclick="closeModal('editModal')" class="text-gray-400 text-2xl">&times;</button>
        </div>
        <form method="POST" class="p-6" id="editForm">
            <input type="hidden" name="update_attendance" value="1">
            <input type="hidden" name="record_id" id="editRecordId" value="">
            <div class="mb-4">
                <label class="block text-sm font-medium mb-1">Worker</label>
                <p id="editWorkerName" class="text-gray-800 font-medium"></p>
            </div>
            <div class="mb-4">
                <label class="block text-sm font-medium mb-1">Date</label>
                <p id="editDate" class="text-gray-800"></p>
            </div>
            <div class="grid grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-sm font-medium mb-1">Status</label>
                    <select name="status" id="editStatus" class="w-full border rounded-lg px-3 py-2">
                        <option value="present">Present</option>
                        <option value="absent">Absent</option>
                        <option value="late">Late</option>
                        <option value="half_day">Half Day</option>
                        <option value="holiday">Holiday</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Total Hours</label>
                    <input type="number" name="total_hours" id="editHours" step="0.5" class="w-full border rounded-lg px-3 py-2">
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Check In</label>
                    <input type="time" name="check_in" id="editCheckIn" class="w-full border rounded-lg px-3 py-2">
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Check Out</label>
                    <input type="time" name="check_out" id="editCheckOut" class="w-full border rounded-lg px-3 py-2">
                </div>
            </div>
            <div class="flex gap-3">
                <button type="submit" class="btn-primary flex-1">Update</button>
                <button type="button" onclick="closeModal('editModal')" class="btn-secondary flex-1">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
let editRecordId = null;

function openMarkModal() {
    document.getElementById('markModal').style.display = 'flex';
}

function closeModal(id) {
    document.getElementById(id).style.display = 'none';
}

function toggleAllWorkers(select) {
    document.querySelectorAll('.worker-select').forEach(cb => cb.checked = select);
}

function setAllStatus(status) {
    document.querySelectorAll('.worker-item select').forEach(sel => {
        if (sel.closest('.worker-item').querySelector('.worker-select').checked) {
            sel.value = status;
        }
    });
}

function editAttendance(id) {
    editRecordId = id;
    const modal = document.getElementById('editModal');
    const form = document.getElementById('editForm');
    document.getElementById('editRecordId').value = id;

    // Find the record row and extract data
    const rows = document.querySelectorAll('tbody tr');
    for (const row of rows) {
        const editBtn = row.querySelector('button[onclick*="editAttendance(' + id + ')"]');
        if (editBtn) {
            const cells = row.querySelectorAll('td');
            document.getElementById('editWorkerName').textContent = cells[1].textContent.trim();
            document.getElementById('editDate').textContent = cells[0].textContent.trim();

            const statusText = cells[3].textContent.trim().toLowerCase();
            document.getElementById('editStatus').value = statusText;

            const checkIn = cells[4].textContent.trim();
            document.getElementById('editCheckIn').value = checkIn !== '-' ? convertTo24Hour(checkIn) : '';

            const checkOut = cells[5].textContent.trim();
            document.getElementById('editCheckOut').value = checkOut !== '-' ? convertTo24Hour(checkOut) : '';

            const hours = cells[6].textContent.trim();
            document.getElementById('editHours').value = hours !== '-' ? parseFloat(hours) : '';

            break;
        }
    }

    modal.style.display = 'flex';
}

function convertTo24Hour(time12) {
    if (!time12) return '';
    const match = time12.match(/(\d{2}):(\d{2})\s*(AM|PM)/i);
    if (!match) return time12;
    let hours = parseInt(match[1]);
    const minutes = match[2];
    const ampm = match[3].toUpperCase();
    if (ampm === 'PM' && hours !== 12) hours += 12;
    if (ampm === 'AM' && hours === 12) hours = 0;
    return String(hours).padStart(2, '0') + ':' + minutes;
}

// Close modals when clicking overlay
document.querySelectorAll('.modal-overlay').forEach(el => {
    el.addEventListener('click', function() {
        this.style.display = 'none';
    });
});
</script>

<?php include '../../includes/footer.php'; ?>
