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
    $stmt = $db->prepare("SELECT daily_rate, wage_type FROM workers WHERE user_id = :uid");
    $stmt->bindParam(":uid", $user_id);
    $stmt->execute();
    $worker = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $worker = false;
}
$daily_rate = $worker ? floatval($worker['daily_rate']) : 0;

try {
    $stmt = $db->prepare("SELECT *, COALESCE(daily_rate, :dr) as eff_rate FROM attendance WHERE user_id = :uid AND date BETWEEN :ms AND :me ORDER BY date DESC");
    $stmt->bindParam(":uid", $user_id);
    $stmt->bindParam(":ms", $month_start);
    $stmt->bindParam(":me", $month_end);
    $stmt->bindParam(":dr", $daily_rate);
    $stmt->execute();
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $records = [];
}

$total_days = count($records);
$total_wage = 0;
$present = 0; $absent = 0; $late = 0; $half_day = 0;
foreach ($records as $r) {
    $total_wage += floatval($r['total_wage']);
    switch ($r['status']) {
        case 'present': $present++; break;
        case 'absent': $absent++; break;
        case 'late': $late++; break;
        case 'half_day': $half_day++; break;
    }
}

try {
    $stmt = $db->prepare("SELECT COALESCE(SUM(total_wage), 0) as overall FROM attendance WHERE user_id = :uid");
    $stmt->bindParam(":uid", $user_id);
    $stmt->execute();
    $overall_wage = floatval($stmt->fetch(PDO::FETCH_ASSOC)['overall']);
} catch (Exception $e) {
    $overall_wage = 0;
}

try {
    $stmt = $db->prepare("SELECT COALESCE(total_earned_salary, 0) as earned, COALESCE(total_paid_salary, 0) as paid FROM workers WHERE user_id = :uid");
    $stmt->bindParam(":uid", $user_id);
    $stmt->execute();
    $sal = $stmt->fetch(PDO::FETCH_ASSOC);
    $total_earned_sal = floatval($sal['earned']);
    $total_paid_sal = floatval($sal['paid']);
    $available_balance = $total_earned_sal - $total_paid_sal;
} catch (Exception $e) {
    $total_earned_sal = 0;
    $total_paid_sal = 0;
    $available_balance = 0;
}

include '../../includes/header.php';
include 'sidebar.php';
?>

