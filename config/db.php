<?php
// Check if session is not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

class Database {
    private $host = "localhost";
    private $db_name = "construction_mgt";
    private $username = "root";
    private $password = "";
    public $conn;

    public function getConnection() {
        $this->conn = null;
        try {
            $this->conn = new PDO("mysql:host=" . $this->host . ";dbname=" . $this->db_name, 
                                  $this->username, $this->password);
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->conn->exec("set names utf8");
        } catch(PDOException $exception) {
            die("Connection error: " . $exception->getMessage());
        }
        return $this->conn;
    }
}

// Helper functions
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function isAdmin() {
    return isset($_SESSION['role']) && in_array($_SESSION['role'], ['admin', 'owner', 'ceo', 'vice_ceo', 'comptable']);
}

function isManager() {
    return isset($_SESSION['role']) && $_SESSION['role'] == 'manager';
}

function isWorker() {
    return isset($_SESSION['role']) && $_SESSION['role'] == 'worker';
}

function redirectIfNotLoggedIn() {
    if (!isLoggedIn()) {
        header("Location: ../auth/login.php");
        exit();
    }
}

function redirectIfNotAuthorized($allowedRoles) {
    redirectIfNotLoggedIn();
    if (!in_array($_SESSION['role'], $allowedRoles)) {
        header("Location: ../dashboard.php");
        exit();
    }
}

function logActivity($user_id, $action, $description) {
    // Only log if user_id is valid
    if (empty($user_id) || $user_id <= 0) {
        return false;
    }
    
    try {
        $database = new Database();
        $db = $database->getConnection();
        
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        
        $query = "INSERT INTO activity_logs (user_id, action, description, ip_address) 
                  VALUES (:user_id, :action, :description, :ip_address)";
        $stmt = $db->prepare($query);
        $stmt->bindParam(":user_id", $user_id, PDO::PARAM_INT);
        $stmt->bindParam(":action", $action);
        $stmt->bindParam(":description", $description);
        $stmt->bindParam(":ip_address", $ip_address);
        return $stmt->execute();
    } catch (PDOException $e) {
        // Log error but don't stop execution
        error_log("Activity log error: " . $e->getMessage());
        return false;
    }
}

function canManageManagers(): bool {
    $original = $_SESSION['_original_role'] ?? $_SESSION['role'] ?? '';
    return !in_array($original, ['manager', 'supervisor']);
}

function staffRoleFilter(string $alias = 'u'): string {
    $roleField = $alias ? $alias . '.role' : 'role';
    if (canManageManagers()) {
        return "$roleField IN ('worker', 'manager')";
    }
    return "$roleField = 'worker'";
}
?>