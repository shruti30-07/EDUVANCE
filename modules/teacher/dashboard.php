<?php
/**
 * EDUVANCE – Teacher Dashboard (Scoped strictly to assigned classes & subjects)
 */
declare(strict_types=1);
require_auth(['teacher']);

$teacherId = (int) ($user['meta']['teacher_id'] ?? 0);
$sessionId = (int) $currentSession['id'];
$threshold = (float) ($settings['attendance_alert_threshold'] ?? 75);

// Assigned subjects & sections
$assignStmt = $pdo->prepare(
    "SELECT ts.*, c.class_name, sec.section_name, sub.subject_code, sub.subject_name
     FROM teacher_subjects ts
     JOIN classes c ON c.id = ts.class_id
     JOIN sections sec ON sec.id = ts.section_id
     JOIN subjects sub ON sub.id = ts.subject_id
     WHERE ts.teacher_id = ? AND ts.session_id = ?
     ORDER BY c.numeric_level, sec.section_name, sub.subject_name"
);
$assignStmt->execute([$teacherId, $sessionId]);
$assignments = $assignStmt->fetchAll();

// Assigned students count
$stuCntStmt = $pdo->prepare(
    "SELECT COUNT(DISTINCT e.student_id)
     FROM enrollments e
     JOIN teacher_subjects ts ON ts.section_id = e.section_id AND ts.session_id = e.session_id
     WHERE ts.teacher_id = ? AND e.session_id = ? AND e.status = 'active'"
);
$stuCntStmt->execute([$teacherId, $sessionId]);
$assignedStudentsCount = (int) $stuCntStmt->fetchColumn();

// Low-attendance students in teacher's sections
$lowStmt = $pdo->prepare(
    "SELECT DISTINCT vp.student_id, vp.full_name, vp.admission_no, vp.class_name, vp.section_name, vas.attendance_percentage
     FROM v_student_profiles vp
     JOIN v_attendance_summary vas ON vas.enrollment_id = vp.enrollment_id
     JOIN teacher_subjects ts ON ts.section_id = vp.section_id AND ts.session_id = vp.session_id
     WHERE ts.teacher_id = ? AND vp.session_id = ? AND vas.total_days > 0 AND vas.attendance_percentage < ?
     ORDER BY vas.attendance_percentage ASC"
);
$lowStmt->execute([$teacherId, $sessionId, $threshold]);
$lowAttStudents = $lowStmt->fetchAll();

// Today's timetable for this teacher
$todayName = date('l');
$ttStmt = $pdo->prepare(
    "SELECT tt.*, c.class_name, sec.section_name, sub.subject_name
     FROM timetables tt
     JOIN classes c ON c.id = tt.class_id
     JOIN sections sec ON sec.id = tt.section_id
     JOIN subjects sub ON sub.id = tt.subject_id
     WHERE tt.teacher_id = ? AND tt.session_id = ? AND tt.day_of_week = ?
     ORDER BY tt.period_number ASC"
);
$ttStmt->execute([$teacherId, $sessionId, $todayName]);
$todaySlots = $ttStmt->fetchAll();

// Announcements for teachers/all
$annList = $pdo->query(
    "SELECT a.title, a.content, a.priority, a.created_at, u.full_name AS author
     FROM announcements a JOIN users u ON u.id = a.created_by
     WHERE a.audience IN ('all','teachers','class')
     ORDER BY a.created_at DESC LIMIT 5"
)->fetchAll();
?>

<div class="row g-3 mb-4">
  <div class="col-sm-6 col-xl-3">
    <div class="kpi-card h-100">
      <div>
        <div class="kpi-label">Assigned Slots</div>
        <div class="kpi-value mt-1"><?= count($assignments) ?></div>
        <small class="text-muted">Subject-section pairs</small>
      </div>
      <span class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-journal-code"></i></span>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="kpi-card h-100">
      <div>
        <div class="kpi-label">My Students</div>
        <div class="kpi-value mt-1"><?= $assignedStudentsCount ?></div>
        <small class="text-muted">In assigned sections</small>
      </div>
      <span class="kpi-icon bg-info-subtle text-info"><i class="bi bi-people-fill"></i></span>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="kpi-card h-100">
      <div>
        <div class="kpi-label">Today's Lectures</div>
        <div class="kpi-value mt-1 text-teal"><?= count($todaySlots) ?></div>
        <small class="text-muted"><?= e($todayName) ?></small>
      </div>
      <span class="kpi-icon bg-teal-soft text-teal"><i class="bi bi-clock-fill"></i></span>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="kpi-card h-100">
      <div>
        <div class="kpi-label">Attendance Alerts</div>
        <div class="kpi-value mt-1 <?= count($lowAttStudents) > 0 ? 'text-danger' : 'text-success' ?>"><?= count($lowAttStudents) ?></div>
        <small class="text-muted">Below <?= e((string)$threshold) ?>%</small>
      </div>
      <span class="kpi-icon bg-warning-subtle text-warning"><i class="bi bi-exclamation-diamond-fill"></i></span>
    </div>
  </div>
</div>