<div class="px-4 sm:px-6 lg:px-8 py-8 w-full">
    <div class="top-bar bg-white border-b border-gray-200 px-5 py-3 flex justify-between items-center sticky top-0 z-10" style="margin: -32px -1.5rem 1.5rem -1.5rem; padding: 0.75rem 1.5rem;">
        <h1 class="text-lg font-semibold text-gray-800">My Salary</h1>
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

    <!-- Daily Rate Card -->
    <div class="bg-gradient-to-r from-[#0f2b4a] to-[#1a3f5c] rounded-xl p-6 mb-6 text-white">
        <div class="flex items-center justify-between flex-wrap gap-4">
            <div>
                <p class="text-gray-300 text-sm">Daily Rate</p>
                <p class="text-3xl font-bold mt-1"><?php echo number_format($daily_rate, 2); ?> RWF</p>
            </div>
            <div class="text-right">
                <p class="text-gray-300 text-sm">Total Wage (This Month)</p>
                <p class="text-3xl font-bold mt-1"><?php echo number_format($total_wage, 2); ?> RWF</p>
            </div>
            <div class="text-right">
                <p class="text-gray-300 text-sm">Unpaid Balance</p>
                <p class="text-3xl font-bold mt-1 text-yellow-300"><?php echo number_format($available_balance, 2); ?> RWF</p>
            </div>
        </div>
    </div>

    <!-- Salary Summary Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
        <div class="bg-gradient-to-br from-green-50 to-green-100 rounded-xl p-5 border border-green-200">
            <p class="text-xs font-semibold text-green-700 uppercase tracking-wide">Total Earned Salary</p>
            <p class="text-2xl font-bold text-green-800 mt-1"><?php echo number_format($total_earned_sal); ?> RWF</p>
            <p class="text-xs text-green-600 mt-1">All-time earnings</p>
        </div>
        <div class="bg-gradient-to-br from-blue-50 to-blue-100 rounded-xl p-5 border border-blue-200">
            <p class="text-xs font-semibold text-blue-700 uppercase tracking-wide">Total Paid Salary</p>
            <p class="text-2xl font-bold text-blue-800 mt-1"><?php echo number_format($total_paid_sal); ?> RWF</p>
            <p class="text-xs text-blue-600 mt-1">Amount disbursed</p>
        </div>
        <div class="bg-gradient-to-br from-amber-50 to-amber-100 rounded-xl p-5 border border-amber-200">
            <p class="text-xs font-semibold text-amber-700 uppercase tracking-wide">Available Balance</p>
            <p class="text-2xl font-bold text-amber-800 mt-1"><?php echo number_format($available_balance); ?> RWF</p>
            <p class="text-xs text-amber-600 mt-1">Unpaid (Earned &minus; Paid)</p>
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
        <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 text-center">
            <p class="text-2xl font-bold text-blue-700"><?php echo $total_days; ?></p>
            <p class="text-xs text-blue-600 mt-1">Total Days</p>
        </div>
    </div>

    <!-- Daily Records -->
    <?php if (count($records) > 0): ?>
    <div class="bg-white rounded-xl shadow-md overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th class="text-left px-4 py-3 font-medium text-gray-600">Date</th>
                    <th class="text-left px-4 py-3 font-medium text-gray-600">Status</th>
                    <th class="text-left px-4 py-3 font-medium text-gray-600">Check In</th>
                    <th class="text-left px-4 py-3 font-medium text-gray-600">Check Out</th>
                    <th class="text-left px-4 py-3 font-medium text-gray-600">Hours</th>
                    <th class="text-left px-4 py-3 font-medium text-gray-600">Daily Rate</th>
                    <th class="text-left px-4 py-3 font-medium text-gray-600">Total Wage</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php foreach ($records as $r): ?>
                <?php
                    $eff_rate = floatval($r['daily_rate'] ?: $daily_rate);
                    $day_wage = floatval($r['total_wage']);
                ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-3 text-gray-800"><?php echo date('D, M d, Y', strtotime($r['date'])); ?></td>
                    <td class="px-4 py-3">
                        <span class="px-2 py-1 rounded-full text-xs font-medium
                            <?php echo $r['status'] == 'present' ? 'bg-green-100 text-green-700' :
                                ($r['status'] == 'late' ? 'bg-yellow-100 text-yellow-700' :
                                ($r['status'] == 'half_day' ? 'bg-orange-100 text-orange-700' :
                                ($r['status'] == 'holiday' ? 'bg-purple-100 text-purple-700' :
                                'bg-red-100 text-red-700'))); ?>">
                            <?php echo ucfirst($r['status']); ?>
                        </span>
                    </td>
                    <td class="px-4 py-3 text-gray-600"><?php echo $r['check_in'] ? date('h:i A', strtotime($r['check_in'])) : '-'; ?></td>
                    <td class="px-4 py-3 text-gray-600"><?php echo $r['check_out'] ? date('h:i A', strtotime($r['check_out'])) : '-'; ?></td>
                    <td class="px-4 py-3 text-gray-600"><?php echo $r['total_hours'] ? number_format($r['total_hours'], 1) . 'h' : '-'; ?></td>
                    <td class="px-4 py-3 text-gray-800 font-medium"><?php echo number_format($eff_rate, 0); ?> RWF</td>
                    <td class="px-4 py-3 text-green-700 font-semibold"><?php echo number_format($day_wage, 0); ?> RWF</td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot class="bg-gray-50 border-t border-gray-200">
                <tr>
                    <td colspan="5" class="px-4 py-3 text-right font-semibold text-gray-800">Total</td>
                    <td class="px-4 py-3 font-semibold text-gray-800"><?php echo number_format($daily_rate, 0); ?> RWF</td>
                    <td class="px-4 py-3 font-bold text-green-700"><?php echo number_format($total_wage, 0); ?> RWF</td>
                </tr>
            </tfoot>
        </table>
    </div>
    <?php else: ?>
    <div class="bg-white rounded-xl shadow-md p-12 text-center">
        <i class="fas fa-coins text-gray-300 text-5xl mb-4"></i>
        <p class="text-gray-500">No salary records for this month.</p>
    </div>
    <?php endif; ?>
</div>

<?php include '../../includes/footer.php'; ?>
