<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../../auth/login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

$user_id = $_SESSION['user_id'];
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_message'])) {
    $receiver_id = intval($_POST['receiver_id']);
    $subject = trim($_POST['subject']);
    $message = trim($_POST['message']);

    if (empty($message)) {
        $error = "Message cannot be empty";
    } elseif ($receiver_id == $user_id) {
        $error = "You cannot send message to yourself";
    } else {
        $checkUser = $db->prepare("SELECT id FROM users WHERE id = ? AND status = 'active'");
        $checkUser->execute([$user_id]);
        if ($checkUser->rowCount() == 0) {
            $error = "Your account is not active or not found";
        } else {
            $check = $db->prepare("SELECT id FROM users WHERE id = ? AND status = 'active'");
            $check->execute([$receiver_id]);

            if ($check->rowCount() == 0) {
                $error = "Recipient not found";
            } else {
                $stmt = $db->prepare("INSERT INTO messages (sender_id, receiver_id, subject, message) VALUES (?, ?, ?, ?)");
                try {
                    if ($stmt->execute([$user_id, $receiver_id, $subject, $message])) {
                        $success = "Message sent successfully!";
                        header("Location: messages.php?chat=" . $receiver_id);
                        exit();
                    } else {
                        $error = "Failed to send message";
                    }
                } catch (PDOException $e) {
                    $error = "Failed to send message. Please try again.";
                    error_log("Message send error: " . $e->getMessage());
                }
            }
        }
    }
}

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $msg_id = $_GET['delete'];
    $mode = $_GET['mode'] ?? 'me';

    $stmt = $db->prepare("SELECT sender_id, receiver_id FROM messages WHERE id = ?");
    $stmt->execute([$msg_id]);
    $msg = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($msg) {
        if ($mode === 'everyone' && $msg['sender_id'] == $user_id) {
            $stmt = $db->prepare("UPDATE messages SET is_deleted_sender = 1, is_deleted_receiver = 1 WHERE id = ?");
        } elseif ($msg['sender_id'] == $user_id) {
            $stmt = $db->prepare("UPDATE messages SET is_deleted_sender = 1 WHERE id = ?");
        } else if ($msg['receiver_id'] == $user_id) {
            $stmt = $db->prepare("UPDATE messages SET is_deleted_receiver = 1 WHERE id = ?");
        }
        $stmt->execute([$msg_id]);
        $success = "Message deleted";
    }
    header("Location: messages.php?chat=" . ($_GET['chat'] ?? ''));
    exit();
}

$users = $db->prepare("SELECT id, full_name, role, department FROM users WHERE id != ? AND status = 'active' ORDER BY full_name");
$users->execute([$user_id]);
$users_list = $users->fetchAll(PDO::FETCH_ASSOC);

$conversations = $db->prepare("
    SELECT DISTINCT
        CASE
            WHEN sender_id = ? THEN receiver_id
            ELSE sender_id
        END as other_user_id,
        (SELECT full_name FROM users WHERE id = other_user_id) as full_name,
        (SELECT role FROM users WHERE id = other_user_id) as role,
        (SELECT message FROM messages WHERE (sender_id = ? AND receiver_id = other_user_id) OR (sender_id = other_user_id AND receiver_id = ?) ORDER BY created_at DESC LIMIT 1) as last_message,
        (SELECT created_at FROM messages WHERE (sender_id = ? AND receiver_id = other_user_id) OR (sender_id = other_user_id AND receiver_id = ?) ORDER BY created_at DESC LIMIT 1) as last_message_time,
        (SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND sender_id = other_user_id AND is_read = 0) as unread_count
    FROM messages
    WHERE (sender_id = ? OR receiver_id = ?)
    AND is_deleted_sender = 0 AND is_deleted_receiver = 0
    ORDER BY last_message_time DESC
");
$conversations->execute([$user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id]);
$conversations_list = $conversations->fetchAll(PDO::FETCH_ASSOC);

$selected_user = null;
$messages_list = [];
$other_user_id = isset($_GET['chat']) ? intval($_GET['chat']) : (isset($conversations_list[0]['other_user_id']) ? $conversations_list[0]['other_user_id'] : 0);

if ($other_user_id > 0) {
    $user_stmt = $db->prepare("SELECT id, full_name, email, role, department FROM users WHERE id = ?");
    $user_stmt->execute([$other_user_id]);
    $selected_user = $user_stmt->fetch(PDO::FETCH_ASSOC);

    $messages_stmt = $db->prepare("
        SELECT m.*,
            u.full_name as sender_name,
            CASE WHEN m.sender_id = ? THEN 'sent' ELSE 'received' END as direction
        FROM messages m
        JOIN users u ON u.id = m.sender_id
        WHERE ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?))
        AND m.is_deleted_sender = 0 AND m.is_deleted_receiver = 0
        ORDER BY m.created_at ASC
    ");
    $messages_stmt->execute([$user_id, $user_id, $other_user_id, $other_user_id, $user_id]);
    $messages_list = $messages_stmt->fetchAll(PDO::FETCH_ASSOC);

    $update = $db->prepare("UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0");
    $update->execute([$other_user_id, $user_id]);
}

$page_title = 'Messages';
include '../../includes/header.php';
include '../../includes/sidebar.php';
?>

