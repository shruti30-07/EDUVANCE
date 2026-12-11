<?php
/**
 * EDUVANCE – Student Dashboard (Strictly scoped to own academic records)
 */
declare(strict_types=1);
require_auth(['student']);

$studentId = (int) ($user['meta']['student_id'] ?? 0);
$sessionId = (int) $currentSession['id'];
$currency = $settings['currency_symbol'] ?? '₹';
$threshold = (float) ($settings['attendance_alert_threshold'] ?? 75);

$profileStmt = $pdo->prepare("SELECT * FROM v_student_profiles WHERE student_id = ? LIMIT 1");
$profileStmt->execute([$studentId]);
$student = $profileStmt->fetch();

$attStmt = $pdo->prepare("SELECT * FROM v_attendance_summary WHERE enrollment_id = ? LIMIT 1");
$attStmt->execute([(int)($student['enrollment_id'] ?? 0)]);
$att = $attStmt->fetch() ?: ['total_days' => 0, 'present_days' => 0, 'absent_days' => 0, 'late_days' => 0, 'attendance_percentage' => 0];

$examStmt = $pdo->prepare(
    "SELECT examination_id, exam_name, ROUND(AVG(percentage), 1) AS avg_pct
     FROM v_exam_results_summary WHERE student_id = ?
     GROUP BY examination_id, exam_name, exam_start_date
     ORDER BY exam_start_date ASC"
);
$examStmt->execute([$studentId]);
$examTrend = $examStmt->fetchAll();
$latestAvg = !empty($examTrend) ? (float) end($examTrend)['avg_pct'] : 0.0;
$latestGrade = calculate_grade($latestAvg);

$feeStmt = $pdo->prepare(
    "SELECT COALESCE(SUM(GREATEST(balance_due, 0)), 0) AS pending,
            MIN(CASE WHEN status IN ('unpaid','partial','overdue') THEN due_date END) AS next_due
     FROM v_student_fee_summary WHERE student_id = ?"
);
$feeStmt->execute([$studentId]);
$feeSum = $feeStmt->fetch() ?: ['pending' => 0, 'next_due' => null];

$todayName = date('l');
$ttStmt = $pdo->prepare(
    "SELECT tt.*, sub.subject_name, u.full_name AS teacher_name
     FROM timetables tt
     JOIN subjects sub ON sub.id = tt.subject_id
     JOIN teachers t ON t.id = tt.teacher_id
     JOIN users u ON u.id = t.user_id
     WHERE tt.section_id = ? AND tt.session_id = ? AND tt.day_of_week = ?
     ORDER BY tt.period_number ASC"
);
$ttStmt->execute([(int)($student['section_id'] ?? 0), $sessionId, $todayName]);
$todayClasses = $ttStmt->fetchAll();

$annStmt = $pdo->prepare(
    "SELECT a.title, a.content, a.priority, a.created_at
     FROM announcements a
     WHERE a.audience IN ('all','students') OR (a.audience = 'class' AND a.target_class_id = ?)
     ORDER BY a.created_at DESC LIMIT 4"
);
$annStmt->execute([(int)($student['class_id'] ?? 0)]);
$announcements = $annStmt->fetchAll();
?>

<?php if ((int)$att['total_days'] > 0 && (float)$att['attendance_percentage'] < $threshold): ?>
<div class="alert alert-danger border-0 shadow-sm rounded-4 d-flex align-items-center gap-3 mb-4">
  <i class="bi bi-exclamation-octagon-fill fs-4"></i>
  <div>
    <strong>Low Attendance Warning:</strong> Your attendance is <strong><?= e((string)$att['attendance_percentage']) ?>%</strong>, which is below the required <?= e((string)$threshold) ?>% minimum.
  </div>
</div>
<?php endif; ?>

<?php if ((float)$feeSum['pending'] > 0): ?>
<div class="alert alert-warning border-0 shadow-sm rounded-4 d-flex align-items-center justify-content-between mb-4">
  <div>
    <i class="bi bi-credit-card-2-front-fill me-2"></i>
    <strong>Fee Due Reminder:</strong> Pending balance of <strong><?= e(format_currency((float)$feeSum['pending'], $currency)) ?></strong>
    <?php if ($feeSum['next_due']): ?> (Due <?= e(format_date_human($feeSum['next_due'])) ?>)<?php endif; ?>.
  </div>
  <a href="<?= e(asset_url('index.php?page=fees')) ?>" class="btn btn-sm btn-warning fw-semibold">View Invoices</a>
