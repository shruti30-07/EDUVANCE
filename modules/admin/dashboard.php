<?php
/**
 * EDUVANCE – Admin Dashboard (Dynamic AJAX KPIs + 4 Chart.js Charts + Live Feeds)
 */
declare(strict_types=1);
require_auth(['admin']);

$sessionId = (int) $currentSession['id'];
$currency = $settings['currency_symbol'] ?? '₹';
$threshold = (float) ($settings['attendance_alert_threshold'] ?? 75);

// Recent Admissions
$recentAdmissions = $pdo->query(
    "SELECT student_id, admission_no, full_name, class_name, section_name, admission_date, photo_path
     FROM v_student_profiles WHERE student_status = 'active'
     ORDER BY admission_date DESC, student_id DESC LIMIT 5"
)->fetchAll();

// Recent Fee Payments
$recentPayments = $pdo->query(
    "SELECT fp.id, fp.receipt_no, fp.amount_paid, fp.payment_date, fp.payment_mode, vp.full_name, fs.fee_title
     FROM fee_payments fp
     JOIN student_fees sf ON sf.id = fp.student_fee_id
     JOIN fee_structures fs ON fs.id = sf.fee_structure_id
     JOIN v_student_profiles vp ON vp.enrollment_id = sf.enrollment_id
     ORDER BY fp.payment_date DESC, fp.id DESC LIMIT 5"
)->fetchAll();

// Upcoming Examinations
$upcomingExams = $pdo->prepare(
    "SELECT exam_name, exam_type, start_date, end_date
     FROM examinations WHERE session_id = ? AND end_date >= CURDATE()
     ORDER BY start_date ASC LIMIT 4"
);
$upcomingExams->execute([$sessionId]);
$upcomingExams = $upcomingExams->fetchAll();

// Announcements
$announcements = $pdo->query(
    "SELECT a.title, a.priority, a.audience, a.created_at, u.full_name AS author
     FROM announcements a JOIN users u ON u.id = a.created_by
     ORDER BY a.created_at DESC LIMIT 4"
)->fetchAll();

// Low Attendance Count & Pending Due Alerts
$lowAttCountStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM v_attendance_summary WHERE session_id = ? AND total_days > 0 AND attendance_percentage < ?"
);
$lowAttCountStmt->execute([$sessionId, $threshold]);
$lowAttCount = (int) $lowAttCountStmt->fetchColumn();

$dueSoonCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM student_fees WHERE status IN ('unpaid','partial','overdue')"
)->fetchColumn();
?>

<!-- Alert Banners -->
<?php if ($lowAttCount > 0 || $dueSoonCount > 0): ?>
<div class="row g-3 mb-4">
  <?php if ($lowAttCount > 0): ?>
  <div class="col-md-6">
    <div class="alert alert-warning border-0 shadow-sm rounded-4 d-flex align-items-center justify-content-between mb-0">
      <div class="d-flex align-items-center gap-3">
        <span class="fs-4 text-warning"><i class="bi bi-exclamation-triangle-fill"></i></span>
        <div>
          <strong class="d-block text-navy">Attendance Alert: <?= $lowAttCount ?> student(s) below <?= e((string)$threshold) ?>%</strong>
          <small class="text-muted">Review flagged students and notify parents immediately.</small>
        </div>
      </div>
      <a href="<?= e(asset_url('index.php?page=attendance_alerts')) ?>" class="btn btn-sm btn-warning fw-semibold">Inspect</a>
    </div>
  </div>
  <?php endif; ?>
  <?php if ($dueSoonCount > 0): ?>
  <div class="col-md-6">
    <div class="alert alert-info border-0 shadow-sm rounded-4 d-flex align-items-center justify-content-between mb-0">
      <div class="d-flex align-items-center gap-3">
        <span class="fs-4 text-primary"><i class="bi bi-receipt-cutoff"></i></span>
        <div>
          <strong class="d-block text-navy">Fee Reminder: <?= $dueSoonCount ?> pending/overdue invoice(s)</strong>
          <small class="text-muted">Track dues or record payments with instant receipt generation.</small>
        </div>
      </div>
      <a href="<?= e(asset_url('index.php?page=fees')) ?>" class="btn btn-sm btn-primary fw-semibold">Manage Fees</a>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<!-- Toolbar -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h2 class="h5 fw-bold text-navy mb-0">Executive Overview</h2>
    <p class="small text-muted mb-0">Real-time institutional metrics loaded via AJAX</p>
  </div>
  <div class="d-flex gap-2">
    <button type="button" class="btn btn-sm btn-light border" id="refreshDashboardBtn">
      <i class="bi bi-arrow-clockwise me-1"></i> Refresh Stats
    </button>
    <a href="<?= e(asset_url('index.php?page=analytics')) ?>" class="btn btn-sm btn-teal">
      <i class="bi bi-cpu-fill me-1"></i> Run Python Analytics
    </a>
  </div>
