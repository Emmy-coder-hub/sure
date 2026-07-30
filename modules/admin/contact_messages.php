<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'owner', 'ceo', 'vice_ceo', 'comptable'])) {
    header("Location: ../../auth/login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

$db->exec("CREATE TABLE IF NOT EXISTS contact_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(200) NOT NULL,
    email VARCHAR(200) NOT NULL,
    subject VARCHAR(255) DEFAULT '',
    message TEXT NOT NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

if (isset($_GET['mark_read']) && is_numeric($_GET['mark_read'])) {
    $db->prepare("UPDATE contact_messages SET is_read = 1 WHERE id = ?")->execute([$_GET['mark_read']]);
    header("Location: contact_messages.php");
    exit;
}

if (isset($_GET['mark_all_read'])) {
    $db->exec("UPDATE contact_messages SET is_read = 1 WHERE is_read = 0");
    header("Location: contact_messages.php");
    exit;
}

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $del_id = $_GET['delete'];
    $stmt = $db->prepare("SELECT * FROM contact_messages WHERE id = ?");
    $stmt->execute([$del_id]);
    $msg = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($msg) {
        $db->exec("CREATE TABLE IF NOT EXISTS deleted_sections (id INT AUTO_INCREMENT PRIMARY KEY, content_type VARCHAR(50) NOT NULL DEFAULT 'homepage', section_key VARCHAR(100) DEFAULT '', title VARCHAR(255) DEFAULT '', subtitle VARCHAR(255) DEFAULT '', description TEXT, image_path VARCHAR(500), button_text VARCHAR(255) DEFAULT '', button_link VARCHAR(500) DEFAULT '', additional_data TEXT, raw_data TEXT, is_active TINYINT(1) DEFAULT 1, sort_order INT DEFAULT 0, original_tab VARCHAR(50) DEFAULT 'contact_messages', deleted_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $ins = $db->prepare("INSERT INTO deleted_sections (content_type, title, description, raw_data, is_active, original_tab) VALUES (?, ?, ?, ?, ?, ?)");
        $ins->execute(['contact_message', $msg['subject'] ?: $msg['name'], $msg['message'], json_encode(['name' => $msg['name'], 'email' => $msg['email'], 'subject' => $msg['subject'], 'is_read' => $msg['is_read'] ?? 0]), 1, 'contact_messages']);
        $db->prepare("DELETE FROM contact_messages WHERE id = ?")->execute([$del_id]);
    }
    header("Location: contact_messages.php");
    exit;
}

$messages = $db->query("SELECT * FROM contact_messages ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
$unread_count = $db->query("SELECT COUNT(*) FROM contact_messages WHERE is_read = 0")->fetchColumn();

$page_title = 'Contact Messages';
include '../../includes/header.php';
include '../../includes/sidebar.php';
?>
<style>
.page-header { background: linear-gradient(135deg, var(--primary), var(--primary-light)); padding: 24px 32px; color: #fff; }
.page-header h1 { font-size: 24px; font-weight: 700; }
.page-header p { color: rgba(255,255,255,0.7); font-size: 14px; margin-top: 4px; }
.container { max-width: 1200px; margin: 0 auto; padding: 24px; }
.card { background: var(--card-bg); border-radius: 16px; box-shadow: 0 1px 3px rgba(0,0,0,0.06); border: 1px solid var(--border); overflow: hidden; }
.card-header { padding: 20px 24px; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; }
.card-header h3 { font-size: 16px; font-weight: 600; }
.card-body { padding: 24px; }
.btn { padding: 8px 16px; border-radius: 8px; font-size: 13px; font-weight: 500; border: none; cursor: pointer; transition: all 0.2s; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; }
.btn-primary { background: var(--primary); color: #fff; }
.btn-primary:hover { background: var(--primary-light); }
.btn-danger { background: var(--danger); color: #fff; }
.btn-danger:hover { background: #dc2626; }
.btn-sm { padding: 5px 10px; font-size: 11px; }
.table-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 14px; }
th { text-align: left; padding: 12px 16px; background: #f8fafc; color: var(--text-light); font-weight: 600; font-size: 12px; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 2px solid var(--border); }
td { padding: 12px 16px; border-bottom: 1px solid var(--border); vertical-align: middle; }
tr.unread { background: #f0f7ff; font-weight: 600; }
tr.unread td:first-child { border-left: 3px solid var(--primary); }
tr:hover td { background: #f8fafc; }
.badge { display: inline-block; padding: 3px 10px; border-radius: 50px; font-size: 11px; font-weight: 600; }
.badge-unread { background: #dbeafe; color: #1d4ed8; }
.badge-read { background: #f1f5f9; color: #64748b; }
.empty-state { text-align: center; padding: 60px 20px; color: var(--text-light); }
.empty-state i { font-size: 48px; display: block; margin-bottom: 16px; opacity: 0.3; }
</style>

<div class="p-5">
    <div class="page-header">
        <div style="display:flex; align-items:center; gap:12px;">
            <a href="manage_homepage.php?tab=contact_messages" style="display:inline-flex; align-items:center; gap:6px; font-size:14px; color:#fff; background:rgba(255,255,255,0.2); padding:6px 14px; border-radius:8px; text-decoration:none; transition:background 0.15s;"><i class="fas fa-arrow-left"></i> Back</a>
            <h1><i class="fas fa-envelope mr-2"></i>Contact Messages</h1>
        </div>
        <p>Messages sent from the public website contact form</p>
    </div>
    <div class="container">
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-list mr-2" style="color:var(--primary);"></i> All Messages <?php if($unread_count > 0): ?><span class="badge badge-unread"><?php echo $unread_count; ?> unread</span><?php endif; ?></h3>
                <div class="flex gap-2" style="display:flex;gap:8px;">
                    <?php if($unread_count > 0): ?>
                    <a href="?mark_all_read=1" class="btn btn-primary btn-sm"><i class="fas fa-check-double"></i> Mark All Read</a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-body">
                <?php if (empty($messages)): ?>
                <div class="empty-state">
                    <i class="fas fa-inbox"></i>
                    <p style="font-size:16px;font-weight:500;">No messages yet</p>
                    <p style="font-size:13px;">Messages from the public contact form will appear here.</p>
                </div>
                <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Name</th><th>Email</th><th>Subject</th><th>Message</th><th>Date</th><th>Status</th><th style="width:100px;">Actions</th></tr></thead>
                        <tbody>
                            <?php foreach($messages as $m): ?>
                            <tr class="<?php echo $m['is_read'] ? '' : 'unread'; ?>">
                                <td><strong><?php echo htmlspecialchars($m['name']); ?></strong></td>
                                <td><a href="mailto:<?php echo htmlspecialchars($m['email']); ?>" style="color:var(--primary);"><?php echo htmlspecialchars($m['email']); ?></a></td>
                                <td><?php echo htmlspecialchars($m['subject'] ?: '-'); ?></td>
                                <td style="max-width:250px;"><p style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?php echo htmlspecialchars($m['message']); ?></p></td>
                                <td style="white-space:nowrap;"><?php echo date('M j, Y g:i A', strtotime($m['created_at'])); ?></td>
                                <td><span class="badge <?php echo $m['is_read'] ? 'badge-read' : 'badge-unread'; ?>"><?php echo $m['is_read'] ? 'Read' : 'New'; ?></span></td>
                                <td>
                                    <?php if(!$m['is_read']): ?>
                                    <a href="?mark_read=<?php echo $m['id']; ?>" class="btn btn-sm btn-primary" title="Mark as read"><i class="fas fa-check"></i></a>
                                    <?php endif; ?>
                                    <a href="?delete=<?php echo $m['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this message?')" title="Delete"><i class="fas fa-trash"></i></a>
                                </td>
                            </tr>
                            <?php if(!$m['is_read']): ?>
                            <tr style="background:#f8fafc;">
                                <td colspan="7" style="padding:8px 16px 16px 19px;font-size:13px;color:var(--text);line-height:1.6;border-bottom:2px solid var(--border);">
                                    <strong>Full message:</strong><br><?php echo nl2br(htmlspecialchars($m['message'])); ?>
                                </td>
                            </tr>
                            <?php endif; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
