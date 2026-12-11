<?php
/**
 * EDUVANCE – Teacher Management Module (CRUD, Subject Assignment & Schedule Viewer)
 */
declare(strict_types=1);
require_auth(['admin']);

$classes = $pdo->query("SELECT id, class_name FROM classes ORDER BY numeric_level")->fetchAll();
$sections = $pdo->query("SELECT s.id, s.class_id, s.section_name, c.class_name FROM sections s JOIN classes c ON c.id = s.class_id ORDER BY c.numeric_level, s.section_name")->fetchAll();
$subjects = $pdo->query("SELECT id, subject_code, subject_name FROM subjects ORDER BY subject_name")->fetchAll();
?>

<div class="row g-3 mb-4">
  <div class="col-md-8">
    <div class="edu-card p-3 h-100 d-flex flex-wrap align-items-center justify-content-between gap-2">
      <div class="input-group input-group-sm" style="max-width:340px;">
        <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
        <input type="search" id="teacherSearch" class="form-control" placeholder="Search teachers by name, code, subject...">
      </div>
      <div class="d-flex gap-2">
        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#assignSubjectModal">
          <i class="bi bi-link-45deg me-1"></i> Assign Class &amp; Subject
        </button>
        <button type="button" class="btn btn-sm btn-primary" id="addTeacherBtn">
          <i class="bi bi-person-plus-fill me-1"></i> Add Teacher
        </button>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="kpi-card h-100 py-2 px-3 align-items-center">
      <div>
        <div class="kpi-label">Active Faculty</div>
        <div class="kpi-value" id="teacherCount">—</div>
      </div>
      <span class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-person-badge-fill"></i></span>
    </div>
  </div>
</div>

<div class="edu-card p-3">
  <div class="table-wrapper" tabindex="0" role="region" aria-label="Teachers table">
    <table class="table table-hover align-middle">
      <thead>
        <tr>
          <th>Teacher</th>
          <th>Emp Code</th>
          <th>Qualification &amp; Specialization</th>
          <th>Experience</th>
          <th>Assigned Slots</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody id="teachersTbody">
        <tr><td colspan="6" class="text-center py-4 text-muted">Loading teachers...</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- Add / Edit Teacher Modal -->
<div class="modal fade" id="teacherModal" tabindex="-1" aria-labelledby="teacherModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form class="modal-content" id="teacherForm">
      <div class="modal-header bg-navy text-white">
        <h2 class="modal-title h6 fw-bold" id="teacherModalTitle">Add Teacher</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="action" id="tchAction" value="create">
        <input type="hidden" name="teacher_id" id="tchId" value="">
        <div class="row g-3">
          <div class="col-md-6">
            <label for="tchName" class="form-label small fw-semibold">Full Name *</label>
            <input type="text" class="form-control" id="tchName" name="full_name" required>
          </div>
          <div class="col-md-6">
            <label for="tchEmail" class="form-label small fw-semibold">Email *</label>
            <input type="email" class="form-control" id="tchEmail" name="email" required>
          </div>
          <div class="col-md-4">
            <label for="tchCode" class="form-label small fw-semibold">Employee Code *</label>
            <input type="text" class="form-control" id="tchCode" name="employee_code" placeholder="EMP-T007" required>
          </div>
          <div class="col-md-4">
            <label for="tchPhone" class="form-label small fw-semibold">Phone</label>
            <input type="tel" class="form-control" id="tchPhone" name="phone">
          </div>
          <div class="col-md-4">
            <label for="tchGender" class="form-label small fw-semibold">Gender</label>
            <select class="form-select" id="tchGender" name="gender">
              <option value="Female">Female</option>
              <option value="Male">Male</option>
              <option value="Other">Other</option>
            </select>
          </div>
          <div class="col-md-6">
            <label for="tchQual" class="form-label small fw-semibold">Qualification *</label>
            <input type="text" class="form-control" id="tchQual" name="qualification" placeholder="M.Sc., B.Ed." required>
          </div>
          <div class="col-md-6">
            <label for="tchSpec" class="form-label small fw-semibold">Specialization</label>
            <input type="text" class="form-control" id="tchSpec" name="specialization" placeholder="Mathematics">
          </div>
          <div class="col-md-3">
            <label for="tchExp" class="form-label small fw-semibold">Experience (Yrs)</label>
            <input type="number" min="0" class="form-control" id="tchExp" name="experience_years" value="1">
          </div>
          <div class="col-md-3">
            <label for="tchJoin" class="form-label small fw-semibold">Joining Date</label>
            <input type="date" class="form-control" id="tchJoin" name="joining_date" value="<?= date('Y-m-d') ?>">
          </div>
          <div class="col-md-3">
            <label for="tchSalary" class="form-label small fw-semibold">Salary</label>
            <input type="number" min="0" step="100" class="form-control" id="tchSalary" name="salary" value="55000">
          </div>
          <div class="col-md-3">
            <label for="tchPwd" class="form-label small fw-semibold">Portal Password</label>
            <input type="password" class="form-control" id="tchPwd" name="password" placeholder="Teacher@123">
          </div>
          <div class="col-12">
            <label for="tchAddr" class="form-label small fw-semibold">Address</label>
            <input type="text" class="form-control" id="tchAddr" name="address">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary" id="saveTeacherBtn">Save Teacher</button>
      </div>
    </form>
  </div>
