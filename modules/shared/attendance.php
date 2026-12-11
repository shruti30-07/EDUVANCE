<?php
/**
 * EDUVANCE – Attendance Management (Daily Marking + Duplicate Prevention + Reports)
 */
declare(strict_types=1);
require_auth(['admin', 'teacher', 'student', 'parent']);

$canMark = in_array($user['role'], ['admin', 'teacher'], true);
$sessionId = (int) $currentSession['id'];
$threshold = (float) ($settings['attendance_alert_threshold'] ?? 75);

$sections = [];
if ($user['role'] === 'admin') {
    $sections = $pdo->query(
        "SELECT s.id, s.section_name, c.class_name FROM sections s JOIN classes c ON c.id = s.class_id ORDER BY c.numeric_level, s.section_name"
    )->fetchAll();
} elseif ($user['role'] === 'teacher') {
    $tid = (int) ($user['meta']['teacher_id'] ?? 0);
    $st = $pdo->prepare(
        "SELECT DISTINCT s.id, s.section_name, c.class_name, c.numeric_level
         FROM teacher_subjects ts
         JOIN sections s ON s.id = ts.section_id
         JOIN classes c ON c.id = s.class_id
         WHERE ts.teacher_id = ? AND ts.session_id = ?
         ORDER BY c.numeric_level, s.section_name"
    );
    $st->execute([$tid, $sessionId]);
    $sections = $st->fetchAll();
}

$children = [];
if ($user['role'] === 'parent') {
    $cids = parent_child_student_ids($pdo, (int) ($user['meta']['parent_id'] ?? 0));
    if (!empty($cids)) {
        $ph = implode(',', array_fill(0, count($cids), '?'));
        $st = $pdo->prepare("SELECT student_id, full_name, class_name, section_name FROM v_student_profiles WHERE student_id IN ({$ph})");
        $st->execute($cids);
        $children = $st->fetchAll();
    }
}
$preStudentId = (int) ($_GET['student_id'] ?? 0);
?>

<?php if ($canMark): ?>
<!-- Daily Attendance Marking Card -->
<div class="edu-card p-3 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
      <h2 class="h6 fw-bold text-navy mb-0"><i class="bi bi-calendar2-check-fill text-primary me-2"></i>Mark Daily Attendance</h2>
      <div class="small text-muted">Duplicate entries for the same student and date are prevented automatically.</div>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
      <select id="attMarkSection" class="form-select form-select-sm" style="width:auto;">
        <?php foreach ($sections as $sec): ?>
          <option value="<?= (int)$sec['id'] ?>"><?= e($sec['class_name'] . ' ' . $sec['section_name']) ?></option>
        <?php endforeach; ?>
      </select>
      <input type="date" id="attMarkDate" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" style="width:auto;">
      <button type="button" class="btn btn-sm btn-primary" id="loadRosterBtn">Load Roster</button>
    </div>
  </div>

  <div id="attDuplicateBanner" class="alert alert-info py-2 small d-none mb-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
      <span><i class="bi bi-info-circle-fill me-1"></i> Attendance has already been recorded for this date.</span>
      <div class="form-check form-switch mb-0">
        <input class="form-check-input" type="checkbox" id="allowAttUpdate">
        <label class="form-check-label fw-semibold" for="allowAttUpdate">Allow updating existing entries</label>
      </div>
    </div>
  </div>

  <form id="saveAttendanceForm">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <div class="small text-muted" id="rosterMetaText">Select a section and click Load Roster.</div>
      <div class="btn-group btn-group-sm" role="group">
        <button type="button" class="btn btn-outline-success quick-mark-all" data-status="present">All Present</button>
        <button type="button" class="btn btn-outline-danger quick-mark-all" data-status="absent">All Absent</button>
      </div>
    </div>
    <div class="table-wrapper mb-3" style="max-height:360px;">
      <table class="table table-sm table-hover align-middle">
        <thead>
          <tr><th>Roll</th><th>Student</th><th>Overall %</th><th>Status</th><th>Remarks</th></tr>
        </thead>
        <tbody id="attRosterBody">
          <tr><td colspan="5" class="text-center py-4 text-muted">Loading roster...</td></tr>
        </tbody>
      </table>
    </div>
    <div class="text-end">
      <button type="submit" class="btn btn-teal" id="saveAttBtn"><i class="bi bi-check2-all me-1"></i> Save Attendance</button>
    </div>
  </form>
</div>
<?php endif; ?>

