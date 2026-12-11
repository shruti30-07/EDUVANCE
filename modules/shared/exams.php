<?php
/**
 * EDUVANCE – Examinations, Subject Scheduling, Marks Entry & Results
 */
declare(strict_types=1);
require_auth(['admin', 'teacher', 'student', 'parent']);

$isAdmin = ($user['role'] === 'admin');
$canMark = in_array($user['role'], ['admin', 'teacher'], true);
$sessionId = (int) $currentSession['id'];

$exams = $pdo->prepare("SELECT * FROM examinations WHERE session_id = ? ORDER BY start_date DESC");
$exams->execute([$sessionId]);
$exams = $exams->fetchAll();

$classes = $pdo->query("SELECT id, class_name FROM classes ORDER BY numeric_level")->fetchAll();
$subjects = $pdo->query("SELECT id, subject_code, subject_name FROM subjects ORDER BY subject_name")->fetchAll();
?>

<?php if ($isAdmin): ?>
<div class="edu-card p-3 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
  <div>
    <h2 class="h6 fw-bold text-navy mb-0">Examination Controller</h2>
    <div class="small text-muted">Create examinations, configure subject schedules &amp; maximum marks</div>
  </div>
  <div class="d-flex gap-2">
    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#scheduleSubjModal">
      <i class="bi bi-calendar-plus me-1"></i> Schedule Subject Paper
    </button>
    <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#createExamModal">
      <i class="bi bi-plus-circle me-1"></i> Create Examination
    </button>
  </div>
</div>
<?php endif; ?>