</div>

<!-- Assign Subject Modal -->
<div class="modal fade" id="assignSubjectModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" id="assignSubjectForm">
      <div class="modal-header bg-navy text-white">
        <h2 class="modal-title h6 fw-bold">Assign Teacher to Class &amp; Subject</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="action" value="assign_subject">
        <div class="mb-3">
          <label for="asgTeacherId" class="form-label small fw-semibold">Teacher *</label>
          <select class="form-select" id="asgTeacherId" name="teacher_id" required></select>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label for="asgClassId" class="form-label small fw-semibold">Class *</label>
            <select class="form-select" id="asgClassId" name="class_id" required>
              <?php foreach ($classes as $c): ?>
                <option value="<?= (int)$c['id'] ?>"><?= e($c['class_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-6">
            <label for="asgSectionId" class="form-label small fw-semibold">Section *</label>
            <select class="form-select" id="asgSectionId" name="section_id" required>
              <?php foreach ($sections as $s): ?>
                <option value="<?= (int)$s['id'] ?>" data-class="<?= (int)$s['class_id'] ?>"><?= e($s['class_name'] . ' ' . $s['section_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="mb-3">
          <label for="asgSubjectId" class="form-label small fw-semibold">Subject *</label>
          <select class="form-select" id="asgSubjectId" name="subject_id" required>
            <?php foreach ($subjects as $sub): ?>
              <option value="<?= (int)$sub['id'] ?>"><?= e($sub['subject_code'] . ' – ' . $sub['subject_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-check">
          <input class="form-check-input" type="checkbox" id="asgIsCt" name="is_class_teacher" value="1">
          <label class="form-check-label small" for="asgIsCt">Mark as Class Teacher for this section</label>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Close</button>
        <button type="submit" class="btn btn-primary">Assign Subject</button>
      </div>
    </form>
  </div>
</div>

<!-- Teacher Profile & Schedule Modal -->
<div class="modal fade" id="teacherProfileModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-navy text-white">
        <h2 class="modal-title h6 fw-bold">Teacher Profile &amp; Teaching Schedule</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" id="teacherProfileBody"></div>
    </div>
  </div>
</div>

<?php
$pageScript = <<<JS
$(function () {
  let cache = [];
  const tModal = new bootstrap.Modal('#teacherModal');
  const pModal = new bootstrap.Modal('#teacherProfileModal');

  function loadTeachers() {
    Eduvance.apiGet('ajax/teachers_api.php', { action: 'list', q: $('#teacherSearch').val().trim() })
      .done(function (res) {
        if (!res.success) return;
        cache = res.teachers || [];
        $('#teacherCount').text(cache.length);
        $('#asgTeacherId').html(cache.map(t => `<option value="\${t.id}">\${Eduvance.escapeHtml(t.full_name)} (\${Eduvance.escapeHtml(t.employee_code)})</option>`).join(''));
        if (!cache.length) {
          $('#teachersTbody').html('<tr><td colspan="6" class="text-center py-4 text-muted">No teachers found.</td></tr>');
          return;
        }
        $('#teachersTbody').html(cache.map(t => `
          <tr>
            <td>
              <div class="d-flex align-items-center gap-2">
                <img src="\${t.avatar_url}" alt="" class="rounded-circle" width="36" height="36">
                <div>
                  <div class="fw-semibold text-navy">\${Eduvance.escapeHtml(t.full_name)}</div>
                  <div class="small text-muted">\${Eduvance.escapeHtml(t.email)}</div>
                </div>
              </div>
            </td>
            <td><span class="font-monospace small">\${Eduvance.escapeHtml(t.employee_code)}</span></td>
            <td><div class="small fw-medium">\${Eduvance.escapeHtml(t.qualification)}</div><div class="text-muted small">\${Eduvance.escapeHtml(t.specialization || '')}</div></td>
            <td>\${t.experience_years} yrs</td>
            <td><span class="badge bg-primary-subtle text-primary">\${t.assigned_slots} class(es)</span></td>
            <td class="text-end text-nowrap">
              <button type="button" class="btn btn-sm btn-outline-primary view-tch-btn" data-id="\${t.id}" title="Profile & Schedule"><i class="bi bi-calendar-week"></i></button>
              <button type="button" class="btn btn-sm btn-outline-dark edit-tch-btn" data-id="\${t.id}" title="Edit"><i class="bi bi-pencil"></i></button>
              <button type="button" class="btn btn-sm btn-outline-danger del-tch-btn" data-id="\${t.id}" data-name="\${Eduvance.escapeHtml(t.full_name)}" title="Remove"><i class="bi bi-trash"></i></button>
            </td>
          </tr>
        `).join(''));
      });
  }

  let st = null;
  $('#teacherSearch').on('input', function () {
    clearTimeout(st);
    st = setTimeout(loadTeachers, 240);
  });

  $('#addTeacherBtn').on('click', function () {
    $('#teacherForm')[0].reset();
    $('#tchAction').val('create');
    $('#tchId').val('');
    $('#teacherModalTitle').text('Add New Teacher');
    tModal.show();
  });

  $(document).on('click', '.edit-tch-btn', function () {
    const t = cache.find(x => Number(x.id) === Number($(this).data('id')));
    if (!t) return;
    $('#tchAction').val('update');
    $('#tchId').val(t.id);
    $('#teacherModalTitle').text('Edit Teacher: ' + t.full_name);
    $('#tchName').val(t.full_name);
    $('#tchEmail').val(t.email);
    $('#tchCode').val(t.employee_code);
    $('#tchPhone').val(t.phone || '');
    $('#tchGender').val(t.gender);
    $('#tchQual').val(t.qualification);
    $('#tchSpec').val(t.specialization || '');
    $('#tchExp').val(t.experience_years);
    $('#tchJoin').val(t.joining_date);
    $('#tchSalary').val(t.salary || '');
    $('#tchAddr').val(t.address || '');
    $('#tchPwd').val('');
    tModal.show();
  });

  $('#teacherForm').on('submit', function (e) {
    e.preventDefault();
    const \$btn = $('#saveTeacherBtn');
    Eduvance.setBtnLoading(\$btn, true, 'Saving...');
    Eduvance.apiPost('ajax/teachers_api.php', $(this).serialize())
      .done(function (res) {
        Eduvance.toast(res.message, 'success');
        tModal.hide();
        loadTeachers();
      })
      .fail(function (xhr) {
        Eduvance.toast(xhr.responseJSON?.message || 'Save failed.', 'danger');
      })
      .always(function () {
        Eduvance.setBtnLoading(\$btn, false);
      });
  });

  $('#assignSubjectForm').on('submit', function (e) {
    e.preventDefault();
    Eduvance.apiPost('ajax/teachers_api.php', $(this).serialize())
      .done(function (res) {
        Eduvance.toast(res.message, 'success');
        bootstrap.Modal.getInstance('#assignSubjectModal').hide();
        loadTeachers();
      })
      .fail(function (xhr) {
        Eduvance.toast(xhr.responseJSON?.message || 'Assignment failed.', 'danger');
      });
  });

  $(document).on('click', '.view-tch-btn', function () {
    const id = $(this).data('id');
    $('#teacherProfileBody').html('<div class="text-center py-4 text-muted">Loading...</div>');
    pModal.show();
    Eduvance.apiGet('ajax/teachers_api.php', { action: 'profile', teacher_id: id })
      .done(function (res) {
        const t = res.teacher;
        const asgHtml = res.assignments.length
          ? res.assignments.map(a => `<li class="list-group-item d-flex justify-content-between align-items-center px-0">
              <span class="small"><strong>\${Eduvance.escapeHtml(a.class_name + ' ' + a.section_name)}</strong> — \${Eduvance.escapeHtml(a.subject_name)} \${a.is_class_teacher == 1 ? '<span class="badge bg-teal-soft text-teal ms-1">Class Teacher</span>' : ''}</span>
              <button type="button" class="btn btn-sm btn-link text-danger remove-asg-btn p-0" data-asg="\${a.id}" data-tid="\${t.id}">Remove</button>
            </li>`).join('')
          : '<li class="list-group-item px-0 small text-muted">No subject assignments yet.</li>';

        const schHtml = res.schedule.length
          ? res.schedule.map(s => `<tr><td>\${Eduvance.escapeHtml(s.day_of_week)}</td><td>P\${s.period_number} (\${s.start_time.slice(0,5)})</td><td>\${Eduvance.escapeHtml(s.class_name + ' ' + s.section_name)}</td><td>\${Eduvance.escapeHtml(s.subject_name)}</td><td>\${Eduvance.escapeHtml(s.room_number)}</td></tr>`).join('')
          : '<tr><td colspan="5" class="text-center text-muted small">No timetable periods assigned.</td></tr>';

        $('#teacherProfileBody').html(`
          <div class="mb-3 pb-2 border-bottom">
            <h3 class="h5 fw-bold text-navy mb-0">\${Eduvance.escapeHtml(t.full_name)}</h3>
            <div class="small text-muted">\${Eduvance.escapeHtml(t.employee_code)} &bull; \${Eduvance.escapeHtml(t.qualification)} &bull; \${Eduvance.escapeHtml(t.phone || '')}</div>
          </div>
          <h4 class="small fw-bold text-navy">Assigned Subjects &amp; Classes</h4>
          <ul class="list-group list-group-flush mb-3">\${asgHtml}</ul>
          <h4 class="small fw-bold text-navy">Weekly Teaching Schedule</h4>
          <div class="table-wrapper" style="max-height:240px;">
            <table class="table table-sm"><thead><tr><th>Day</th><th>Period</th><th>Class</th><th>Subject</th><th>Room</th></tr></thead><tbody>\${schHtml}</tbody></table>
          </div>
        `);
      });
  });

  $(document).on('click', '.remove-asg-btn', function () {
    const asgId = $(this).data('asg');
    const tid = $(this).data('tid');
    Eduvance.apiPost('ajax/teachers_api.php', { action: 'remove_assignment', assignment_id: asgId })
      .done(function (res) {
        Eduvance.toast(res.message, 'info');
        loadTeachers();
        $(`.view-tch-btn[data-id="\${tid}"]`).trigger('click');
      });
  });

  $(document).on('click', '.del-tch-btn', function () {
    const id = $(this).data('id');
    if (!confirm('Remove teacher ' + $(this).data('name') + '?')) return;
    Eduvance.apiPost('ajax/teachers_api.php', { action: 'delete', teacher_id: id })
      .done(function (res) {
        Eduvance.toast(res.message, 'success');
        loadTeachers();
      })
      .fail(function (xhr) {
        Eduvance.toast(xhr.responseJSON?.message || 'Cannot remove teacher.', 'danger');
      });
  });

  loadTeachers();
});
JS;
?>