</div>

<!-- 6 KPI Cards -->
<div class="row g-3 mb-4">
  <div class="col-6 col-xl-2">
    <div class="kpi-card h-100">
      <div>
        <div class="kpi-label">Students</div>
        <div class="kpi-value mt-1" id="kpiStudents">—</div>
        <small class="text-muted">Active enrolled</small>
      </div>
      <span class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-mortarboard-fill"></i></span>
    </div>
  </div>
  <div class="col-6 col-xl-2">
    <div class="kpi-card h-100">
      <div>
        <div class="kpi-label">Teachers</div>
        <div class="kpi-value mt-1" id="kpiTeachers">—</div>
        <small class="text-muted">Active faculty</small>
      </div>
      <span class="kpi-icon bg-info-subtle text-info"><i class="bi bi-person-badge-fill"></i></span>
    </div>
  </div>
  <div class="col-6 col-xl-2">
    <div class="kpi-card h-100">
      <div>
        <div class="kpi-label">Sections</div>
        <div class="kpi-value mt-1" id="kpiSections">—</div>
        <small class="text-muted">Across grades</small>
      </div>
      <span class="kpi-icon bg-secondary-subtle text-secondary"><i class="bi bi-diagram-3-fill"></i></span>
    </div>
  </div>
  <div class="col-6 col-xl-2">
    <div class="kpi-card h-100">
      <div>
        <div class="kpi-label">Collected</div>
        <div class="kpi-value mt-1 text-teal" id="kpiCollected">—</div>
        <small class="text-muted">Total fee revenue</small>
      </div>
      <span class="kpi-icon bg-success-subtle text-success"><i class="bi bi-cash-stack"></i></span>
    </div>
  </div>
  <div class="col-6 col-xl-2">
    <div class="kpi-card h-100">
      <div>
        <div class="kpi-label">Pending Fees</div>
        <div class="kpi-value mt-1 text-danger" id="kpiPending">—</div>
        <small class="text-muted">Outstanding dues</small>
      </div>
      <span class="kpi-icon bg-danger-subtle text-danger"><i class="bi bi-hourglass-split"></i></span>
    </div>
  </div>
  <div class="col-6 col-xl-2">
    <div class="kpi-card h-100">
      <div>
        <div class="kpi-label">Attendance</div>
        <div class="kpi-value mt-1" id="kpiAttendance">—</div>
        <small class="text-muted" id="kpiAttDate">Latest day</small>
      </div>
      <span class="kpi-icon bg-teal-soft text-teal"><i class="bi bi-calendar2-check-fill"></i></span>
    </div>
  </div>
</div>

<!-- 4 Interactive Charts -->
<div class="row g-3 mb-4">
  <div class="col-lg-6">
    <div class="edu-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h3 class="h6 fw-bold text-navy mb-0">Student Enrollment by Grade</h3>
        <span class="badge bg-light text-secondary border">Current Session</span>
      </div>
      <div style="height:240px;"><canvas id="chartEnrollment"></canvas></div>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="edu-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h3 class="h6 fw-bold text-navy mb-0">Daily Attendance Trend (%)</h3>
        <span class="badge bg-light text-secondary border">Last 10 Days</span>
      </div>
      <div style="height:240px;"><canvas id="chartAttendance"></canvas></div>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="edu-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h3 class="h6 fw-bold text-navy mb-0">Fee Collection vs Pending (Monthly)</h3>
        <span class="badge bg-light text-secondary border"><?= e($currency) ?></span>
      </div>
      <div style="height:240px;"><canvas id="chartFees"></canvas></div>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="edu-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h3 class="h6 fw-bold text-navy mb-0">Academic Performance by Subject (%)</h3>
        <span class="badge bg-light text-secondary border">Cohort Average</span>
      </div>
      <div style="height:240px;"><canvas id="chartPerformance"></canvas></div>
    </div>
  </div>
