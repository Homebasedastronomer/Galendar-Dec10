<?php
// admin_details.php - Super Admin view for a specific admin
require_once 'config.php';
requireSuperAdmin();

$user_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$message = '';
$error = '';

function getOriginalSuperAdminId(PDO $pdo)
{
    static $cachedId = null;
    if ($cachedId !== null) {
        return $cachedId;
    }
    $stmt = $pdo->query("SELECT id FROM users WHERE role = 'super_admin' ORDER BY id ASC LIMIT 1");
    $cachedId = (int)($stmt->fetchColumn() ?: 0);
    return $cachedId ?: null;
}

function fetchUserWithDept($id)
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT u.*, d.code AS department_code, d.name AS department_name FROM users u LEFT JOIN departments d ON u.department_id = d.id WHERE u.id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch();
}

if ($user_id <= 0) {
    header('Location: super_admin.php');
    exit();
}

$targetUser = fetchUserWithDept($user_id);
if (!$targetUser) {
    header('Location: super_admin.php?status=user_not_found');
    exit();
}

$originalSuperAdminId = getOriginalSuperAdminId($pdo);
$currentIsOriginalSuperAdmin = ((int)($_SESSION['user_id'] ?? 0) === (int)$originalSuperAdminId);
$targetIsOriginalSuperAdmin = ($targetUser['id'] ?? 0) === (int)$originalSuperAdminId;

$isSelf = ($user_id === (int)$_SESSION['user_id']);
$isSuperTarget = ($targetUser['role'] === 'super_admin');

// Archive user
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['archive_user'])) {
    if ($isSelf) {
        $error = "You cannot archive your own account.";
    } elseif ($targetIsOriginalSuperAdmin && !$currentIsOriginalSuperAdmin) {
        $error = "You cannot archive the original super admin.";
    } elseif ($isSuperTarget && !$currentIsOriginalSuperAdmin) {
        $error = "Only the original super admin can archive another super admin.";
    } else {
        try {
            $stmt = $pdo->prepare("UPDATE users SET is_archived = 1, archived_at = NOW() WHERE id = ?");
            $stmt->execute([$user_id]);
            if (function_exists('logActivity')) {
                logActivity('user_archive', json_encode(['archived_user_id' => $user_id]), $user_id);
            }
            $message = "User archived. They can no longer sign in.";
            $targetUser = fetchUserWithDept($user_id);
        } catch (Exception $e) {
            $error = "We couldn't archive that user right now.";
            error_log('Archive user failed: ' . $e->getMessage());
        }
    }
}

// Unarchive user
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['unarchive_user'])) {
    if ($targetIsOriginalSuperAdmin && !$currentIsOriginalSuperAdmin) {
        $error = "You cannot unarchive the original super admin.";
    } elseif ($isSuperTarget && !$currentIsOriginalSuperAdmin && !$isSelf) {
        $error = "Only the original super admin can unarchive another super admin.";
    } else {
        try {
            $stmt = $pdo->prepare("UPDATE users SET is_archived = 0, archived_at = NULL WHERE id = ?");
            $stmt->execute([$user_id]);
            if (function_exists('logActivity')) {
                logActivity('user_unarchive', json_encode(['unarchived_user_id' => $user_id]), $user_id);
            }
            $message = "User access restored.";
            $targetUser = fetchUserWithDept($user_id);
        } catch (Exception $e) {
            $error = "We couldn't restore that user right now.";
            error_log('Unarchive user failed: ' . $e->getMessage());
        }
    }
}

// Change password
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $new_password = trim($_POST['new_password'] ?? '');
    $confirm_password = trim($_POST['confirm_password'] ?? '');

    if ($targetIsOriginalSuperAdmin && !$currentIsOriginalSuperAdmin) {
        $error = "You cannot change the original super admin's password.";
    } elseif ($isSuperTarget && !$currentIsOriginalSuperAdmin && !$isSelf) {
        $error = "Only the original super admin can change another super admin's password.";
    } elseif (strlen($new_password) < 8) {
        $error = "Password must be at least 8 characters.";
    } elseif ($new_password !== $confirm_password) {
        $error = "Passwords do not match.";
    } else {
        try {
            $hashed = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET password = ?, require_password_change = 1 WHERE id = ?");
            $stmt->execute([$hashed, $user_id]);
            if (function_exists('logActivity')) {
                logActivity('user_password_reset', json_encode(['user_id' => $user_id]), $user_id);
            }
            $message = "Password updated. The user will be asked to set a new one at next login.";
        } catch (Exception $e) {
            $error = "We couldn't change that password right now.";
            error_log('Password reset failed: ' . $e->getMessage());
        }
    }
}

