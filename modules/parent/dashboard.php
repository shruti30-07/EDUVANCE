<?php
/**
 * EDUVANCE – Parent Portal Dashboard (Monitor Linked Children)
 */
declare(strict_types=1);
require_auth(['parent']);

$parentId = (int) ($user['meta']['parent_id'] ?? 0);
$sessionId = (int) $currentSession['id'];
$currency = $settings['currency_symbol'] ?? '₹';
$threshold = (float) ($settings['attendance_alert_threshold'] ?? 75);

$childIds = parent_child_student_ids($pdo, $parentId);
$children = [];
if (!empty($childIds)) {
    $ph = implode(',', array_fill(0, count($childIds), '?'));
    $st = $pdo->prepare("SELECT * FROM v_student_profiles WHERE student_id IN ({$ph}) ORDER BY numeric_level DESC");
    $st->execute($childIds);
    $children = $st->fetchAll();
}

$selectedChildId = (int) ($_GET['child_id'] ?? ($children[0]['student_id'] ?? 0));
$activeChild = null;
foreach ($children as $c) {
    if ((int) $c['student_id'] === $selectedChildId) {
        $activeChild = $c;
        break;
    }
}
if (!$activeChild && !empty($children)) {
    $activeChild = $children[0];
    $selectedChildId = (int) $activeChild['student_id'];
}
?>

<?php if (!$activeChild): ?>
  <div class="edu-card p-5 text-center">
    <div class="empty-state-icon"><i class="bi bi-people"></i></div>
    <h3 class="h5 fw-bold text-navy">No Linked Students</h3>
    <p class="text-muted mb-0">No student profiles are currently linked to your parent account. Please contact the school administrator.</p>
  </div>
