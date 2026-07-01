<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';
redirectIfNotAuthorized(['worker']);

$database = new Database();
$db = $database->getConnection();

$user_id = $_SESSION['user_id'];

// AJAX: mark single notification as read
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    if (isset($_POST['mark_read']) && isset($_POST['notification_id'])) {
        $nid = intval($_POST['notification_id']);
        $stmt = $db->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
        $stmt->execute([$nid, $user_id]);
        echo json_encode(['success' => true]);
        exit;
    }
}

// Mark all as read
if (isset($_GET['mark_read'])) {
    try {
        $stmt = $db->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = :uid");
        $stmt->bindParam(":uid", $user_id);
        $stmt->execute();
    } catch (Exception $e) {}
}

try {
    $stmt = $db->prepare("SELECT * FROM notifications WHERE user_id = :uid ORDER BY created_at DESC");
    $stmt->bindParam(":uid", $user_id);
    $stmt->execute();
    $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $notifications = [];
}

include '../../includes/header.php';
include 'sidebar.php';
?>

<div class="px-4 sm:px-6 lg:px-8 py-8 w-full">
    <div class="top-bar bg-white border-b border-gray-200 px-5 py-3 flex justify-between items-center sticky top-0 z-10" style="margin: -32px -1.5rem 1.5rem -1.5rem; padding: 0.75rem 1.5rem;">
        <h1 class="text-lg font-semibold text-gray-800">Notifications</h1>
        <div class="flex items-center space-x-4">
            <a href="?mark_read=1" class="text-sm text-blue-600 hover:underline">Mark all as read</a>
            <i class="fas fa-bell text-gray-400 cursor-pointer hover:text-gray-600"></i>
            <div class="flex items-center space-x-2">
                <div class="w-8 h-8 bg-gray-200 rounded-full flex items-center justify-center">
                    <i class="fas fa-user text-gray-500 text-sm"></i>
                </div>
                <span class="text-sm text-gray-700 hidden sm:block"><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
            </div>
        </div>
    </div>

    <?php if (count($notifications) > 0): ?>
    <div class="space-y-3">
        <?php foreach ($notifications as $note): ?>
        <div class="notification-item bg-white rounded-xl shadow-sm border border-gray-100 p-4 <?php echo !$note['is_read'] ? 'border-l-4 border-l-blue-500 bg-blue-50/30' : ''; ?>" data-id="<?php echo $note['id']; ?>" data-link="<?php echo htmlspecialchars($note['link'] ?? ''); ?>" style="cursor:pointer;">
            <div class="flex items-start space-x-3">
                <div class="flex-shrink-0 w-10 h-10 rounded-full flex items-center justify-center
                    <?php echo $note['type'] == 'success' ? 'bg-green-100' :
                        ($note['type'] == 'warning' ? 'bg-yellow-100' :
                        ($note['type'] == 'error' ? 'bg-red-100' :
                        'bg-blue-100')); ?>">
                    <i class="fas fa-<?php echo $note['type'] == 'success' ? 'check-circle text-green-600' :
                        ($note['type'] == 'warning' ? 'exclamation-triangle text-yellow-600' :
                        ($note['type'] == 'error' ? 'times-circle text-red-600' :
                        'bell text-blue-600')); ?>"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2">
                        <p class="text-sm font-semibold text-gray-800"><?php echo htmlspecialchars($note['title'] ?? ''); ?></p>
                        <?php if (!$note['is_read']): ?>
                        <span class="unread-dot w-2 h-2 bg-blue-600 rounded-full"></span>
                        <?php endif; ?>
                    </div>
                    <p class="text-sm text-gray-600 mt-1"><?php echo htmlspecialchars($note['message'] ?? ''); ?></p>
                    <p class="text-xs text-gray-400 mt-2"><?php echo date('M d, Y h:i A', strtotime($note['created_at'])); ?></p>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="bg-white rounded-xl shadow-md p-12 text-center">
        <i class="fas fa-bell text-gray-300 text-5xl mb-4"></i>
        <p class="text-gray-500">No notifications yet.</p>
    </div>
    <?php endif; ?>
</div>

<script>
// Mark as read on click
document.querySelectorAll('.notification-item').forEach(function(item) {
    item.addEventListener('click', function(e) {
        var link = this.dataset.link;
        var id = this.dataset.id;

        // Mark as read via beacon
        if (this.classList.contains('border-l-blue-500')) {
            var formData = new FormData();
            formData.append('mark_read', '1');
            formData.append('notification_id', id);
            navigator.sendBeacon('notifications.php', formData);
            this.classList.remove('border-l-blue-500', 'bg-blue-50/30');
            var dot = this.querySelector('.unread-dot');
            if (dot) dot.remove();
        }

        if (link) {
            window.location.href = link;
        }
    });
});
</script>
<?php include '../../includes/footer.php'; ?>