<style>
/* ===== Message Page Layout ===== */
.messages-wrapper {
    display: flex;
    height: calc(100vh - 130px);
    background: #efeae2;
    border-radius: 16px;
    overflow: hidden;
    box-shadow: 0 2px 12px rgba(0,0,0,0.08);
}

/* ===== WhatsApp Background Pattern ===== */
.chat-bg-pattern {
    background-color: #efeae2;
    background-image: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23d1c7b7' fill-opacity='0.3'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
}

/* ===== Conversations Sidebar ===== */
.conv-sidebar {
    width: 340px;
    background: #fff;
    border-right: 1px solid #e2e8f0;
    display: flex;
    flex-direction: column;
}

.conv-sidebar-header {
    padding: 14px 16px;
    background: #f0f2f5;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.conv-sidebar-header h2 {
    font-size: 16px;
    font-weight: 600;
    color: #111b21;
}

.conv-search {
    padding: 8px 12px;
    border-bottom: 1px solid #e2e8f0;
}

.conv-search input {
    width: 100%;
    padding: 8px 12px;
    border: none;
    border-radius: 8px;
    background: #f0f2f5;
    font-size: 13px;
    outline: none;
}

.conv-search input:focus {
    background: #fff;
    border: 1px solid #25d366;
}

.conv-list {
    flex: 1;
    overflow-y: auto;
}

.conv-item {
    display: flex;
    align-items: center;
    padding: 12px 16px;
    cursor: pointer;
    transition: background 0.15s;
    border-bottom: 1px solid #f2f2f2;
    text-decoration: none;
}

.conv-item:hover {
    background: #f0f2f5;
}

.conv-item.active {
    background: #f0f2f5;
}

.conv-avatar {
    width: 49px;
    height: 49px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    font-weight: 600;
    font-size: 20px;
    flex-shrink: 0;
    margin-right: 12px;
}

