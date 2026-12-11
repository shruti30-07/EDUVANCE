<?php
/**
 * EDUVANCE – AJAX Endpoint: Examinations, Subject Schedules, Marks Entry & Results
 */

declare(strict_types=1);
define('IS_AJAX_REQUEST', true);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_auth(['admin', 'teacher', 'student', 'parent']);
$pdo = get_db();
$session = get_current_session($pdo);
$sessionId = (int) $session['id'];

$action = $_REQUEST['action'] ?? 'list_exams';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($action === 'list_exams') {
        $stmt = $pdo->prepare(
            "SELECT ex.*,
               (SELECT COUNT(*) FROM exam_schedules es WHERE es.examination_id = ex.id) AS scheduled_subjects
             FROM examinations ex
             WHERE ex.session_id = ?
             ORDER BY ex.start_date DESC"
        );
        $stmt->execute([$sessionId]);
        json_response(['success' => true, 'exams' => $stmt->fetchAll()]);
    }

    if ($action === 'schedules') {
        $examId  = (int) ($_GET['examination_id'] ?? 0);
        $classId = (int) ($_GET['class_id'] ?? 0);

        $where = ['es.examination_id = ?'];
        $params = [$examId];

        if ($classId > 0) {
            $where[] = 'es.class_id = ?';
            $params[] = $classId;
        }

        if ($user['role'] === 'teacher') {
            $teacherId = (int) ($user['meta']['teacher_id'] ?? 0);
            $where[] = 'EXISTS (SELECT 1 FROM teacher_subjects ts WHERE ts.class_id = es.class_id AND ts.subject_id = es.subject_id AND ts.session_id = ? AND ts.teacher_id = ?)';
            $params[] = $sessionId;
            $params[] = $teacherId;
        }

        $sql = "SELECT es.*, c.class_name, sub.subject_code, sub.subject_name
                FROM exam_schedules es
                JOIN classes c ON c.id = es.class_id
                JOIN subjects sub ON sub.id = es.subject_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY c.numeric_level, es.exam_date, sub.subject_name";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        json_response(['success' => true, 'schedules' => $stmt->fetchAll()]);
    }

    if ($action === 'load_marks_sheet') {
        require_auth(['admin', 'teacher']);
        $scheduleId = (int) ($_GET['exam_schedule_id'] ?? 0);
        $sectionId  = (int) ($_GET['section_id'] ?? 0);

        $esStmt = $pdo->prepare(
            "SELECT es.*, ex.exam_name, c.class_name, sub.subject_name
             FROM exam_schedules es
             JOIN examinations ex ON ex.id = es.examination_id
             JOIN classes c ON c.id = es.class_id
             JOIN subjects sub ON sub.id = es.subject_id
             WHERE es.id = ? LIMIT 1"
        );
        $esStmt->execute([$scheduleId]);
        $schedule = $esStmt->fetch();
        if (!$schedule) {
            json_response(['success' => false, 'message' => 'Exam schedule not found.'], 404);
        }

        if ($user['role'] === 'teacher') {
            $teacherId = (int) ($user['meta']['teacher_id'] ?? 0);
            $chk = $pdo->prepare(
                "SELECT 1 FROM teacher_subjects WHERE teacher_id = ? AND class_id = ? AND subject_id = ? AND session_id = ? "
                . ($sectionId > 0 ? "AND section_id = ? " : "") . "LIMIT 1"
            );
            $chkParams = [$teacherId, $schedule['class_id'], $schedule['subject_id'], $sessionId];
            if ($sectionId > 0) $chkParams[] = $sectionId;
            $chk->execute($chkParams);
            if (!$chk->fetchColumn()) {
                json_response(['success' => false, 'message' => 'You are not assigned to teach this subject/section.'], 403);
            }
        }

        $where = ['e.class_id = ?', 'e.session_id = ?', "e.status = 'active'"];
        $params = [$scheduleId, $schedule['class_id'], $sessionId];
        if ($sectionId > 0) {
            $where[] = 'e.section_id = ?';
            $params[] = $sectionId;
        }

        $rStmt = $pdo->prepare(
            "SELECT e.id AS enrollment_id, e.roll_number, sec.section_name, s.admission_no, u.full_name,
                    m.marks_obtained, m.is_absent, m.teacher_remarks
             FROM enrollments e
             JOIN sections sec ON sec.id = e.section_id
             JOIN students s ON s.id = e.student_id
             JOIN users u ON u.id = s.user_id
             LEFT JOIN marks m ON m.exam_schedule_id = ? AND m.enrollment_id = e.id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY sec.section_name, e.roll_number, u.full_name"
        );
        $rStmt->execute($params);

        json_response([
            'success' => true,
            'schedule' => $schedule,
            'students' => $rStmt->fetchAll(),
        ]);
    }

    if ($action === 'results_overview') {
        $examId = (int) ($_GET['examination_id'] ?? 0);
        $classId = (int) ($_GET['class_id'] ?? 0);
        $studentId = (int) ($_GET['student_id'] ?? 0);

        $where = ['1=1'];
        $params = [];

        if ($examId > 0) {
            $where[] = 'ver.examination_id = ?';
            $params[] = $examId;
        }

        if ($user['role'] === 'student') {
            $where[] = 'ver.student_id = ?';
            $params[] = (int) ($user['meta']['student_id'] ?? 0);
        } elseif ($user['role'] === 'parent') {
            $childIds = parent_child_student_ids($pdo, (int) ($user['meta']['parent_id'] ?? 0));
            if (empty($childIds)) {
                json_response(['success' => true, 'rows' => []]);
            }
            if ($studentId > 0 && in_array($studentId, $childIds, true)) {
                $where[] = 'ver.student_id = ?';
                $params[] = $studentId;
            } else {
                $ph = implode(',', array_fill(0, count($childIds), '?'));
                $where[] = "ver.student_id IN ({$ph})";
                $params = array_merge($params, $childIds);
            }
        } elseif ($user['role'] === 'teacher') {
            $teacherId = (int) ($user['meta']['teacher_id'] ?? 0);
            $where[] = 'EXISTS (SELECT 1 FROM teacher_subjects ts WHERE ts.section_id = ver.section_id AND ts.subject_id = ver.subject_id AND ts.session_id = ? AND ts.teacher_id = ?)';
            $params[] = $sessionId;
            $params[] = $teacherId;
            if ($classId > 0) {
                $where[] = 'ver.class_id = ?';
                $params[] = $classId;
            }
        } else {
            if ($classId > 0) {
                $where[] = 'ver.class_id = ?';
                $params[] = $classId;
            }
            if ($studentId > 0) {
                $where[] = 'ver.student_id = ?';
                $params[] = $studentId;
            }
        }

        $sql = "SELECT ver.student_id, vp.admission_no, vp.full_name, vp.class_name, vp.section_name,
                       ver.examination_id, ver.exam_name,
                       COUNT(ver.mark_id) AS subjects_count,
                       SUM(ver.marks_obtained) AS total_obtained,
                       SUM(ver.max_marks) AS total_max,
                       ROUND((SUM(ver.marks_obtained) / SUM(ver.max_marks)) * 100, 2) AS overall_pct
                FROM v_exam_results_summary ver
                JOIN v_student_profiles vp ON vp.enrollment_id = ver.enrollment_id
                WHERE " . implode(' AND ', $where) . "
                GROUP BY ver.student_id, vp.admission_no, vp.full_name, vp.class_name, vp.section_name, ver.examination_id, ver.exam_name, ver.exam_start_date
                ORDER BY ver.exam_start_date DESC, overall_pct DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$r) {
            $gradeInfo = calculate_grade((float) $r['overall_pct']);
            $r['grade'] = $gradeInfo['grade'];
            $r['badge'] = $gradeInfo['badge'];
        }

        json_response(['success' => true, 'rows' => $rows]);
    }

    json_response(['success' => false, 'message' => 'Unknown action.'], 400);
}

