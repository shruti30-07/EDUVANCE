<?php
/**
 * EDUVANCE – Printable & Downloadable Student Performance Report Card
 */
declare(strict_types=1);
require_auth(['admin', 'teacher', 'student', 'parent']);

$sessionId = (int) $currentSession['id'];
$requestedStudentId = (int) ($_GET['student_id'] ?? 0);
$requestedExamId    = (int) ($_GET['exam_id'] ?? 0);

// Resolve accessible students list for selector
$accessibleStudents = [];
if ($user['role'] === 'student') {
    $requestedStudentId = (int) ($user['meta']['student_id'] ?? 0);
} elseif ($user['role'] === 'parent') {
    $cids = parent_child_student_ids($pdo, (int) ($user['meta']['parent_id'] ?? 0));
    if (!empty($cids)) {
        $ph = implode(',', array_fill(0, count($cids), '?'));
        $st = $pdo->prepare("SELECT student_id, full_name, admission_no, class_name, section_name FROM v_student_profiles WHERE student_id IN ({$ph})");
        $st->execute($cids);
        $accessibleStudents = $st->fetchAll();
        if ($requestedStudentId <= 0 || !in_array($requestedStudentId, $cids, true)) {
            $requestedStudentId = (int) ($accessibleStudents[0]['student_id'] ?? 0);
        }
    }
} elseif ($user['role'] === 'teacher') {
    $tid = (int) ($user['meta']['teacher_id'] ?? 0);
    $st = $pdo->prepare(
        "SELECT DISTINCT vp.student_id, vp.full_name, vp.admission_no, vp.class_name, vp.section_name
         FROM v_student_profiles vp
         JOIN teacher_subjects ts ON ts.section_id = vp.section_id AND ts.session_id = vp.session_id
         WHERE ts.teacher_id = ? AND vp.session_id = ? ORDER BY vp.class_name, vp.full_name"
    );
    $st->execute([$tid, $sessionId]);
    $accessibleStudents = $st->fetchAll();
    if ($requestedStudentId <= 0 && !empty($accessibleStudents)) {
        $requestedStudentId = (int) $accessibleStudents[0]['student_id'];
    }
} else {
    $accessibleStudents = $pdo->query("SELECT student_id, full_name, admission_no, class_name, section_name FROM v_student_profiles WHERE student_status='active' ORDER BY numeric_level, full_name")->fetchAll();
    if ($requestedStudentId <= 0 && !empty($accessibleStudents)) {
        $requestedStudentId = (int) $accessibleStudents[0]['student_id'];
    }
}

if ($requestedStudentId > 0 && !user_can_access_student($pdo, $user, $requestedStudentId, $sessionId)) {
    include ROOT_PATH . '/modules/shared/unauthorized.php';
    return;
}

$student = null;
if ($requestedStudentId > 0) {
    $st = $pdo->prepare("SELECT * FROM v_student_profiles WHERE student_id = ? LIMIT 1");
    $st->execute([$requestedStudentId]);
    $student = $st->fetch();
}

$examsList = $pdo->prepare("SELECT id, exam_name FROM examinations WHERE session_id = ? AND is_published = 1 ORDER BY start_date DESC");
$examsList->execute([$sessionId]);
$examsList = $examsList->fetchAll();
if ($requestedExamId <= 0 && !empty($examsList)) {
    $requestedExamId = (int) $examsList[0]['id'];
}

$marksRows = [];
$attSummary = ['attendance_percentage' => 0, 'present_days' => 0, 'late_days' => 0, 'total_days' => 0];
$examName = 'Selected Examination';
foreach ($examsList as $ex) {
    if ((int)$ex['id'] === $requestedExamId) {
        $examName = $ex['exam_name'];
        break;
    }
}

if ($student && $requestedExamId > 0) {
    $mStmt = $pdo->prepare(
        "SELECT * FROM v_exam_results_summary WHERE student_id = ? AND examination_id = ? ORDER BY subject_name"
    );
    $mStmt->execute([$requestedStudentId, $requestedExamId]);
    $marksRows = $mStmt->fetchAll();

    $aStmt = $pdo->prepare("SELECT * FROM v_attendance_summary WHERE enrollment_id = ? LIMIT 1");
    $aStmt->execute([(int)$student['enrollment_id']]);
    $attSummary = $aStmt->fetch() ?: $attSummary;
}

