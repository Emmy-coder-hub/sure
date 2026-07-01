<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';
redirectIfNotAuthorized(['worker']);

$database = new Database();
$db = $database->getConnection();

$user_id = $_SESSION['user_id'];
$month = $_GET['month'] ?? date('Y-m');
$month_start = $month . '-01';
$month_end = date('Y-m-t', strtotime($month_start));

try {
    $stmt = $db->prepare("SELECT * FROM attendance WHERE user_id = :uid AND date BETWEEN :ms AND :me ORDER BY date DESC");
    $stmt->bindParam(":uid", $user_id);
    $stmt->bindParam(":ms", $month_start);
    $stmt->bindParam(":me", $month_end);
    $stmt->execute();
    $attendance_records = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $attendance_records = [];
}

// Summary
$present = count(array_filter($attendance_records, fn($a) => $a['status'] == 'present'));
$absent = count(array_filter($attendance_records, fn($a) => $a['status'] == 'absent'));
$late = count(array_filter($attendance_records, fn($a) => $a['status'] == 'late'));
$half_day = count(array_filter($attendance_records, fn($a) => $a['status'] == 'half_day'));
$holiday = count(array_filter($attendance_records, fn($a) => $a['status'] == 'holiday'));

include '../../includes/header.php';
include 'sidebar.php';
?>

<div class="px-4 sm:px-6 lg:px-8 py-8 w-full">
    <div class="top-bar bg-white border-b border-gray-200 px-5 py-3 flex justify-between items-center sticky top-0 z-10" style="margin: -32px -1.5rem 1.5rem -1.5rem; padding: 0.75rem 1.5rem;">
        <h1 class="text-lg font-semibold text-gray-800">My Attendance</h1>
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

    <!-- Month navigation -->
    <div class="flex items-center justify-between mb-6">
        <a href="?month=<?php echo date('Y-m', strtotime($month . ' -1 month')); ?>" class="px-4 py-2 bg-white border border-gray-200 rounded-lg text-sm hover:bg-gray-50">
            <i class="fas fa-chevron-left mr-1"></i> Previous
        </a>
        <h2 class="text-lg font-semibold text-gray-800"><?php echo date('F Y', strtotime($month_start)); ?></h2>
        <a href="?month=<?php echo date('Y-m', strtotime($month . ' +1 month')); ?>" class="px-4 py-2 bg-white border border-gray-200 rounded-lg text-sm hover:bg-gray-50">
            Next <i class="fas fa-chevron-right ml-1"></i>
        </a>
    </div>

    <!-- Summary -->
    <div class="grid grid-cols-2 sm:grid-cols-5 gap-4 mb-6">
        <div class="bg-green-50 border border-green-200 rounded-xl p-4 text-center">
            <p class="text-2xl font-bold text-green-700"><?php echo $present; ?></p>
            <p class="text-xs text-green-600 mt-1">Present</p>
        </div>
        <div class="bg-red-50 border border-red-200 rounded-xl p-4 text-center">
            <p class="text-2xl font-bold text-red-700"><?php echo $absent; ?></p>
            <p class="text-xs text-red-600 mt-1">Absent</p>
        </div>
        <div class="bg-yellow-50 border border-yellow-200 rounded-xl p-4 text-center">
            <p class="text-2xl font-bold text-yellow-700"><?php echo $late; ?></p>
            <p class="text-xs text-yellow-600 mt-1">Late</p>
        </div>
        <div class="bg-orange-50 border border-orange-200 rounded-xl p-4 text-center">
            <p class="text-2xl font-bold text-orange-700"><?php echo $half_day; ?></p>
            <p class="text-xs text-orange-600 mt-1">Half Day</p>
        </div>
        <div class="bg-purple-50 border border-purple-200 rounded-xl p-4 text-center">
            <p class="text-2xl font-bold text-purple-700"><?php echo $holiday; ?></p>
            <p class="text-xs text-purple-600 mt-1">Holiday</p>
        </div>
    </div>

    <!-- Records -->
    <?php if (count($attendance_records) > 0): ?>
    <div class="bg-white rounded-xl shadow-md overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th class="text-left px-4 py-3 font-medium text-gray-600">Date</th>
                    <th class="text-left px-4 py-3 font-medium text-gray-600">Status</th>
                    <th class="text-left px-4 py-3 font-medium text-gray-600">Check In</th>
                    <th class="text-left px-4 py-3 font-medium text-gray-600">Check Out</th>
                    <th class="text-left px-4 py-3 font-medium text-gray-600">Hours</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php foreach ($attendance_records as $a): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-3 text-gray-800"><?php echo date('D, M d, Y', strtotime($a['date'])); ?></td>
                    <td class="px-4 py-3">
                        <span class="px-2 py-1 rounded-full text-xs font-medium
                            <?php echo $a['status'] == 'present' ? 'bg-green-100 text-green-700' :
                                ($a['status'] == 'late' ? 'bg-yellow-100 text-yellow-700' :
                                ($a['status'] == 'half_day' ? 'bg-orange-100 text-orange-700' :
                                ($a['status'] == 'holiday' ? 'bg-purple-100 text-purple-700' :
                                'bg-red-100 text-red-700'))); ?>">
                            <?php echo ucfirst($a['status']); ?>
                        </span>
                    </td>
                    <td class="px-4 py-3 text-gray-600"><?php echo $a['check_in'] ? date('h:i A', strtotime($a['check_in'])) : '-'; ?></td>
                    <td class="px-4 py-3 text-gray-600"><?php echo $a['check_out'] ? date('h:i A', strtotime($a['check_out'])) : '-'; ?></td>
                    <td class="px-4 py-3 text-gray-600"><?php echo $a['total_hours'] ? number_format($a['total_hours'], 1) . 'h' : '-'; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
    <div class="bg-white rounded-xl shadow-md p-12 text-center">
        <i class="fas fa-calendar-check text-gray-300 text-5xl mb-4"></i>
        <p class="text-gray-500">No attendance records for this month.</p>
    </div>
    <?php endif; ?>
</div>

<?php include '../../includes/footer.php'; ?>
