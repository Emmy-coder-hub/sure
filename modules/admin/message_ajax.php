<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

$database = new Database();
$db = $database->getConnection();
$user_id = $_SESSION['user_id'];
$action = $_POST['action'] ?? $_GET['action'] ?? '';

header('Content-Type: application/json');

switch ($action) {
    case 'send':
        $receiver_id = intval($_POST['receiver_id'] ?? 0);
        $message = trim($_POST['message'] ?? '');

        if (empty($message)) {
            echo json_encode(['success' => false, 'error' => 'Message cannot be empty']);
            exit();
        }
        if ($receiver_id == $user_id) {
            echo json_encode(['success' => false, 'error' => 'You cannot send message to yourself']);
            exit();
        }

        $check = $db->prepare("SELECT id FROM users WHERE id = ? AND status = 'active'");
        $check->execute([$receiver_id]);

        if ($check->rowCount() == 0) {
            echo json_encode(['success' => false, 'error' => 'Recipient not found']);
            exit();
        }

        $stmt = $db->prepare("INSERT INTO messages (sender_id, receiver_id, subject, message, created_at) VALUES (?, ?, 'Re: Conversation', ?, NOW())");
        if ($stmt->execute([$user_id, $receiver_id, $message])) {
            echo json_encode(['success' => true, 'message' => 'Message sent']);
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to send message']);
        }
        break;

    case 'edit':
        $message_id = intval($_POST['message_id'] ?? 0);
        $new_message = trim($_POST['message'] ?? '');

        if (empty($new_message)) {
            echo json_encode(['success' => false, 'error' => 'Message cannot be empty']);
            exit();
        }

        $stmt = $db->prepare("SELECT sender_id FROM messages WHERE id = ? AND is_deleted_sender = 0 AND is_deleted_receiver = 0");
        $stmt->execute([$message_id]);
        $msg = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$msg || $msg['sender_id'] != $user_id) {
            echo json_encode(['success' => false, 'error' => 'You can only edit your own messages']);
            exit();
        }

        $stmt = $db->prepare("UPDATE messages SET message = ?, is_edited = 1, edited_at = NOW() WHERE id = ?");
        $stmt->execute([$new_message, $message_id]);

        echo json_encode(['success' => true, 'message' => 'Message edited']);
        break;

    case 'delete':
        $message_id = intval($_POST['message_id'] ?? 0);
        $delete_mode = $_POST['mode'] ?? 'me'; // 'me' or 'everyone'

        $stmt = $db->prepare("SELECT sender_id, receiver_id FROM messages WHERE id = ?");
        $stmt->execute([$message_id]);
        $msg = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$msg) {
            echo json_encode(['success' => false, 'error' => 'Message not found']);
            exit();
        }

        if ($delete_mode === 'everyone') {
            if ($msg['sender_id'] != $user_id) {
                echo json_encode(['success' => false, 'error' => 'You can only delete your own messages for everyone']);
                exit();
            }
            $stmt = $db->prepare("UPDATE messages SET is_deleted_sender = 1, is_deleted_receiver = 1 WHERE id = ?");
            $stmt->execute([$message_id]);
        } else {
            if ($msg['sender_id'] == $user_id) {
                $stmt = $db->prepare("UPDATE messages SET is_deleted_sender = 1 WHERE id = ?");
            } else {
                $stmt = $db->prepare("UPDATE messages SET is_deleted_receiver = 1 WHERE id = ?");
            }
            $stmt->execute([$message_id]);
        }

        echo json_encode(['success' => true, 'message' => 'Message deleted']);
        break;

    case 'poll':
        $other_user_id = intval($_GET['chat'] ?? 0);
        if ($other_user_id <= 0) {
            echo json_encode(['success' => false, 'error' => 'Invalid chat']);
            exit();
        }

        $stmt = $db->prepare("
            SELECT m.*, 
                u.full_name as sender_name,
                CASE WHEN m.sender_id = ? THEN 'sent' ELSE 'received' END as direction
            FROM messages m
            JOIN users u ON u.id = m.sender_id
            WHERE ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?))
            AND m.is_deleted_sender = 0 AND m.is_deleted_receiver = 0
            ORDER BY m.created_at ASC
        ");
        $stmt->execute([$user_id, $user_id, $other_user_id, $other_user_id, $user_id]);
        $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $update = $db->prepare("UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0");
        $update->execute([$other_user_id, $user_id]);

        echo json_encode(['success' => true, 'messages' => $messages]);
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
}
