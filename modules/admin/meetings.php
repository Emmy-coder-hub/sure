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
$user_role = $_SESSION['role'] ?? 'worker';
$user_name = $_SESSION['full_name'] ?? 'User';
$error = '';
$success = '';

// Handle AJAX requests
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    // Get meeting details
    if (isset($_GET['get_meeting']) && is_numeric($_GET['get_meeting'])) {
        $meeting_id = $_GET['get_meeting'];
        $stmt = $db->prepare("
            SELECT m.*, u.full_name as organizer_name 
            FROM meetings m 
            JOIN users u ON u.id = m.organizer_id 
            WHERE m.id = ?
        ");
        $stmt->execute([$meeting_id]);
        $meeting = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($meeting) {
            $meeting['attendees_list'] = !empty($meeting['attendees']) ? explode(',', $meeting['attendees']) : [];
            echo json_encode(['success' => true, 'meeting' => $meeting]);
        } else {
            echo json_encode(['success' => false]);
        }
        exit;
    }
    
    // Get upcoming meetings count
    if (isset($_GET['get_upcoming_count'])) {
        $stmt = $db->prepare("
            SELECT COUNT(*) FROM meetings m
            WHERE (m.organizer_id = ? OR FIND_IN_SET(?, m.attendees)) 
            AND m.meeting_date >= CURDATE() 
            AND m.status = 'scheduled'
        ");
        $stmt->execute([$user_id, $user_id]);
        $count = $stmt->fetchColumn();
        echo json_encode(['count' => $count]);
        exit;
    }
    
    // Respond to meeting invitation
    if (isset($_POST['respond_invitation']) && isset($_POST['meeting_id']) && isset($_POST['response'])) {
        $meeting_id = $_POST['meeting_id'];
        $response = $_POST['response'];
        
        $stmt = $db->prepare("
            INSERT INTO meeting_attendees (meeting_id, user_id, status, responded_at) 
            VALUES (?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE status = ?, responded_at = NOW()
        ");
        if ($stmt->execute([$meeting_id, $user_id, $response, $response])) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false]);
        }
        exit;
    }
}

// Handle Delete Meeting (Admin only)
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $meeting_id = $_GET['delete'];
    
    $check = $db->prepare("SELECT organizer_id FROM meetings WHERE id = ?");
    $check->execute([$meeting_id]);
    $meeting = $check->fetch(PDO::FETCH_ASSOC);
    
    if ($meeting && ($meeting['organizer_id'] == $user_id || $user_role == 'admin')) {
        $stmt = $db->prepare("DELETE FROM meetings WHERE id = ?");
        $stmt->execute([$meeting_id]);
        $_SESSION['flash_message'] = ['type' => 'success', 'text' => 'Meeting deleted successfully!'];
    } else {
        $_SESSION['flash_message'] = ['type' => 'error', 'text' => "You don't have permission to delete this meeting"];
    }
    header("Location: meetings.php");
    exit();
}

