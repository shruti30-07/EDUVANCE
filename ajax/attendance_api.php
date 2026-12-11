<?php
/**
 * EDUVANCE – AJAX Endpoint: Attendance Marking, Duplicate Prevention & Reports
 */

declare(strict_types=1);
define('IS_AJAX_REQUEST', true);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_auth(['admin', 'teacher', 'student', 'parent']);
$pdo = get_db();
$session = get_current_session($pdo);
$sessionId = (int) $session['id'];
$threshold = (float) get_setting($pdo, 'attendance_alert_threshold', '75');

$action = $_REQUEST['action'] ?? 'report';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($action === 'load_roster') {
        require_auth(['admin', 'teacher']);
        $sectionId = (int) ($_GET['section_id'] ?? 0);
        $attDate   = trim((string) ($_GET['attendance_date'] ?? date('Y-m-d')));

        if ($sectionId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $attDate)) {
            json_response(['success' => false, 'message' => 'Valid section and date are required.'], 422);
        }

        if ($user['role'] === 'teacher') {
            $teacherId = (int) ($user['meta']['teacher_id'] ?? 0);
            if (!teacher_can_access_section($pdo, $teacherId, $sectionId, $sessionId)) {
                json_response(['success' => false, 'message' => 'You are not assigned to this section.'], 403);
            }
        }

        $stmt = $pdo->prepare(
            "SELECT e.id AS enrollment_id, e.roll_number, s.id AS student_id, s.admission_no, u.full_name, s.photo_path,
                    a.id AS attendance_id, a.status AS marked_status, a.remarks AS marked_remarks,
                    COALESCE(vas.attendance_percentage, 0) AS overall_pct
             FROM enrollments e
             JOIN students s ON s.id = e.student_id
             JOIN users u ON u.id = s.user_id
             LEFT JOIN attendance a ON a.enrollment_id = e.id AND a.attendance_date = ?
             LEFT JOIN v_attendance_summary vas ON vas.enrollment_id = e.id
             WHERE e.section_id = ? AND e.session_id = ? AND e.status = 'active' AND s.status = 'active'
             ORDER BY e.roll_number ASC, u.full_name ASC"
        );
        $stmt->execute([$attDate, $sectionId, $sessionId]);
        $roster = $stmt->fetchAll();

        $alreadyMarked = false;
        foreach ($roster as &$r) {
            if ($r['attendance_id'] !== null) {
                $alreadyMarked = true;
            }
            $r['avatar_url'] = student_avatar_url($r['photo_path'] ?? null, $r['full_name']);
        }

        json_response([
            'success' => true,
            'already_marked' => $alreadyMarked,
            'roster' => $roster,
            'threshold' => $threshold,
        ]);
    }

    if ($action === 'report') {
        $sectionId = (int) ($_GET['section_id'] ?? 0);
        $studentId = (int) ($_GET['student_id'] ?? 0);
        $dateFrom  = trim((string) ($_GET['date_from'] ?? date('Y-m-01')));
        $dateTo    = trim((string) ($_GET['date_to'] ?? date('Y-m-d')));

        $where = ['e.session_id = ?'];
        $params = [$sessionId];

        if ($user['role'] === 'student') {
            $where[] = 's.id = ?';
            $params[] = (int) ($user['meta']['student_id'] ?? 0);
        } elseif ($user['role'] === 'parent') {
            $childIds = parent_child_student_ids($pdo, (int) ($user['meta']['parent_id'] ?? 0));
            if (empty($childIds)) {
                json_response(['success' => true, 'summary' => [], 'logs' => []]);
            }
            if ($studentId > 0 && in_array($studentId, $childIds, true)) {
                $where[] = 's.id = ?';
                $params[] = $studentId;
            } else {
                $placeholders = implode(',', array_fill(0, count($childIds), '?'));
                $where[] = "s.id IN ({$placeholders})";
                $params = array_merge($params, $childIds);
            }
        } elseif ($user['role'] === 'teacher') {
            $teacherId = (int) ($user['meta']['teacher_id'] ?? 0);
            $where[] = 'EXISTS (SELECT 1 FROM teacher_subjects ts WHERE ts.section_id = e.section_id AND ts.session_id = e.session_id AND ts.teacher_id = ?)';
            $params[] = $teacherId;
            if ($sectionId > 0) {
                $where[] = 'e.section_id = ?';
                $params[] = $sectionId;
            }
            if ($studentId > 0) {
                $where[] = 's.id = ?';
                $params[] = $studentId;
            }
        } else {
            if ($sectionId > 0) {
                $where[] = 'e.section_id = ?';
                $params[] = $sectionId;
            }
            if ($studentId > 0) {
                $where[] = 's.id = ?';
                $params[] = $studentId;
            }
        }

        $whereSql = implode(' AND ', $where);

        // Summary per student
        $sumSql = "SELECT s.id AS student_id, s.admission_no, u.full_name, c.class_name, sec.section_name, e.roll_number,
                          COUNT(a.id) AS total_days,
                          SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present_days,
                          SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) AS late_days,
                          SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS absent_days,
                          ROUND(CASE WHEN COUNT(a.id) = 0 THEN 0 ELSE (SUM(CASE WHEN a.status IN ('present','late') THEN 1 ELSE 0 END) / COUNT(a.id)) * 100 END, 2) AS attendance_pct
                   FROM enrollments e
                   JOIN students s ON s.id = e.student_id
                   JOIN users u ON u.id = s.user_id
                   JOIN classes c ON c.id = e.class_id
                   JOIN sections sec ON sec.id = e.section_id
                   LEFT JOIN attendance a ON a.enrollment_id = e.id AND a.attendance_date BETWEEN ? AND ?
                   WHERE {$whereSql}
                   GROUP BY e.id, s.id, s.admission_no, u.full_name, c.class_name, sec.section_name, e.roll_number
                   ORDER BY c.numeric_level, sec.section_name, e.roll_number";
        $stmt = $pdo->prepare($sumSql);
        $stmt->execute(array_merge([$dateFrom, $dateTo], $params));
        $summary = $stmt->fetchAll();

        // Detailed daily logs (last 100 matching)
        $logSql = "SELECT a.attendance_date, a.status, a.remarks, u.full_name, s.admission_no, c.class_name, sec.section_name
                   FROM attendance a
                   JOIN enrollments e ON e.id = a.enrollment_id
                   JOIN students s ON s.id = e.student_id
                   JOIN users u ON u.id = s.user_id
                   JOIN classes c ON c.id = e.class_id
                   JOIN sections sec ON sec.id = e.section_id
                   WHERE {$whereSql} AND a.attendance_date BETWEEN ? AND ?
                   ORDER BY a.attendance_date DESC, c.numeric_level, e.roll_number
                   LIMIT 120";
        $lStmt = $pdo->prepare($logSql);
        $lStmt->execute(array_merge($params, [$dateFrom, $dateTo]));
        $logs = $lStmt->fetchAll();

        json_response([
            'success' => true,
            'threshold' => $threshold,
            'summary' => $summary,
            'logs' => $logs,
        ]);
    }

    json_response(['success' => false, 'message' => 'Unknown action'], 400);
}

