<?php
/**
 * EDUVANCE – AJAX Endpoint: Classes, Sections, Subjects & Academic Sessions
 */

declare(strict_types=1);
define('IS_AJAX_REQUEST', true);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_auth(['admin']);
$pdo = get_db();
require_csrf_or_fail();

$action = $_POST['action'] ?? '';

try {
    if ($action === 'create_class') {
        $name = trim((string) ($_POST['class_name'] ?? ''));
        $level = (int) ($_POST['numeric_level'] ?? 0);
        $desc = trim((string) ($_POST['description'] ?? ''));
        if ($name === '' || $level <= 0) {
            json_response(['success' => false, 'message' => 'Class name and positive grade level are required.'], 422);
        }
        $pdo->prepare("INSERT INTO classes (class_name, numeric_level, description) VALUES (?, ?, ?)")
            ->execute([$name, $level, $desc ?: null]);
        json_response(['success' => true, 'message' => "Class '{$name}' created."]);
    }

    if ($action === 'delete_class') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM classes WHERE id = ?")->execute([$id]);
        json_response(['success' => true, 'message' => 'Class deleted.']);
    }

    if ($action === 'create_section') {
        $classId = (int) ($_POST['class_id'] ?? 0);
        $secName = strtoupper(trim((string) ($_POST['section_name'] ?? '')));
        $room    = trim((string) ($_POST['room_number'] ?? ''));
        $cap     = max(1, (int) ($_POST['capacity'] ?? 40));
        if ($classId <= 0 || $secName === '') {
            json_response(['success' => false, 'message' => 'Class and section name are required.'], 422);
        }
        $pdo->prepare("INSERT INTO sections (class_id, section_name, room_number, capacity) VALUES (?, ?, ?, ?)")
            ->execute([$classId, $secName, $room ?: null, $cap]);
        json_response(['success' => true, 'message' => "Section {$secName} added."]);
    }

    if ($action === 'delete_section') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM sections WHERE id = ?")->execute([$id]);
        json_response(['success' => true, 'message' => 'Section removed.']);
    }

    if ($action === 'create_subject') {
        $code = strtoupper(trim((string) ($_POST['subject_code'] ?? '')));
        $name = trim((string) ($_POST['subject_name'] ?? ''));
        $dept = trim((string) ($_POST['department'] ?? 'General'));
        $elective = !empty($_POST['is_elective']) ? 1 : 0;
        if ($code === '' || $name === '') {
            json_response(['success' => false, 'message' => 'Subject code and name are required.'], 422);
        }
        $pdo->prepare("INSERT INTO subjects (subject_code, subject_name, department, is_elective) VALUES (?, ?, ?, ?)")
            ->execute([$code, $name, $dept, $elective]);
        json_response(['success' => true, 'message' => "Subject {$name} ({$code}) created."]);
    }

    if ($action === 'delete_subject') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM subjects WHERE id = ?")->execute([$id]);
        json_response(['success' => true, 'message' => 'Subject deleted.']);
    }

    if ($action === 'map_class_subject') {
        $classId   = (int) ($_POST['class_id'] ?? 0);
        $subjectId = (int) ($_POST['subject_id'] ?? 0);
        $maxMarks  = (float) ($_POST['max_marks'] ?? 100);
        $passMarks = (float) ($_POST['pass_marks'] ?? 35);
        if ($classId <= 0 || $subjectId <= 0 || $maxMarks <= 0 || $passMarks > $maxMarks) {
            json_response(['success' => false, 'message' => 'Invalid class, subject, or mark bounds.'], 422);
        }
        $pdo->prepare(
            "INSERT INTO class_subjects (class_id, subject_id, max_marks, pass_marks) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE max_marks = VALUES(max_marks), pass_marks = VALUES(pass_marks)"
        )->execute([$classId, $subjectId, $maxMarks, $passMarks]);
        json_response(['success' => true, 'message' => 'Subject linked to class curriculum.']);
    }

    if ($action === 'unmap_class_subject') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM class_subjects WHERE id = ?")->execute([$id]);
        json_response(['success' => true, 'message' => 'Subject unlinked from class.']);
    }

    if ($action === 'create_session') {
        $name = trim((string) ($_POST['session_name'] ?? ''));
        $start = trim((string) ($_POST['start_date'] ?? ''));
        $end = trim((string) ($_POST['end_date'] ?? ''));
        $isCur = !empty($_POST['is_current']) ? 1 : 0;
        if ($name === '' || $start === '' || $end === '' || $end <= $start) {
            json_response(['success' => false, 'message' => 'Valid session name and date range required.'], 422);
        }
        $pdo->beginTransaction();
        if ($isCur === 1) {
            $pdo->exec("UPDATE academic_sessions SET is_current = 0");
        }
        $pdo->prepare("INSERT INTO academic_sessions (session_name, start_date, end_date, is_current) VALUES (?, ?, ?, ?)")
            ->execute([$name, $start, $end, $isCur]);
        $pdo->commit();
        json_response(['success' => true, 'message' => "Academic session {$name} created."]);
    }

    if ($action === 'set_current_session') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->beginTransaction();
        $pdo->exec("UPDATE academic_sessions SET is_current = 0");
        $pdo->prepare("UPDATE academic_sessions SET is_current = 1 WHERE id = ?")->execute([$id]);
        $pdo->commit();
        json_response(['success' => true, 'message' => 'Active academic session switched.']);
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $msg = str_contains($e->getMessage(), 'Duplicate entry') ? 'Duplicate entry violates uniqueness constraint.' :
           (str_contains($e->getMessage(), 'foreign key constraint') ? 'Cannot delete record because dependent enrollments or records exist.' : $e->getMessage());
    json_response(['success' => false, 'message' => $msg], 400);
}

json_response(['success' => false, 'message' => 'Unknown action.'], 400);