.conv-avatar.admin { background: #e91e63; }
.conv-avatar.manager { background: #ff9800; }
.conv-avatar.worker { background: #4caf50; }
.conv-avatar.default { background: #607d8b; }

.conv-info {
    flex: 1;
    min-width: 0;
}

.conv-name-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.conv-name {
    font-weight: 500;
    color: #111b21;
    font-size: 15px;
}

.conv-time {
    font-size: 11px;
    color: #667781;
}

.conv-last {
    font-size: 13px;
    color: #667781;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    margin-top: 2px;
}

.conv-unread {
    background: #25d366;
    color: #fff;
    font-size: 11px;
    font-weight: 600;
    min-width: 20px;
    height: 20px;
    padding: 0 5px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-left: 8px;
}

/* ===== Chat Area ===== */
.chat-area {
    flex: 1;
    display: flex;
    flex-direction: column;
}

.chat-header {
    padding: 10px 16px;
    background: #f0f2f5;
    display: flex;
    align-items: center;
    justify-content: space-between;
    border-bottom: 1px solid #e2e8f0;
}

.chat-user-info {
    display: flex;
    align-items: center;
    gap: 12px;
}

.chat-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    font-weight: 600;
    font-size: 18px;
}

.chat-user-details h3 {
    font-size: 16px;
    font-weight: 500;
    color: #111b21;
    margin-bottom: 0;
}

.chat-user-details p {
    font-size: 12px;
    color: #667781;
}

/* ===== Messages Container ===== */
.messages-container {
    flex: 1;
    padding: 20px 60px;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 4px;
}

@media (max-width: 768px) {
    .messages-container {
        padding: 20px 16px;
    }
}

/* ===== Message Bubbles (WhatsApp Style) ===== */
.msg-row {
    display: flex;
    flex-direction: column;
    max-width: 65%;
    position: relative;
}

.msg-row.sent {
    align-self: flex-end;
    align-items: flex-end;
}

.msg-row.received {
    align-self: flex-start;
    align-items: flex-start;
}

.msg-bubble {
    padding: 6px 8px 6px 9px;
    border-radius: 8px;
    position: relative;
    word-wrap: break-word;
    box-shadow: 0 1px 1px rgba(0,0,0,0.05);
}

.msg-row.sent .msg-bubble {
    background: #d9fdd3;
    color: #111b21;
    border-top-right-radius: 0;
}

.msg-row.received .msg-bubble {
    background: #fff;
    color: #111b21;
    border-top-left-radius: 0;
}

.msg-bubble .msg-text {
    font-size: 14px;
    line-height: 1.4;
    white-space: pre-wrap;
}

.msg-bubble .msg-footer {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 4px;
    margin-top: 2px;
    min-height: 16px;
}

.msg-bubble .msg-time {
    font-size: 11px;
    color: #667781;
    line-height: 1;
}

.msg-bubble .msg-edited {
    font-size: 10px;
    color: #8696a0;
    margin-right: 3px;
    font-style: italic;
}

.msg-bubble .msg-read {
    font-size: 14px;
    line-height: 1;
}

.msg-bubble .msg-read.read {
    color: #53bdeb;
}

.msg-bubble .msg-read.sent {
    color: #8696a0;
}

/* ===== Three-Dot Menu ===== */
.msg-actions {
    position: absolute;
    top: 2px;
    right: 4px;
    opacity: 0;
    transition: opacity 0.15s;
}

.msg-row.sent .msg-actions {
    right: 4px;
}

.msg-row.received .msg-actions {
    right: auto;
    left: 4px;
}

.msg-row:hover .msg-actions {
    opacity: 1;
}

.msg-actions-btn {
    background: transparent;
    border: none;
    cursor: pointer;
    padding: 2px 4px;
    border-radius: 4px;
    color: #667781;
    font-size: 16px;
    line-height: 1;
}

.msg-actions-btn:hover {
    background: rgba(0,0,0,0.05);
}

.msg-dropdown {
    display: none;
    position: absolute;
    top: 24px;
    right: 0;
    background: #fff;
    border-radius: 8px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.15);
    z-index: 50;
    min-width: 160px;
    overflow: hidden;
}

.msg-row.received .msg-dropdown {
    right: auto;
    left: 0;
}

.msg-dropdown.show {
    display: block;
}

.msg-dropdown-item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 16px;
    cursor: pointer;
    font-size: 14px;
    color: #111b21;
    transition: background 0.1s;
    border: none;
    background: none;
    width: 100%;
    text-align: left;
}

.msg-dropdown-item:hover {
    background: #f0f2f5;
}

.msg-dropdown-item.danger {
    color: #ef4444;
}

.msg-dropdown-item i {
    width: 18px;
    text-align: center;
    font-size: 14px;
}

/* ===== Deleted Message Placeholder ===== */
.msg-deleted-placeholder {
    padding: 6px 8px 6px 9px;
    border-radius: 8px;
    background: #f0f2f5;
    color: #8696a0;
    font-size: 13px;
    font-style: italic;
    max-width: 65%;
    display: flex;
    align-items: center;
    gap: 6px;
}

.msg-deleted-placeholder i {
    font-size: 14px;
}

/* ===== Input Area ===== */
.chat-input-area {
    padding: 8px 16px;
    background: #f0f2f5;
}

.chat-input-form {
    display: flex;
    gap: 8px;
    align-items: center;
}

.chat-input {
    flex: 1;
    border: none;
    border-radius: 8px;
    padding: 10px 14px;
    font-size: 15px;
    outline: none;
    background: #fff;
    resize: none;
    font-family: inherit;
    max-height: 100px;
}

.chat-input:focus {
    outline: none;
}

.chat-send-btn {
    width: 42px;
    height: 42px;
    border-radius: 50%;
    border: none;
    background: #54656f;
    color: #fff;
    cursor: pointer;
    transition: background 0.15s;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    flex-shrink: 0;
}

.chat-send-btn:hover {
    background: #3b4a53;
}

.chat-send-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

/* ===== Edit Mode ===== */
.edit-mode .edit-input {
    width: 100%;
    border: none;
    outline: none;
    padding: 4px 0;
    font-size: 14px;
    background: transparent;
    font-family: inherit;
    resize: none;
}

.edit-mode .edit-actions {
    display: flex;
    gap: 8px;
    margin-top: 4px;
    justify-content: flex-end;
}

.edit-mode .edit-actions button {
    background: none;
    border: none;
    cursor: pointer;
    font-size: 12px;
    font-weight: 500;
    padding: 2px 8px;
    border-radius: 4px;
}

.edit-mode .edit-actions .save-btn {
    color: #53bdeb;
}

.edit-mode .edit-actions .cancel-btn {
    color: #667781;
}

/* ===== Empty State ===== */
.empty-state-chat {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    color: #667781;
    text-align: center;
    padding: 40px;
    gap: 8px;
}

.empty-state-chat i {
    font-size: 48px;
    color: #d1c7b7;
    margin-bottom: 8px;
}

.empty-state-chat h3 {
    font-size: 18px;
    color: #111b21;
    font-weight: 400;
}

.empty-state-chat p {
    font-size: 13px;
    color: #667781;
}

/* ===== Delete Modal ===== */
.delete-modal-overlay {
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,0.4);
    z-index: 2000;
    display: none;
    align-items: center;
    justify-content: center;
}

.delete-modal-overlay.show {
    display: flex;
}

.delete-modal {
    background: #fff;
    border-radius: 12px;
    width: 380px;
    max-width: 90%;
    overflow: hidden;
}

.delete-modal-header {
    padding: 20px 24px 12px;
    text-align: center;
}

.delete-modal-header h3 {
    font-size: 18px;
    font-weight: 500;
    color: #111b21;
}

.delete-modal-body {
    padding: 0 24px 12px;
    text-align: center;
    font-size: 14px;
    color: #667781;
}

.delete-modal-options {
    border-top: 1px solid #e2e8f0;
}

.delete-modal-option {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 14px 24px;
    cursor: pointer;
    transition: background 0.1s;
    border: none;
    background: none;
    width: 100%;
    text-align: left;
    font-size: 15px;
    color: #111b21;
}

.delete-modal-option:hover {
    background: #f0f2f5;
}

.delete-modal-option.danger {
    color: #ef4444;
}

.delete-modal-option i {
    font-size: 18px;
    width: 24px;
    text-align: center;
}

.delete-modal-cancel {
    display: block;
    width: 100%;
    padding: 14px 24px;
    border: none;
    background: none;
    cursor: pointer;
    font-size: 15px;
    color: #111b21;
    border-top: 1px solid #e2e8f0;
    transition: background 0.1s;
}

.delete-modal-cancel:hover {
    background: #f0f2f5;
}