</div>

<!-- 4 Live Database Lists -->
<div class="row g-3">
  <!-- Recent Admissions -->
  <div class="col-lg-6">
    <div class="edu-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h3 class="h6 fw-bold text-navy mb-0"><i class="bi bi-person-plus-fill text-primary me-2"></i>Recent Admissions</h3>
        <a href="<?= e(asset_url('index.php?page=students')) ?>" class="small text-decoration-none">View all</a>
      </div>
      <div class="list-group list-group-flush">
        <?php foreach ($recentAdmissions as $adm): ?>
          <div class="list-group-item px-0 d-flex align-items-center justify-content-between">
            <div class="d-flex align-items-center gap-2">
              <img src="<?= e(student_avatar_url($adm['photo_path'], $adm['full_name'])) ?>" alt="" class="rounded-circle" width="34" height="34">
              <div>
                <div class="small fw-semibold text-navy"><?= e($adm['full_name']) ?></div>
                <div class="text-muted" style="font-size:0.75rem;"><?= e($adm['admission_no']) ?> &bull; <?= e($adm['class_name'] . ' ' . $adm['section_name']) ?></div>
              </div>
            </div>
            <span class="badge bg-light text-secondary border"><?= e(format_date_human($adm['admission_date'])) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- Recent Fee Payments -->
  <div class="col-lg-6">
    <div class="edu-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h3 class="h6 fw-bold text-navy mb-0"><i class="bi bi-credit-card-fill text-teal me-2"></i>Recent Fee Payments</h3>
        <a href="<?= e(asset_url('index.php?page=fees')) ?>" class="small text-decoration-none">Manage fees</a>
      </div>
      <div class="list-group list-group-flush">
        <?php foreach ($recentPayments as $pay): ?>
          <div class="list-group-item px-0 d-flex align-items-center justify-content-between">
            <div>
              <div class="small fw-semibold text-navy"><?= e($pay['full_name']) ?> <span class="text-muted fw-normal">(<?= e($pay['receipt_no']) ?>)</span></div>
              <div class="text-muted" style="font-size:0.75rem;"><?= e($pay['fee_title']) ?> &bull; <?= e($pay['payment_mode']) ?> &bull; <?= e(format_date_human($pay['payment_date'])) ?></div>
            </div>
            <span class="badge bg-success-subtle text-success fw-semibold"><?= e(format_currency((float)$pay['amount_paid'], $currency)) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- Upcoming Examinations -->
  <div class="col-lg-6">
    <div class="edu-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h3 class="h6 fw-bold text-navy mb-0"><i class="bi bi-journal-bookmark-fill text-primary me-2"></i>Upcoming Examinations</h3>
        <a href="<?= e(asset_url('index.php?page=exams')) ?>" class="small text-decoration-none">Exam center</a>
      </div>
      <?php if (empty($upcomingExams)): ?>
        <div class="empty-state py-3">No upcoming examinations scheduled.</div>
      <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($upcomingExams as $ex): ?>
            <div class="list-group-item px-0 d-flex justify-content-between align-items-center">
              <div>
                <div class="small fw-semibold text-navy"><?= e($ex['exam_name']) ?></div>
                <div class="text-muted" style="font-size:0.75rem;"><?= e($ex['exam_type']) ?></div>
              </div>
              <span class="badge bg-primary-subtle text-primary"><?= e(format_date_human($ex['start_date'])) ?> – <?= e(format_date_human($ex['end_date'])) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- School Announcements -->
  <div class="col-lg-6">
    <div class="edu-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h3 class="h6 fw-bold text-navy mb-0"><i class="bi bi-megaphone-fill text-warning me-2"></i>School Announcements</h3>
        <a href="<?= e(asset_url('index.php?page=announcements')) ?>" class="small text-decoration-none">Notice board</a>
      </div>
      <div class="list-group list-group-flush">
        <?php foreach ($announcements as $ann): ?>
          <div class="list-group-item px-0">
            <div class="d-flex justify-content-between align-items-center">
              <strong class="small text-navy"><?= e($ann['title']) ?></strong>
              <span class="badge <?= $ann['priority']==='urgent' ? 'bg-danger' : ($ann['priority']==='important' ? 'bg-warning text-dark' : 'bg-light text-secondary border') ?>">
                <?= e(ucfirst($ann['priority'])) ?>
              </span>
            </div>
            <div class="text-muted mt-1" style="font-size:0.75rem;">By <?= e($ann['author']) ?> &bull; Audience: <?= e(ucfirst($ann['audience'])) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<?php