$totalObtained = array_sum(array_map(fn($r) => (float)$r['marks_obtained'], $marksRows));
$totalMax      = array_sum(array_map(fn($r) => (float)$r['max_marks'], $marksRows));
$overallPct    = $totalMax > 0 ? round(($totalObtained / $totalMax) * 100, 2) : 0.0;
$overallGrade  = calculate_grade($overallPct);
?>

<!-- Filter / Print Toolbar -->
<div class="edu-card p-3 mb-4 no-print">
  <form method="GET" action="<?= e(asset_url('index.php')) ?>" class="row g-2 align-items-end">
    <input type="hidden" name="page" value="report_card">
    <?php if (!empty($accessibleStudents)): ?>
      <div class="col-md-4">
        <label class="form-label small fw-semibold mb-1">Student</label>
        <select name="student_id" class="form-select form-select-sm" onchange="this.form.submit()">
          <?php foreach ($accessibleStudents as $as): ?>
            <option value="<?= (int)$as['student_id'] ?>" <?= (int)$as['student_id'] === $requestedStudentId ? 'selected' : '' ?>>
              <?= e($as['full_name']) ?> (<?= e($as['class_name'] . ' ' . $as['section_name']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>
    <div class="col-md-4">
      <label class="form-label small fw-semibold mb-1">Examination</label>
      <select name="exam_id" class="form-select form-select-sm" onchange="this.form.submit()">
        <?php foreach ($examsList as $ex): ?>
          <option value="<?= (int)$ex['id'] ?>" <?= (int)$ex['id'] === $requestedExamId ? 'selected' : '' ?>><?= e($ex['exam_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-4 text-md-end">
      <button type="button" class="btn btn-sm btn-primary" onclick="window.print()">
        <i class="bi bi-printer-fill me-1"></i> Print / Save Report Card (PDF)
      </button>
    </div>
  </form>
</div>

<?php if (!$student): ?>
  <div class="edu-card p-5 text-center text-muted">No student profile selected.</div>
<?php else: ?>
  <article class="report-card-sheet">
    <!-- School Letterhead -->
    <div class="d-flex flex-wrap justify-content-between align-items-center border-bottom pb-3 mb-4">
      <div class="d-flex align-items-center gap-3">
        <div class="brand-mark text-white" style="width:52px;height:52px;"><i class="bi bi-mortarboard-fill"></i></div>
        <div>
          <h2 class="h4 fw-bold text-navy mb-0"><?= e($settings['school_name'] ?? 'Eduvance International Academy') ?></h2>
          <div class="small text-muted"><?= e($settings['school_address'] ?? '') ?> &bull; <?= e($settings['school_phone'] ?? '') ?></div>
        </div>
      </div>
      <div class="text-md-end mt-2 mt-md-0">
        <span class="badge bg-navy text-white px-3 py-2 fs-6">OFFICIAL REPORT CARD</span>
        <div class="small text-muted mt-1">Session: <strong><?= e($currentSession['session_name']) ?></strong> &bull; <?= e($examName) ?></div>
      </div>
    </div>

    <!-- Student Information -->
    <div class="row g-3 align-items-center bg-light rounded-4 p-3 mb-4 border">
      <div class="col-auto">
        <img src="<?= e(student_avatar_url($student['photo_path'], $student['full_name'])) ?>" alt="" class="rounded-circle border" width="72" height="72">
      </div>
      <div class="col">
        <div class="row g-2 small">
          <div class="col-md-4"><span class="text-muted d-block">Student Name</span><strong class="fs-6 text-navy"><?= e($student['full_name']) ?></strong></div>
          <div class="col-md-3"><span class="text-muted d-block">Admission No</span><strong class="font-monospace"><?= e($student['admission_no']) ?></strong></div>
          <div class="col-md-3"><span class="text-muted d-block">Class &amp; Section</span><strong><?= e($student['class_name'] . ' – ' . $student['section_name']) ?></strong></div>
          <div class="col-md-2"><span class="text-muted d-block">Roll Number</span><strong>#<?= (int)$student['roll_number'] ?></strong></div>
        </div>
      </div>
    </div>

    <!-- Subject-Wise Marks Table -->
    <?php if (empty($marksRows)): ?>
      <div class="empty-state py-4">No marks have been published for this student in <?= e($examName) ?>.</div>
    <?php else: ?>
      <div class="table-responsive mb-4">
        <table class="table table-bordered align-middle">
          <thead class="table-light">
            <tr>
              <th>Subject Code</th>
              <th>Subject Name</th>
              <th class="text-center">Max Marks</th>
              <th class="text-center">Pass Marks</th>
              <th class="text-center">Marks Obtained</th>
              <th class="text-center">Percentage</th>
              <th class="text-center">Grade</th>
              <th>Teacher Remarks</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($marksRows as $mr):
              $sg = calculate_grade((float)$mr['percentage']);
              $passed = !$mr['is_absent'] && ((float)$mr['marks_obtained'] >= (float)$mr['pass_marks']);
            ?>
              <tr>
                <td class="font-monospace small"><?= e($mr['subject_code']) ?></td>
                <td><strong><?= e($mr['subject_name']) ?></strong></td>
                <td class="text-center"><?= number_format((float)$mr['max_marks'], 0) ?></td>
                <td class="text-center"><?= number_format((float)$mr['pass_marks'], 0) ?></td>
                <td class="text-center fw-bold <?= $passed ? 'text-navy' : 'text-danger' ?>">
                  <?= $mr['is_absent'] ? 'AB' : number_format((float)$mr['marks_obtained'], 1) ?>
                </td>
                <td class="text-center"><?= number_format((float)$mr['percentage'], 1) ?>%</td>
                <td class="text-center"><span class="badge bg-<?= e($sg['badge']) ?>"><?= e($sg['grade']) ?></span></td>
                <td class="small text-muted"><?= e($mr['teacher_remarks'] ?: $sg['remark']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot class="table-light fw-bold">
            <tr>
              <td colspan="2" class="text-end">GRAND TOTAL</td>
              <td class="text-center"><?= number_format($totalMax, 0) ?></td>
              <td></td>
              <td class="text-center text-primary"><?= number_format($totalObtained, 1) ?></td>
              <td class="text-center text-primary"><?= number_format($overallPct, 2) ?>%</td>
              <td class="text-center"><span class="badge bg-<?= e($overallGrade['badge']) ?> fs-6"><?= e($overallGrade['grade']) ?></span></td>
              <td><?= e($overallGrade['remark']) ?></td>
            </tr>
          </tfoot>
        </table>
      </div>

      <!-- Summary KPI Strip -->
      <div class="row g-3 mb-4">
        <div class="col-md-3">
          <div class="p-3 border rounded-3 text-center">
            <div class="small text-muted">Total Marks</div>
            <div class="h5 fw-bold text-navy mb-0"><?= number_format($totalObtained, 1) ?> / <?= number_format($totalMax, 0) ?></div>
          </div>
        </div>
        <div class="col-md-3">
          <div class="p-3 border rounded-3 text-center">
            <div class="small text-muted">Aggregate Percentage</div>
            <div class="h5 fw-bold text-primary mb-0"><?= number_format($overallPct, 2) ?>%</div>
          </div>
        </div>
        <div class="col-md-3">
          <div class="p-3 border rounded-3 text-center">
            <div class="small text-muted">Overall Grade</div>
            <div class="h5 fw-bold text-teal mb-0"><?= e($overallGrade['grade']) ?> (<?= e($overallGrade['remark']) ?>)</div>
          </div>
        </div>
        <div class="col-md-3">
          <div class="p-3 border rounded-3 text-center">
            <div class="small text-muted">Attendance Record</div>
            <div class="h5 fw-bold text-navy mb-0"><?= e((string)$attSummary['attendance_percentage']) ?>%</div>
          </div>
        </div>
      </div>

      <div class="d-flex justify-content-between pt-4 mt-4 border-top small text-muted">
        <div>
          <div class="fw-semibold text-navy">Class Teacher Remarks:</div>
          <div><?= e($overallPct >= 80 ? 'Commendable consistency and academic discipline. Keep aiming higher.' : ($overallPct >= 60 ? 'Steady progress; focus on strengthening weaker analytical topics.' : 'Needs structured practice and regular attendance monitoring.')) ?></div>
        </div>
        <div class="text-end">
          <div class="mt-3 pt-2 border-top px-4">Principal / Controller Signature</div>
        </div>
      </div>
    <?php endif; ?>
  </article>
<?php endif; ?>