</div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <div class="col-sm-6 col-xl-3">
    <div class="kpi-card h-100">
      <div>
        <div class="kpi-label">Class &amp; Roll</div>
        <div class="kpi-value mt-1" style="font-size:1.25rem;"><?= e(($student['class_name'] ?? '—') . ' ' . ($student['section_name'] ?? '')) ?></div>
        <small class="text-muted">Roll #<?= (int)($student['roll_number'] ?? 0) ?> &bull; <?= e($student['admission_no'] ?? '') ?></small>
      </div>
      <span class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-mortarboard-fill"></i></span>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="kpi-card h-100">
      <div>
        <div class="kpi-label">My Attendance</div>
        <div class="kpi-value mt-1 <?= (float)$att['attendance_percentage'] < $threshold ? 'text-danger' : 'text-teal' ?>"><?= e((string)$att['attendance_percentage']) ?>%</div>
        <small class="text-muted"><?= (int)$att['present_days'] + (int)$att['late_days'] ?> / <?= (int)$att['total_days'] ?> days</small>
      </div>
      <span class="kpi-icon bg-teal-soft text-teal"><i class="bi bi-calendar2-check-fill"></i></span>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="kpi-card h-100">
      <div>
        <div class="kpi-label">Latest Exam Avg</div>
        <div class="kpi-value mt-1"><?= $latestAvg ?>% <span class="badge bg-<?= e($latestGrade['badge']) ?> fs-6"><?= e($latestGrade['grade']) ?></span></div>
        <small class="text-muted"><a href="<?= e(asset_url('index.php?page=report_card')) ?>" class="text-decoration-none">Open Report Card</a></small>
      </div>
      <span class="kpi-icon bg-info-subtle text-info"><i class="bi bi-award-fill"></i></span>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="kpi-card h-100">
      <div>
        <div class="kpi-label">Pending Fees</div>
        <div class="kpi-value mt-1 <?= (float)$feeSum['pending'] > 0 ? 'text-danger' : 'text-success' ?>"><?= e(format_currency((float)$feeSum['pending'], $currency)) ?></div>
        <small class="text-muted"><a href="<?= e(asset_url('index.php?page=fees')) ?>" class="text-decoration-none">Payment history</a></small>
      </div>
      <span class="kpi-icon bg-warning-subtle text-warning"><i class="bi bi-wallet2"></i></span>
    </div>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-7">
    <div class="edu-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h3 class="h6 fw-bold text-navy mb-0">My Exam Performance Trajectory</h3>
        <a href="<?= e(asset_url('index.php?page=analytics')) ?>" class="btn btn-sm btn-outline-primary">Python Insights</a>
      </div>
      <div style="height:240px;"><canvas id="studentExamChart"></canvas></div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="edu-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h3 class="h6 fw-bold text-navy mb-0">Today's Classes (<?= e($todayName) ?>)</h3>
        <a href="<?= e(asset_url('index.php?page=timetable')) ?>" class="small text-decoration-none">Weekly schedule</a>
      </div>
      <?php if (empty($todayClasses)): ?>
        <div class="empty-state py-4">No classes scheduled today.</div>
      <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($todayClasses as $tc): ?>
            <div class="list-group-item px-0 d-flex justify-content-between align-items-center">
              <div>
                <div class="small fw-bold text-navy">P<?= (int)$tc['period_number'] ?>: <?= e($tc['subject_name']) ?></div>
                <div class="text-muted" style="font-size:0.76rem;"><?= e($tc['teacher_name']) ?> &bull; Room <?= e($tc['room_number']) ?></div>
              </div>
              <span class="badge bg-light text-primary border"><?= e(substr($tc['start_time'],0,5)) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-12">
    <div class="edu-card p-3">
      <h3 class="h6 fw-bold text-navy mb-3"><i class="bi bi-megaphone-fill text-primary me-2"></i>Relevant Announcements</h3>
      <div class="row g-3">
        <?php foreach ($announcements as $ann): ?>
          <div class="col-md-6">
            <div class="p-3 rounded-3 border bg-light h-100">
              <div class="d-flex justify-content-between align-items-center mb-1">
                <strong class="small text-navy"><?= e($ann['title']) ?></strong>
                <span class="badge bg-white text-secondary border"><?= e(ucfirst($ann['priority'])) ?></span>
              </div>
              <p class="small text-muted mb-0"><?= e($ann['content']) ?></p>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<?php
$trendJson = json_encode($examTrend);
$pageScript = <<<JS
$(function () {
  const trend = {$trendJson};
  if (trend.length) {
    new Chart(document.getElementById('studentExamChart'), {
      type: 'line',
      data: {
        labels: trend.map(t => t.exam_name),
        datasets: [{
          label: 'Exam Average %',
          data: trend.map(t => Number(t.avg_pct)),
          borderColor: '#1E4ED8',
          backgroundColor: 'rgba(30,78,216,0.12)',
          fill: true,
          tension: 0.35,
          pointRadius: 5,
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: { y: { min: 0, max: 100 } }
      }
    });
  }
});
JS;
?>
