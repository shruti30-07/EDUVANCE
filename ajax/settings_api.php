<?php
/**
 * EDUVANCE – AJAX Endpoint: System Settings & Profile Updates
 */

declare(strict_types=1);
define('IS_AJAX_REQUEST', true);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_auth();
$pdo = get_db();
require_csrf_or_fail();

$action = $_POST['action'] ?? '';

if ($action === 'update_settings') {
    require_auth(['admin']);
    $allowedKeys = [
        'school_name', 'school_tagline', 'school_address', 'school_phone',
        'school_email', 'attendance_alert_threshold', 'passing_percentage', 'currency_symbol'
    ];
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        foreach ($allowedKeys as $k) {
            if (isset($_POST[$k])) {
                $val = trim((string) $_POST[$k]);
                if ($k === 'attendance_alert_threshold' || $k === 'passing_percentage') {
                    $num = max(1, min(100, (int) $val));
                    $val = (string) $num;
                }
                $stmt->execute([$k, $val]);
            }
        }
        $pdo->commit();
        json_response(['success' => true, 'message' => 'System settings updated successfully.']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_response(['success' => false, 'message' => $e->getMessage()], 400);
    }
}

if ($action === 'update_profile') {
    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $phone    = trim((string) ($_POST['phone'] ?? ''));
    if ($fullName === '') {
        json_response(['success' => false, 'message' => 'Full name cannot be empty.'], 422);
    }
    $pdo->prepare("UPDATE users SET full_name = ?, phone = ? WHERE id = ?")->execute([$fullName, $phone ?: null, (int) $user['id']]);
    $_SESSION['user']['full_name'] = $fullName;
    $_SESSION['user']['phone'] = $phone;
    json_response(['success' => true, 'message' => 'Profile details updated.']);
}

if ($action === 'change_password') {
    $currentPw = (string) ($_POST['current_password'] ?? '');
    $newPw     = (string) ($_POST['new_password'] ?? '');
    $confirmPw = (string) ($_POST['confirm_password'] ?? '');

    if (strlen($newPw) < 8) {
        json_response(['success' => false, 'message' => 'New password must be at least 8 characters long.'], 422);
    }
    if ($newPw !== $confirmPw) {
        json_response(['success' => false, 'message' => 'New password and confirmation do not match.'], 422);
    }

    $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([(int) $user['id']]);
    $hash = (string) $stmt->fetchColumn();

    if (!password_verify($currentPw, $hash)) {
        json_response(['success' => false, 'message' => 'Current password is incorrect.'], 400);
    }

    $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([password_hash($newPw, PASSWORD_DEFAULT), (int) $user['id']]);
    json_response(['success' => true, 'message' => 'Password changed securely.']);
}

json_response(['success' => false, 'message' => 'Unknown action.'], 400);
