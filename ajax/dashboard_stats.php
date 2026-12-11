<?php
/**
 * EDUVANCE – AJAX Endpoint: Dashboard KPIs & Chart.js Datasets
 */

declare(strict_types=1);
define('IS_AJAX_REQUEST', true);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_auth(['admin', 'teacher', 'student', 'parent']);
$pdo = get_db();
$session = get_current_session($pdo);
$sessionId = (int) $session['id'];

if ($user['role'] === 'admin') {
    $totalStudents = (int) $pdo->query("SELECT COUNT(*) FROM students WHERE status = 'active'")->fetchColumn();
    $totalTeachers = (int) $pdo->query("SELECT COUNT(*) FROM teachers t JOIN users u ON u.id = t.user_id WHERE u.status = 'active'")->fetchColumn();
    $totalClasses  = (int) $pdo->query("SELECT COUNT(*) FROM sections")->fetchColumn();

    $feeTotals = $pdo->query(
        "SELECT
           COALESCE(SUM(total_paid), 0) AS collected,
           COALESCE(SUM(GREATEST(balance_due, 0)), 0) AS pending
         FROM v_student_fee_summary"
    )->fetch();

    // Latest marked attendance date percentage (prefer today, else latest available date)
    $today = date('Y-m-d');
    $attStmt = $pdo->prepare(
        "SELECT
           COUNT(*) AS total,
           SUM(CASE WHEN status IN ('present','late') THEN 1 ELSE 0 END) AS present_cnt,
           MAX(attendance_date) AS att_date
         FROM attendance
         WHERE attendance_date = ?"
    );
    $attStmt->execute([$today]);
    $attToday = $attStmt->fetch();
    if ((int) ($attToday['total'] ?? 0) === 0) {
        $attToday = $pdo->query(
            "SELECT
               COUNT(*) AS total,
               SUM(CASE WHEN status IN ('present','late') THEN 1 ELSE 0 END) AS present_cnt,
               attendance_date AS att_date
             FROM attendance
             WHERE attendance_date = (SELECT MAX(attendance_date) FROM attendance)
             GROUP BY attendance_date"
        )->fetch() ?: ['total' => 0, 'present_cnt' => 0, 'att_date' => $today];
    }
    $todayAttPct = ((int) $attToday['total'] > 0)
        ? round(((int) $attToday['present_cnt'] / (int) $attToday['total']) * 100, 1)
        : 0.0;

    // Chart 1: Student Enrollment by Grade
    $enrollRows = $pdo->prepare(
        "SELECT c.class_name, COUNT(e.id) AS cnt
         FROM classes c
         LEFT JOIN enrollments e ON e.class_id = c.id AND e.session_id = ? AND e.status = 'active'
         GROUP BY c.id, c.class_name, c.numeric_level
         ORDER BY c.numeric_level"
    );
    $enrollRows->execute([$sessionId]);
    $enrollmentChart = $enrollRows->fetchAll();

    // Chart 2: Attendance Trend (Last 10 recorded school days)
    $trendRows = $pdo->query(
        "SELECT
           attendance_date,
           ROUND((SUM(CASE WHEN status IN ('present','late') THEN 1 ELSE 0 END) / COUNT(*)) * 100, 1) AS pct
         FROM attendance
         GROUP BY attendance_date
         ORDER BY attendance_date DESC
         LIMIT 10"
    )->fetchAll();
    $trendRows = array_reverse($trendRows);

    // Chart 3: Fee Collection by Month
    $feeRows = $pdo->query(
        "SELECT
           fee_month,
           ROUND(SUM(total_paid), 2) AS collected,
           ROUND(SUM(GREATEST(balance_due, 0)), 2) AS pending
         FROM v_student_fee_summary
         GROUP BY fee_month
         ORDER BY fee_month ASC"
    )->fetchAll();

    // Chart 4: Subject-Wise Average Performance
    $perfRows = $pdo->query(
        "SELECT
           sub.subject_name,
           ROUND(AVG(ver.percentage), 1) AS avg_pct
         FROM v_exam_results_summary ver
         JOIN subjects sub ON sub.id = ver.subject_id
         GROUP BY sub.id, sub.subject_name
         ORDER BY avg_pct DESC"
    )->fetchAll();

    json_response([
        'success' => true,
        'kpis' => [
            'total_students'   => $totalStudents,
            'total_teachers'   => $totalTeachers,
            'total_sections'   => $totalClasses,
            'collected_fees'   => (float) $feeTotals['collected'],
            'pending_fees'     => (float) $feeTotals['pending'],
            'today_attendance' => $todayAttPct,
            'attendance_date'  => $attToday['att_date'] ?? $today,
        ],
        'charts' => [
            'enrollment'  => $enrollmentChart,
            'attendance'  => $trendRows,
            'fees'        => $feeRows,
            'performance' => $perfRows,
        ],
    ]);
}

json_response(['success' => true, 'message' => 'Dashboard stats active.']);