<?php if ($canMark): ?>
<!-- Marks Entry Workspace -->
<div class="edu-card p-3 mb-4">
  <h2 class="h6 fw-bold text-navy mb-3"><i class="bi bi-pencil-square text-primary me-2"></i>Enter / Update Student Marks</h2>
  <div class="row g-2 align-items-end mb-3">
    <div class="col-md-4">
      <label class="form-label small fw-semibold mb-1">Examination</label>
      <select id="mkExamId" class="form-select form-select-sm">
        <?php foreach ($exams as $ex): ?>
          <option value="<?= (int)$ex['id'] ?>"><?= e($ex['exam_name']) ?> (<?= e($ex['exam_type']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-5">
      <label class="form-label small fw-semibold mb-1">Scheduled Class &amp; Subject Paper</label>
      <select id="mkScheduleId" class="form-select form-select-sm"></select>
    </div>
    <div class="col-md-3">
      <button type="button" class="btn btn-sm btn-primary w-100" id="loadMarksSheetBtn">Load Marks Sheet</button>
    </div>
  </div>

  <form id="saveMarksForm" class="d-none">
    <div class="alert alert-light border small py-2 mb-2 d-flex justify-content-between align-items-center" id="marksPaperBanner"></div>
    <div class="table-wrapper mb-3" style="max-height:360px;">
      <table class="table table-sm table-hover align-middle">
        <thead><tr><th>Class / Roll</th><th>Student</th><th>Marks Obtained</th><th>Absent</th><th>Teacher Remarks</th></tr></thead>
        <tbody id="marksSheetBody"></tbody>
      </table>
    </div>
    <div class="text-end">
      <button type="submit" class="btn btn-teal" id="saveMarksBtn"><i class="bi bi-check2-circle me-1"></i> Save Marks</button>
    </div>
  </form>
</div>
<?php endif; ?>

<!-- Results Overview -->
<div class="edu-card p-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h2 class="h6 fw-bold text-navy mb-0"><i class="bi bi-award-fill text-teal me-2"></i>Examination Results &amp; Grades</h2>
    <div class="d-flex gap-2">
      <select id="resExamFilter" class="form-select form-select-sm" style="width:auto;">
        <option value="0">All Examinations</option>
        <?php foreach ($exams as $ex): ?>
          <option value="<?= (int)$ex['id'] ?>"><?= e($ex['exam_name']) ?></option>
        <?php endforeach; ?>
      </select>
      <?php if ($canMark): ?>
      <select id="resClassFilter" class="form-select form-select-sm" style="width:auto;">
        <option value="0">All Classes</option>
        <?php foreach ($classes as $c): ?>
          <option value="<?= (int)$c['id'] ?>"><?= e($c['class_name']) ?></option>
        <?php endforeach; ?>
      </select>
      <?php endif; ?>
    </div>
  </div>

  <div class="table-wrapper" tabindex="0" role="region" aria-label="Examination results">
    <table class="table table-hover align-middle">
      <thead>
        <tr>
          <th>Student</th>
          <th>Class</th>
          <th>Examination</th>
          <th>Subjects</th>
          <th>Total Marks</th>
          <th>Percentage</th>
          <th>Grade</th>
          <th class="text-end">Report Card</th>
        </tr>
      </thead>
      <tbody id="resultsTbody">
        <tr><td colspan="8" class="text-center py-4 text-muted">Loading examination results...</td></tr>
      </tbody>
    </table>
  </div>
</div>

<?php if ($isAdmin): ?>
<!-- Create Exam Modal -->
<div class="modal fade" id="createExamModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" id="createExamForm">
      <div class="modal-header bg-navy text-white">
        <h2 class="modal-title h6 fw-bold">Create New Examination</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="action" value="create_exam">
        <div class="mb-3">
          <label class="form-label small fw-semibold">Examination Name *</label>
          <input type="text" name="exam_name" class="form-control" placeholder="Annual Final Examination 2027" required>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Exam Type</label>
          <select name="exam_type" class="form-select">
            <option>Unit Test</option><option>Midterm</option><option>Final</option><option>Practical</option>
          </select>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6"><label class="form-label small fw-semibold">Start Date *</label><input type="date" name="start_date" class="form-control" required></div>
          <div class="col-6"><label class="form-label small fw-semibold">End Date *</label><input type="date" name="end_date" class="form-control" required></div>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Description</label>
          <input type="text" name="description" class="form-control">
        </div>
        <div class="form-check">
          <input class="form-check-input" type="checkbox" name="is_published" value="1" id="pubExamChk" checked>
          <label class="form-check-label small" for="pubExamChk">Publish results to student &amp; parent portals</label>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary">Create Examination</button>
      </div>
    </form>
  </div>
</div>

<!-- Schedule Subject Paper Modal -->
<div class="modal fade" id="scheduleSubjModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" id="scheduleSubjForm">
      <div class="modal-header bg-navy text-white">
        <h2 class="modal-title h6 fw-bold">Assign Subject &amp; Max Marks to Exam</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="action" value="schedule_subject">
        <div class="mb-3">
          <label class="form-label small fw-semibold">Examination *</label>
          <select name="examination_id" class="form-select" required>
            <?php foreach ($exams as $ex): ?><option value="<?= (int)$ex['id'] ?>"><?= e($ex['exam_name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label small fw-semibold">Class *</label>
            <select name="class_id" class="form-select" required>
              <?php foreach ($classes as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['class_name']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold">Subject *</label>
            <select name="subject_id" class="form-select" required>
              <?php foreach ($subjects as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['subject_name']) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-4"><label class="form-label small fw-semibold">Exam Date *</label><input type="date" name="exam_date" class="form-control" required></div>
          <div class="col-4"><label class="form-label small fw-semibold">Max Marks *</label><input type="number" name="max_marks" class="form-control" value="100" min="1" required></div>
          <div class="col-4"><label class="form-label small fw-semibold">Pass Marks *</label><input type="number" name="pass_marks" class="form-control" value="35" min="0" required></div>
        </div>
        <div>
          <label class="form-label small fw-semibold">Exam Hall / Room</label>
          <input type="text" name="room_number" class="form-control" placeholder="Hall-301">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Subject Schedule</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php
$canMarkJs = $canMark ? 'true' : 'false';
$isAdminJs = $isAdmin ? 'true' : 'false';
$pageScript = <<<JS
$(function () {
  const canMark = {$canMarkJs};
  const isAdmin = {$isAdminJs};

  function loadSchedulesForExam() {
    if (!canMark) return;
    Eduvance.apiGet('ajax/exams_api.php', { action: 'schedules', examination_id: $('#mkExamId').val() })
      .done(function (res) {
        const list = res.schedules || [];
        if (!list.length) {
          $('#mkScheduleId').html('<option value="">No papers scheduled/assigned for this exam</option>');
          $('#saveMarksForm').addClass('d-none');
          return;
        }
        $('#mkScheduleId').html(list.map(s => `<option value="\${s.id}">\${Eduvance.escapeHtml(s.class_name)} — \${Eduvance.escapeHtml(s.subject_name)} (Max: \${s.max_marks}, \${s.exam_date})</option>`).join(''));
      });
  }

  function loadMarksSheet() {
    const sid = $('#mkScheduleId').val();
    if (!sid) return;
    Eduvance.apiGet('ajax/exams_api.php', { action: 'load_marks_sheet', exam_schedule_id: sid })
      .done(function (res) {
        if (!res.success) return;
        const sc = res.schedule;
        $('#marksPaperBanner').html(`<span><strong>\${Eduvance.escapeHtml(sc.exam_name)}</strong> &bull; \${Eduvance.escapeHtml(sc.class_name)} &bull; \${Eduvance.escapeHtml(sc.subject_name)}</span><span>Max Marks: <strong>\${sc.max_marks}</strong> | Pass: <strong>\${sc.pass_marks}</strong></span>`);
        const rows = (res.students || []).map(st => `
          <tr>
            <td>Sec \${Eduvance.escapeHtml(st.section_name)} • #\${st.roll_number}</td>
            <td><strong>\${Eduvance.escapeHtml(st.full_name)}</strong> <small class="text-muted">(\${Eduvance.escapeHtml(st.admission_no)})</small></td>
            <td style="width:130px;"><input type="number" step="0.5" min="0" max="\${sc.max_marks}" class="form-control form-control-sm" name="marks[\${st.enrollment_id}]" value="\${st.marks_obtained ?? ''}" required></td>
            <td class="text-center"><input type="checkbox" class="form-check-input" name="absent[\${st.enrollment_id}]" value="1" \${st.is_absent == 1 ? 'checked' : ''}></td>
            <td><input type="text" class="form-control form-control-sm" name="remarks[\${st.enrollment_id}]" value="\${Eduvance.escapeHtml(st.teacher_remarks || '')}" placeholder="Optional remark"></td>
          </tr>
        `).join('');
        $('#marksSheetBody').html(rows);
        $('#saveMarksForm').removeClass('d-none');
      });
  }

  function loadResults() {
    Eduvance.apiGet('ajax/exams_api.php', {
      action: 'results_overview',
      examination_id: $('#resExamFilter').val(),
      class_id: $('#resClassFilter').length ? $('#resClassFilter').val() : 0
    }).done(function (res) {
      const rows = res.rows || [];
      if (!rows.length) {
        $('#resultsTbody').html('<tr><td colspan="8" class="text-center py-4 text-muted">No examination results available for selection.</td></tr>');
        return;
      }
      $('#resultsTbody').html(rows.map(r => `
        <tr>
          <td><strong>\${Eduvance.escapeHtml(r.full_name)}</strong> <small class="text-muted">(\${Eduvance.escapeHtml(r.admission_no)})</small></td>
          <td>\${Eduvance.escapeHtml(r.class_name + ' ' + r.section_name)}</td>
          <td>\${Eduvance.escapeHtml(r.exam_name)}</td>
          <td>\${r.subjects_count}</td>
          <td><strong>\${Number(r.total_obtained).toFixed(1)}</strong> / \${Number(r.total_max).toFixed(0)}</td>
          <td class="fw-bold text-navy">\${Number(r.overall_pct).toFixed(1)}%</td>
          <td><span class="badge bg-\${r.badge}">\${Eduvance.escapeHtml(r.grade)}</span></td>
          <td class="text-end">
            <a href="\${Eduvance.url('index.php?page=report_card&student_id=' + r.student_id + '&exam_id=' + r.examination_id)}" class="btn btn-sm btn-outline-primary">
              <i class="bi bi-file-earmark-richtext me-1"></i> Report Card
            </a>
          </td>
        </tr>
      `).join(''));
    });
  }

  if (canMark) {
    $('#mkExamId').on('change', loadSchedulesForExam);
    $('#loadMarksSheetBtn').on('click', loadMarksSheet);
    $('#saveMarksForm').on('submit', function (e) {
      e.preventDefault();
      const \$btn = $('#saveMarksBtn');
      Eduvance.setBtnLoading(\$btn, true, 'Saving...');
      Eduvance.apiPost('ajax/exams_api.php', $(this).serialize() + '&action=save_marks&exam_schedule_id=' + encodeURIComponent($('#mkScheduleId').val()))
        .done(function (res) {
          Eduvance.toast(res.message, 'success');
          loadResults();
        })
        .fail(function (xhr) {
          Eduvance.toast(xhr.responseJSON?.message || 'Error saving marks.', 'danger');
        })
        .always(function () {
          Eduvance.setBtnLoading(\$btn, false);
        });
    });
    loadSchedulesForExam();
  }

  if (isAdmin) {
    $('#createExamForm, #scheduleSubjForm').on('submit', function (e) {
      e.preventDefault();
      const form = this;
      Eduvance.apiPost('ajax/exams_api.php', $(this).serialize())
        .done(function (res) {
          Eduvance.toast(res.message, 'success');
          bootstrap.Modal.getInstance($(form).closest('.modal')[0]).hide();
          setTimeout(() => location.reload(), 600);
        })
        .fail(function (xhr) {
          Eduvance.toast(xhr.responseJSON?.message || 'Action failed.', 'danger');
        });
    });
  }

  $('#resExamFilter, #resClassFilter').on('change', loadResults);
  loadResults();
});
JS;
?>
