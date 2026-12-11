<?php
/**
 * EDUVANCE – AJAX Endpoint: Student Management CRUD & Profile Lookup
 */

declare(strict_types=1);
define('IS_AJAX_REQUEST', true);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_auth(['admin', 'teacher', 'student', 'parent']);
$pdo = get_db();
$session = get_current_session($pdo);
$sessionId = (int) $session['id'];

$action = $_REQUEST['action'] ?? 'list';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($action === 'list') {
        if (!in_array($user['role'], ['admin', 'teacher'], true)) {
            json_response(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $q = trim((string) ($_GET['q'] ?? ''));
        $classId = (int) ($_GET['class_id'] ?? 0);
        $sectionId = (int) ($_GET['section_id'] ?? 0);
        $status = trim((string) ($_GET['status'] ?? ''));

        $where = ['1=1'];
        $params = [];

        if ($user['role'] === 'teacher') {
            $teacherId = (int) ($user['meta']['teacher_id'] ?? 0);
            $where[] = 'EXISTS (SELECT 1 FROM teacher_subjects ts WHERE ts.section_id = vp.section_id AND ts.session_id = ? AND ts.teacher_id = ?)';
            $params[] = $sessionId;
            $params[] = $teacherId;
        }
        if ($q !== '') {
            $where[] = '(vp.full_name LIKE ? OR vp.admission_no LIKE ? OR vp.email LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like);
        }
        if ($classId > 0) {
            $where[] = 'vp.class_id = ?';
            $params[] = $classId;
        }
        if ($sectionId > 0) {
            $where[] = 'vp.section_id = ?';
            $params[] = $sectionId;
        }
        if ($status !== '') {
            $where[] = 'vp.student_status = ?';
            $params[] = $status;
        }

        $sql = "SELECT vp.*,
                  COALESCE(vas.attendance_percentage, 0) AS attendance_percentage
                FROM v_student_profiles vp
                LEFT JOIN v_attendance_summary vas ON vas.enrollment_id = vp.enrollment_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY vp.numeric_level ASC, vp.section_name ASC, vp.roll_number ASC, vp.full_name ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$r) {
            $r['avatar_url'] = student_avatar_url($r['photo_path'] ?? null, $r['full_name']);
        }

        json_response(['success' => true, 'students' => $rows]);
    }

    if ($action === 'profile') {
        $studentId = (int) ($_GET['student_id'] ?? 0);
        if ($studentId <= 0 || !user_can_access_student($pdo, $user, $studentId, $sessionId)) {
            json_response(['success' => false, 'message' => 'Unauthorized or student not found.'], 403);
        }

        $stmt = $pdo->prepare("SELECT * FROM v_student_profiles WHERE student_id = ? LIMIT 1");
        $stmt->execute([$studentId]);
        $student = $stmt->fetch();
        if (!$student) {
            json_response(['success' => false, 'message' => 'Student record not found.'], 404);
        }
        $student['avatar_url'] = student_avatar_url($student['photo_path'] ?? null, $student['full_name']);

        // Linked Parents
        $pStmt = $pdo->prepare(
            "SELECT u.full_name, u.email, u.phone, p.occupation, sp.relationship, sp.is_primary
             FROM student_parent sp
             JOIN parents p ON p.id = sp.parent_id
             JOIN users u ON u.id = p.user_id
             WHERE sp.student_id = ?"
        );
        $pStmt->execute([$studentId]);
        $parents = $pStmt->fetchAll();

        // Attendance summary
        $att = ['total_days' => 0, 'present_days' => 0, 'absent_days' => 0, 'late_days' => 0, 'attendance_percentage' => 0];
        if (!empty($student['enrollment_id'])) {
            $aStmt = $pdo->prepare("SELECT * FROM v_attendance_summary WHERE enrollment_id = ? LIMIT 1");
            $aStmt->execute([$student['enrollment_id']]);
            $att = $aStmt->fetch() ?: $att;
        }

        // Exam averages
        $examStmt = $pdo->prepare(
            "SELECT exam_name, ROUND(AVG(percentage), 1) AS avg_pct
             FROM v_exam_results_summary WHERE student_id = ?
             GROUP BY examination_id, exam_name, exam_start_date
             ORDER BY exam_start_date ASC"
        );
        $examStmt->execute([$studentId]);
        $exams = $examStmt->fetchAll();

        // Fee summary
        $feeStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(net_payable),0) AS billed, COALESCE(SUM(total_paid),0) AS paid, COALESCE(SUM(GREATEST(balance_due,0)),0) AS balance
             FROM v_student_fee_summary WHERE student_id = ?"
        );
        $feeStmt->execute([$studentId]);
        $fees = $feeStmt->fetch() ?: ['billed' => 0, 'paid' => 0, 'balance' => 0];

        json_response([
            'success' => true,
            'student' => $student,
            'parents' => $parents,
            'attendance' => $att,
            'exams' => $exams,
            'fees' => $fees,
        ]);
    }

    if ($action === 'sections_by_class') {
        $classId = (int) ($_GET['class_id'] ?? 0);
        $stmt = $pdo->prepare("SELECT id, section_name, room_number FROM sections WHERE class_id = ? ORDER BY section_name");
        $stmt->execute([$classId]);
        json_response(['success' => true, 'sections' => $stmt->fetchAll()]);
    }

    json_response(['success' => false, 'message' => 'Unknown action'], 400);
}

