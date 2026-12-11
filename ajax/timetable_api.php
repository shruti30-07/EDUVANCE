<?php
/**
 * EDUVANCE – AJAX Endpoint: Conflict-Free Timetable Scheduler & Viewer
 */

declare(strict_types=1);
define('IS_AJAX_REQUEST', true);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_auth(['admin', 'teacher', 'student', 'parent']);
$pdo = get_db();
$session = get_current_session($pdo);
$sessionId = (int) $session['id'];

$action = $_REQUEST['action'] ?? 'get';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $sectionId = (int) ($_GET['section_id'] ?? 0);
    $teacherId = (int) ($_GET['teacher_id'] ?? 0);
    $studentId = (int) ($_GET['student_id'] ?? 0);

    $where = ['tt.session_id = ?'];
    $params = [$sessionId];

    if ($user['role'] === 'student') {
        $secId = (int) ($user['meta']['section_id'] ?? 0);
        $where[] = 'tt.section_id = ?';
        $params[] = $secId;
    } elseif ($user['role'] === 'parent') {
        $childIds = parent_child_student_ids($pdo, (int) ($user['meta']['parent_id'] ?? 0));
        if (empty($childIds)) {
            json_response(['success' => true, 'slots' => []]);
        }
        $targetStudentId = ($studentId > 0 && in_array($studentId, $childIds, true)) ? $studentId : $childIds[0];
        $enr = $pdo->prepare("SELECT section_id FROM enrollments WHERE student_id = ? AND session_id = ? AND status = 'active' LIMIT 1");
        $enr->execute([$targetStudentId, $sessionId]);
        $secId = (int) $enr->fetchColumn();
        $where[] = 'tt.section_id = ?';
        $params[] = $secId;
    } elseif ($user['role'] === 'teacher' && $sectionId <= 0) {
        $where[] = 'tt.teacher_id = ?';
        $params[] = (int) ($user['meta']['teacher_id'] ?? 0);
    } else {
        if ($sectionId > 0) {
            $where[] = 'tt.section_id = ?';
            $params[] = $sectionId;
        }
        if ($teacherId > 0) {
            $where[] = 'tt.teacher_id = ?';
            $params[] = $teacherId;
        }
    }

    $sql = "SELECT tt.*, c.class_name, sec.section_name, sub.subject_code, sub.subject_name, u.full_name AS teacher_name
            FROM timetables tt
            JOIN classes c ON c.id = tt.class_id
            JOIN sections sec ON sec.id = tt.section_id
            JOIN subjects sub ON sub.id = tt.subject_id
            JOIN teachers t ON t.id = tt.teacher_id
            JOIN users u ON u.id = t.user_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY FIELD(tt.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'), tt.period_number ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    json_response(['success' => true, 'slots' => $stmt->fetchAll()]);
}

// POST Mutations (Admin only)
require_auth(['admin']);
require_csrf_or_fail();

if ($action === 'save_slot') {
    $sectionId = (int) ($_POST['section_id'] ?? 0);
    $subjectId = (int) ($_POST['subject_id'] ?? 0);
    $teacherId = (int) ($_POST['teacher_id'] ?? 0);
    $day       = trim((string) ($_POST['day_of_week'] ?? ''));
    $period    = (int) ($_POST['period_number'] ?? 0);
    $startTime = trim((string) ($_POST['start_time'] ?? ''));
    $endTime   = trim((string) ($_POST['end_time'] ?? ''));
    $room      = strtoupper(trim((string) ($_POST['room_number'] ?? '')));

    $validDays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    if ($sectionId <= 0 || $subjectId <= 0 || $teacherId <= 0 || !in_array($day, $validDays, true) || $period < 1 || $period > 8 || $startTime === '' || $endTime <= $startTime || $room === '') {
        json_response(['success' => false, 'message' => 'Please enter valid timetable slot details and time range.'], 422);
    }

    $secStmt = $pdo->prepare("SELECT class_id FROM sections WHERE id = ? LIMIT 1");
    $secStmt->execute([$sectionId]);
    $classId = (int) $secStmt->fetchColumn();
    if ($classId <= 0) {
        json_response(['success' => false, 'message' => 'Invalid section.'], 404);
    }

    // Explicit Conflict Detection
    // 1. Class/Section already occupied in this day & period
    $c1 = $pdo->prepare("SELECT id FROM timetables WHERE session_id = ? AND section_id = ? AND day_of_week = ? AND period_number = ? LIMIT 1");
    $c1->execute([$sessionId, $sectionId, $day, $period]);
    if ($c1->fetchColumn()) {
        json_response(['success' => false, 'message' => "Scheduling conflict: This class section already has a lecture on {$day} Period {$period}."], 409);
    }

    // 2. Teacher already teaching another class in this day & period
    $c2 = $pdo->prepare(
        "SELECT c.class_name, sec.section_name FROM timetables tt
         JOIN classes c ON c.id = tt.class_id JOIN sections sec ON sec.id = tt.section_id
         WHERE tt.session_id = ? AND tt.teacher_id = ? AND tt.day_of_week = ? AND tt.period_number = ? LIMIT 1"
    );
    $c2->execute([$sessionId, $teacherId, $day, $period]);
    if ($row = $c2->fetch()) {
        json_response(['success' => false, 'message' => "Teacher conflict: Selected teacher is already scheduled in {$row['class_name']} {$row['section_name']} during {$day} Period {$period}."], 409);
    }

    // 3. Classroom already occupied in this day & period
    $c3 = $pdo->prepare(
        "SELECT c.class_name, sec.section_name FROM timetables tt
         JOIN classes c ON c.id = tt.class_id JOIN sections sec ON sec.id = tt.section_id
         WHERE tt.session_id = ? AND tt.room_number = ? AND tt.day_of_week = ? AND tt.period_number = ? LIMIT 1"
    );
    $c3->execute([$sessionId, $room, $day, $period]);
    if ($row = $c3->fetch()) {
        json_response(['success' => false, 'message' => "Room conflict: Room {$room} is already booked by {$row['class_name']} {$row['section_name']} on {$day} Period {$period}."], 409);
    }

    $pdo->prepare(
        "INSERT INTO timetables (session_id, class_id, section_id, subject_id, teacher_id, day_of_week, period_number, start_time, end_time, room_number)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    )->execute([$sessionId, $classId, $sectionId, $subjectId, $teacherId, $day, $period, $startTime, $endTime, $room]);

    json_response(['success' => true, 'message' => "Scheduled {$day} Period {$period} in Room {$room}."]);
}

if ($action === 'delete_slot') {
    $id = (int) ($_POST['id'] ?? 0);
    $pdo->prepare("DELETE FROM timetables WHERE id = ?")->execute([$id]);
    json_response(['success' => true, 'message' => 'Timetable slot removed.']);
}

json_response(['success' => false, 'message' => 'Unknown action.'], 400);
