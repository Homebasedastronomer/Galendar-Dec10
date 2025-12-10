<?php
// config.php - Database configuration

define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'umtc_announcement_system');
define('DB_USER', 'root');
define('DB_PASS', '');

try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

$sessionPath = __DIR__ . '/../tmp_sessions';
if (!is_dir($sessionPath)) {
    @mkdir($sessionPath, 0777, true);
}
if (is_dir($sessionPath) && is_writable($sessionPath)) {
    ini_set('session.save_path', $sessionPath);
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

//$2y$10$z.oMgM1FsphBD3.TvQrsauVuwRHaNoGLSrLDJG.hnYJXSyQQ5/LMW
/* /Applications/XAMPP/bin/mysql -u root umtc_announcement_system -e \
"UPDATE users SET password='$2y$10$z.oMgM1FsphBD3.TvQrsauVuwRHaNoGLSrLDJG.hnYJXSyQQ5/LMW', is_archived=0, require_password_change=0 WHERE username='superadmin';"*/
/* /Applications/XAMPP/bin/php -r 'echo password_verify("Admin123!", "$2y$10$z.oMgM1FsphBD3.TvQrsauVuwRHaNoGLSrLDJG.hnYJXSyQQ5/LMW") ? "verify OK\n" : "verify NO\n";' */

function preventSensitiveCaching()
{
    header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
    header("Cache-Control: post-check=0, pre-check=0", false);
    header("Pragma: no-cache");
    header("Expires: 0");
}

function ensureActivityLogsTable()
{
    global $pdo;
    $pdo->exec("CREATE TABLE IF NOT EXISTS activity_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        actor_user_id INT NULL,
        action VARCHAR(100) NOT NULL,
        details TEXT NULL,
        target_user_id INT NULL,
        ip_address VARCHAR(45) NULL,
        user_agent TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (actor_user_id),
        INDEX (target_user_id),
        INDEX (action)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
ensureActivityLogsTable();

function ensureAnnouncementApprovalColumns()
{
    global $pdo;
    try {
        $pdo->exec("ALTER TABLE announcements ADD COLUMN IF NOT EXISTS is_approved TINYINT(1) DEFAULT 0");
        $pdo->exec("ALTER TABLE announcements ADD COLUMN IF NOT EXISTS approved_by INT NULL");
        $pdo->exec("ALTER TABLE announcements ADD COLUMN IF NOT EXISTS approved_at DATETIME NULL");
    } catch (Exception $e) {
        // ignore
    }
}
ensureAnnouncementApprovalColumns();

function ensureUserArchiveColumns()
{
    global $pdo;
    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS is_archived TINYINT(1) DEFAULT 0");
        $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS archived_at DATETIME NULL");
    } catch (Exception $e) {
        // ignore
    }
}
ensureUserArchiveColumns();

function ensureAnnouncementArchiveColumns()
{
    global $pdo;
    try {
        $pdo->exec("ALTER TABLE announcements ADD COLUMN IF NOT EXISTS is_archived TINYINT(1) DEFAULT 0");
        $pdo->exec("ALTER TABLE announcements ADD COLUMN IF NOT EXISTS archived_at DATETIME NULL");
    } catch (Exception $e) {
        // ignore
    }
}
ensureAnnouncementArchiveColumns();

function ensureAnnouncementDeletionRequestColumns()
{
    global $pdo;
    try {
        $pdo->exec("ALTER TABLE announcements ADD COLUMN IF NOT EXISTS pending_delete_status TINYINT(1) DEFAULT 0");
        $pdo->exec("ALTER TABLE announcements ADD COLUMN IF NOT EXISTS pending_delete_reason TEXT NULL");
        $pdo->exec("ALTER TABLE announcements ADD COLUMN IF NOT EXISTS pending_delete_by INT NULL");
        $pdo->exec("ALTER TABLE announcements ADD COLUMN IF NOT EXISTS pending_delete_at DATETIME NULL");
        $pdo->exec("ALTER TABLE announcements ADD COLUMN IF NOT EXISTS pending_delete_decided_by INT NULL");
        $pdo->exec("ALTER TABLE announcements ADD COLUMN IF NOT EXISTS pending_delete_decided_at DATETIME NULL");
    } catch (Exception $e) {
        // ignore
    }
}
ensureAnnouncementDeletionRequestColumns();

function ensureLocationsAndRoomsTables()
{
    global $pdo;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS locations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL UNIQUE,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS rooms (
            id INT AUTO_INCREMENT PRIMARY KEY,
            location_id INT NOT NULL,
            name VARCHAR(150) NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_location_room (location_id, name),
            CONSTRAINT fk_rooms_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Exception $e) {
        // ignore
    }
}
ensureLocationsAndRoomsTables();

function ensureUserLoginTrackingColumns()
{
    global $pdo;
    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS last_login_at DATETIME NULL");
        $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS last_login_ip VARCHAR(45) NULL");
    } catch (Exception $e) {
        // ignore
    }
}
ensureUserLoginTrackingColumns();

function ensureUserProfilePictureColumn()
{
    global $pdo;
    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS profile_picture VARCHAR(255) NULL");
    } catch (Exception $e) {
        // ignore
    }
}
ensureUserProfilePictureColumn();

