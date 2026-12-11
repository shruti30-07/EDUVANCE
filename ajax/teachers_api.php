<?php
/**
 * EDUVANCE – AJAX Endpoint: Teacher Management & Subject Assignments
 */

declare(strict_types=1);
define('IS_AJAX_REQUEST', true);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_auth(['admin']);
$pdo = get_db();
$session = get_current_session($pdo);
$sessionId = (int) $session['id'];

$action = $_REQUEST['action'] ?? 'list';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($action === 'list') {
        $q = trim((string) ($_GET['q'] ?? ''));
        $sql = "SELECT t.*, u.full_name, u.email, u.phone, u.status,
                  (SELECT COUNT(*) FROM teacher_subjects ts WHERE ts.teacher_id = t.id AND ts.session_id = ?) AS assigned_slots
                FROM teachers t
                JOIN users u ON u.id = t.user_id";
        $params = [$sessionId];
        if ($q !== '') {
            $sql .= " WHERE u.full_name LIKE ? OR t.employee_code LIKE ? OR t.specialization LIKE ?";
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like);
        }
        $sql .= " ORDER BY u.full_name ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $teachers = $stmt->fetchAll();
        foreach ($teachers as &$t) {
            $t['avatar_url'] = student_avatar_url(null, $t['full_name']);
        }
        json_response(['success' => true, 'teachers' => $teachers]);
    }

    if ($action === 'profile') {
        $teacherId = (int) ($_GET['teacher_id'] ?? 0);
        $stmt = $pdo->prepare(
            "SELECT t.*, u.full_name, u.email, u.phone, u.status
             FROM teachers t JOIN users u ON u.id = t.user_id WHERE t.id = ? LIMIT 1"
        );
        $stmt->execute([$teacherId]);
        $teacher = $stmt->fetch();
        if (!$teacher) {
            json_response(['success' => false, 'message' => 'Teacher not found.'], 404);
        }

        $aStmt = $pdo->prepare(
            "SELECT ts.id, c.class_name, sec.section_name, sub.subject_code, sub.subject_name, ts.is_class_teacher
             FROM teacher_subjects ts
             JOIN classes c ON c.id = ts.class_id
             JOIN sections sec ON sec.id = ts.section_id
             JOIN subjects sub ON sub.id = ts.subject_id
             WHERE ts.teacher_id = ? AND ts.session_id = ?
             ORDER BY c.numeric_level, sec.section_name, sub.subject_name"
        );
        $aStmt->execute([$teacherId, $sessionId]);

        $ttStmt = $pdo->prepare(
            "SELECT tt.day_of_week, tt.period_number, tt.start_time, tt.end_time, tt.room_number,
                    c.class_name, sec.section_name, sub.subject_name
             FROM timetables tt
             JOIN classes c ON c.id = tt.class_id
             JOIN sections sec ON sec.id = tt.section_id
             JOIN subjects sub ON sub.id = tt.subject_id
             WHERE tt.teacher_id = ? AND tt.session_id = ?
             ORDER BY FIELD(tt.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'), tt.period_number"
        );
        $ttStmt->execute([$teacherId, $sessionId]);

        json_response([
            'success' => true,
            'teacher' => $teacher,
            'assignments' => $aStmt->fetchAll(),
            'schedule' => $ttStmt->fetchAll(),
        ]);
    }

    json_response(['success' => false, 'message' => 'Unknown action'], 400);
}

require_csrf_or_fail();

