<?php
/**
 * EDUVANCE – Shared Utilities, Output Escaping, Grading, Settings & Notifications
 */

declare(strict_types=1);

/**
 * XSS-safe HTML output helper.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * JSON response helper for AJAX endpoints.
 */
function json_response(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Fetch current active academic session.
 */
function get_current_session(PDO $pdo): array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $stmt = $pdo->query('SELECT * FROM academic_sessions WHERE is_current = 1 ORDER BY id DESC LIMIT 1');
    $row = $stmt->fetch();
    if (!$row) {
        $stmt = $pdo->query('SELECT * FROM academic_sessions ORDER BY id DESC LIMIT 1');
        $row = $stmt->fetch() ?: ['id' => 1, 'session_name' => '2026-2027', 'start_date' => '2026-04-01', 'end_date' => '2027-03-31'];
    }
    $cached = $row;
    return $cached;
}

/**
 * Fetch all system settings as key => value map.
 */
function get_system_settings(PDO $pdo): array
{
    static $settings = null;
    if ($settings !== null) {
        return $settings;
    }
    $rows = $pdo->query('SELECT setting_key, setting_value FROM system_settings')->fetchAll();
    $settings = [];
    foreach ($rows as $r) {
        $settings[$r['setting_key']] = $r['setting_value'];
    }
    return $settings;
}

function get_setting(PDO $pdo, string $key, string $default = ''): string
{
    $all = get_system_settings($pdo);
    return $all[$key] ?? $default;
}

function calculate_grade(float $percentage): array
{
    if ($percentage >= 90) return ['grade' => 'A+', 'remark' => 'Outstanding', 'badge' => 'success'];
    if ($percentage >= 80) return ['grade' => 'A',  'remark' => 'Excellent',   'badge' => 'success'];
    if ($percentage >= 70) return ['grade' => 'B+', 'remark' => 'Very Good',   'badge' => 'primary'];
    if ($percentage >= 60) return ['grade' => 'B',  'remark' => 'Good',        'badge' => 'info'];
    if ($percentage >= 50) return ['grade' => 'C',  'remark' => 'Satisfactory','badge' => 'warning'];
    if ($percentage >= 35) return ['grade' => 'D',  'remark' => 'Needs Effort','badge' => 'warning'];
    return ['grade' => 'F', 'remark' => 'Needs Remedial Support', 'badge' => 'danger'];
}

function format_currency(float $amount, string $symbol = '₹'): string
{
    return $symbol . number_format($amount, 2);
}

function format_date_human(?string $dateStr): string
{
    if (!$dateStr) return '—';
    $ts = strtotime($dateStr);
    return $ts ? date('d M Y', $ts) : $dateStr;
}

/**
 * Unread notifications for current user.
 */
function get_user_notifications(PDO $pdo, int $userId, int $limit = 8): array
{
    $stmt = $pdo->prepare(
        'SELECT id, title, message, notif_type, link_url, is_read, created_at
         FROM notifications WHERE user_id = ? ORDER BY is_read ASC, created_at DESC LIMIT ?'
    );
    $stmt->bindValue(1, $userId, PDO::PARAM_INT);
    $stmt->bindValue(2, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function count_unread_notifications(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

/**
 * Create a notification safely.
 */
function create_notification(PDO $pdo, int $userId, string $title, string $message, string $type = 'general', ?string $linkUrl = null): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO notifications (user_id, title, message, notif_type, link_url) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$userId, mb_substr($title, 0, 140), mb_substr($message, 0, 255), $type, $linkUrl]);
}

/**
 * Secure image upload validator for student photos.
 */
function handle_student_photo_upload(array $file): array
{
    if (empty($file['tmp_name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['success' => true, 'path' => null];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'File upload failed with error code ' . $file['error']];
    }
    if (($file['size'] ?? 0) > MAX_UPLOAD_BYTES) {
        return ['success' => false, 'message' => 'Photo size exceeds the 2 MB limit.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!isset(ALLOWED_IMAGE_MIMES[$mime])) {
        return ['success' => false, 'message' => 'Only JPG, PNG, and WEBP images are allowed.'];
    }

    if (!is_dir(UPLOAD_STUDENTS_DIR)) {
        mkdir(UPLOAD_STUDENTS_DIR, 0755, true);
    }

    $ext = ALLOWED_IMAGE_MIMES[$mime];
    $filename = 'stu_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $dest = UPLOAD_STUDENTS_DIR . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['success' => false, 'message' => 'Unable to save uploaded photo.'];
    }

    return ['success' => true, 'path' => 'uploads/students/' . $filename];
}

/**
 * Generate initials avatar SVG data URI or default avatar path.
 */
function student_avatar_url(?string $photoPath, string $name): string
{
    if ($photoPath && file_exists(ROOT_PATH . '/' . ltrim($photoPath, '/'))) {
        return asset_url($photoPath);
    }
    $parts = preg_split('/\s+/', trim($name));
    $initials = '';
    foreach (array_slice($parts ?: ['E'], 0, 2) as $p) {
        $initials .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="80" height="80" viewBox="0 0 80 80">'
         . '<rect width="80" height="80" rx="40" fill="#1E4ED8"/>'
         . '<text x="50%" y="54%" dominant-baseline="middle" text-anchor="middle" fill="#FFFFFF" '
         . 'font-family="Inter,system-ui,sans-serif" font-size="28" font-weight="600">'
         . htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') . '</text></svg>';
    return 'data:image/svg+xml;utf8,' . rawurlencode($svg);
}

/**
 * Detect working Python executable for analytics engine.
 */
function resolve_python_binary(): ?string
{
    foreach (PYTHON_BIN_CANDIDATES as $cand) {
        if (str_starts_with($cand, '/')) {
            if (is_executable($cand)) {
                return $cand;
            }
        } else {
            $which = @shell_exec((stripos(PHP_OS, 'WIN') === 0 ? 'where ' : 'command -v ') . escapeshellarg($cand) . ' 2>/dev/null');
            if ($which && trim($which) !== '') {
                return trim(explode("\n", trim($which))[0]);
            }
        }
    }
    return null;
}