function logActivity($action, $details = null, $target_user_id = null)
{
    global $pdo;
    $actor_user_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
    $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : null;
    $agent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : null;
    try {
        $stmt = $pdo->prepare("INSERT INTO activity_logs (actor_user_id, action, details, target_user_id, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$actor_user_id, $action, $details, $target_user_id, $ip, $agent]);
    } catch (Exception $e) {
        // suppress
    }
}

function isLoggedIn()
{
    return isset($_SESSION['user_id']);
}

function isSuperAdmin()
{
    return isset($_SESSION['role']) && $_SESSION['role'] === 'super_admin';
}

function isAdmin()
{
    return isset($_SESSION['role']) && ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'super_admin');
}

function getUserDepartment()
{
    return isset($_SESSION['department_id']) ? $_SESSION['department_id'] : null;
}

function requireLogin()
{
    preventSensitiveCaching();
    if (!isLoggedIn()) {
        header("Location: login.php");
        exit();
    }
    enforceActiveAccount();
}

function requireAdmin()
{
    requireLogin();
    if (!isAdmin()) {
        header("Location: index.php");
        exit();
    }
}

function requireSuperAdmin()
{
    requireLogin();
    if (!isSuperAdmin()) {
        header("Location: admin.php");
        exit();
    }
}

function enforceActiveAccount()
{
    if (!isLoggedIn()) {
        return;
    }

    global $pdo;
    $stmt = $pdo->prepare("SELECT is_archived FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user || !empty($user['is_archived'])) {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        header("Location: login.php?status=archived");
        exit();
    }
}

function getDepartments()
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM departments ORDER BY name");
    $stmt->execute();
    return $stmt->fetchAll();
}

function getProgramsByDepartment($department_id)
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM programs WHERE department_id = ? ORDER BY name");
    $stmt->execute([$department_id]);
    return $stmt->fetchAll();
}

function getAllPrograms()
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT p.*, d.code AS department_code FROM programs p LEFT JOIN departments d ON p.department_id = d.id ORDER BY d.code, p.name");
    $stmt->execute();
    return $stmt->fetchAll();
}

function getDepartment($id)
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM departments WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch();
}

function getProgram($id)
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM programs WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch();
}

function getProgramNameWithDepartment($program_id)
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT p.name AS program_name, p.code AS program_code, d.name AS department_name FROM programs p LEFT JOIN departments d ON p.department_id = d.id WHERE p.id = ?");
    $stmt->execute([$program_id]);
    return $stmt->fetch();
}

function getLocationsWithRooms()
{
    global $pdo;
    $rows = $pdo->query("SELECT l.id AS location_id, l.name AS location_name, r.id AS room_id, r.name AS room_name
                         FROM locations l
                         LEFT JOIN rooms r ON r.location_id = l.id
                         ORDER BY l.name ASC, r.name ASC")->fetchAll();

    $locations = [];
    foreach ($rows as $row) {
        $locId = (int)$row['location_id'];
        if (!isset($locations[$locId])) {
            $locations[$locId] = [
                'id' => $locId,
                'name' => $row['location_name'],
                'rooms' => []
            ];
        }
        if (!empty($row['room_id'])) {
            $locations[$locId]['rooms'][] = [
                'id' => (int)$row['room_id'],
                'name' => $row['room_name']
            ];
        }
    }

    return array_values($locations);
}

function normalizeDateInput($value)
{
    if ($value === null || $value === '') {
        return null;
    }

    $date = DateTime::createFromFormat('Y-m-d', $value);
    return ($date && $date->format('Y-m-d') === $value) ? $date->format('Y-m-d') : null;
}

function normalizeTimeInput($value)
{
    if ($value === null || $value === '') {
        return null;
    }

    $value = trim($value);
    $time = DateTime::createFromFormat('H:i', $value);
    if ($time) {
        return $time->format('H:i');
    }

    $timeWithSeconds = DateTime::createFromFormat('H:i:s', $value);
    return $timeWithSeconds ? $timeWithSeconds->format('H:i') : null;
}

function getCurrentUser()
{
    global $pdo;
    if (isLoggedIn()) {
        $stmt = $pdo->prepare("SELECT u.*, d.code as department_code FROM users u LEFT JOIN departments d ON u.department_id = d.id WHERE u.id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        return $stmt->fetch();
    }
    return null;
}

function getTotalAnnouncements()
{
    global $pdo;
    return $pdo->query("SELECT COUNT(*) FROM announcements WHERE is_published = TRUE AND is_approved = 1")->fetchColumn();
}

function getTotalDepartments()
{
    global $pdo;
    return $pdo->query("SELECT COUNT(*) FROM departments")->fetchColumn();
}

function getUpcomingEventsCount()
{
    global $pdo;
    return $pdo->query("SELECT COUNT(*) FROM announcements WHERE is_published = TRUE AND is_approved = 1 AND event_date >= CURDATE()")->fetchColumn();
}

function getRecentAnnouncements($limit = 6)
{
    global $pdo;
    $stmt = $pdo->prepare("
        SELECT a.*, u.full_name as author_name, d.code as department_code 
        FROM announcements a 
        JOIN users u ON a.author_id = u.id 
        LEFT JOIN departments d ON a.department_id = d.id
            WHERE a.is_published = TRUE AND a.is_approved = 1 
        ORDER BY a.created_at DESC 
        LIMIT :limit
    ");
    $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}
