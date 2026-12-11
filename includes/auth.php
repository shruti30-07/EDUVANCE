<?php
/**
 * EDUVANCE – Authentication, Session Security, CSRF & Role-Based Access Control
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/db.php';

/**
 * Initialize secure PHP session.
 */
function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443);

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $isHttps,
    ]);

    session_name('EDUVANCE_SESSID');
    session_start();
}

/**
 * Generate or retrieve per-session CSRF token.
 */
function csrf_token(): string
{
    start_secure_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Verify CSRF token from POST or HTTP header (X-CSRF-Token).
 */
function verify_csrf_token(?string $token = null): bool
{
    start_secure_session();
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if ($token === null) {
        $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    }
    return $sessionToken !== '' && is_string($token) && hash_equals($sessionToken, $token);
}

function require_csrf_or_fail(): void
{
    if (!verify_csrf_token()) {
        if (defined('IS_AJAX_REQUEST') && IS_AJAX_REQUEST) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Invalid or expired security token (CSRF). Please refresh the page.']);
            exit;
        }
        http_response_code(403);
        die('Invalid CSRF security token. Please go back, refresh, and try again.');
    }
}

/**
 * Return current authenticated user row or null.
 */
function current_user(): ?array
{
    start_secure_session();
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function current_role(): ?string
{
    return $_SESSION['user']['role'] ?? null;
}

function current_user_id(): int
{
    return (int) ($_SESSION['user']['id'] ?? 0);
}

/**
 * Authenticate user by email and password.
 */
function attempt_login(string $email, string $password): array
{
    $email = trim(strtolower($email));
    if ($email === '' || $password === '') {
        return ['success' => false, 'message' => 'Please enter both email and password.'];
    }

    $pdo = get_db();
    $stmt = $pdo->prepare(
        'SELECT id, full_name, email, password_hash, role, phone, avatar_path, status
         FROM users WHERE LOWER(email) = ? LIMIT 1'
    );
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        return ['success' => false, 'message' => 'Invalid email address or password.'];
    }

    if ($user['status'] !== 'active') {
        return ['success' => false, 'message' => 'Your account is currently inactive. Contact the school administrator.'];
    }

    // Rehash if needed
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$newHash, $user['id']]);
    }

    $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);

    start_secure_session();
    session_regenerate_id(true);

    // Load role-specific entity IDs
    $roleMeta = load_role_metadata($pdo, (int) $user['id'], $user['role']);

    $_SESSION['user'] = [
        'id'          => (int) $user['id'],
        'full_name'   => $user['full_name'],
        'email'       => $user['email'],
        'role'        => $user['role'],
        'phone'       => $user['phone'],
        'avatar_path' => $user['avatar_path'],
        'meta'        => $roleMeta,
    ];
    // Refresh CSRF token on login
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    return ['success' => true, 'user' => $_SESSION['user']];
}

/**
 * Load teacher_id, student_id, or parent_id metadata into session.
 */
function load_role_metadata(PDO $pdo, int $userId, string $role): array
{
    if ($role === 'teacher') {
        $st = $pdo->prepare('SELECT id AS teacher_id, employee_code, specialization FROM teachers WHERE user_id = ? LIMIT 1');
        $st->execute([$userId]);
        return $st->fetch() ?: [];
    }
    if ($role === 'student') {
        $st = $pdo->prepare(
            'SELECT s.id AS student_id, s.admission_no, e.id AS enrollment_id, e.class_id, e.section_id, e.session_id
             FROM students s
             LEFT JOIN enrollments e ON e.student_id = s.id AND e.status = "active"
             WHERE s.user_id = ? ORDER BY e.id DESC LIMIT 1'
        );
        $st->execute([$userId]);
        return $st->fetch() ?: [];
    }
    if ($role === 'parent') {
        $st = $pdo->prepare('SELECT id AS parent_id, occupation FROM parents WHERE user_id = ? LIMIT 1');
        $st->execute([$userId]);
        return $st->fetch() ?: [];
    }
    return [];
}

function logout_user(): void
{
    start_secure_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'] ?? '',
            $params['secure'] ?? false,
            $params['httponly'] ?? true
        );
    }
    session_destroy();
}

/**
 * Require logged in user; optionally restrict to allowed roles.
 */
function require_auth(?array $allowedRoles = null): array
{
    start_secure_session();
    $user = current_user();
    if (!$user) {
        if (defined('IS_AJAX_REQUEST') && IS_AJAX_REQUEST) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Session expired. Please sign in again.']);
            exit;
        }
        header('Location: ' . asset_url('login.php'));
        exit;
    }

    if ($allowedRoles !== null && !in_array($user['role'], $allowedRoles, true)) {
        if (defined('IS_AJAX_REQUEST') && IS_AJAX_REQUEST) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Unauthorized: insufficient role permissions.']);
            exit;
        }
        http_response_code(403);
        include ROOT_PATH . '/modules/shared/unauthorized.php';
        exit;
    }

    return $user;
}

/**
 * Scope Helpers: verify teacher / parent / student ownership of a record.
 */
function teacher_assigned_section_ids(PDO $pdo, int $teacherId, int $sessionId): array
{
    $stmt = $pdo->prepare('SELECT DISTINCT section_id FROM teacher_subjects WHERE teacher_id = ? AND session_id = ?');
    $stmt->execute([$teacherId, $sessionId]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function teacher_can_access_section(PDO $pdo, int $teacherId, int $sectionId, int $sessionId): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM teacher_subjects WHERE teacher_id = ? AND section_id = ? AND session_id = ? LIMIT 1');
    $stmt->execute([$teacherId, $sectionId, $sessionId]);
    return (bool) $stmt->fetchColumn();
}

function parent_child_student_ids(PDO $pdo, int $parentId): array
{
    $stmt = $pdo->prepare('SELECT student_id FROM student_parent WHERE parent_id = ? ORDER BY is_primary DESC, id ASC');
    $stmt->execute([$parentId]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function user_can_access_student(PDO $pdo, array $user, int $studentId, int $sessionId): bool
{
    if ($user['role'] === 'admin') {
        return true;
    }
    if ($user['role'] === 'student') {
        return (int) ($user['meta']['student_id'] ?? 0) === $studentId;
    }
    if ($user['role'] === 'parent') {
        $parentId = (int) ($user['meta']['parent_id'] ?? 0);
        return in_array($studentId, parent_child_student_ids($pdo, $parentId), true);
    }
    if ($user['role'] === 'teacher') {
        $teacherId = (int) ($user['meta']['teacher_id'] ?? 0);
        $stmt = $pdo->prepare(
            'SELECT 1 FROM enrollments e
             JOIN teacher_subjects ts ON ts.section_id = e.section_id AND ts.session_id = e.session_id
             WHERE e.student_id = ? AND e.session_id = ? AND ts.teacher_id = ? LIMIT 1'
        );
        $stmt->execute([$studentId, $sessionId, $teacherId]);
        return (bool) $stmt->fetchColumn();
    }
    return false;
}