/* ===== New Message Modal ===== */
.modal-overlay {
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,0.5);
    z-index: 1000;
    display: none;
    align-items: center;
    justify-content: center;
}

.modal-overlay.show {
    display: flex;
}

.modal-content {
    background: white;
    border-radius: 12px;
    width: 500px;
    max-width: 90%;
    max-height: 80vh;
    overflow-y: auto;
}

.modal-header {
    padding: 20px;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.modal-body {
    padding: 20px;
}

.modal-footer {
    padding: 15px 20px;
    border-top: 1px solid #e2e8f0;
    display: flex;
    gap: 10px;
    justify-content: flex-end;
}

.btn-primary {
    background: linear-gradient(135deg, #0f2b4a, #1a3f5c);
    color: white;
    padding: 10px 20px;
    border: none;
    border-radius: 8px;
    cursor: pointer;
}

.btn-secondary {
    background: #e2e8f0;
    color: #333;
    padding: 10px 20px;
    border: none;
    border-radius: 8px;
    cursor: pointer;
}

.form-group {
    margin-bottom: 16px;
}

.form-group label {
    display: block;
    margin-bottom: 6px;
    font-weight: 500;
    font-size: 13px;
    color: #334155;
}

.form-control {
    width: 100%;
    padding: 10px 12px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    font-size: 14px;
}

textarea.form-control {
    resize: vertical;
}

.alert {
    padding: 12px 16px;
    border-radius: 12px;
    margin-bottom: 20px;
}

.alert-success {
    background: #d4edda;
    color: #155724;
    border-left: 4px solid #28a745;
}

.alert-error {
    background: #f8d7da;
    color: #721c24;
    border-left: 4px solid #dc3545;
}

/* ===== Scrollbar ===== */
.messages-container::-webkit-scrollbar,
.conv-list::-webkit-scrollbar {
    width: 6px;
}

.messages-container::-webkit-scrollbar-track,
.conv-list::-webkit-scrollbar-track {
    background: transparent;
}

.messages-container::-webkit-scrollbar-thumb,
.conv-list::-webkit-scrollbar-thumb {
    background: #c0c0c0;
    border-radius: 3px;
}

/* ===== Date Separator ===== */
.date-separator {
    text-align: center;
    margin: 8px 0;
}

.date-separator span {
    background: #e1f3fb;
    padding: 4px 12px;
    border-radius: 6px;
    font-size: 12px;
    color: #54656f;
    box-shadow: 0 1px 1px rgba(0,0,0,0.05);
}

/* ===== Mobile Back Button ===== */
.chat-back-btn {
    display: none;
    background: none;
    border: none;
    font-size: 20px;
    cursor: pointer;
    color: #54656f;
    padding: 4px 8px 4px 0;
    margin-right: 4px;
}

/* ===== Responsive ===== */
@media (max-width: 1024px) {
    .messages-container {
        padding: 20px 30px;
    }
}

@media (max-width: 768px) {
    .messages-wrapper {
        height: calc(100vh - 110px);
        border-radius: 12px;
        position: relative;
    }
    .conv-sidebar {
        width: 100%;
        min-width: 100%;
        flex-shrink: 0;
        transition: transform 0.25s ease;
    }
    .conv-sidebar.hidden-mobile {
        transform: translateX(-100%);
        position: absolute;
        height: 100%;
        z-index: 5;
    }
    .chat-area {
        width: 100%;
        min-width: 100%;
        flex-shrink: 0;
        transition: transform 0.25s ease;
        transform: translateX(0);
    }
    .chat-area.hidden-mobile {
        transform: translateX(100%);
        position: absolute;
        height: 100%;
        z-index: 5;
    }
    .chat-back-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    .messages-container {
        padding: 16px;
    }
    .msg-row {
        max-width: 88%;
    }
    .conv-item {
        padding: 14px 16px;
    }
    .chat-input {
        font-size: 16px;
    }
    .chat-input-area {
        padding: 6px 10px;
    }
    .conv-search input {
        font-size: 16px;
        padding: 10px 12px;
    }
    .delete-modal {
        width: 90%;
        margin: 0 16px;
    }
    .delete-modal-option {
        padding: 16px 20px;
    }
}

@media (max-width: 640px) {
    .messages-wrapper {
        border-radius: 0;
        height: calc(100vh - 100px);
    }
}

@media (max-width: 480px) {
    .msg-row {
        max-width: 92%;
    }
    .msg-bubble .msg-text {
        font-size: 15px;
    }
    .messages-container {
        padding: 12px 8px;
    }
    .chat-header {
        padding: 10px 12px;
    }
    .conv-sidebar-header {
        padding: 12px;
    }
    .modal-content {
        width: 95%;
    }
}
</style>

<div class="content">
    <div class="mb-4">
        <h1 class="text-2xl font-bold text-gray-800"><i class="fas fa-comments"></i> Messages</h1>
        <p class="text-gray-500">Chat with team members</p>
    </div>

    <?php if($success): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo $success; ?></div>
    <?php endif; ?>
    <?php if($error): ?>
        <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?php echo $error; ?></div>
    <?php endif; ?>

    <div class="messages-wrapper chat-bg-pattern">
        <!-- Conversations Sidebar -->
        <div class="conv-sidebar" id="convSidebar">
            <div class="conv-sidebar-header">
                <h2><i class="fas fa-comment-dots mr-2" style="color: #54656f;"></i> Chats</h2>
                <button onclick="openNewMessageModal()" style="background: none; border: none; color: #54656f; font-size: 20px; cursor: pointer;">
                    <i class="fas fa-pen-square"></i>
                </button>
            </div>
            <div class="conv-search">
                <input type="text" id="searchConv" placeholder="Search or start new chat" oninput="filterConversations(this.value)">
            </div>
            <div class="conv-list" id="convList">
                <?php if(count($conversations_list) > 0): ?>
                    <?php foreach($conversations_list as $conv): ?>
                        <?php if($conv['other_user_id']): ?>
                        <?php
                        $roleClass = strtolower($conv['role'] ?? 'default');
                        $avatarColors = ['admin' => '#e91e63', 'manager' => '#ff9800', 'worker' => '#4caf50'];
                        $avatarBg = $avatarColors[$roleClass] ?? '#607d8b';
                        $initials = strtoupper(substr($conv['full_name'], 0, 1));
                        $lastTime = '';
                        if ($conv['last_message_time']) {
                            $ts = strtotime($conv['last_message_time']);
                            $today = strtotime('today');
                            if ($ts >= $today) {
                                $lastTime = date('H:i', $ts);
                            } elseif ($ts >= strtotime('yesterday')) {
                                $lastTime = 'Yesterday';
                            } else {
                                $lastTime = date('d/m/Y', $ts);
                            }
                        }
                        ?>
                        <a href="?chat=<?php echo $conv['other_user_id']; ?>" class="conv-item <?php echo ($other_user_id == $conv['other_user_id']) ? 'active' : ''; ?>" data-name="<?php echo strtolower(htmlspecialchars($conv['full_name'])); ?>">
                            <div class="conv-avatar" style="background: <?php echo $avatarBg; ?>;">
                                <?php echo $initials; ?>
                            </div>
                            <div class="conv-info">
                                <div class="conv-name-row">
                                    <span class="conv-name"><?php echo htmlspecialchars($conv['full_name']); ?></span>
                                    <span class="conv-time"><?php echo $lastTime; ?></span>
                                </div>
                                <div class="conv-last">
                                    <?php
                                    $last_msg = htmlspecialchars(substr($conv['last_message'] ?? '', 0, 45));
                                    echo $last_msg ?: 'No messages yet';
                                    ?>
                                </div>
                            </div>
                            <?php if($conv['unread_count'] > 0): ?>
                                <span class="conv-unread"><?php echo $conv['unread_count']; ?></span>
                            <?php endif; ?>
                        </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div style="text-align: center; padding: 40px 20px; color: #667781;">
                        <i class="fas fa-comments" style="font-size: 40px; margin-bottom: 12px; display: block; color: #d1c7b7;"></i>
                        <p style="font-size: 14px;">No conversations yet</p>
                        <button onclick="openNewMessageModal()" style="margin-top: 12px; background: #25d366; color: #fff; padding: 8px 20px; border: none; border-radius: 20px; cursor: pointer; font-size: 14px;">
                            <i class="fas fa-plus mr-1"></i> New Chat
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Chat Area -->
        <div class="chat-area" id="chatArea">
            <?php if($selected_user): ?>
                <div class="chat-header">
                    <div class="chat-user-info">
                        <button class="chat-back-btn" onclick="showConversations()" title="Back to chats">
                            <i class="fas fa-arrow-left"></i>
                        </button>
                        <?php
                        $roleClass2 = strtolower($selected_user['role'] ?? 'default');
                        $avatarBg2 = $avatarColors[$roleClass2] ?? '#607d8b';
                        $initials2 = strtoupper(substr($selected_user['full_name'], 0, 1));
                        ?>
                        <div class="chat-avatar" style="background: <?php echo $avatarBg2; ?>;">
                            <?php echo $initials2; ?>
                        </div>
                        <div class="chat-user-details">
                            <h3><?php echo htmlspecialchars($selected_user['full_name']); ?></h3>
                            <p><?php echo ucfirst($selected_user['role'] ?? 'Team Member'); ?><?php echo $selected_user['department'] ? ' &bull; ' . ucfirst($selected_user['department']) : ''; ?></p>
                        </div>
                    </div>
                </div>

                <div class="messages-container" id="messagesContainer">
                    <?php if(count($messages_list) > 0): ?>
                        <?php foreach($messages_list as $msg): ?>
                            <?php
                            $isEdited = $msg['is_edited'] ?? 0;
                            $msgTime = date('H:i', strtotime($msg['created_at']));
                            ?>
                            <div class="msg-row <?php echo $msg['direction']; ?>" data-id="<?php echo $msg['id']; ?>">
                                <div class="msg-bubble">
                                    <div class="msg-text"><?php echo nl2br(htmlspecialchars($msg['message'])); ?></div>
                                    <div class="msg-footer">
                                        <?php if($isEdited): ?>
                                            <span class="msg-edited">edited</span>
                                        <?php endif; ?>
                                        <span class="msg-time"><?php echo $msgTime; ?></span>
                                        <?php if($msg['direction'] == 'sent'): ?>
                                            <span class="msg-read <?php echo $msg['is_read'] ? 'read' : 'sent'; ?>">
                                                <i class="fas fa-check<?php echo $msg['is_read'] ? '-double' : ''; ?>"></i>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php if($msg['direction'] == 'sent'): ?>
                                    <div class="msg-actions">
                                        <button class="msg-actions-btn" onclick="toggleMsgDropdown(event, this)">
                                            <i class="fas fa-ellipsis-v"></i>
                                        </button>
                                        <div class="msg-dropdown">
                                            <button class="msg-dropdown-item" onclick="editMessage(<?php echo $msg['id']; ?>, this)">
                                                <i class="fas fa-pen"></i> Edit
                                            </button>
                                            <button class="msg-dropdown-item danger" onclick="deleteMessage(<?php echo $msg['id']; ?>, 'me')">
                                                <i class="fas fa-trash-alt"></i> Delete for me
                                            </button>
                                            <button class="msg-dropdown-item danger" onclick="deleteMessage(<?php echo $msg['id']; ?>, 'everyone')">
                                                <i class="fas fa-trash-restore-alt"></i> Delete for everyone
                                            </button>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="empty-state-chat">
                            <i class="fas fa-comment-dots"></i>
                            <h3>No messages yet</h3>
                            <p>Send a message to start the conversation!</p>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="chat-input-area">
                    <div class="chat-input-form">
                        <input type="hidden" id="chatReceiverId" value="<?php echo $other_user_id; ?>">
                        <textarea id="chatInput" class="chat-input" rows="1" placeholder="Type a message" oninput="autoResize(this)" onkeydown="if(event.key==='Enter'&&!event.shiftKey){event.preventDefault();sendMessageAjax();}"></textarea>
                        <button type="button" class="chat-send-btn" id="sendBtn" onclick="sendMessageAjax()">
                            <i class="fas fa-paper-plane"></i>
                        </button>
                    </div>
                </div>
            <?php else: ?>
                <div class="empty-state-chat">
                    <i class="fas fa-envelope-open-text"></i>
                    <h3>Select a chat</h3>
                    <p>Choose a conversation from the sidebar or start a new one</p>
                    <button onclick="openNewMessageModal()" style="margin-top: 12px; background: #25d366; color: #fff; padding: 10px 24px; border: none; border-radius: 20px; cursor: pointer; font-size: 14px;">
                        <i class="fas fa-plus mr-1"></i> New Chat
                    </button>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- New Chat Modal -->
<div id="newMessageModal" class="modal-overlay" onclick="closeModal(event)">
    <div class="modal-content" onclick="event.stopPropagation()">
        <div class="modal-header">
            <h3><i class="fas fa-comment"></i> Start New Chat</h3>
            <button onclick="closeNewMessageModal()" style="background: none; border: none; font-size: 24px; cursor: pointer;">&times;</button>
        </div>
        <div class="modal-body">
            <div class="form-group">
                <label>Select User to Chat With:</label>
                <div style="max-height: 300px; overflow-y: auto; border: 1px solid #e2e8f0; border-radius: 8px;">
                    <?php foreach($users_list as $user): ?>
                    <a href="?chat=<?php echo $user['id']; ?>" style="display: flex; align-items: center; padding: 10px 14px; text-decoration: none; color: inherit; border-bottom: 1px solid #f1f5f9; transition: background 0.15s;" onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background=''">
                        <div class="conv-avatar" style="width: 40px; height: 40px; font-size: 16px; background: <?php echo $user['role'] == 'admin' ? '#e91e63' : ($user['role'] == 'manager' ? '#ff9800' : '#4caf50'); ?>;">
                            <?php echo strtoupper(substr($user['full_name'], 0, 1)); ?>
                        </div>
                        <div style="margin-left: 12px;">
                            <div style="font-weight: 500; font-size: 14px;"><?php echo htmlspecialchars($user['full_name']); ?></div>
                            <div style="font-size: 12px; color: #667781;"><?php echo ucfirst($user['role']); ?><?php echo $user['department'] ? ' &bull; ' . ucfirst($user['department']) : ''; ?></div>
                        </div>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" onclick="closeNewMessageModal()" class="btn-secondary" style="width: 100%;">Cancel</button>
        </div>
    </div>
</div>

<!-- Delete Message Modal -->
<div id="deleteModal" class="delete-modal-overlay" onclick="closeDeleteModal(event)">
    <div class="delete-modal" onclick="event.stopPropagation()">
        <div class="delete-modal-header">
            <h3>Delete message?</h3>
        </div>
        <div class="delete-modal-body">
            This action cannot be undone.
        </div>
        <div class="delete-modal-options">
            <button class="delete-modal-option" onclick="confirmDelete('me')">
                <i class="fas fa-eye-slash" style="color: #667781;"></i>
                <div>
                    <div style="font-weight: 500;">Delete for me</div>
                    <div style="font-size: 12px; color: #667781; font-weight: 400;">Only you will see this message was deleted</div>
                </div>
            </button>
            <button class="delete-modal-option danger" onclick="confirmDelete('everyone')">
                <i class="fas fa-trash-alt"></i>
                <div>
                    <div style="font-weight: 500;">Delete for everyone</div>
                    <div style="font-size: 12px; color: #667781; font-weight: 400;">Remove for all chat members</div>
                </div>
            </button>
        </div>
        <button class="delete-modal-cancel" onclick="closeDeleteModal()">Cancel</button>
    </div>
</div>

<script>
let deleteTargetId = null;
let deleteTargetMode = null;

// Send message via AJAX
function sendMessageAjax() {
    const input = document.getElementById('chatInput');
    const receiverId = document.getElementById('chatReceiverId').value;
    const message = input.value.trim();
    if (!message || !receiverId) return;
    
    fetch('../admin/message_ajax.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=send&receiver_id=' + receiverId + '&message=' + encodeURIComponent(message)
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            input.value = '';
            input.style.height = 'auto';
            // Reload messages
            loadMessages();
        } else {
            alert('Error: ' + (data.error || 'Failed to send'));
        }
    })
    .catch(err => alert('Failed to send message'));
}