$currencyJs = json_encode($currency);
$pageScript = <<<JS
$(function () {
  const currency = {$currencyJs};
  const charts = {};

  function renderCharts(data) {
    const commonOpts = { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } };

    if (charts.enrollment) charts.enrollment.destroy();
    charts.enrollment = new Chart(document.getElementById('chartEnrollment'), {
      type: 'bar',
      data: {
        labels: data.enrollment.map(r => r.class_name),
        datasets: [{
          label: 'Students',
          data: data.enrollment.map(r => Number(r.cnt)),
          backgroundColor: '#1E4ED8',
          borderRadius: 8,
        }]
      },
      options: commonOpts
    });

    if (charts.attendance) charts.attendance.destroy();
    charts.attendance = new Chart(document.getElementById('chartAttendance'), {
      type: 'line',
      data: {
        labels: data.attendance.map(r => r.attendance_date),
        datasets: [{
          label: 'Attendance %',
          data: data.attendance.map(r => Number(r.pct)),
          borderColor: '#0D9488',
          backgroundColor: 'rgba(13,148,136,0.14)',
          fill: true,
          tension: 0.35,
          pointRadius: 4,
        }]
      },
      options: { ...commonOpts, scales: { y: { min: 50, max: 100 } } }
    });

    if (charts.fees) charts.fees.destroy();
    charts.fees = new Chart(document.getElementById('chartFees'), {
      type: 'bar',
      data: {
        labels: data.fees.map(r => r.fee_month),
        datasets: [
          { label: 'Collected', data: data.fees.map(r => Number(r.collected)), backgroundColor: '#10B981', borderRadius: 6 },
          { label: 'Pending',   data: data.fees.map(r => Number(r.pending)),   backgroundColor: '#F59E0B', borderRadius: 6 }
        ]
      },
      options: { responsive: true, maintainAspectRatio: false }
    });

    if (charts.performance) charts.performance.destroy();
    charts.performance = new Chart(document.getElementById('chartPerformance'), {
      type: 'bar',
      data: {
        labels: data.performance.map(r => r.subject_name),
        datasets: [{
          label: 'Avg %',
          data: data.performance.map(r => Number(r.avg_pct)),
          backgroundColor: '#0F2547',
          borderRadius: 6,
        }]
      },
      options: { ...commonOpts, indexAxis: 'y', scales: { x: { min: 0, max: 100 } } }
    });
  }

  function loadDashboardStats() {
    const \$btn = $('#refreshDashboardBtn');
    Eduvance.setBtnLoading(\$btn, true, 'Loading...');
    Eduvance.apiGet('ajax/dashboard_stats.php')
      .done(function (res) {
        if (!res.success) return;
        const k = res.kpis;
        $('#kpiStudents').text(k.total_students);
        $('#kpiTeachers').text(k.total_teachers);
        $('#kpiSections').text(k.total_sections);
        $('#kpiCollected').text(currency + Number(k.collected_fees).toLocaleString('en-IN'));
        $('#kpiPending').text(currency + Number(k.pending_fees).toLocaleString('en-IN'));
        $('#kpiAttendance').text(k.today_attendance + '%');
        $('#kpiAttDate').text('Date: ' + k.attendance_date);
        renderCharts(res.charts);
      })
      .fail(function () {
        Eduvance.toast('Unable to load dashboard statistics.', 'danger');
      })
      .always(function () {
        Eduvance.setBtnLoading(\$btn, false);
      });
  }

  $('#refreshDashboardBtn').on('click', loadDashboardStats);
  loadDashboardStats();
});
JS;
?>
