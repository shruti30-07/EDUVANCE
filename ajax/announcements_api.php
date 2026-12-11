<?php
/**
 * EDUVANCE – AJAX Endpoint: Announcements, Notifications & School Events
 */

declare(strict_types=1);
define('IS_AJAX_REQUEST', true);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_auth();
$pdo = get_db();
$session = get_current_session($pdo);
$sessionId = (int) $session['id'];

require_csrf_or_fail();
$action = $_POST['action'] ?? '';

if ($action === 'mark_all_read') {
    $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?")->execute([(int) $user['id']]);
    json_response(['success' => true]);
}

if ($action === 'publish_announcement') {
    require_auth(['admin', 'teacher']);
    $title    = trim((string) ($_POST['title'] ?? ''));
    $content  = trim((string) ($_POST['content'] ?? ''));
    $audience = trim((string) ($_POST['audience'] ?? 'all'));
    $classId  = !empty($_POST['target_class_id']) ? (int) $_POST['target_class_id'] : null;
    $priority = trim((string) ($_POST['priority'] ?? 'normal'));
    $expires  = trim((string) ($_POST['expires_at'] ?? ''));

    if ($title === '' || $content === '') {
        json_response(['success' => false, 'message' => 'Title and message content are required.'], 422);
    }

    // Teachers can only publish class-targeted announcements
    if ($user['role'] === 'teacher') {
        $audience = 'class';
        if ($classId === null || $classId <= 0) {
            json_response(['success' => false, 'message' => 'Please select a target class for your announcement.'], 422);
        }
    }

    try {
        $pdo->beginTransaction();

        $pdo->prepare(
            "INSERT INTO announcements (title, content, audience, target_class_id, priority, created_by, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        )->execute([$title, $content, $audience, $classId, $priority, (int) $user['id'], $expires !== '' ? $expires : null]);

        // Fan-out notifications to relevant active users
        $targetUserIds = [];
        if ($audience === 'all') {
            $targetUserIds = $pdo->query("SELECT id FROM users WHERE status = 'active' AND id <> " . (int) $user['id'])->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($audience === 'teachers') {
            $targetUserIds = $pdo->query("SELECT id FROM users WHERE role = 'teacher' AND status = 'active'")->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($audience === 'students') {
            $targetUserIds = $pdo->query("SELECT id FROM users WHERE role = 'student' AND status = 'active'")->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($audience === 'parents') {
            $targetUserIds = $pdo->query("SELECT id FROM users WHERE role = 'parent' AND status = 'active'")->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($audience === 'class' && $classId > 0) {
            $st = $pdo->prepare(
                "SELECT DISTINCT s.user_id FROM enrollments e JOIN students s ON s.id = e.student_id
                 WHERE e.class_id = ? AND e.session_id = ? AND e.status = 'active'"
            );
            $st->execute([$classId, $sessionId]);
            $targetUserIds = $st->fetchAll(PDO::FETCH_COLUMN);
        }

        $nIns = $pdo->prepare("INSERT INTO notifications (user_id, title, message, notif_type, link_url) VALUES (?, ?, ?, 'announcement', 'index.php?page=announcements')");
        foreach ($targetUserIds as $uid) {
            $nIns->execute([(int) $uid, mb_substr($title, 0, 140), mb_substr($content, 0, 220)]);
        }

        $pdo->commit();
        json_response(['success' => true, 'message' => 'Announcement published and notifications delivered.']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_response(['success' => false, 'message' => $e->getMessage()], 400);
    }
}

if ($action === 'delete_announcement') {
    require_auth(['admin', 'teacher']);
    $id = (int) ($_POST['id'] ?? 0);
    if ($user['role'] === 'admin') {
        $pdo->prepare("DELETE FROM announcements WHERE id = ?")->execute([$id]);
    } else {
        $pdo->prepare("DELETE FROM announcements WHERE id = ? AND created_by = ?")->execute([$id, (int) $user['id']]);
    }
    json_response(['success' => true, 'message' => 'Announcement deleted.']);
}

if ($action === 'create_event') {
    require_auth(['admin', 'teacher']);
    $title = trim((string) ($_POST['title'] ?? ''));
    $type  = trim((string) ($_POST['event_type'] ?? 'event'));
    $date  = trim((string) ($_POST['event_date'] ?? ''));
    $end   = trim((string) ($_POST['end_date'] ?? ''));
    $desc  = trim((string) ($_POST['description'] ?? ''));

    if ($title === '' || $date === '') {
        json_response(['success' => false, 'message' => 'Event title and date are required.'], 422);
    }

    $pdo->prepare(
        "INSERT INTO school_events (session_id, title, event_type, event_date, end_date, description, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    )->execute([$sessionId, $title, $type, $date, $end !== '' ? $end : null, $desc ?: null, (int) $user['id']]);

    json_response(['success' => true, 'message' => "Event '{$title}' added to calendar."]);
}

if ($action === 'delete_event') {
    require_auth(['admin']);
    $id = (int) ($_POST['id'] ?? 0);
    $pdo->prepare("DELETE FROM school_events WHERE id = ?")->execute([$id]);
    json_response(['success' => true, 'message' => 'Calendar event removed.']);
}

json_response(['success' => false, 'message' => 'Unknown action.'], 400);