// POST Mutations
require_csrf_or_fail();

if ($action === 'create_exam') {
    require_auth(['admin']);
    $name      = trim((string) ($_POST['exam_name'] ?? ''));
    $type      = trim((string) ($_POST['exam_type'] ?? 'Unit Test'));
    $startDate = trim((string) ($_POST['start_date'] ?? ''));
    $endDate   = trim((string) ($_POST['end_date'] ?? ''));
    $desc      = trim((string) ($_POST['description'] ?? ''));
    $published = !empty($_POST['is_published']) ? 1 : 0;

    if ($name === '' || $startDate === '' || $endDate === '' || $endDate < $startDate) {
        json_response(['success' => false, 'message' => 'Provide exam name and valid date range.'], 422);
    }

    try {
        $pdo->prepare(
            "INSERT INTO examinations (session_id, exam_name, exam_type, start_date, end_date, description, is_published, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([$sessionId, $name, $type, $startDate, $endDate, $desc ?: null, $published, (int) $user['id']]);
        json_response(['success' => true, 'message' => "Examination '{$name}' created."]);
    } catch (Throwable $e) {
        json_response(['success' => false, 'message' => 'Examination already exists or invalid fields.'], 400);
    }
}

if ($action === 'schedule_subject') {
    require_auth(['admin']);
    $examId    = (int) ($_POST['examination_id'] ?? 0);
    $classId   = (int) ($_POST['class_id'] ?? 0);
    $subjectId = (int) ($_POST['subject_id'] ?? 0);
    $examDate  = trim((string) ($_POST['exam_date'] ?? ''));
    $maxMarks  = (float) ($_POST['max_marks'] ?? 100);
    $passMarks = (float) ($_POST['pass_marks'] ?? 35);
    $room      = trim((string) ($_POST['room_number'] ?? ''));

    if ($examId <= 0 || $classId <= 0 || $subjectId <= 0 || $examDate === '' || $maxMarks <= 0 || $passMarks > $maxMarks) {
        json_response(['success' => false, 'message' => 'Invalid exam schedule parameters.'], 422);
    }

    try {
        $pdo->prepare(
            "INSERT INTO exam_schedules (examination_id, class_id, subject_id, exam_date, max_marks, pass_marks, room_number)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE exam_date = VALUES(exam_date), max_marks = VALUES(max_marks), pass_marks = VALUES(pass_marks), room_number = VALUES(room_number)"
        )->execute([$examId, $classId, $subjectId, $examDate, $maxMarks, $passMarks, $room ?: null]);
        json_response(['success' => true, 'message' => 'Subject exam schedule saved.']);
    } catch (Throwable $e) {
        json_response(['success' => false, 'message' => $e->getMessage()], 400);
    }
}

if ($action === 'save_marks') {
    require_auth(['admin', 'teacher']);
    $scheduleId = (int) ($_POST['exam_schedule_id'] ?? 0);
    $marksInput = $_POST['marks'] ?? [];
    $absentInput= $_POST['absent'] ?? [];
    $remarksInput = $_POST['remarks'] ?? [];

    $esStmt = $pdo->prepare("SELECT * FROM exam_schedules WHERE id = ? LIMIT 1");
    $esStmt->execute([$scheduleId]);
    $schedule = $esStmt->fetch();
    if (!$schedule) {
        json_response(['success' => false, 'message' => 'Exam schedule not found.'], 404);
    }

    if ($user['role'] === 'teacher') {
        $teacherId = (int) ($user['meta']['teacher_id'] ?? 0);
        $chk = $pdo->prepare("SELECT 1 FROM teacher_subjects WHERE teacher_id = ? AND class_id = ? AND subject_id = ? AND session_id = ? LIMIT 1");
        $chk->execute([$teacherId, $schedule['class_id'], $schedule['subject_id'], $sessionId]);
        if (!$chk->fetchColumn()) {
            json_response(['success' => false, 'message' => 'Unauthorized subject marks entry.'], 403);
        }
    }

    $maxMarks = (float) $schedule['max_marks'];

    try {
        $pdo->beginTransaction();
        $upsert = $pdo->prepare(
            "INSERT INTO marks (exam_schedule_id, enrollment_id, marks_obtained, is_absent, teacher_remarks, entered_by)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE marks_obtained = VALUES(marks_obtained), is_absent = VALUES(is_absent), teacher_remarks = VALUES(teacher_remarks), entered_by = VALUES(entered_by)"
        );

        $saved = 0;
        foreach ($marksInput as $enrId => $val) {
            $enrollmentId = (int) $enrId;
            if ($enrollmentId <= 0) continue;
            $isAbsent = !empty($absentInput[$enrId]) ? 1 : 0;
            $score = $isAbsent ? 0.0 : (float) $val;
            if ($score < 0 || $score > $maxMarks) {
                throw new RuntimeException("Marks must be between 0 and {$maxMarks}.");
            }
            $rem = trim((string) ($remarksInput[$enrId] ?? ''));
            $upsert->execute([$scheduleId, $enrollmentId, $score, $isAbsent, $rem !== '' ? $rem : null, (int) $user['id']]);
            $saved++;
        }

        $pdo->commit();
        json_response(['success' => true, 'message' => "Saved marks for {$saved} students."]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_response(['success' => false, 'message' => $e->getMessage()], 400);
    }
}

json_response(['success' => false, 'message' => 'Unknown action.'], 400);