function loadMessages() {
    const container = document.getElementById('messagesContainer');
    const receiverId = document.getElementById('chatReceiverId').value;
    if (!container || !receiverId) return;
    
    fetch('../admin/message_ajax.php?action=poll&chat=' + receiverId)
        .then(res => res.json())
        .then(data => {
            if (!data.success) return;
            const msgs = data.messages;
            const currentUserId = '<?php echo $user_id; ?>';
            let html = '';
            if (msgs.length === 0) {
                html = '<div class="empty-state-chat"><i class="fas fa-comment-dots"></i><h3>No messages yet</h3><p>Send a message to start the conversation!</p></div>';
            } else {
                msgs.forEach(function(msg) {
                    const isEdited = msg.is_edited ? 1 : 0;
                    const msgTime = new Date(msg.created_at).toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'});
                    const direction = msg.direction;
                    const msgText = htmlEscape(msg.message).replace(/\n/g, '<br>');
                    html += '<div class="msg-row ' + direction + '" data-id="' + msg.id + '">';
                    html += '<div class="msg-bubble">';
                    html += '<div class="msg-text">' + msgText + '</div>';
                    html += '<div class="msg-footer">';
                    if (isEdited) html += '<span class="msg-edited">edited</span>';
                    html += '<span class="msg-time">' + msgTime + '</span>';
                    if (direction === 'sent') {
                        const readIcon = msg.is_read ? 'fa-check-double' : 'fa-check';
                        const readClass = msg.is_read ? 'read' : 'sent';
                        html += '<span class="msg-read ' + readClass + '"><i class="fas ' + readIcon + '"></i></span>';
                    }
                    html += '</div></div>';
                    if (direction === 'sent') {
                        html += '<div class="msg-actions"><button class="msg-actions-btn" onclick="toggleMsgDropdown(event, this)"><i class="fas fa-ellipsis-v"></i></button><div class="msg-dropdown">';
                        html += '<button class="msg-dropdown-item" onclick="editMessage(' + msg.id + ', this)"><i class="fas fa-pen"></i> Edit</button>';
                        html += '<button class="msg-dropdown-item danger" onclick="deleteMessage(' + msg.id + ')"><i class="fas fa-trash-alt"></i> Delete</button>';
                        html += '</div></div>';
                    }
                    html += '</div>';
                });
            }
            container.innerHTML = html;
            container.scrollTop = container.scrollHeight;
        })
        .catch(() => {});
}