// POST Mutations (Admin only)
require_auth(['admin']);
require_csrf_or_fail();

if ($action === 'create' || $action === 'update') {
    $studentId    = (int) ($_POST['student_id'] ?? 0);
    $fullName     = trim((string) ($_POST['full_name'] ?? ''));
    $email        = trim(strtolower((string) ($_POST['email'] ?? '')));
    $phone        = trim((string) ($_POST['phone'] ?? ''));
    $admissionNo  = trim((string) ($_POST['admission_no'] ?? ''));
    $admissionDate= trim((string) ($_POST['admission_date'] ?? date('Y-m-d')));
    $dob          = trim((string) ($_POST['date_of_birth'] ?? ''));
    $gender       = trim((string) ($_POST['gender'] ?? 'Male'));
    $bloodGroup   = trim((string) ($_POST['blood_group'] ?? ''));
    $address      = trim((string) ($_POST['address'] ?? ''));
    $emergency    = trim((string) ($_POST['emergency_contact'] ?? ''));
    $classId      = (int) ($_POST['class_id'] ?? 0);
    $sectionId    = (int) ($_POST['section_id'] ?? 0);
    $rollNumber   = (int) ($_POST['roll_number'] ?? 0);
    $password     = (string) ($_POST['password'] ?? '');
    $parentId     = (int) ($_POST['parent_id'] ?? 0);
    $relationship = trim((string) ($_POST['relationship'] ?? 'Guardian'));

    if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $admissionNo === '' || $dob === '' || $classId <= 0 || $sectionId <= 0) {
        json_response(['success' => false, 'message' => 'Please fill in all required student fields with valid data.'], 422);
    }

    // Handle optional photo upload
    $upload = handle_student_photo_upload($_FILES['photo'] ?? []);
    if (!$upload['success']) {
        json_response(['success' => false, 'message' => $upload['message']], 422);
    }
    $photoPath = $upload['path'];

    try {
        $pdo->beginTransaction();

        if ($action === 'create') {
            if (strlen($password) < 6) {
                $password = 'Student@123';
            }
            $hash = password_hash($password, PASSWORD_DEFAULT);

            $uStmt = $pdo->prepare(
                "INSERT INTO users (full_name, email, password_hash, role, phone, status) VALUES (?, ?, ?, 'student', ?, 'active')"
            );
            $uStmt->execute([$fullName, $email, $hash, $phone ?: null]);
            $newUserId = (int) $pdo->lastInsertId();

            $sStmt = $pdo->prepare(
                "INSERT INTO students (user_id, admission_no, admission_date, date_of_birth, gender, blood_group, address, emergency_contact, photo_path, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')"
            );
            $sStmt->execute([$newUserId, $admissionNo, $admissionDate, $dob, $gender, $bloodGroup ?: null, $address ?: null, $emergency ?: null, $photoPath]);
            $newStudentId = (int) $pdo->lastInsertId();

            // Auto-assign next roll number if <= 0
            if ($rollNumber <= 0) {
                $rStmt = $pdo->prepare("SELECT COALESCE(MAX(roll_number), 0) + 1 FROM enrollments WHERE class_id = ? AND section_id = ? AND session_id = ?");
                $rStmt->execute([$classId, $sectionId, $sessionId]);
                $rollNumber = (int) $rStmt->fetchColumn();
            }

            $eStmt = $pdo->prepare(
                "INSERT INTO enrollments (student_id, class_id, section_id, session_id, roll_number, enrollment_date, status)
                 VALUES (?, ?, ?, ?, ?, ?, 'active')"
            );
            $eStmt->execute([$newStudentId, $classId, $sectionId, $sessionId, $rollNumber, $admissionDate]);

            if ($parentId > 0) {
                $spStmt = $pdo->prepare(
                    "INSERT INTO student_parent (student_id, parent_id, relationship, is_primary) VALUES (?, ?, ?, 1)"
                );
                $spStmt->execute([$newStudentId, $parentId, in_array($relationship, ['Father', 'Mother', 'Guardian'], true) ? $relationship : 'Guardian']);
            }

            $pdo->commit();
            json_response(['success' => true, 'message' => "Student {$fullName} ({$admissionNo}) added and enrolled successfully."]);
        } else {
            if ($studentId <= 0) {
                throw new RuntimeException('Invalid student ID.');
            }
            $cur = $pdo->prepare("SELECT user_id, photo_path FROM students WHERE id = ?");
            $cur->execute([$studentId]);
            $existing = $cur->fetch();
            if (!$existing) {
                throw new RuntimeException('Student record not found.');
            }

            $pdo->prepare("UPDATE users SET full_name = ?, email = ?, phone = ? WHERE id = ?")
                ->execute([$fullName, $email, $phone ?: null, $existing['user_id']]);

            if ($password !== '' && strlen($password) >= 6) {
                $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")
                    ->execute([password_hash($password, PASSWORD_DEFAULT), $existing['user_id']]);
            }

            $finalPhoto = $photoPath ?: $existing['photo_path'];
            $pdo->prepare(
                "UPDATE students SET admission_no = ?, admission_date = ?, date_of_birth = ?, gender = ?, blood_group = ?, address = ?, emergency_contact = ?, photo_path = ?
                 WHERE id = ?"
            )->execute([$admissionNo, $admissionDate, $dob, $gender, $bloodGroup ?: null, $address ?: null, $emergency ?: null, $finalPhoto, $studentId]);

            // Update active enrollment
            $enrCheck = $pdo->prepare("SELECT id FROM enrollments WHERE student_id = ? AND session_id = ? LIMIT 1");
            $enrCheck->execute([$studentId, $sessionId]);
            $enrId = $enrCheck->fetchColumn();

            if ($rollNumber <= 0) {
                $rStmt = $pdo->prepare("SELECT COALESCE(MAX(roll_number), 0) + 1 FROM enrollments WHERE class_id = ? AND section_id = ? AND session_id = ? AND student_id <> ?");
                $rStmt->execute([$classId, $sectionId, $sessionId, $studentId]);
                $rollNumber = (int) $rStmt->fetchColumn();
            }

            if ($enrId) {
                $pdo->prepare("UPDATE enrollments SET class_id = ?, section_id = ?, roll_number = ? WHERE id = ?")
                    ->execute([$classId, $sectionId, $rollNumber, $enrId]);
            } else {
                $pdo->prepare("INSERT INTO enrollments (student_id, class_id, section_id, session_id, roll_number, enrollment_date, status) VALUES (?, ?, ?, ?, ?, ?, 'active')")
                    ->execute([$studentId, $classId, $sectionId, $sessionId, $rollNumber, $admissionDate]);
            }

            if ($parentId > 0) {
                $pdo->prepare("DELETE FROM student_parent WHERE student_id = ? AND is_primary = 1")->execute([$studentId]);
                $pdo->prepare("INSERT INTO student_parent (student_id, parent_id, relationship, is_primary) VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE relationship = VALUES(relationship), is_primary = 1")
                    ->execute([$studentId, $parentId, in_array($relationship, ['Father', 'Mother', 'Guardian'], true) ? $relationship : 'Guardian']);
            }

            $pdo->commit();
            json_response(['success' => true, 'message' => "Student {$fullName} updated successfully."]);
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $msg = str_contains($e->getMessage(), 'Duplicate entry')
            ? 'Duplicate email, admission number, or roll number in that section.'
            : 'Operation failed: ' . $e->getMessage();
        json_response(['success' => false, 'message' => $msg], 400);
    }
}