if ($action === 'create' || $action === 'update') {
    $teacherId   = (int) ($_POST['teacher_id'] ?? 0);
    $fullName    = trim((string) ($_POST['full_name'] ?? ''));
    $email       = trim(strtolower((string) ($_POST['email'] ?? '')));
    $phone       = trim((string) ($_POST['phone'] ?? ''));
    $empCode     = trim((string) ($_POST['employee_code'] ?? ''));
    $qual        = trim((string) ($_POST['qualification'] ?? ''));
    $spec        = trim((string) ($_POST['specialization'] ?? ''));
    $exp         = max(0, (int) ($_POST['experience_years'] ?? 0));
    $joinDate    = trim((string) ($_POST['joining_date'] ?? date('Y-m-d')));
    $salary      = (float) ($_POST['salary'] ?? 0);
    $gender      = trim((string) ($_POST['gender'] ?? 'Female'));
    $address     = trim((string) ($_POST['address'] ?? ''));
    $password    = (string) ($_POST['password'] ?? '');

    if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $empCode === '' || $qual === '') {
        json_response(['success' => false, 'message' => 'Please complete all required teacher fields.'], 422);
    }

    try {
        $pdo->beginTransaction();

        if ($action === 'create') {
            if (strlen($password) < 6) $password = 'Teacher@123';
            $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, phone, status) VALUES (?, ?, ?, 'teacher', ?, 'active')")
                ->execute([$fullName, $email, password_hash($password, PASSWORD_DEFAULT), $phone ?: null]);
            $uid = (int) $pdo->lastInsertId();

            $pdo->prepare(
                "INSERT INTO teachers (user_id, employee_code, qualification, specialization, experience_years, joining_date, salary, gender, address)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([$uid, $empCode, $qual, $spec ?: null, $exp, $joinDate, $salary > 0 ? $salary : null, $gender, $address ?: null]);

            $pdo->commit();
            json_response(['success' => true, 'message' => "Teacher {$fullName} added successfully."]);
        } else {
            $cur = $pdo->prepare("SELECT user_id FROM teachers WHERE id = ?");
            $cur->execute([$teacherId]);
            $uid = $cur->fetchColumn();
            if (!$uid) throw new RuntimeException('Teacher not found.');

            $pdo->prepare("UPDATE users SET full_name = ?, email = ?, phone = ? WHERE id = ?")
                ->execute([$fullName, $email, $phone ?: null, $uid]);
            if ($password !== '' && strlen($password) >= 6) {
                $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")
                    ->execute([password_hash($password, PASSWORD_DEFAULT), $uid]);
            }
            $pdo->prepare(
                "UPDATE teachers SET employee_code = ?, qualification = ?, specialization = ?, experience_years = ?, joining_date = ?, salary = ?, gender = ?, address = ?
                 WHERE id = ?"
            )->execute([$empCode, $qual, $spec ?: null, $exp, $joinDate, $salary > 0 ? $salary : null, $gender, $address ?: null, $teacherId]);

            $pdo->commit();
            json_response(['success' => true, 'message' => "Teacher {$fullName} updated successfully."]);
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $msg = str_contains($e->getMessage(), 'Duplicate entry') ? 'Email or Employee Code already exists.' : $e->getMessage();
        json_response(['success' => false, 'message' => $msg], 400);
    }
}

if ($action === 'assign_subject') {
    $teacherId = (int) ($_POST['teacher_id'] ?? 0);
    $classId   = (int) ($_POST['class_id'] ?? 0);
    $sectionId = (int) ($_POST['section_id'] ?? 0);
    $subjectId = (int) ($_POST['subject_id'] ?? 0);
    $isClassTeacher = !empty($_POST['is_class_teacher']) ? 1 : 0;

    if ($teacherId <= 0 || $classId <= 0 || $sectionId <= 0 || $subjectId <= 0) {
        json_response(['success' => false, 'message' => 'Select teacher, class, section, and subject.'], 422);
    }

    try {
        $pdo->prepare(
            "INSERT INTO teacher_subjects (teacher_id, class_id, section_id, subject_id, session_id, is_class_teacher)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE teacher_id = VALUES(teacher_id), is_class_teacher = VALUES(is_class_teacher)"
        )->execute([$teacherId, $classId, $sectionId, $subjectId, $sessionId, $isClassTeacher]);

        json_response(['success' => true, 'message' => 'Subject assignment saved successfully.']);
    } catch (Throwable $e) {
        json_response(['success' => false, 'message' => $e->getMessage()], 400);
    }
}

if ($action === 'remove_assignment') {
    $id = (int) ($_POST['assignment_id'] ?? 0);
    $pdo->prepare("DELETE FROM teacher_subjects WHERE id = ?")->execute([$id]);
    json_response(['success' => true, 'message' => 'Assignment removed.']);
}

if ($action === 'delete') {
    $teacherId = (int) ($_POST['teacher_id'] ?? 0);
    try {
        $uid = $pdo->prepare("SELECT user_id FROM teachers WHERE id = ?");
        $uid->execute([$teacherId]);
        $userId = $uid->fetchColumn();
        if (!$userId) throw new RuntimeException('Teacher not found.');
        $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'teacher'")->execute([$userId]);
        json_response(['success' => true, 'message' => 'Teacher removed successfully.']);
    } catch (Throwable $e) {
        json_response(['success' => false, 'message' => 'Cannot remove teacher with active timetable/subject constraints. Remove assignments first.'], 400);
    }
}

json_response(['success' => false, 'message' => 'Unknown action.'], 400);