// Auto-scroll to bottom
const messagesContainer = document.getElementById('messagesContainer');
if (messagesContainer) {
    messagesContainer.scrollTop = messagesContainer.scrollHeight;
}

// Auto-resize textarea
function autoResize(el) {
    el.style.height = 'auto';
    el.style.height = Math.min(el.scrollHeight, 100) + 'px';
}

// Filter conversations
function filterConversations(query) {
    const items = document.querySelectorAll('.conv-item');
    const q = query.toLowerCase().trim();
    items.forEach(item => {
        const name = item.getAttribute('data-name') || '';
        item.style.display = (!q || name.includes(q)) ? 'flex' : 'none';
    });
}

// New Message Modal
function openNewMessageModal() {
    document.getElementById('newMessageModal').classList.add('show');
}

function closeNewMessageModal() {
    document.getElementById('newMessageModal').classList.remove('show');
}

function closeModal(event) {
    if (event && event.target === event.currentTarget) {
        closeNewMessageModal();
    }
}

// Validate send form
function validateForm() {
    const message = document.getElementById('chatInput');
    if (message && message.value.trim() === '') {
        return false;
    }
    return true;
}

// Message Dropdown
function toggleMsgDropdown(event, btn) {
    event.stopPropagation();
    const dropdown = btn.nextElementSibling;
    const isOpen = dropdown.classList.contains('show');

    closeAllDropdowns();
    if (!isOpen) {
        dropdown.classList.add('show');
    }
}