// Refresh user state after potential changes
$targetUser = fetchUserWithDept($user_id);
$isArchived = !empty($targetUser['is_archived']);

// Fetch logs for this user
$logs_stmt = $pdo->prepare("SELECT l.*, u.username, u.full_name FROM activity_logs l LEFT JOIN users u ON l.actor_user_id = u.id WHERE l.actor_user_id = ? ORDER BY l.created_at DESC LIMIT 50");
$logs_stmt->execute([$user_id]);
$user_logs = $logs_stmt->fetchAll();

$badgeColor = 'bg-green-100 text-green-800';
if ($isArchived) {
    $badgeColor = 'bg-gray-200 text-gray-700';
} elseif (($targetUser['role'] ?? '') === 'super_admin') {
    $badgeColor = 'bg-red-100 text-red-800';
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Details - UMTC Announcement System</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/feather-icons/dist/feather.min.js" defer></script>
    <link rel="stylesheet" href="includes/design-system.css">
    <script src="includes/app-init.js" defer></script>
    <style>
        .gradient-bg {
            background: linear-gradient(135deg, #7c2020ff 0%, #832222ff 100%);
        }

        .card-hover {
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .card-hover:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.08);
        }
    </style>
</head>

<body class="bg-gray-50">
    <main class="max-w-7xl mx-auto p-4 sm:p-6 lg:p-8 space-y-6">
        <?php if (!empty($message)): ?>
            <div class="px-4 py-3 rounded-md bg-green-100 text-green-800 shadow-sm" data-aos="fade-down"><?php echo $message; ?></div>
        <?php endif; ?>
        <?php if (!empty($error)): ?>
            <div class="px-4 py-3 rounded-md bg-red-100 text-red-800 shadow-sm" data-aos="fade-down"><?php echo $error; ?></div>
        <?php endif; ?>

        <div class="bg-white shadow rounded-lg p-6 card-hover" data-aos="fade-up">
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <div class="flex items-center gap-4">
                    <div class="h-16 w-16 rounded-full overflow-hidden border-2 border-red-100">
                        <img src="<?php echo htmlspecialchars($targetUser['profile_picture'] ?: ('https://ui-avatars.com/api/?background=832222&color=fff&name=' . urlencode($targetUser['full_name'] ?: $targetUser['username']))); ?>" alt="Avatar" class="h-full w-full object-cover">
                    </div>
                    <div>
                        <div class="text-lg font-semibold text-gray-900 flex items-center gap-2">
                            <?php echo htmlspecialchars($targetUser['full_name'] ?: $targetUser['username']); ?>
                            <span class="px-2 py-0.5 rounded-full text-xs font-medium <?php echo $badgeColor; ?>">
                                <?php echo ucfirst(str_replace('_', ' ', $targetUser['role'])); ?>
                            </span>
                            <?php if ($isArchived): ?>
                                <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-200 text-gray-700">Archived</span>
                            <?php endif; ?>
                        </div>
                        <div class="text-sm text-gray-600">
                            <?php echo htmlspecialchars($targetUser['email']); ?>
                        </div>
                        <div class="text-sm text-gray-500">
                            Department: <?php echo htmlspecialchars($targetUser['department_code'] ?: 'N/A'); ?>
                        </div>
                    </div>
                </div>
                <div class="flex flex-wrap gap-3">
                    <?php $canManageArchive = !$isSelf && ($currentIsOriginalSuperAdmin || !$isSuperTarget); ?>
                    <?php if ($canManageArchive): ?>
                        <?php if ($isArchived): ?>
                            <form method="POST" onsubmit="return confirm('Unarchive this user?');">
                                <button type="submit" name="unarchive_user" class="inline-flex items-center gap-2 px-4 py-2 rounded-md bg-green-600 text-white hover:bg-green-700 transition">
                                    <i data-feather="rotate-ccw" class="w-4 h-4"></i>
                                    Unarchive
                                </button>
                            </form>
                        <?php else: ?>
                            <form method="POST" onsubmit="return confirm('Archive this user? They will be unable to sign in.');">
                                <button type="submit" name="archive_user" class="inline-flex items-center gap-2 px-4 py-2 rounded-md bg-yellow-500 text-white hover:bg-yellow-600 transition">
                                    <i data-feather="archive" class="w-4 h-4"></i>
                                    Archive
                                </button>
                            </form>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="text-xs text-gray-500">Archive controls disabled for this account.</span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mt-6 text-sm text-gray-700">
                <div class="p-3 rounded-md bg-gray-50">
                    <div class="text-xs text-gray-500">Username</div>
                    <div class="font-semibold text-gray-900"><?php echo htmlspecialchars($targetUser['username']); ?></div>
                </div>
                <div class="p-3 rounded-md bg-gray-50">
                    <div class="text-xs text-gray-500">Last Login</div>
                    <div class="font-semibold text-gray-900"><?php echo $targetUser['last_login_at'] ? date('M j, Y g:i A', strtotime($targetUser['last_login_at'])) : 'Never'; ?></div>
                </div>
                <div class="p-3 rounded-md bg-gray-50">
                    <div class="text-xs text-gray-500">Account Created</div>
                    <div class="font-semibold text-gray-900"><?php echo date('M j, Y', strtotime($targetUser['created_at'])); ?></div>
                </div>
                <div class="p-3 rounded-md bg-gray-50">
                    <div class="text-xs text-gray-500">Status</div>
                    <div class="font-semibold text-gray-900"><?php echo $isArchived ? 'Archived' : 'Active'; ?></div>
                </div>
            </div>
        </div>

        <div class="bg-white shadow rounded-lg p-6 card-hover" data-aos="fade-up">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-semibold text-gray-900">Change Password</h2>
                <span class="text-xs text-gray-500">Password reset forces update on next login</span>
            </div>
            <form method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm text-gray-600 mb-1">New Password</label>
                    <input type="password" name="new_password" class="w-full border rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-red-500" minlength="8" required <?php echo (($targetIsOriginalSuperAdmin && !$currentIsOriginalSuperAdmin) || ($isSuperTarget && !$currentIsOriginalSuperAdmin && !$isSelf)) ? 'disabled' : ''; ?>>
                </div>
                <div>
                    <label class="block text-sm text-gray-600 mb-1">Confirm Password</label>
                    <input type="password" name="confirm_password" class="w-full border rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-red-500" minlength="8" required <?php echo (($targetIsOriginalSuperAdmin && !$currentIsOriginalSuperAdmin) || ($isSuperTarget && !$currentIsOriginalSuperAdmin && !$isSelf)) ? 'disabled' : ''; ?>>
                </div>
                <div class="md:col-span-2 flex justify-end">
                    <button type="submit" name="change_password" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 transition text-white rounded-md" <?php echo (($targetIsOriginalSuperAdmin && !$currentIsOriginalSuperAdmin) || ($isSuperTarget && !$currentIsOriginalSuperAdmin && !$isSelf)) ? 'disabled' : ''; ?>>Update Password</button>
                </div>
            </form>
        </div>

        <div class="bg-white shadow rounded-lg p-6 card-hover" data-aos="fade-up">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-semibold text-gray-900">Recent Activity (latest 50)</h2>
                <span class="text-xs text-gray-500">User-specific logs</span>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">When</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Action</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Details</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">IP</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if (count($user_logs) === 0): ?>
                            <tr>
                                <td colspan="4" class="px-4 py-6 text-center text-gray-500">No logs found for this user.</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($user_logs as $log): ?>
                            <tr class="hover:bg-gray-50 transition">
                                <td class="px-4 py-2 text-sm text-gray-700"><?php echo date('M j, Y g:i A', strtotime($log['created_at'])); ?></td>
                                <td class="px-4 py-2 text-sm text-gray-700">
                                    <?php
                                    $badge = 'bg-blue-100 text-blue-800';
                                    if (strpos($log['action'], 'delete') !== false) $badge = 'bg-red-100 text-red-800';
                                    if (strpos($log['action'], 'create') !== false) $badge = 'bg-green-100 text-green-800';
                                    if (strpos($log['action'], 'update') !== false) $badge = 'bg-yellow-100 text-yellow-800';
                                    ?>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $badge; ?>"><?php echo htmlspecialchars($log['action']); ?></span>
                                </td>
                                <td class="px-4 py-2 text-sm text-gray-700">
                                    <?php
                                    $details = $log['details'];
                                    if ($details) {
                                        $decoded = json_decode($details, true);
                                        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                                            echo '<div class="space-y-1">';
                                            foreach ($decoded as $key => $value) {
                                                if ($value !== null && $value !== '') {
                                                    $label = ucwords(str_replace('_', ' ', $key));
                                                    echo '<div class="flex"><span class="font-medium text-gray-600 w-28">' . htmlspecialchars($label) . ':</span> <span class="text-gray-800">' . htmlspecialchars((string)$value) . '</span></div>';
                                                }
                                            }
                                            echo '</div>';
                                        } else {
                                            echo '<div class="text-xs bg-gray-50 p-2 rounded">' . htmlspecialchars($details) . '</div>';
                                        }
                                    } else {
                                        echo '<span class="text-gray-400">No details</span>';
                                    }
                                    ?>
                                </td>
                                <td class="px-4 py-2 text-sm text-gray-700"><?php echo htmlspecialchars($log['ip_address']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</body>

</html>