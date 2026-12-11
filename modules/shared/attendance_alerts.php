<?php
/**
 * EDUVANCE – Attendance Alert System (Threshold-Based Early Warning)
 */
declare(strict_types=1);
require_auth(['admin', 'teacher', 'student', 'parent']);

$sessionId = (int) $currentSession['id'];
$threshold = (float) ($settings['attendance_alert_threshold'] ?? 75);
$canNotify = in_array($user['role'], ['admin', 'teacher'], true);

$where = ['vp.session_id = ?', 'vas.total_days > 0', 'vas.attendance_percentage < ?'];
$params = [$sessionId, $threshold];

if ($user['role'] === 'student') {
    $where[] = 'vp.student_id = ?';
    $params[] = (int) ($user['meta']['student_id'] ?? 0);
} elseif ($user['role'] === 'parent') {
    $cids = parent_child_student_ids($pdo, (int) ($user['meta']['parent_id'] ?? 0));
    if (empty($cids)) {
        $where[] = '1=0';
    } else {
        $ph = implode(',', array_fill(0, count($cids), '?'));
        $where[] = "vp.student_id IN ({$ph})";
        $params = array_merge($params, $cids);
    }
} elseif ($user['role'] === 'teacher') {
    $tid = (int) ($user['meta']['teacher_id'] ?? 0);
    $where[] = 'EXISTS (SELECT 1 FROM teacher_subjects ts WHERE ts.section_id = vp.section_id AND ts.session_id = vp.session_id AND ts.teacher_id = ?)';
    $params[] = $tid;
}

$sql = "SELECT vp.student_id, vp.admission_no, vp.full_name, vp.class_name, vp.section_name, vp.photo_path,
               vas.total_days, vas.present_days, vas.late_days, vas.absent_days, vas.attendance_percentage,
               (SELECT GROUP_CONCAT(CONCAT(pu.full_name, ' (', pu.phone, ')') SEPARATOR ', ')
                FROM student_parent sp JOIN parents p ON p.id = sp.parent_id JOIN users pu ON pu.id = p.user_id
                WHERE sp.student_id = vp.student_id) AS parent_contacts
        FROM v_student_profiles vp
        JOIN v_attendance_summary vas ON vas.enrollment_id = vp.enrollment_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY vas.attendance_percentage ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$alerts = $stmt->fetchAll();
?>

<div class="edu-card p-3 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
  <div>
    <h2 class="h6 fw-bold text-navy mb-0"><i class="bi bi-exclamation-diamond-fill text-danger me-2"></i>Low Attendance Alert Monitor</h2>
    <div class="small text-muted">Active threshold: <strong><?= e((string)$threshold) ?>%</strong> (configurable in System Settings)</div>
  </div>
  <?php if ($canNotify && !empty($alerts)): ?>
    <button type="button" class="btn btn-sm btn-warning fw-semibold" id="dispatchAlertsBtn">
      <i class="bi bi-bell-fill me-1"></i> Send Alert Notifications to Students &amp; Parents
    </button>
  <?php endif; ?>
</div>

<div class="edu-card p-3">
  <?php if (empty($alerts)): ?>
    <div class="empty-state py-5">
      <div class="empty-state-icon bg-success-subtle text-success"><i class="bi bi-shield-check"></i></div>
      <h3 class="h6 fw-bold text-navy">All Clear!</h3>
      <p class="mb-0">No accessible students are currently below the <?= e((string)$threshold) ?>% attendance threshold.</p>
    </div>
  <?php else: ?>
    <div class="table-wrapper" tabindex="0" role="region" aria-label="Low attendance alerts">
      <table class="table table-hover align-middle">
        <thead>
          <tr>
            <th>Student</th>
            <th>Class</th>
            <th>Present / Total</th>
            <th>Absences</th>
            <th>Attendance %</th>
            <th>Parent / Guardian Contact</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($alerts as $al): ?>
            <tr>
              <td>
                <div class="d-flex align-items-center gap-2">
                  <img src="<?= e(student_avatar_url($al['photo_path'], $al['full_name'])) ?>" alt="" class="rounded-circle" width="34" height="34">
                  <div>
                    <strong class="text-navy"><?= e($al['full_name']) ?></strong>
                    <div class="small text-muted"><?= e($al['admission_no']) ?></div>
                  </div>
                </div>
              </td>
              <td><?= e($al['class_name'] . ' ' . $al['section_name']) ?></td>
              <td><?= (int)$al['present_days'] + (int)$al['late_days'] ?> / <?= (int)$al['total_days'] ?></td>
              <td class="text-danger fw-bold"><?= (int)$al['absent_days'] ?></td>
              <td><span class="badge bg-danger fs-6"><?= e((string)$al['attendance_percentage']) ?>%</span></td>
              <td class="small"><?= e($al['parent_contacts'] ?: 'Not linked') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php
$pageScript = <<<JS
$(function () {
  $('#dispatchAlertsBtn').on('click', function () {
    const \$btn = $(this);
    Eduvance.setBtnLoading(\$btn, true, 'Sending...');
    Eduvance.apiPost('ajax/attendance_api.php', { action: 'dispatch_alerts' })
      .done(function (res) {
        Eduvance.toast(res.message, 'success');
      })
      .fail(function () {
        Eduvance.toast('Failed to dispatch notifications.', 'danger');
      })
      .always(function () {
        Eduvance.setBtnLoading(\$btn, false);
      });
  });
});
JS;
?>
