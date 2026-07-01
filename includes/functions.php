<?php
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: " . SITE_URL . "auth/login.php");
        exit();
    }
}

function sanitize($input) {
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

function formatCurrency($amount) {
    return CURRENCY . ' ' . number_format($amount, 0, ',', ',');
}

function formatDate($date) {
    return date('d M Y', strtotime($date));
}

function getStatusBadge($status) {
    $badges = [
        'active' => 'success',
        'planning' => 'secondary',
        'completed' => 'info',
        'on_hold' => 'warning',
        'ordered' => 'warning',
        'delivered' => 'success',
        'used' => 'secondary'
    ];
    $class = $badges[$status] ?? 'secondary';
    return "<span class='badge badge-$class'>$status</span>";
}

function timeAgo($datetime) {
    $timestamp = strtotime($datetime);
    $diff = time() - $timestamp;
    
    if ($diff < 60) return 'just now';
    if ($diff < 3600) return floor($diff/60) . ' min ago';
    if ($diff < 86400) return floor($diff/3600) . ' hours ago';
    if ($diff < 604800) return floor($diff/86400) . ' days ago';
    return date('d M Y', $timestamp);
}
?>