if ($action === 'toggle_status') {
    $studentId = (int) ($_POST['student_id'] ?? 0);
    $newStatus = ($_POST['status'] ?? 'inactive') === 'active' ? 'active' : 'inactive';
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT user_id FROM students WHERE id = ?");
        $stmt->execute([$studentId]);
        $uid = $stmt->fetchColumn();
        if (!$uid) {
            throw new RuntimeException('Student not found.');
        }
        $pdo->prepare("UPDATE students SET status = ? WHERE id = ?")->execute([$newStatus, $studentId]);
        $pdo->prepare("UPDATE users SET status = ? WHERE id = ?")->execute([$newStatus, $uid]);
        $pdo->commit();
        json_response(['success' => true, 'message' => 'Student status updated to ' . $newStatus . '.']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_response(['success' => false, 'message' => $e->getMessage()], 400);
    }
}

if ($action === 'delete') {
    $studentId = (int) ($_POST['student_id'] ?? 0);
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT user_id FROM students WHERE id = ?");
        $stmt->execute([$studentId]);
        $uid = $stmt->fetchColumn();
        if (!$uid) {
            throw new RuntimeException('Student not found.');
        }
        // Deleting user cascades to student, enrollments, etc.
        $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'student'")->execute([$uid]);
        $pdo->commit();
        json_response(['success' => true, 'message' => 'Student record permanently deleted.']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_response(['success' => false, 'message' => 'Cannot delete student because financial/academic audit records exist. Deactivate instead.'], 400);
    }
}

json_response(['success' => false, 'message' => 'Invalid action.'], 400);
