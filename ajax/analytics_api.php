<?php
/**
 * EDUVANCE – AJAX Endpoint: Python Smart Student Performance Analytics & Report Export
 */

declare(strict_types=1);
define('IS_AJAX_REQUEST', true);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_auth(['admin', 'teacher', 'student', 'parent']);
$pdo = get_db();
$session = get_current_session($pdo);
$sessionId = (int) $session['id'];

$threshold  = (float) get_setting($pdo, 'attendance_alert_threshold', '75');
$passingPct = (float) get_setting($pdo, 'passing_percentage', '35');
$classId    = (int) ($_REQUEST['class_id'] ?? 0);
$export     = !empty($_REQUEST['export']);

// Build role-scoped query
$where = ["vp.student_status = 'active'", "vp.session_id = ?"];
$params = [$sessionId];

if ($user['role'] === 'student') {
    $where[] = 'vp.student_id = ?';
    $params[] = (int) ($user['meta']['student_id'] ?? 0);
} elseif ($user['role'] === 'parent') {
    $childIds = parent_child_student_ids($pdo, (int) ($user['meta']['parent_id'] ?? 0));
    if (empty($childIds)) {
        json_response(['success' => true, 'analytics' => ['summary' => ['total_students_analyzed' => 0, 'improving_count' => 0, 'declining_count' => 0, 'steady_count' => 0, 'attention_count' => 0, 'cohort_avg_score' => 0, 'cohort_avg_attendance' => 0], 'improving_students' => [], 'declining_students' => [], 'needs_attention' => [], 'subject_benchmarks' => [], 'all_students' => []]]);
    }
    $ph = implode(',', array_fill(0, count($childIds), '?'));
    $where[] = "vp.student_id IN ({$ph})";
    $params = array_merge($params, $childIds);
} elseif ($user['role'] === 'teacher') {
    $teacherId = (int) ($user['meta']['teacher_id'] ?? 0);
    $where[] = 'EXISTS (SELECT 1 FROM teacher_subjects ts WHERE ts.section_id = vp.section_id AND ts.session_id = vp.session_id AND ts.teacher_id = ?)';
    $params[] = $teacherId;
    if ($classId > 0) {
        $where[] = 'vp.class_id = ?';
        $params[] = $classId;
    }
} else {
    if ($classId > 0) {
        $where[] = 'vp.class_id = ?';
        $params[] = $classId;
    }
}

$whereSql = implode(' AND ', $where);
$stStmt = $pdo->prepare(
    "SELECT vp.student_id, vp.admission_no, vp.full_name, vp.class_name, vp.section_name,
            COALESCE(vas.total_days, 0) AS total_days,
            COALESCE(vas.attendance_percentage, 0) AS attendance_percentage
     FROM v_student_profiles vp
     LEFT JOIN v_attendance_summary vas ON vas.enrollment_id = vp.enrollment_id
     WHERE {$whereSql}
     ORDER BY vp.numeric_level, vp.section_name, vp.roll_number"
);
$stStmt->execute($params);
$students = $stStmt->fetchAll();

$studentIds = array_map(fn($s) => (int) $s['student_id'], $students);
$examScores = [];
if (!empty($studentIds)) {
    $ph = implode(',', array_fill(0, count($studentIds), '?'));
    $scStmt = $pdo->prepare(
        "SELECT student_id, examination_id, exam_name, exam_start_date, subject_name, subject_code, percentage
         FROM v_exam_results_summary
         WHERE student_id IN ({$ph})
         ORDER BY exam_start_date ASC, examination_id ASC"
    );
    $scStmt->execute($studentIds);
    $examScores = $scStmt->fetchAll();
}

$payload = [
    'attendance_threshold' => $threshold,
    'passing_percentage'   => $passingPct,
    'students'             => $students,
    'exam_scores'          => $examScores,
];

$pythonBin = resolve_python_binary();
if (!$pythonBin || !file_exists(PYTHON_SCRIPT_PATH)) {
    json_response([
        'success' => false,
        'message' => 'Python 3 executable not found on server PATH. Configure PYTHON_BIN_CANDIDATES in config/app.php.',
    ], 500);
}

$cmd = escapeshellarg($pythonBin) . ' ' . escapeshellarg(PYTHON_SCRIPT_PATH) . ' --stdin';
if ($export) {
    $cmd .= ' --export-dir ' . escapeshellarg(REPORTS_DIR);
}

$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];

$process = proc_open($cmd, $descriptors, $pipes, ROOT_PATH);
if (!is_resource($process)) {
    json_response(['success' => false, 'message' => 'Failed to start Python analytics engine.'], 500);
}

fwrite($pipes[0], json_encode($payload));
fclose($pipes[0]);

$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);

$exitCode = proc_close($process);
if ($exitCode !== 0) {
    json_response([
        'success' => false,
        'message' => 'Python engine error: ' . ($stderr ?: $stdout),
    ], 500);
}

$decoded = json_decode((string) $stdout, true);
if (!is_array($decoded) || empty($decoded['success'])) {
    json_response([
        'success' => false,
        'message' => 'Invalid output from Python analytics engine.',
    ], 500);
}

json_response(['success' => true, 'analytics' => $decoded]);