// Handle Add/Edit Meeting (Admin and Manager only)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_meeting'])) {
    $meeting_id = $_POST['meeting_id'] ?? '';
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $meeting_date = $_POST['meeting_date'];
    $start_time = $_POST['start_time'];
    $end_time = $_POST['end_time'];
    $location = trim($_POST['location']);
    $meeting_link = trim($_POST['meeting_link']);
    $attendees = isset($_POST['attendees']) ? implode(',', $_POST['attendees']) : '';
    $status = $_POST['status'];
    
    if (empty($title) || empty($meeting_date) || empty($start_time) || empty($end_time)) {
        $error = "Please fill in all required fields.";
    } else {
        try {
            if ($meeting_id) {
                $stmt = $db->prepare("
                    UPDATE meetings SET 
                        title = ?, description = ?, meeting_date = ?, start_time = ?, 
                        end_time = ?, location = ?, meeting_link = ?, attendees = ?, status = ?
                    WHERE id = ?
                ");
                $stmt->execute([$title, $description, $meeting_date, $start_time, $end_time, 
                               $location, $meeting_link, $attendees, $status, $meeting_id]);
                $success = "Meeting updated successfully!";
            } else {
                $stmt = $db->prepare("
                    INSERT INTO meetings (title, description, meeting_date, start_time, end_time, 
                        location, meeting_link, organizer_id, attendees, status) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$title, $description, $meeting_date, $start_time, $end_time, 
                               $location, $meeting_link, $user_id, $attendees, $status]);
                $meeting_id = $db->lastInsertId();
                $success = "Meeting scheduled successfully!";
                
                // Create notifications for attendees
                if (!empty($attendees)) {
                    $attendee_ids = explode(',', $attendees);
                    foreach ($attendee_ids as $attendee_id) {
                        $notif_stmt = $db->prepare("
                            INSERT INTO notifications (user_id, type, title, message, link, created_at) 
                            VALUES (?, 'meeting', 'New Meeting Invitation', 
                            ?, CONCAT('meetings.php?view_meeting=', ?, '&response=1'), NOW())
                        ");
                        $message = $user_name . " invited you to: " . $title . " on " . date('F j, Y', strtotime($meeting_date)) . " at " . date('h:i A', strtotime($start_time));
                        $notif_stmt->execute([$attendee_id, $message, $meeting_id]);
                    }
                }
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

// Handle responding to invitation via link
if (isset($_GET['view_meeting']) && isset($_GET['response'])) {
    $meeting_id = $_GET['view_meeting'];
    $response = $_GET['response'];
    
    if ($response == '1') {
        $stmt = $db->prepare("
            SELECT m.*, u.full_name as organizer_name 
            FROM meetings m 
            JOIN users u ON u.id = m.organizer_id 
            WHERE m.id = ?
        ");
        $stmt->execute([$meeting_id]);
        $invitation_meeting = $stmt->fetch(PDO::FETCH_ASSOC);
        $show_response_page = true;
    }
}

// Handle accepting/declining invitation
if (isset($_POST['accept_meeting']) || isset($_POST['decline_meeting'])) {
    $meeting_id = $_POST['meeting_id'];
    $status = isset($_POST['accept_meeting']) ? 'accepted' : 'declined';
    
    $stmt = $db->prepare("
        INSERT INTO meeting_attendees (meeting_id, user_id, status, responded_at) 
        VALUES (?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE status = ?, responded_at = NOW()
    ");
    $stmt->execute([$meeting_id, $user_id, $status, $status]);
    
    $_SESSION['flash_message'] = ['type' => 'success', 'text' => "You have " . ($status == 'accepted' ? "accepted" : "declined") . " the meeting invitation"];
    header("Location: meetings.php");
    exit();
}

// Get filters
$view = isset($_GET['view']) ? $_GET['view'] : 'upcoming';
$month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');

// Get meetings based on user role and filters
$meetings = [];

// Role-based SQL queries
if ($user_role == 'admin') {
    // Admin sees ALL meetings
    if ($view == 'calendar') {
        $start_date = $month . '-01';
        $end_date = date('Y-m-t', strtotime($start_date));
        $stmt = $db->prepare("
            SELECT m.*, u.full_name as organizer_name,
            (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) as my_status
            FROM meetings m 
            JOIN users u ON u.id = m.organizer_id 
            WHERE m.meeting_date BETWEEN ? AND ?
            AND m.status = 'scheduled'
            ORDER BY m.meeting_date ASC, m.start_time ASC
        ");
        $stmt->execute([$user_id, $start_date, $end_date]);
        $meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($view == 'upcoming') {
        $stmt = $db->prepare("
            SELECT m.*, u.full_name as organizer_name,
            (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) as my_status
            FROM meetings m 
            JOIN users u ON u.id = m.organizer_id 
            WHERE m.meeting_date >= CURDATE() 
            AND m.status = 'scheduled'
            ORDER BY m.meeting_date ASC, m.start_time ASC
        ");
        $stmt->execute([$user_id]);
        $meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($view == 'past') {
        $stmt = $db->prepare("
            SELECT m.*, u.full_name as organizer_name,
            (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) as my_status
            FROM meetings m 
            JOIN users u ON u.id = m.organizer_id 
            WHERE m.meeting_date < CURDATE()
            ORDER BY m.meeting_date DESC, m.start_time DESC
        ");
        $stmt->execute([$user_id]);
        $meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($view == 'today') {
        $stmt = $db->prepare("
            SELECT m.*, u.full_name as organizer_name,
            (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) as my_status
            FROM meetings m 
            JOIN users u ON u.id = m.organizer_id 
            WHERE m.meeting_date = CURDATE()
            AND m.status = 'scheduled'
            ORDER BY m.start_time ASC
        ");
        $stmt->execute([$user_id]);
        $meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($view == 'my_meetings') {
        $stmt = $db->prepare("
            SELECT m.*, u.full_name as organizer_name,
            (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) as my_status
            FROM meetings m 
            JOIN users u ON u.id = m.organizer_id 
            WHERE m.organizer_id = ?
            AND m.meeting_date >= CURDATE()
            AND m.status != 'cancelled'
            ORDER BY m.meeting_date ASC, m.start_time ASC
        ");
        $stmt->execute([$user_id, $user_id]);
        $meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($view == 'invitations') {
        $stmt = $db->prepare("
            SELECT m.*, u.full_name as organizer_name,
            (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) as my_status
            FROM meetings m 
            JOIN users u ON u.id = m.organizer_id 
            WHERE FIND_IN_SET(?, m.attendees)
            AND m.meeting_date >= CURDATE()
            AND m.status = 'scheduled'
            AND (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) IS NULL
            ORDER BY m.meeting_date ASC, m.start_time ASC
        ");
        $stmt->execute([$user_id, $user_id, $user_id]);
        $meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} elseif ($user_role == 'manager') {
    // Manager sees meetings they organized OR meetings they are invited to
    if ($view == 'calendar') {
        $start_date = $month . '-01';
        $end_date = date('Y-m-t', strtotime($start_date));
        $stmt = $db->prepare("
            SELECT m.*, u.full_name as organizer_name,
            (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) as my_status
            FROM meetings m 
            JOIN users u ON u.id = m.organizer_id 
            WHERE (m.organizer_id = ? OR FIND_IN_SET(?, m.attendees))
            AND m.meeting_date BETWEEN ? AND ?
            AND m.status = 'scheduled'
            ORDER BY m.meeting_date ASC, m.start_time ASC
        ");
        $stmt->execute([$user_id, $user_id, $user_id, $start_date, $end_date]);
        $meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($view == 'upcoming') {
        $stmt = $db->prepare("
            SELECT m.*, u.full_name as organizer_name,
            (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) as my_status
            FROM meetings m 
            JOIN users u ON u.id = m.organizer_id 
            WHERE (m.organizer_id = ? OR FIND_IN_SET(?, m.attendees))
            AND m.meeting_date >= CURDATE() 
            AND m.status = 'scheduled'
            ORDER BY m.meeting_date ASC, m.start_time ASC
        ");
        $stmt->execute([$user_id, $user_id, $user_id]);
        $meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($view == 'past') {
        $stmt = $db->prepare("
            SELECT m.*, u.full_name as organizer_name,
            (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) as my_status
            FROM meetings m 
            JOIN users u ON u.id = m.organizer_id 
            WHERE (m.organizer_id = ? OR FIND_IN_SET(?, m.attendees))
            AND m.meeting_date < CURDATE()
            ORDER BY m.meeting_date DESC, m.start_time DESC
        ");
        $stmt->execute([$user_id, $user_id, $user_id]);
        $meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($view == 'today') {
        $stmt = $db->prepare("
            SELECT m.*, u.full_name as organizer_name,
            (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) as my_status
            FROM meetings m 
            JOIN users u ON u.id = m.organizer_id 
            WHERE (m.organizer_id = ? OR FIND_IN_SET(?, m.attendees))
            AND m.meeting_date = CURDATE()
            AND m.status = 'scheduled'
            ORDER BY m.start_time ASC
        ");
        $stmt->execute([$user_id, $user_id, $user_id]);
        $meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($view == 'my_meetings') {
        $stmt = $db->prepare("
            SELECT m.*, u.full_name as organizer_name,
            (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) as my_status
            FROM meetings m 
            JOIN users u ON u.id = m.organizer_id 
            WHERE m.organizer_id = ?
            AND m.meeting_date >= CURDATE()
            AND m.status != 'cancelled'
            ORDER BY m.meeting_date ASC, m.start_time ASC
        ");
        $stmt->execute([$user_id, $user_id]);
        $meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($view == 'invitations') {
        $stmt = $db->prepare("
            SELECT m.*, u.full_name as organizer_name,
            (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) as my_status
            FROM meetings m 
            JOIN users u ON u.id = m.organizer_id 
            WHERE FIND_IN_SET(?, m.attendees)
            AND m.meeting_date >= CURDATE()
            AND m.status = 'scheduled'
            AND (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) IS NULL
            ORDER BY m.meeting_date ASC, m.start_time ASC
        ");
        $stmt->execute([$user_id, $user_id, $user_id]);
        $meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} else {
    // Worker - only sees meetings they are invited to OR organized by them
    if ($view == 'calendar') {
        $start_date = $month . '-01';
        $end_date = date('Y-m-t', strtotime($start_date));
        $stmt = $db->prepare("
            SELECT m.*, u.full_name as organizer_name,
            (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) as my_status
            FROM meetings m 
            JOIN users u ON u.id = m.organizer_id 
            WHERE (FIND_IN_SET(?, m.attendees) OR m.organizer_id = ?)
            AND m.meeting_date BETWEEN ? AND ?
            AND m.status = 'scheduled'
            ORDER BY m.meeting_date ASC, m.start_time ASC
        ");
        $stmt->execute([$user_id, $user_id, $user_id, $start_date, $end_date]);
        $meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($view == 'upcoming') {
        $stmt = $db->prepare("
            SELECT m.*, u.full_name as organizer_name,
            (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) as my_status
            FROM meetings m 
            JOIN users u ON u.id = m.organizer_id 
            WHERE (FIND_IN_SET(?, m.attendees) OR m.organizer_id = ?)
            AND m.meeting_date >= CURDATE() 
            AND m.status = 'scheduled'
            ORDER BY m.meeting_date ASC, m.start_time ASC
        ");
        $stmt->execute([$user_id, $user_id, $user_id]);
        $meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($view == 'past') {
        $stmt = $db->prepare("
            SELECT m.*, u.full_name as organizer_name,
            (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) as my_status
            FROM meetings m 
            JOIN users u ON u.id = m.organizer_id 
            WHERE (FIND_IN_SET(?, m.attendees) OR m.organizer_id = ?)
            AND m.meeting_date < CURDATE()
            ORDER BY m.meeting_date DESC, m.start_time DESC
        ");
        $stmt->execute([$user_id, $user_id, $user_id]);
        $meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($view == 'today') {
        $stmt = $db->prepare("
            SELECT m.*, u.full_name as organizer_name,
            (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) as my_status
            FROM meetings m 
            JOIN users u ON u.id = m.organizer_id 
            WHERE (FIND_IN_SET(?, m.attendees) OR m.organizer_id = ?)
            AND m.meeting_date = CURDATE()
            AND m.status = 'scheduled'
            ORDER BY m.start_time ASC
        ");
        $stmt->execute([$user_id, $user_id, $user_id]);
        $meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($view == 'my_meetings') {
        // For worker, this shows meetings they organized
        $stmt = $db->prepare("
            SELECT m.*, u.full_name as organizer_name,
            (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) as my_status
            FROM meetings m 
            JOIN users u ON u.id = m.organizer_id 
            WHERE m.organizer_id = ?
            AND m.meeting_date >= CURDATE()
            AND m.status != 'cancelled'
            ORDER BY m.meeting_date ASC, m.start_time ASC
        ");
        $stmt->execute([$user_id, $user_id]);
        $meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($view == 'invitations') {
        $stmt = $db->prepare("
            SELECT m.*, u.full_name as organizer_name,
            (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) as my_status
            FROM meetings m 
            JOIN users u ON u.id = m.organizer_id 
            WHERE FIND_IN_SET(?, m.attendees)
            AND m.meeting_date >= CURDATE()
            AND m.status = 'scheduled'
            AND (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) IS NULL
            ORDER BY m.meeting_date ASC, m.start_time ASC
        ");
        $stmt->execute([$user_id, $user_id, $user_id]);
        $meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

// Get all users for attendee selection (only for admin and manager)
if ($user_role == 'admin' || $user_role == 'manager') {
    $users_stmt = $db->prepare("SELECT id, full_name, role, department FROM users WHERE id != ? AND status = 'active' ORDER BY full_name");
    $users_stmt->execute([$user_id]);
    $all_users = $users_stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $all_users = []; // Workers cannot schedule meetings
}

// Get stats based on role
if ($user_role == 'admin') {
    $stats_stmt = $db->prepare("
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN meeting_date = CURDATE() AND m.status = 'scheduled' THEN 1 ELSE 0 END) as today,
            SUM(CASE WHEN meeting_date > CURDATE() AND m.status = 'scheduled' THEN 1 ELSE 0 END) as upcoming,
            SUM(CASE WHEN FIND_IN_SET(?, attendees) AND (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) IS NULL THEN 1 ELSE 0 END) as pending_invites
        FROM meetings m
        WHERE 1=1
    ");
    $stats_stmt->execute([$user_id, $user_id]);
} elseif ($user_role == 'manager') {
    $stats_stmt = $db->prepare("
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN meeting_date = CURDATE() AND m.status = 'scheduled' THEN 1 ELSE 0 END) as today,
            SUM(CASE WHEN meeting_date > CURDATE() AND m.status = 'scheduled' THEN 1 ELSE 0 END) as upcoming,
            SUM(CASE WHEN FIND_IN_SET(?, attendees) AND (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) IS NULL THEN 1 ELSE 0 END) as pending_invites
        FROM meetings m
        WHERE (organizer_id = ? OR FIND_IN_SET(?, attendees))
    ");
    $stats_stmt->execute([$user_id, $user_id, $user_id, $user_id]);
} else {
    $stats_stmt = $db->prepare("
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN meeting_date = CURDATE() AND m.status = 'scheduled' THEN 1 ELSE 0 END) as today,
            SUM(CASE WHEN meeting_date > CURDATE() AND m.status = 'scheduled' THEN 1 ELSE 0 END) as upcoming,
            SUM(CASE WHEN FIND_IN_SET(?, attendees) AND (SELECT status FROM meeting_attendees WHERE meeting_id = m.id AND user_id = ?) IS NULL THEN 1 ELSE 0 END) as pending_invites
        FROM meetings m
        WHERE (organizer_id = ? OR FIND_IN_SET(?, attendees))
    ");
    $stats_stmt->execute([$user_id, $user_id, $user_id, $user_id]);
}
$stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);

$page_title = 'Meetings';
include '../../includes/header.php';
include '../../includes/sidebar.php';
?>

<style>
/* Meetings Page Styles */
.meetings-container { max-width: 1400px; margin: 0 auto; }

/* Role Badge */
.role-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
}
.role-admin { background: #dbeafe; color: #2563eb; }
.role-manager { background: #d4edda; color: #10b981; }
.role-worker { background: #fef3c7; color: #d97706; }

/* View Tabs */
.view-tabs {
    display: flex;
    gap: 10px;
    margin-bottom: 24px;
    flex-wrap: wrap;
    border-bottom: 2px solid #e2e8f0;
    padding-bottom: 12px;
}

.view-tab {
    padding: 8px 20px;
    border-radius: 25px;
    text-decoration: none;
    font-size: 14px;
    font-weight: 500;
    transition: all 0.2s;
    background: #f1f5f9;
    color: #475569;
}

.view-tab:hover { background: #e2e8f0; }
.view-tab.active { background: #0f2b4a; color: white; }

/* Header Actions */
.header-actions {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 24px;
    flex-wrap: wrap;
    gap: 16px;
}

.btn-primary {
    background: #0f2b4a;
    color: white;
    padding: 10px 20px;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-weight: 500;
    transition: all 0.2s;
}

.btn-primary:hover { background: #0f2a44; transform: translateY(-1px); }

.btn-disabled {
    background: #cbd5e1;
    color: #64748b;
    padding: 10px 20px;
    border-radius: 8px;
    cursor: not-allowed;
    font-weight: 500;
}

/* Stats Cards */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.stat-card {
    background: white;
    border-radius: 12px;
    padding: 16px;
    border: 1px solid #e2e8f0;
    text-align: center;
    transition: all 0.2s;
}

.stat-card:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.05); }

.stat-icon {
    width: 45px;
    height: 45px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 12px;
}

.stat-value { font-size: 28px; font-weight: 700; color: #1e293b; }
.stat-label { font-size: 12px; color: #64748b; margin-top: 4px; }

/* Welcome Banner */
.welcome-banner {
    background: linear-gradient(135deg, #0f2b4a 0%, #1a3f5c 100%);
    border-radius: 16px;
    padding: 20px;
    margin-bottom: 24px;
    color: white;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
}

.welcome-banner h2 { font-size: 20px; font-weight: 600; margin-bottom: 5px; }
.welcome-banner p { opacity: 0.9; font-size: 13px; }

/* Meeting Cards */
.meetings-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(380px, 1fr));
    gap: 20px;
}

.meeting-card {
    background: white;
    border-radius: 16px;
    border: 1px solid #e2e8f0;
    overflow: hidden;
    transition: all 0.2s;
    position: relative;
}

.meeting-card:hover { transform: translateY(-3px); box-shadow: 0 8px 25px rgba(0,0,0,0.1); }
.meeting-card.today { background: #f0fdf4; border-left: 4px solid #10b981; }
.meeting-card.invitation { background: #fff7ed; border-left: 4px solid #f59e0b; }

.meeting-date-badge {
    background: #0f2b4a;
    color: white;
    padding: 6px 12px;
    text-align: center;
    position: absolute;
    top: 0;
    right: 0;
    border-bottom-left-radius: 12px;
    font-size: 12px;
    font-weight: 600;
}

.meeting-header { padding: 20px; border-bottom: 1px solid #f1f5f9; }
.meeting-title {
    font-size: 18px;
    font-weight: 700;
    color: #1e293b;
    margin-bottom: 8px;
    padding-right: 80px;
}

.meeting-organizer { font-size: 12px; color: #64748b; display: flex; align-items: center; gap: 6px; }
.meeting-body { padding: 16px 20px; }
.meeting-detail { display: flex; align-items: center; gap: 12px; margin-bottom: 12px; font-size: 14px; color: #475569; }
.meeting-detail i { width: 20px; color: #0f2b4a; }

.meeting-description {
    background: #f8fafc;
    padding: 12px;
    border-radius: 8px;
    margin-top: 12px;
    font-size: 13px;
    color: #475569;
    line-height: 1.5;
}

.meeting-attendees {
    margin-top: 12px;
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
}

.attendee-avatar {
    width: 32px;
    height: 32px;
    background: #e2e8f0;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    font-weight: 600;
    color: #475569;
    cursor: pointer;
    transition: all 0.2s;
}

.attendee-avatar:hover { transform: scale(1.1); }

.meeting-footer {
    padding: 16px 20px;
    border-top: 1px solid #f1f5f9;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
}

.btn-icon {
    background: none;
    border: none;
    cursor: pointer;
    padding: 6px 12px;
    border-radius: 6px;
    transition: all 0.2s;
    font-size: 13px;
}

.btn-icon:hover { background: #f1f5f9; }

.btn-join {
    background: #25D366;
    color: white;
    padding: 8px 16px;
    border-radius: 25px;
    text-decoration: none;
    font-size: 13px;
    font-weight: 500;
}

.btn-join:hover { background: #128C7E; }

.btn-accept {
    background: #10b981;
    color: white;
    padding: 8px 20px;
    border-radius: 25px;
    border: none;
    cursor: pointer;
    font-size: 13px;
    font-weight: 500;
}

.btn-decline {
    background: #ef4444;
    color: white;
    padding: 8px 20px;
    border-radius: 25px;
    border: none;
    cursor: pointer;
    font-size: 13px;
    font-weight: 500;
}

.status-badge {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
}
.status-scheduled { background: #dbeafe; color: #2563eb; }
.status-completed { background: #d4edda; color: #10b981; }
.status-cancelled { background: #fee2e2; color: #ef4444; }
.status-accepted { background: #d4edda; color: #10b981; }
.status-pending { background: #fef3c7; color: #d97706; }

.response-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 500;
}
.response-accepted { background: #d4edda; color: #10b981; }
.response-declined { background: #fee2e2; color: #ef4444; }
.response-pending { background: #fef3c7; color: #d97706; }

/* Modal */
.modal-overlay {
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,0.5);
    z-index: 1000;
    display: none;
    align-items: center;
    justify-content: center;
}

.modal-content {
    background: white;
    border-radius: 20px;
    width: 600px;
    max-width: 90%;
    max-height: 85vh;
    overflow-y: auto;
}

.modal-header {
    padding: 20px;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.modal-body { padding: 20px; }
.modal-footer {
    padding: 15px 20px;
    border-top: 1px solid #e2e8f0;
    display: flex;
    gap: 10px;
    justify-content: flex-end;
}

.form-group { margin-bottom: 16px; }
.form-group label { display: block; margin-bottom: 6px; font-weight: 500; font-size: 13px; color: #334155; }
.form-control {
    width: 100%;
    padding: 10px 12px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    font-size: 14px;
}

.form-control:focus { outline: none; border-color: #0f2b4a; }
select[multiple] { height: 120px; }

/* Alert */
.alert {
    padding: 12px 16px;
    border-radius: 12px;
    margin-bottom: 20px;
}

.alert-success { background: #d4edda; color: #155724; border-left: 4px solid #28a745; }
.alert-error { background: #f8d7da; color: #721c24; border-left: 4px solid #dc3545; }

/* Empty State */
.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #94a3b8;
}

.empty-state i { font-size: 64px; margin-bottom: 16px; opacity: 0.5; }

/* Calendar View */
.calendar-view {
    background: white;
    border-radius: 16px;
    border: 1px solid #e2e8f0;
    overflow: hidden;
}

.calendar-header {
    padding: 16px;
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.calendar-grid {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    background: white;
}

.calendar-day-header {
    padding: 12px;
    text-align: center;
    font-weight: 600;
    font-size: 14px;
    color: #64748b;
    border-bottom: 1px solid #e2e8f0;
}

.calendar-day {
    min-height: 100px;
    padding: 8px;
    border-right: 1px solid #e2e8f0;
    border-bottom: 1px solid #e2e8f0;
    background: white;
}

.calendar-day.other-month { background: #f8fafc; color: #94a3b8; }
.calendar-day-number { font-size: 12px; font-weight: 500; margin-bottom: 8px; }
.calendar-meeting {
    background: #e0f2fe;
    border-radius: 4px;
    padding: 2px 6px;
    margin-bottom: 4px;
    font-size: 10px;
    cursor: pointer;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.calendar-meeting:hover { background: #bae6fd; }

/* Responsive */
@media (max-width: 768px) {
    .meetings-grid { grid-template-columns: 1fr; }
    .stats-grid { grid-template-columns: repeat(2, 1fr); }
    .calendar-grid { font-size: 10px; }
    .calendar-day { min-height: 60px; }
}

@media (max-width: 640px) {
    .view-tabs { justify-content: center; }
    .header-actions { flex-direction: column; }
    .welcome-banner { text-align: center; justify-content: center; }
}
</style>

<div class="content">
    <div class="meetings-container">
        <!-- Welcome Banner with Role Badge -->
        <div class="welcome-banner">
            <div>
                <h2><i class="fas fa-calendar-alt mr-2"></i> Welcome, <?php echo htmlspecialchars($user_name); ?>!</h2>
                <p>
                    <?php if($user_role == 'admin'): ?>
                        You have full access to all meetings. You can schedule, edit, and delete any meeting.
                    <?php elseif($user_role == 'manager'): ?>
                        You can schedule meetings and manage your own meetings. You can also join meetings you're invited to.
                    <?php else: ?>
                        You can view and join meetings you're invited to. Contact your manager to schedule meetings.
                    <?php endif; ?>
                </p>
            </div>
            <div>
                <span class="role-badge role-<?php echo $user_role; ?>">
                    <i class="fas <?php echo $user_role == 'admin' ? 'fa-shield-alt' : ($user_role == 'manager' ? 'fa-chart-line' : 'fa-user'); ?>"></i>
                    <?php echo ucfirst($user_role); ?>
                </span>
            </div>
        </div>

        <?php
        if (isset($_SESSION['flash_message'])) {
            $flash = $_SESSION['flash_message'];
            $css = $flash['type'] == 'success' ? 'alert-success' : 'alert-error';
            $icon = $flash['type'] == 'success' ? 'fa-check-circle' : 'fa-exclamation-circle';
            echo '<div class="alert ' . $css . '"><i class="fas ' . $icon . '"></i> ' . htmlspecialchars($flash['text']) . '</div>';
            unset($_SESSION['flash_message']);
        }
        ?>
        <?php if($success): ?>
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo $success; ?></div>
        <?php endif; ?>
        <?php if($error): ?>
            <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?php echo $error; ?></div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon" style="background: #dbeafe;"><i class="fas fa-calendar-week" style="color: #2563eb;"></i></div>
                <div class="stat-value"><?php echo $stats['total'] ?? 0; ?></div>
                <div class="stat-label">Total Meetings</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: #d4edda;"><i class="fas fa-clock" style="color: #10b981;"></i></div>
                <div class="stat-value"><?php echo $stats['upcoming'] ?? 0; ?></div>
                <div class="stat-label">Upcoming</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: #fef3c7;"><i class="fas fa-envelope" style="color: #f59e0b;"></i></div>
                <div class="stat-value"><?php echo $stats['pending_invites'] ?? 0; ?></div>
                <div class="stat-label">Invitations</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: #e0e7ff;"><i class="fas fa-calendar-day" style="color: #6366f1;"></i></div>
                <div class="stat-value"><?php echo $stats['today'] ?? 0; ?></div>
                <div class="stat-label">Today's Meetings</div>
            </div>
        </div>

        <!-- View Tabs -->
        <div class="view-tabs">
            <a href="?view=upcoming" class="view-tab <?php echo $view == 'upcoming' ? 'active' : ''; ?>"><i class="fas fa-calendar-alt"></i> Upcoming</a>
            <a href="?view=today" class="view-tab <?php echo $view == 'today' ? 'active' : ''; ?>"><i class="fas fa-sun"></i> Today</a>
            <a href="?view=my_meetings" class="view-tab <?php echo $view == 'my_meetings' ? 'active' : ''; ?>"><i class="fas fa-user-check"></i> My Meetings</a>
            <a href="?view=invitations" class="view-tab <?php echo $view == 'invitations' ? 'active' : ''; ?>"><i class="fas fa-envelope"></i> Invitations</a>
            <a href="?view=past" class="view-tab <?php echo $view == 'past' ? 'active' : ''; ?>"><i class="fas fa-history"></i> Past</a>
            <a href="?view=calendar" class="view-tab <?php echo $view == 'calendar' ? 'active' : ''; ?>"><i class="fas fa-calendar-alt"></i> Calendar</a>
        </div>

        <!-- Header Actions - Role Based -->
        <div class="header-actions">
            <div></div>
            <?php if($user_role == 'admin' || $user_role == 'manager'): ?>
                <button onclick="openMeetingModal()" class="btn-primary">
                    <i class="fas fa-plus mr-2"></i> Schedule Meeting
                </button>
            <?php else: ?>
                <div class="btn-disabled">
                    <i class="fas fa-lock mr-2"></i> Schedule Meeting (Requires Admin/Manager Role)
                </div>
            <?php endif; ?>
        </div>

        <?php if($view == 'calendar'): ?>
            <!-- Calendar View -->
            <?php
            $first_day = date('N', strtotime($month . '-01'));
            $days_in_month = date('t', strtotime($month . '-01'));
            $today = date('Y-m-d');
            $calendar_meetings = [];
            foreach ($meetings as $m) {
                $calendar_meetings[$m['meeting_date']][] = $m;
            }
            ?>
            <div class="calendar-view">
                <div class="calendar-header">
                    <a href="?view=calendar&month=<?php echo date('Y-m', strtotime($month . ' -1 month')); ?>" class="btn-icon"><i class="fas fa-chevron-left"></i> Previous</a>
                    <h3 style="font-weight: 600;"><?php echo date('F Y', strtotime($month . '-01')); ?></h3>
                    <a href="?view=calendar&month=<?php echo date('Y-m', strtotime($month . ' +1 month')); ?>" class="btn-icon">Next <i class="fas fa-chevron-right"></i></a>
                </div>
                <div class="calendar-grid">
                    <div class="calendar-day-header">Mon</div><div class="calendar-day-header">Tue</div><div class="calendar-day-header">Wed</div>
                    <div class="calendar-day-header">Thu</div><div class="calendar-day-header">Fri</div><div class="calendar-day-header">Sat</div><div class="calendar-day-header">Sun</div>
                    
                    <?php
                    $start_offset = $first_day - 1;
                    for ($i = 0; $i < $start_offset; $i++) { echo '<div class="calendar-day other-month"></div>'; }
                    for ($d = 1; $d <= $days_in_month; $d++) {
                        $date_str = $month . '-' . str_pad($d, 2, '0', STR_PAD_LEFT);
                        $is_today = ($date_str == $today);
                        echo '<div class="calendar-day ' . ($is_today ? 'today' : '') . '">';
                        echo '<div class="calendar-day-number" style="' . ($is_today ? 'color:#0f2b4a; font-weight:bold;' : '') . '">' . $d . '</div>';
                        if (isset($calendar_meetings[$date_str])) {
                            foreach ($calendar_meetings[$date_str] as $cm) {
                                echo '<div class="calendar-meeting" onclick="viewMeeting(' . $cm['id'] . ')">' 
                                     . date('H:i', strtotime($cm['start_time'])) . ' ' 
                                     . htmlspecialchars(substr($cm['title'], 0, 20)) . '</div>';
                            }
                        }
                        echo '</div>';
                    }
                    $remaining = 42 - ($start_offset + $days_in_month);
                    for ($i = 0; $i < $remaining; $i++) { echo '<div class="calendar-day other-month"></div>'; }
                    ?>
                </div>
            </div>
        <?php elseif(count($meetings) > 0): ?>
            <!-- Meetings Grid -->
            <div class="meetings-grid">
                <?php foreach($meetings as $meeting): 
                    $is_today = ($meeting['meeting_date'] == date('Y-m-d'));
                    $is_invitation = ($view == 'invitations' || ($meeting['my_status'] == 'pending' && $meeting['organizer_id'] != $user_id));
                ?>
                <div class="meeting-card <?php echo $is_today ? 'today' : ''; ?> <?php echo $is_invitation ? 'invitation' : ''; ?>">
                    <div class="meeting-date-badge"><?php echo date('M d', strtotime($meeting['meeting_date'])); ?></div>
                    
                    <div class="meeting-header">
                        <h3 class="meeting-title"><?php echo htmlspecialchars($meeting['title']); ?></h3>
                        <div class="meeting-organizer">
                            <i class="fas fa-user-circle"></i> Organized by <?php echo htmlspecialchars($meeting['organizer_name']); ?>
                        </div>
                    </div>
                    
                    <div class="meeting-body">
                        <div class="meeting-detail"><i class="fas fa-calendar-alt"></i><span><?php echo date('l, F j, Y', strtotime($meeting['meeting_date'])); ?></span></div>
                        <div class="meeting-detail"><i class="fas fa-clock"></i><span><?php echo date('h:i A', strtotime($meeting['start_time'])); ?> - <?php echo date('h:i A', strtotime($meeting['end_time'])); ?></span></div>
                        <?php if(!empty($meeting['location'])): ?>
                        <div class="meeting-detail"><i class="fas fa-map-marker-alt"></i><span><?php echo htmlspecialchars($meeting['location']); ?></span></div>
                        <?php endif; ?>
                        <?php if(!empty($meeting['description'])): ?>
                        <div class="meeting-description"><?php echo nl2br(htmlspecialchars($meeting['description'])); ?></div>
                        <?php endif; ?>
                        
                        <div class="meeting-attendees">
                            <i class="fas fa-users" style="color: #64748b;"></i>
                            <?php if(!empty($meeting['attendees'])):
                            $attendee_ids = explode(',', $meeting['attendees']);
                            $all_users_list = $db->query("SELECT id, full_name FROM users WHERE status = 'active'")->fetchAll(PDO::FETCH_ASSOC);
                            foreach($attendee_ids as $aid) {
                                foreach($all_users_list as $au) {
                                    if($au['id'] == $aid) {
                                        echo '<div class="attendee-avatar" title="' . htmlspecialchars($au['full_name']) . '">' 
                                             . strtoupper(substr($au['full_name'], 0, 1)) . '</div>';
                                        break;
                                    }
                                }
                            }
                            endif; ?>
                        </div>
                        
                        <?php if($meeting['my_status'] && $meeting['organizer_id'] != $user_id): ?>
                        <div class="mt-3">
                            <span class="response-badge response-<?php echo $meeting['my_status']; ?>">
                                <i class="fas <?php echo $meeting['my_status'] == 'accepted' ? 'fa-check-circle' : ($meeting['my_status'] == 'declined' ? 'fa-times-circle' : 'fa-clock'); ?>"></i>
                                <?php echo ucfirst($meeting['my_status']); ?>
                            </span>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="meeting-footer">
                        <div><span class="status-badge status-<?php echo $meeting['status']; ?>"><?php echo ucfirst($meeting['status']); ?></span></div>
                        <div>
                            <?php if(($meeting['organizer_id'] == $user_id || $user_role == 'admin') && $meeting['status'] == 'scheduled'): ?>
                                <button onclick="editMeeting(<?php echo $meeting['id']; ?>)" class="btn-icon"><i class="fas fa-edit"></i></button>
                                <a href="?delete=<?php echo $meeting['id']; ?>" onclick="return confirm('Delete this meeting?')" class="btn-icon"><i class="fas fa-trash-alt"></i></a>
                            <?php endif; ?>
                            
                            <?php if($is_invitation && $meeting['organizer_id'] != $user_id && (!$meeting['my_status'] || $meeting['my_status'] == 'pending')): ?>
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="meeting_id" value="<?php echo $meeting['id']; ?>">
                                    <button type="submit" name="accept_meeting" class="btn-accept"><i class="fas fa-check"></i> Accept</button>
                                    <button type="submit" name="decline_meeting" class="btn-decline"><i class="fas fa-times"></i> Decline</button>
                                </form>
                            <?php endif; ?>
                            
                            <?php if(!empty($meeting['meeting_link'])): ?>
                                <a href="<?php echo $meeting['meeting_link']; ?>" target="_blank" class="btn-join"><i class="fas fa-video"></i> Join</a>
                            <?php endif; ?>
                            
                            <button onclick="viewMeeting(<?php echo $meeting['id']; ?>)" class="btn-icon"><i class="fas fa-eye"></i></button>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-calendar-times"></i>
                <h3>No meetings found</h3>
                <p><?php echo ($user_role == 'admin' || $user_role == 'manager') ? 'Schedule your first meeting to get started' : 'You have no meetings yet. Wait for an invitation from your manager.'; ?></p>
                <?php if($user_role == 'admin' || $user_role == 'manager'): ?>
                    <button onclick="openMeetingModal()" class="btn-primary" style="margin-top: 16px;"><i class="fas fa-plus mr-2"></i> Schedule Meeting</button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Meeting Modal (Only for Admin and Manager) -->
<?php if($user_role == 'admin' || $user_role == 'manager'): ?>
<div id="meetingModal" class="modal-overlay" onclick="closeModal(event)">
    <div class="modal-content" onclick="event.stopPropagation()">
        <div class="modal-header">
            <h3 id="modalTitle"><i class="fas fa-calendar-plus"></i> Schedule Meeting</h3>
            <button onclick="closeMeetingModal()" style="background: none; border: none; font-size: 24px; cursor: pointer;">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="meeting_id" id="meeting_id">
            <div class="modal-body">
                <div class="form-group"><label>Meeting Title *</label><input type="text" name="title" id="title" class="form-control" required></div>
                <div class="form-group"><label>Description</label><textarea name="description" id="description" class="form-control" rows="3"></textarea></div>
                <div class="form-group"><label>Date *</label><input type="date" name="meeting_date" id="meeting_date" class="form-control" required></div>
                <div class="row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <div class="form-group"><label>Start Time *</label><input type="time" name="start_time" id="start_time" class="form-control" required></div>
                    <div class="form-group"><label>End Time *</label><input type="time" name="end_time" id="end_time" class="form-control" required></div>
                </div>
                <div class="form-group"><label>Location</label><input type="text" name="location" id="location" class="form-control" placeholder="Conference Room A, Online, etc."></div>
                <div class="form-group"><label>Meeting Link (Google Meet, Zoom, etc.)</label><input type="url" name="meeting_link" id="meeting_link" class="form-control" placeholder="https://meet.google.com/..."></div>
                <div class="form-group">
                    <label>Invite Attendees</label>
                    <div class="mb-1">
                        <button type="button" onclick="selectAllAttendees()" class="text-sm text-blue-600 hover:underline"><i class="fas fa-check-double mr-1"></i>Select All</button>
                        <button type="button" onclick="deselectAllAttendees()" class="text-sm text-gray-500 hover:underline ml-2"><i class="fas fa-times mr-1"></i>Deselect All</button>
                    </div>
                    <select name="attendees[]" id="attendees" class="form-control" multiple size="5">
                        <?php 
                        $users_stmt = $db->prepare("SELECT id, full_name, role FROM users WHERE id != ? AND status = 'active' ORDER BY full_name");
                        $users_stmt->execute([$user_id]);
                        $all_users_list = $users_stmt->fetchAll(PDO::FETCH_ASSOC);
                        foreach($all_users_list as $user): 
                        ?>
                            <option value="<?php echo $user['id']; ?>"><?php echo htmlspecialchars($user['full_name']); ?> (<?php echo ucfirst($user['role']); ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-gray-400">Hold Ctrl/Cmd to select multiple attendees</small>
                </div>
                <div class="form-group"><label>Status</label><select name="status" id="status" class="form-control"><option value="scheduled">Scheduled</option><option value="cancelled">Cancelled</option></select></div>
            </div>
            <div class="modal-footer">
                <button type="button" onclick="closeMeetingModal()" class="btn-icon">Cancel</button>
                <button type="submit" name="save_meeting" class="btn-primary">Schedule Meeting</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
function viewMeeting(meetingId) {
    fetch(`meetings.php?get_meeting=${meetingId}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            const m = data.meeting;
            alert('Meeting: ' + m.title + '\nDate: ' + m.meeting_date + '\nTime: ' + m.start_time + ' - ' + m.end_time + '\nLocation: ' + (m.location || 'Not specified') + '\nOrganizer: ' + m.organizer_name + '\nDescription: ' + (m.description || 'No description'));
        }
    })
    .catch(error => console.error('Error:', error));
}

function selectAllAttendees() {
    Array.from(document.getElementById('attendees').options).forEach(opt => opt.selected = true);
}
function deselectAllAttendees() {
    Array.from(document.getElementById('attendees').options).forEach(opt => opt.selected = false);
}

<?php if($user_role == 'admin' || $user_role == 'manager'): ?>
function openMeetingModal() {
    document.getElementById('modalTitle').innerHTML = '<i class="fas fa-calendar-plus"></i> Schedule Meeting';
    document.getElementById('meeting_id').value = '';
    document.getElementById('title').value = '';
    document.getElementById('description').value = '';
    document.getElementById('meeting_date').value = '';
    document.getElementById('start_time').value = '';
    document.getElementById('end_time').value = '';
    document.getElementById('location').value = '';
    document.getElementById('meeting_link').value = '';
    document.getElementById('status').value = 'scheduled';
    Array.from(document.getElementById('attendees').options).forEach(opt => opt.selected = false);
    document.getElementById('meetingModal').style.display = 'flex';
}

function editMeeting(meetingId) {
    fetch(`meetings.php?get_meeting=${meetingId}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            const m = data.meeting;
            document.getElementById('modalTitle').innerHTML = '<i class="fas fa-edit"></i> Edit Meeting';
            document.getElementById('meeting_id').value = m.id;
            document.getElementById('title').value = m.title;
            document.getElementById('description').value = m.description || '';
            document.getElementById('meeting_date').value = m.meeting_date;
            document.getElementById('start_time').value = m.start_time;
            document.getElementById('end_time').value = m.end_time;
            document.getElementById('location').value = m.location || '';
            document.getElementById('meeting_link').value = m.meeting_link || '';
            document.getElementById('status').value = m.status;
            
            const attendeesSelect = document.getElementById('attendees');
            const attendeeIds = m.attendees ? m.attendees.split(',').map(id => parseInt(id)) : [];
            Array.from(attendeesSelect.options).forEach(opt => {
                opt.selected = attendeeIds.includes(parseInt(opt.value));
            });
            
            document.getElementById('meetingModal').style.display = 'flex';
        }
    })
    .catch(error => console.error('Error:', error));
}

function closeMeetingModal() { document.getElementById('meetingModal').style.display = 'none'; }
function closeModal(event) { if (event && event.target === event.currentTarget) closeMeetingModal(); }
<?php endif; ?>
</script>

<?php include '../../includes/footer.php'; ?>