<!-- Quick Actions -->
<div class="edu-card p-3 mb-4 d-flex flex-wrap align-items-center justify-content-between gap-2">
  <div>
    <strong class="text-navy">Quick Faculty Actions</strong>
    <div class="small text-muted">Scoped exclusively to your assigned classes and subjects</div>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a href="<?= e(asset_url('index.php?page=attendance')) ?>" class="btn btn-sm btn-primary"><i class="bi bi-calendar-check me-1"></i> Mark Attendance</a>
    <a href="<?= e(asset_url('index.php?page=exams')) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil-square me-1"></i> Enter Marks</a>
    <a href="<?= e(asset_url('index.php?page=analytics')) ?>" class="btn btn-sm btn-teal"><i class="bi bi-cpu-fill me-1"></i> Class Analytics (Python)</a>
    <a href="<?= e(asset_url('index.php?page=announcements')) ?>" class="btn btn-sm btn-light border"><i class="bi bi-megaphone me-1"></i> Post Class Notice</a>
  </div>
</div>

<div class="row g-3">
  <!-- Assigned Classes & Subjects -->
  <div class="col-lg-6">
    <div class="edu-card p-3 h-100">
      <h3 class="h6 fw-bold text-navy mb-3">My Assigned Classes &amp; Subjects</h3>
      <div class="table-wrapper">
        <table class="table table-hover align-middle">
          <thead>
            <tr><th>Class</th><th>Subject</th><th>Role</th></tr>
          </thead>
          <tbody>
            <?php foreach ($assignments as $a): ?>
              <tr>
                <td><strong><?= e($a['class_name'] . ' ' . $a['section_name']) ?></strong></td>
                <td><?= e($a['subject_name']) ?> <small class="text-muted">(<?= e($a['subject_code']) ?>)</small></td>
                <td>
                  <?= $a['is_class_teacher'] ? '<span class="badge bg-teal-soft text-teal">Class Teacher</span>' : '<span class="badge bg-light text-secondary border">Subject Teacher</span>' ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Today's Schedule -->
  <div class="col-lg-6">
    <div class="edu-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h3 class="h6 fw-bold text-navy mb-0">Today's Teaching Schedule (<?= e($todayName) ?>)</h3>
        <a href="<?= e(asset_url('index.php?page=timetable')) ?>" class="small text-decoration-none">Full weekly view</a>
      </div>
      <?php if (empty($todaySlots)): ?>
        <div class="empty-state py-4">
          <div class="empty-state-icon"><i class="bi bi-calendar2-x"></i></div>
          <p class="mb-0">No lectures scheduled for <?= e($todayName) ?>.</p>
        </div>
      <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($todaySlots as $slot): ?>
            <div class="list-group-item px-0 d-flex justify-content-between align-items-center">
              <div>
                <div class="small fw-bold text-navy">Period <?= (int)$slot['period_number'] ?>: <?= e($slot['subject_name']) ?></div>
                <div class="text-muted" style="font-size:0.78rem;"><?= e($slot['class_name'] . ' ' . $slot['section_name']) ?> &bull; Room <?= e($slot['room_number']) ?></div>
              </div>
              <span class="badge bg-light text-primary border"><?= e(substr($slot['start_time'],0,5)) ?> – <?= e(substr($slot['end_time'],0,5)) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Low Attendance Flagged Students -->
  <div class="col-lg-6">
    <div class="edu-card p-3 h-100">
      <h3 class="h6 fw-bold text-navy mb-3"><i class="bi bi-exclamation-triangle-fill text-warning me-2"></i>Students Below <?= e((string)$threshold) ?>% Attendance</h3>
      <?php if (empty($lowAttStudents)): ?>
        <div class="empty-state py-3">All students in your classes meet the attendance threshold.</div>
      <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($lowAttStudents as $ls): ?>
            <div class="list-group-item px-0 d-flex justify-content-between align-items-center">
              <div>
                <div class="small fw-semibold text-navy"><?= e($ls['full_name']) ?></div>
                <div class="text-muted" style="font-size:0.75rem;"><?= e($ls['admission_no']) ?> &bull; <?= e($ls['class_name'] . ' ' . $ls['section_name']) ?></div>
              </div>
              <span class="badge bg-danger-subtle text-danger fw-bold"><?= e((string)$ls['attendance_percentage']) ?>%</span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Announcements -->
  <div class="col-lg-6">
    <div class="edu-card p-3 h-100">
      <h3 class="h6 fw-bold text-navy mb-3"><i class="bi bi-megaphone-fill text-primary me-2"></i>Recent Notices</h3>
      <div class="list-group list-group-flush">
        <?php foreach ($annList as $ann): ?>
          <div class="list-group-item px-0">
            <div class="d-flex justify-content-between">
              <strong class="small text-navy"><?= e($ann['title']) ?></strong>
              <span class="badge bg-light text-secondary border"><?= e(ucfirst($ann['priority'])) ?></span>
            </div>
            <div class="text-muted mt-1" style="font-size:0.78rem;"><?= e(mb_strimwidth($ann['content'], 0, 110, '...')) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>
