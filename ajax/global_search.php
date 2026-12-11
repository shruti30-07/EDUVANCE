<?php
/**
 * EDUVANCE – AJAX Endpoint: Role-Scoped Global Quick Search
 */

declare(strict_types=1);
define('IS_AJAX_REQUEST', true);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_auth();
$pdo = get_db();
$session = get_current_session($pdo);
$sessionId = (int) $session['id'];
$q = trim((string) ($_GET['q'] ?? ''));

if (mb_strlen($q) < 2) {
    json_response(['success' => true, 'items' => []]);
}

$like = '%' . $q . '%';
$items = [];
$role = $user['role'];

// Students search (Admin sees all; Teacher sees assigned sections)
if ($role === 'admin') {
    $st = $pdo->prepare(
        "SELECT student_id, full_name, admission_no, class_name, section_name
         FROM v_student_profiles
         WHERE full_name LIKE ? OR admission_no LIKE ?
         ORDER BY full_name LIMIT 5"
    );
    $st->execute([$like, $like]);
    foreach ($st->fetchAll() as $r) {
        $items[] = [
            'type'     => 'Student',
            'title'    => $r['full_name'],
            'subtitle' => $r['admission_no'] . ' • ' . ($r['class_name'] ?? 'Unassigned') . ' ' . ($r['section_name'] ?? ''),
            'url'      => 'index.php?page=students&highlight=' . (int) $r['student_id'],
        ];
    }
} elseif ($role === 'teacher') {
    $teacherId = (int) ($user['meta']['teacher_id'] ?? 0);
    $st = $pdo->prepare(
        "SELECT DISTINCT vp.student_id, vp.full_name, vp.admission_no, vp.class_name, vp.section_name
         FROM v_student_profiles vp
         JOIN teacher_subjects ts ON ts.section_id = vp.section_id AND ts.session_id = vp.session_id
         WHERE ts.teacher_id = ? AND vp.session_id = ? AND (vp.full_name LIKE ? OR vp.admission_no LIKE ?)
         LIMIT 5"
    );
    $st->execute([$teacherId, $sessionId, $like, $like]);
    foreach ($st->fetchAll() as $r) {
        $items[] = [
            'type'     => 'Student',
            'title'    => $r['full_name'],
            'subtitle' => $r['admission_no'] . ' • ' . $r['class_name'] . ' ' . $r['section_name'],
            'url'      => 'index.php?page=students&highlight=' . (int) $r['student_id'],
        ];
    }
}

// Teachers search (Admin only)
if ($role === 'admin') {
    $st = $pdo->prepare(
        "SELECT t.id, u.full_name, t.employee_code, t.specialization
         FROM teachers t JOIN users u ON u.id = t.user_id
         WHERE u.full_name LIKE ? OR t.employee_code LIKE ? OR t.specialization LIKE ?
         LIMIT 4"
    );
    $st->execute([$like, $like, $like]);
    foreach ($st->fetchAll() as $r) {
        $items[] = [
            'type'     => 'Teacher',
            'title'    => $r['full_name'],
            'subtitle' => $r['employee_code'] . ' • ' . ($r['specialization'] ?? ''),
            'url'      => 'index.php?page=teachers',
        ];
    }
}

// Subjects search
$st = $pdo->prepare("SELECT subject_code, subject_name, department FROM subjects WHERE subject_name LIKE ? OR subject_code LIKE ? LIMIT 3");
$st->execute([$like, $like]);
foreach ($st->fetchAll() as $r) {
    $items[] = [
        'type'     => 'Subject',
        'title'    => $r['subject_name'],
        'subtitle' => $r['subject_code'] . ' • ' . $r['department'],
        'url'      => ($role === 'admin' ? 'index.php?page=classes' : 'index.php?page=timetable'),
    ];
}

// Announcements search
$st = $pdo->prepare("SELECT title, priority, created_at FROM announcements WHERE title LIKE ? OR content LIKE ? ORDER BY created_at DESC LIMIT 3");
$st->execute([$like, $like]);
foreach ($st->fetchAll() as $r) {
    $items[] = [
        'type'     => 'Notice',
        'title'    => $r['title'],
        'subtitle' => ucfirst($r['priority']) . ' • ' . format_date_human($r['created_at']),
        'url'      => 'index.php?page=announcements',
    ];
}

json_response(['success' => true, 'items' => $items]);