function closeAllDropdowns() {
    document.querySelectorAll('.msg-dropdown.show').forEach(d => d.classList.remove('show'));
}

document.addEventListener('click', closeAllDropdowns);

// Edit Message (inline)
function editMessage(msgId, btn) {
    closeAllDropdowns();
    const msgRow = btn.closest('.msg-row');
    const bubble = msgRow.querySelector('.msg-bubble');
    const textEl = bubble.querySelector('.msg-text');
    const footerEl = bubble.querySelector('.msg-footer');
    const originalText = textEl.textContent.trim();

    bubble.classList.add('edit-mode');
    textEl.innerHTML = `<textarea class="edit-input" id="editInput_${msgId}" rows="1">${htmlEscape(originalText)}</textarea>
        <div class="edit-actions">
            <button class="cancel-btn" onclick="cancelEdit(${msgId}, '${htmlEscape(originalText)}')">Cancel</button>
            <button class="save-btn" onclick="saveEdit(${msgId})">Save</button>
        </div>`;
    footerEl.style.display = 'none';

    const ta = document.getElementById(`editInput_${msgId}`);
    ta.focus();
    ta.setSelectionRange(ta.value.length, ta.value.length);
    ta.style.height = 'auto';
    ta.style.height = ta.scrollHeight + 'px';
    ta.addEventListener('keydown', function(e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            saveEdit(msgId);
        }
        if (e.key === 'Escape') {
            cancelEdit(msgId, originalText);
        }
    });
}