// POST Mutations (Admin & Teacher)
require_auth(['admin', 'teacher']);
require_csrf_or_fail();

if ($action === 'save_attendance') {
    $sectionId = (int) ($_POST['section_id'] ?? 0);
    $attDate   = trim((string) ($_POST['attendance_date'] ?? ''));
    $allowUpdate = !empty($_POST['allow_update']);
    $statuses  = $_POST['status'] ?? [];
    $remarks   = $_POST['remarks'] ?? [];

    if ($sectionId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $attDate) || !is_array($statuses) || empty($statuses)) {
        json_response(['success' => false, 'message' => 'Invalid attendance payload.'], 422);
    }

    if ($user['role'] === 'teacher') {
        $teacherId = (int) ($user['meta']['teacher_id'] ?? 0);
        if (!teacher_can_access_section($pdo, $teacherId, $sectionId, $sessionId)) {
            json_response(['success' => false, 'message' => 'Unauthorized section access.'], 403);
        }
    }

    try {
        // Check duplicate entries if allow_update is false
        $dupStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM attendance a
             JOIN enrollments e ON e.id = a.enrollment_id
             WHERE e.section_id = ? AND e.session_id = ? AND a.attendance_date = ?"
        );
        $dupStmt->execute([$sectionId, $sessionId, $attDate]);
        $existingCount = (int) $dupStmt->fetchColumn();

        if ($existingCount > 0 && !$allowUpdate) {
            json_response([
                'success' => false,
                'duplicate' => true,
                'message' => "Attendance for {$attDate} is already recorded. Enable 'Update existing entries' to modify it.",
            ], 409);
        }

        $pdo->beginTransaction();

        $upsert = $pdo->prepare(
            "INSERT INTO attendance (enrollment_id, attendance_date, status, remarks, marked_by)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE status = VALUES(status), remarks = VALUES(remarks), marked_by = VALUES(marked_by)"
        );

        $savedCount = 0;
        foreach ($statuses as $enrId => $stVal) {
            $enrollmentId = (int) $enrId;
            if ($enrollmentId <= 0) continue;
            $status = in_array($stVal, ['present', 'absent', 'late'], true) ? $stVal : 'present';
            $rem = trim((string) ($remarks[$enrId] ?? ''));
            $upsert->execute([$enrollmentId, $attDate, $status, $rem !== '' ? $rem : null, (int) $user['id']]);
            $savedCount++;
        }

        $pdo->commit();
        json_response([
            'success' => true,
            'message' => "Saved attendance for {$savedCount} students on {$attDate}.",
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_response(['success' => false, 'message' => 'Failed to save attendance: ' . $e->getMessage()], 400);
    }
}