<?php else: ?>
  <?php
    $attStmt = $pdo->prepare("SELECT * FROM v_attendance_summary WHERE enrollment_id = ? LIMIT 1");
    $attStmt->execute([(int)$activeChild['enrollment_id']]);
    $att = $attStmt->fetch() ?: ['total_days' => 0, 'present_days' => 0, 'absent_days' => 0, 'late_days' => 0, 'attendance_percentage' => 0];

    $feeStmt = $pdo->prepare(
        "SELECT * FROM v_student_fee_summary WHERE student_id = ? ORDER BY FIELD(status,'overdue','unpaid','partial','paid'), due_date ASC"
    );
    $feeStmt->execute([$selectedChildId]);
    $childFees = $feeStmt->fetchAll();
    $pendingTotal = array_sum(array_map(fn($f) => max(0, (float)$f['balance_due']), $childFees));

    $examStmt = $pdo->prepare(
        "SELECT examination_id, exam_name, ROUND(AVG(percentage), 1) AS avg_pct, SUM(marks_obtained) AS total_obt, SUM(max_marks) AS total_max
         FROM v_exam_results_summary WHERE student_id = ?
         GROUP BY examination_id, exam_name, exam_start_date
         ORDER BY exam_start_date DESC"
    );
    $examStmt->execute([$selectedChildId]);
    $childExams = $examStmt->fetchAll();
    $latestPct = !empty($childExams) ? (float)$childExams[0]['avg_pct'] : 0.0;
    $latestGrade = calculate_grade($latestPct);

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
    $ttStmt->execute([(int)$activeChild['section_id'], $sessionId, $todayName]);
    $todaySlots = $ttStmt->fetchAll();

    $annList = $pdo->query(
        "SELECT title, content, priority, created_at FROM announcements WHERE audience IN ('all','parents') ORDER BY created_at DESC LIMIT 4"
    )->fetchAll();
  ?>

  <!-- Child Switcher Header -->
  <div class="edu-card p-3 mb-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
    <div class="d-flex align-items-center gap-3">
      <img src="<?= e(student_avatar_url($activeChild['photo_path'], $activeChild['full_name'])) ?>" alt="" class="rounded-circle border" width="52" height="52">
      <div>
        <h2 class="h5 fw-bold text-navy mb-0"><?= e($activeChild['full_name']) ?></h2>
        <div class="small text-muted"><?= e($activeChild['admission_no']) ?> &bull; <?= e($activeChild['class_name'] . ' ' . $activeChild['section_name']) ?> &bull; Roll #<?= (int)$activeChild['roll_number'] ?></div>
      </div>
    </div>

    <?php if (count($children) > 1): ?>
      <div class="d-flex align-items-center gap-2">
        <span class="small fw-semibold text-muted">Switch Child:</span>
        <div class="btn-group" role="group" aria-label="Select linked child">
          <?php foreach ($children as $ch): ?>
            <a
              href="<?= e(asset_url('index.php?page=dashboard&child_id=' . (int)$ch['student_id'])) ?>"
              class="btn btn-sm <?= (int)$ch['student_id'] === $selectedChildId ? 'btn-primary' : 'btn-outline-primary' ?>"
            >
              <?= e($ch['full_name']) ?> (<?= e($ch['class_name']) ?>)
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <!-- Alerts -->
  <?php if ((int)$att['total_days'] > 0 && (float)$att['attendance_percentage'] < $threshold): ?>
    <div class="alert alert-danger border-0 shadow-sm rounded-4 mb-3">
      <i class="bi bi-exclamation-triangle-fill me-2"></i>
      <strong>Attendance Alert:</strong> <?= e($activeChild['full_name']) ?>'s attendance is <strong><?= e((string)$att['attendance_percentage']) ?>%</strong> (below <?= e((string)$threshold) ?>%).
    </div>
  <?php endif; ?>

  <?php if ($pendingTotal > 0): ?>
    <div class="alert alert-warning border-0 shadow-sm rounded-4 d-flex justify-content-between align-items-center mb-4">
      <div>
        <i class="bi bi-cash-coin me-2"></i>
        <strong>Fee Due Reminder:</strong> Pending fee balance of <strong><?= e(format_currency($pendingTotal, $currency)) ?></strong>.
      </div>
      <a href="<?= e(asset_url('index.php?page=fees&student_id=' . $selectedChildId)) ?>" class="btn btn-sm btn-warning fw-semibold">View Invoices</a>
    </div>
  <?php endif; ?>

  <!-- KPI Row -->
  <div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
      <div class="kpi-card h-100">
        <div>
          <div class="kpi-label">Attendance</div>
          <div class="kpi-value mt-1 <?= (float)$att['attendance_percentage'] < $threshold ? 'text-danger' : 'text-teal' ?>"><?= e((string)$att['attendance_percentage']) ?>%</div>
          <small class="text-muted"><a href="<?= e(asset_url('index.php?page=attendance&student_id=' . $selectedChildId)) ?>" class="text-decoration-none">Detailed log</a></small>
        </div>
        <span class="kpi-icon bg-teal-soft text-teal"><i class="bi bi-calendar-check-fill"></i></span>
      </div>
    </div>
    <div class="col-sm-6 col-xl-3">
      <div class="kpi-card h-100">
        <div>
          <div class="kpi-label">Latest Exam Score</div>
          <div class="kpi-value mt-1"><?= $latestPct ?>% <span class="badge bg-<?= e($latestGrade['badge']) ?> fs-6"><?= e($latestGrade['grade']) ?></span></div>
          <small class="text-muted"><a href="<?= e(asset_url('index.php?page=report_card&student_id=' . $selectedChildId)) ?>" class="text-decoration-none">Print Report Card</a></small>
        </div>
        <span class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-award-fill"></i></span>
      </div>
    </div>
    <div class="col-sm-6 col-xl-3">
      <div class="kpi-card h-100">
        <div>
          <div class="kpi-label">Pending Fees</div>
          <div class="kpi-value mt-1 <?= $pendingTotal > 0 ? 'text-danger' : 'text-success' ?>"><?= e(format_currency($pendingTotal, $currency)) ?></div>
          <small class="text-muted"><a href="<?= e(asset_url('index.php?page=fees&student_id=' . $selectedChildId)) ?>" class="text-decoration-none">View receipts</a></small>
        </div>
        <span class="kpi-icon bg-warning-subtle text-warning"><i class="bi bi-credit-card-fill"></i></span>
      </div>
    </div>
    <div class="col-sm-6 col-xl-3">
      <div class="kpi-card h-100">
        <div>
          <div class="kpi-label">Python Analytics</div>
          <div class="kpi-value mt-1" style="font-size:1.15rem;">Track Trend</div>
          <small class="text-muted"><a href="<?= e(asset_url('index.php?page=analytics')) ?>" class="text-decoration-none">View progress &rarr;</a></small>
        </div>
        <span class="kpi-icon bg-info-subtle text-info"><i class="bi bi-cpu-fill"></i></span>
      </div>
    </div>
  </div>

  <!-- Details Grid -->
  <div class="row g-3">
    <div class="col-lg-6">
      <div class="edu-card p-3 h-100">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h3 class="h6 fw-bold text-navy mb-0">Examination Results</h3>
          <a href="<?= e(asset_url('index.php?page=report_card&student_id=' . $selectedChildId)) ?>" class="btn btn-sm btn-outline-primary">Full Report Card</a>
        </div>
        <div class="table-wrapper">
          <table class="table table-hover align-middle">
            <thead><tr><th>Examination</th><th>Marks</th><th>Average</th><th>Grade</th></tr></thead>
            <tbody>
              <?php foreach ($childExams as $ex): $gr = calculate_grade((float)$ex['avg_pct']); ?>
                <tr>
                  <td><strong><?= e($ex['exam_name']) ?></strong></td>
                  <td><?= e((string)$ex['total_obt']) ?> / <?= e((string)$ex['total_max']) ?></td>
                  <td><?= e((string)$ex['avg_pct']) ?>%</td>
                  <td><span class="badge bg-<?= e($gr['badge']) ?>"><?= e($gr['grade']) ?></span></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="col-lg-6">
      <div class="edu-card p-3 h-100">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h3 class="h6 fw-bold text-navy mb-0">Today's Timetable (<?= e($todayName) ?>)</h3>
          <a href="<?= e(asset_url('index.php?page=timetable&student_id=' . $selectedChildId)) ?>" class="small text-decoration-none">Weekly timetable</a>
        </div>
        <?php if (empty($todaySlots)): ?>
          <div class="empty-state py-4">No classes scheduled for <?= e($todayName) ?>.</div>
        <?php else: ?>
          <div class="list-group list-group-flush">
            <?php foreach ($todaySlots as $sl): ?>
              <div class="list-group-item px-0 d-flex justify-content-between align-items-center">
                <div>
                  <div class="small fw-bold text-navy">Period <?= (int)$sl['period_number'] ?>: <?= e($sl['subject_name']) ?></div>
                  <div class="text-muted" style="font-size:0.75rem;"><?= e($sl['teacher_name']) ?> &bull; Room <?= e($sl['room_number']) ?></div>
                </div>
                <span class="badge bg-light text-primary border"><?= e(substr($sl['start_time'],0,5)) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="col-12">
      <div class="edu-card p-3">
        <h3 class="h6 fw-bold text-navy mb-3"><i class="bi bi-megaphone-fill text-primary me-2"></i>School Announcements</h3>
        <div class="row g-3">
          <?php foreach ($annList as $ann): ?>
            <div class="col-md-6">
              <div class="p-3 rounded-3 border bg-light h-100">
                <div class="d-flex justify-content-between mb-1">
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
<?php endif; ?>