function cancelEdit(msgId, originalText) {
    const msgRow = document.querySelector(`.msg-row[data-id="${msgId}"]`);
    if (!msgRow) return;
    const bubble = msgRow.querySelector('.msg-bubble');
    const textEl = bubble.querySelector('.msg-text');
    const footerEl = bubble.querySelector('.msg-footer');

    bubble.classList.remove('edit-mode');
    textEl.textContent = originalText;
    footerEl.style.display = 'flex';
}

function saveEdit(msgId) {
    const input = document.getElementById(`editInput_${msgId}`);
    if (!input) return;
    const newText = input.value.trim();
    if (!newText) return;

    fetch('../admin/message_ajax.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=edit&message_id=' + msgId + '&message=' + encodeURIComponent(newText)
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            const msgRow = document.querySelector(`.msg-row[data-id="${msgId}"]`);
            if (!msgRow) return;
            const bubble = msgRow.querySelector('.msg-bubble');
            const textEl = bubble.querySelector('.msg-text');
            const footerEl = bubble.querySelector('.msg-footer');

            bubble.classList.remove('edit-mode');
            textEl.textContent = newText;

            let editedSpan = footerEl.querySelector('.msg-edited');
            if (!editedSpan) {
                editedSpan = document.createElement('span');
                editedSpan.className = 'msg-edited';
                editedSpan.textContent = 'edited';
                footerEl.insertBefore(editedSpan, footerEl.firstChild);
            }
            footerEl.style.display = 'flex';
        } else {
            alert('Error: ' + data.error);
        }
    })
    .catch(err => alert('Failed to edit message'));
}

// Delete Message
function deleteMessage(msgId) {
    closeAllDropdowns();
    deleteTargetId = msgId;
    document.getElementById('deleteModal').classList.add('show');
}

function confirmDelete(mode) {
    if (!deleteTargetId) return;
    const msgId = deleteTargetId;

    fetch('../admin/message_ajax.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=delete&message_id=' + msgId + '&mode=' + mode
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            const msgRow = document.querySelector(`.msg-row[data-id="${msgId}"]`);
            if (msgRow) {
                if (mode === 'everyone') {
                    msgRow.outerHTML = `<div class="msg-deleted-placeholder" style="align-self: ${msgRow.classList.contains('sent') ? 'flex-end' : 'flex-start'};">
                        <i class="fas fa-trash-alt"></i> This message was deleted
                    </div>`;
                } else {
                    msgRow.remove();
                }
            }
        } else {
            alert('Error: ' + data.error);
        }
        closeDeleteModal();
    })
    .catch(err => { alert('Failed to delete message'); closeDeleteModal(); });
}

function closeDeleteModal(event) {
    if (event && event.target !== event.currentTarget && event.target.closest('.delete-modal')) return;
    document.getElementById('deleteModal').classList.remove('show');
    deleteTargetId = null;
}

// Helper
function htmlEscape(str) {
    return str.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// Auto-refresh via AJAX polling (every 3 seconds)
<?php if($other_user_id > 0): ?>
(function() {
    const container = document.getElementById('messagesContainer');
    if (!container) return;
    let lastMsgCount = container.querySelectorAll('.msg-row').length;

    setInterval(function() {
        const receiverId = document.getElementById('chatReceiverId').value;
        if (!receiverId) return;
        
        fetch('../admin/message_ajax.php?action=poll&chat=' + receiverId)
            .then(res => res.json())
            .then(data => {
                if (!data.success) return;
                const msgs = data.messages;
                if (msgs.length !== lastMsgCount) {
                    loadMessages();
                    lastMsgCount = msgs.length;
                }
            })
            .catch(() => {});
    }, 3000);
})();
<?php endif; ?>

// Mobile: toggle between conversations list and chat area
function showConversations() {
    document.getElementById('convSidebar').classList.remove('hidden-mobile');
    document.getElementById('chatArea').classList.add('hidden-mobile');
}

function showChatArea() {
    if (window.innerWidth <= 768) {
        document.getElementById('convSidebar').classList.add('hidden-mobile');
        document.getElementById('chatArea').classList.remove('hidden-mobile');
    }
}

// Auto-switch to chat area on mobile when chat is selected
document.addEventListener('DOMContentLoaded', function() {
    // On mobile, if there's an active chat, show the chat area
    var chatArea = document.getElementById('chatArea');
    if (chatArea && window.innerWidth <= 768) {
        var chatHeader = chatArea.querySelector('.chat-header');
        if (chatHeader) {
            // A chat is selected - show chat area on mobile
            document.getElementById('convSidebar').classList.add('hidden-mobile');
            chatArea.classList.remove('hidden-mobile');
        }
    }
});
</script>

<?php include '../../includes/footer.php'; ?>