<!-- Attendance Reports & Percentages -->
<div class="edu-card p-3 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div>
      <h2 class="h6 fw-bold text-navy mb-0"><i class="bi bi-bar-chart-steps text-teal me-2"></i>Attendance Summary &amp; Reports</h2>
      <div class="small text-muted">Alert threshold: <?= e((string)$threshold) ?>%</div>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
      <?php if ($canMark): ?>
        <select id="repSection" class="form-select form-select-sm" style="width:auto;">
          <option value="0">All Accessible Sections</option>
          <?php foreach ($sections as $sec): ?>
            <option value="<?= (int)$sec['id'] ?>"><?= e($sec['class_name'] . ' ' . $sec['section_name']) ?></option>
          <?php endforeach; ?>
        </select>
      <?php elseif (!empty($children)): ?>
        <select id="repStudent" class="form-select form-select-sm" style="width:auto;">
          <option value="0">All Linked Children</option>
          <?php foreach ($children as $ch): ?>
            <option value="<?= (int)$ch['student_id'] ?>" <?= $preStudentId === (int)$ch['student_id'] ? 'selected' : '' ?>>
              <?= e($ch['full_name']) ?> (<?= e($ch['class_name'] . ' ' . $ch['section_name']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
      <input type="date" id="repFrom" class="form-control form-control-sm" value="2026-11-01" style="width:auto;">
      <input type="date" id="repTo" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" style="width:auto;">
      <button type="button" class="btn btn-sm btn-outline-primary" id="runAttReportBtn">Apply Filter</button>
    </div>
  </div>

  <div class="table-wrapper mb-4" style="max-height:320px;">
    <table class="table table-hover align-middle">
      <thead>
        <tr><th>Student</th><th>Class</th><th>Total Days</th><th>Present</th><th>Late</th><th>Absent</th><th>Attendance %</th></tr>
      </thead>
      <tbody id="attSummaryBody">
        <tr><td colspan="7" class="text-center py-3 text-muted">Loading report...</td></tr>
      </tbody>
    </table>
  </div>

  <h3 class="h6 fw-bold text-navy mb-2">Recent Daily Attendance Logs</h3>
  <div class="table-wrapper" style="max-height:280px;">
    <table class="table table-sm table-hover align-middle">
      <thead><tr><th>Date</th><th>Student</th><th>Class</th><th>Status</th><th>Remarks</th></tr></thead>
      <tbody id="attLogsBody"></tbody>
    </table>
  </div>
</div>

<?php
$canMarkJs = $canMark ? 'true' : 'false';
$pageScript = <<<JS
$(function () {
  const canMark = {$canMarkJs};

  function loadRoster() {
    if (!canMark || !$('#attMarkSection').val()) return;
    Eduvance.apiGet('ajax/attendance_api.php', {
      action: 'load_roster',
      section_id: $('#attMarkSection').val(),
      attendance_date: $('#attMarkDate').val()
    }).done(function (res) {
      if (!res.success) return;
      $('#attDuplicateBanner').toggleClass('d-none', !res.already_marked);
      $('#allowAttUpdate').prop('checked', false);
      const roster = res.roster || [];
      $('#rosterMetaText').text(roster.length + ' enrolled students loaded.');
      if (!roster.length) {
        $('#attRosterBody').html('<tr><td colspan="5" class="text-center py-3 text-muted">No active students enrolled in this section.</td></tr>');
        return;
      }
      $('#attRosterBody').html(roster.map(r => {
        const cur = r.marked_status || 'present';
        const pct = Number(r.overall_pct || 0).toFixed(1);
        const pctCls = pct < res.threshold ? 'text-danger fw-bold' : 'text-teal fw-semibold';
        return `<tr>
          <td>#\${r.roll_number}</td>
          <td>
            <div class="d-flex align-items-center gap-2">
              <img src="\${r.avatar_url}" alt="" class="rounded-circle" width="30" height="30">
              <div><strong class="small text-navy">\${Eduvance.escapeHtml(r.full_name)}</strong><div class="text-muted" style="font-size:0.72rem;">\${Eduvance.escapeHtml(r.admission_no)}</div></div>
            </div>
          </td>
          <td class="\${pctCls}">\${pct}%</td>
          <td>
            <div class="btn-group btn-group-sm" role="group">
              <input type="radio" class="btn-check att-radio" name="status[\${r.enrollment_id}]" id="p_\${r.enrollment_id}" value="present" \${cur==='present'?'checked':''}>
              <label class="btn btn-outline-success" for="p_\${r.enrollment_id}">Present</label>
              <input type="radio" class="btn-check att-radio" name="status[\${r.enrollment_id}]" id="l_\${r.enrollment_id}" value="late" \${cur==='late'?'checked':''}>
              <label class="btn btn-outline-warning" for="l_\${r.enrollment_id}">Late</label>
              <input type="radio" class="btn-check att-radio" name="status[\${r.enrollment_id}]" id="a_\${r.enrollment_id}" value="absent" \${cur==='absent'?'checked':''}>
              <label class="btn btn-outline-danger" for="a_\${r.enrollment_id}">Absent</label>
            </div>
          </td>
          <td><input type="text" class="form-control form-control-sm" name="remarks[\${r.enrollment_id}]" value="\${Eduvance.escapeHtml(r.marked_remarks || '')}" placeholder="Optional note"></td>
        </tr>`;
      }).join(''));
    });
  }

  function loadReport() {
    Eduvance.apiGet('ajax/attendance_api.php', {
      action: 'report',
      section_id: $('#repSection').length ? $('#repSection').val() : 0,
      student_id: $('#repStudent').length ? $('#repStudent').val() : 0,
      date_from: $('#repFrom').val(),
      date_to: $('#repTo').val()
    }).done(function (res) {
      if (!res.success) return;
      const sum = res.summary || [];
      const logs = res.logs || [];
      const thr = Number(res.threshold || 75);

      $('#attSummaryBody').html(sum.length ? sum.map(r => {
        const pct = Number(r.attendance_pct || 0);
        const badge = (r.total_days > 0 && pct < thr) ? 'bg-danger text-white' : 'bg-teal-soft text-teal';
        return `<tr>
          <td><strong>\${Eduvance.escapeHtml(r.full_name)}</strong> <small class="text-muted">(\${Eduvance.escapeHtml(r.admission_no)})</small></td>
          <td>\${Eduvance.escapeHtml(r.class_name + ' ' + r.section_name)}</td>
          <td>\${r.total_days}</td>
          <td class="text-success fw-semibold">\${r.present_days}</td>
          <td class="text-warning fw-semibold">\${r.late_days}</td>
          <td class="text-danger fw-semibold">\${r.absent_days}</td>
          <td><span class="badge \${badge}">\${pct.toFixed(1)}%</span></td>
        </tr>`;
      }).join('') : '<tr><td colspan="7" class="text-center py-3 text-muted">No attendance records in this date range.</td></tr>');

      $('#attLogsBody').html(logs.length ? logs.map(l => {
        const b = l.status==='present' ? 'bg-success-subtle text-success' : (l.status==='late' ? 'bg-warning-subtle text-warning' : 'bg-danger-subtle text-danger');
        return `<tr>
          <td>\${Eduvance.escapeHtml(l.attendance_date)}</td>
          <td>\${Eduvance.escapeHtml(l.full_name)}</td>
          <td>\${Eduvance.escapeHtml(l.class_name + ' ' + l.section_name)}</td>
          <td><span class="badge \${b} text-uppercase">\${Eduvance.escapeHtml(l.status)}</span></td>
          <td class="small text-muted">\${Eduvance.escapeHtml(l.remarks || '—')}</td>
        </tr>`;
      }).join('') : '<tr><td colspan="5" class="text-center py-3 text-muted">No daily logs found.</td></tr>');
    });
  }

  if (canMark) {
    $('#loadRosterBtn, #attMarkSection, #attMarkDate').on('click change', function (e) {
      if (e.type === 'click' || e.target.id !== 'loadRosterBtn') loadRoster();
    });
    $('.quick-mark-all').on('click', function () {
      const st = $(this).data('status');
      $(`.att-radio[value="\${st}"]`).prop('checked', true);
    });
    $('#saveAttendanceForm').on('submit', function (e) {
      e.preventDefault();
      const \$btn = $('#saveAttBtn');
      Eduvance.setBtnLoading(\$btn, true, 'Saving...');
      const data = $(this).serialize()
        + '&action=save_attendance'
        + '&section_id=' + encodeURIComponent($('#attMarkSection').val())
        + '&attendance_date=' + encodeURIComponent($('#attMarkDate').val())
        + ($('#allowAttUpdate').is(':checked') ? '&allow_update=1' : '');
      Eduvance.apiPost('ajax/attendance_api.php', data)
        .done(function (res) {
          Eduvance.toast(res.message, 'success');
          loadRoster();
          loadReport();
        })
        .fail(function (xhr) {
          const r = xhr.responseJSON || {};
          Eduvance.toast(r.message || 'Save failed.', r.duplicate ? 'warning' : 'danger');
          if (r.duplicate) $('#attDuplicateBanner').removeClass('d-none');
        })
        .always(function () {
          Eduvance.setBtnLoading(\$btn, false);
        });
    });
    loadRoster();
  }

  $('#runAttReportBtn, #repSection, #repStudent').on('click change', loadReport);
  loadReport();
});
JS;
?>