if ($action === 'dispatch_alerts') {
    // Send notifications to students & parents below threshold
    $stmt = $pdo->prepare(
        "SELECT vp.student_id, vp.user_id AS student_user_id, vp.full_name, vas.attendance_percentage
         FROM v_student_profiles vp
         JOIN v_attendance_summary vas ON vas.enrollment_id = vp.enrollment_id
         WHERE vp.session_id = ? AND vas.total_days > 0 AND vas.attendance_percentage < ?"
    );
    $stmt->execute([$sessionId, $threshold]);
    $lowList = $stmt->fetchAll();

    $count = 0;
    foreach ($lowList as $row) {
        $pct = number_format((float) $row['attendance_percentage'], 1);
        create_notification(
            $pdo,
            (int) $row['student_user_id'],
            'Attendance Alert: Below ' . $threshold . '%',
            "Your attendance is currently {$pct}%. Please maintain at least {$threshold}%.",
            'attendance_alert',
            'index.php?page=attendance'
        );
        $count++;

        $pStmt = $pdo->prepare(
            "SELECT p.user_id FROM student_parent sp JOIN parents p ON p.id = sp.parent_id WHERE sp.student_id = ?"
        );
        $pStmt->execute([(int) $row['student_id']]);
        foreach ($pStmt->fetchAll(PDO::FETCH_COLUMN) as $pUid) {
            create_notification(
                $pdo,
                (int) $pUid,
                "Low Attendance Alert: {$row['full_name']}",
                "{$row['full_name']}'s attendance is {$pct}% (below {$threshold}% threshold).",
                'attendance_alert',
                'index.php?page=attendance'
            );
            $count++;
        }
    }

    json_response(['success' => true, 'message' => "Dispatched {$count} attendance alert notifications."]);
}

json_response(['success' => false, 'message' => 'Unknown action.'], 400);
