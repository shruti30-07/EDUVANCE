<?php
/**
 * EDUVANCE – Student Management Module (AJAX CRUD, Search, Filter, Photo Upload & Profile Modal)
 */
declare(strict_types=1);
require_auth(['admin', 'teacher']);

$isAdmin = ($user['role'] === 'admin');
$classes = $pdo->query("SELECT id, class_name FROM classes ORDER BY numeric_level")->fetchAll();
$sections = $pdo->query("SELECT s.id, s.class_id, s.section_name, c.class_name FROM sections s JOIN classes c ON c.id = s.class_id ORDER BY c.numeric_level, s.section_name")->fetchAll();
$parentsList = $isAdmin ? $pdo->query("SELECT p.id, u.full_name, u.phone FROM parents p JOIN users u ON u.id = p.user_id ORDER BY u.full_name")->fetchAll() : [];
$highlightId = (int) ($_GET['highlight'] ?? 0);
?>

<div class="edu-card p-3 mb-4">
  <div class="row g-2 align-items-end">
    <div class="col-md-4">
      <label for="stuSearch" class="form-label small fw-semibold text-navy mb-1">Search Students</label>
      <div class="input-group input-group-sm">
        <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
        <input type="search" id="stuSearch" class="form-control" placeholder="Name, admission no, or email..." autocomplete="off">
      </div>
    </div>
    <div class="col-6 col-md-2">
      <label for="stuFilterClass" class="form-label small fw-semibold text-navy mb-1">Class</label>
      <select id="stuFilterClass" class="form-select form-select-sm">
        <option value="">All Classes</option>
        <?php foreach ($classes as $c): ?>
          <option value="<?= (int)$c['id'] ?>"><?= e($c['class_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label for="stuFilterSection" class="form-label small fw-semibold text-navy mb-1">Section</label>
      <select id="stuFilterSection" class="form-select form-select-sm">
        <option value="">All Sections</option>
        <?php foreach ($sections as $s): ?>
          <option value="<?= (int)$s['id'] ?>" data-class="<?= (int)$s['class_id'] ?>"><?= e($s['class_name'] . ' ' . $s['section_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label for="stuFilterStatus" class="form-label small fw-semibold text-navy mb-1">Status</label>
      <select id="stuFilterStatus" class="form-select form-select-sm">
        <option value="">All Statuses</option>
        <option value="active" selected>Active</option>
        <option value="inactive">Inactive</option>
      </select>
    </div>
    <div class="col-6 col-md-2 text-end">
      <?php if ($isAdmin): ?>
        <button type="button" class="btn btn-primary btn-sm w-100" id="addStudentBtn">
          <i class="bi bi-person-plus-fill me-1"></i> Add Student
        </button>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Student Directory Table -->
<div class="edu-card p-3">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="h6 fw-bold text-navy mb-0">Student Directory <span class="badge bg-light text-primary border ms-1" id="studentCountBadge">0</span></h2>
    <div class="small text-muted" id="studentLoadingMsg"></div>
  </div>

  <div class="table-wrapper" tabindex="0" role="region" aria-label="Students table">
    <table class="table table-hover align-middle">
      <thead>
        <tr>
          <th>Student</th>
          <th>Admission No</th>
          <th>Class &amp; Section</th>
          <th>Roll</th>
          <th>Attendance</th>
          <th>Status</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody id="studentsTbody">
        <tr><td colspan="7" class="text-center py-4 text-muted">Loading students...</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- Add / Edit Student Modal -->
<?php if ($isAdmin): ?>
<div class="modal fade" id="studentModal" tabindex="-1" aria-labelledby="studentModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <form class="modal-content" id="studentForm" enctype="multipart/form-data">
      <div class="modal-header bg-navy text-white">
        <h2 class="modal-title h6 fw-bold" id="studentModalTitle">Add New Student</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="action" id="stuFormAction" value="create">
        <input type="hidden" name="student_id" id="stuFormId" value="">

        <div class="row g-3">
          <div class="col-md-6">
            <label for="stuFullName" class="form-label small fw-semibold">Full Name *</label>
            <input type="text" class="form-control" id="stuFullName" name="full_name" required>
          </div>
          <div class="col-md-6">
            <label for="stuEmail" class="form-label small fw-semibold">Email Address *</label>
            <input type="email" class="form-control" id="stuEmail" name="email" required>
          </div>
          <div class="col-md-4">
            <label for="stuAdmNo" class="form-label small fw-semibold">Admission No *</label>
            <input type="text" class="form-control" id="stuAdmNo" name="admission_no" placeholder="ADM-2026-025" required>
          </div>
          <div class="col-md-4">
            <label for="stuAdmDate" class="form-label small fw-semibold">Admission Date *</label>
            <input type="date" class="form-control" id="stuAdmDate" name="admission_date" value="<?= date('Y-m-d') ?>" required>
          </div>
          <div class="col-md-4">
            <label for="stuDob" class="form-label small fw-semibold">Date of Birth *</label>
            <input type="date" class="form-control" id="stuDob" name="date_of_birth" required>
          </div>
          <div class="col-md-3">
            <label for="stuGender" class="form-label small fw-semibold">Gender *</label>
            <select class="form-select" id="stuGender" name="gender" required>
              <option value="Male">Male</option>
              <option value="Female">Female</option>
              <option value="Other">Other</option>
            </select>
          </div>
          <div class="col-md-3">
            <label for="stuBlood" class="form-label small fw-semibold">Blood Group</label>
            <input type="text" class="form-control" id="stuBlood" name="blood_group" placeholder="O+">
          </div>
          <div class="col-md-3">
            <label for="stuPhone" class="form-label small fw-semibold">Phone</label>
            <input type="tel" class="form-control" id="stuPhone" name="phone">
          </div>
          <div class="col-md-3">
            <label for="stuEmergency" class="form-label small fw-semibold">Emergency Contact</label>
            <input type="tel" class="form-control" id="stuEmergency" name="emergency_contact">
          </div>
          <div class="col-md-4">
            <label for="stuClassId" class="form-label small fw-semibold">Class *</label>
            <select class="form-select" id="stuClassId" name="class_id" required>
              <option value="">Select class...</option>
              <?php foreach ($classes as $c): ?>
                <option value="<?= (int)$c['id'] ?>"><?= e($c['class_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4">
            <label for="stuSectionId" class="form-label small fw-semibold">Section *</label>
            <select class="form-select" id="stuSectionId" name="section_id" required>
              <option value="">Select section...</option>
              <?php foreach ($sections as $s): ?>
                <option value="<?= (int)$s['id'] ?>" data-class="<?= (int)$s['class_id'] ?>"><?= e($s['class_name'] . ' ' . $s['section_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4">
            <label for="stuRoll" class="form-label small fw-semibold">Roll Number (0 = Auto)</label>
            <input type="number" min="0" class="form-control" id="stuRoll" name="roll_number" value="0">
          </div>
          <div class="col-md-6">
            <label for="stuParentId" class="form-label small fw-semibold">Link Primary Parent</label>
            <select class="form-select" id="stuParentId" name="parent_id">
              <option value="0">— Optional —</option>
              <?php foreach ($parentsList as $p): ?>
                <option value="<?= (int)$p['id'] ?>"><?= e($p['full_name']) ?> (<?= e($p['phone']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-3">
            <label for="stuRel" class="form-label small fw-semibold">Relationship</label>
            <select class="form-select" id="stuRel" name="relationship">
              <option value="Father">Father</option>
              <option value="Mother">Mother</option>
              <option value="Guardian">Guardian</option>
            </select>
          </div>
          <div class="col-md-3">
            <label for="stuPassword" class="form-label small fw-semibold">Portal Password</label>
            <input type="password" class="form-control" id="stuPassword" name="password" placeholder="Default: Student@123">
          </div>
          <div class="col-md-8">
            <label for="stuAddress" class="form-label small fw-semibold">Residential Address</label>
            <input type="text" class="form-control" id="stuAddress" name="address">
          </div>
          <div class="col-md-4">
            <label for="stuPhoto" class="form-label small fw-semibold">Student Photo (JPG/PNG)</label>
            <input type="file" class="form-control" id="stuPhoto" name="photo" accept="image/jpeg,image/png,image/webp">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary" id="saveStudentBtn">
          <i class="bi bi-check2-circle me-1"></i> Save Student
        </button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- Student Profile View Modal -->
<div class="modal fade" id="studentProfileModal" tabindex="-1" aria-labelledby="profileModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-navy text-white">
        <h2 class="modal-title h6 fw-bold" id="profileModalTitle">Student Complete Profile</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="studentProfileBody">
        <div class="text-center py-4 text-muted">Loading profile...</div>
      </div>
    </div>
  </div>
</div>

<?php
$isAdminJs = $isAdmin ? 'true' : 'false';
$highlightJs = $highlightId;
$pageScript = <<<JS
$(function () {
  const isAdmin = {$isAdminJs};
  const highlightId = {$highlightJs};
  let studentsCache = [];
  const profileModal = new bootstrap.Modal('#studentProfileModal');
  const studentModal = isAdmin ? new bootstrap.Modal('#studentModal') : null;

  function fetchStudents() {
    $('#studentLoadingMsg').html('<span class="spinner-border spinner-border-sm me-1"></span>Refreshing...');
    Eduvance.apiGet('ajax/students_api.php', {
      action: 'list',
      q: $('#stuSearch').val().trim(),
      class_id: $('#stuFilterClass').val(),
      section_id: $('#stuFilterSection').val(),
      status: $('#stuFilterStatus').val(),
    }).done(function (res) {
      if (!res.success) return;
      studentsCache = res.students || [];
      $('#studentCountBadge').text(studentsCache.length);
      renderTable(studentsCache);
    }).fail(function () {
      Eduvance.toast('Failed to load students.', 'danger');
    }).always(function () {
      $('#studentLoadingMsg').text('');
    });
  }

  function renderTable(list) {
    if (!list.length) {
      $('#studentsTbody').html('<tr><td colspan="7"><div class="empty-state py-4"><div class="empty-state-icon"><i class="bi bi-search"></i></div><p class="mb-0">No students match the selected criteria.</p></div></td></tr>');
      return;
    }
    const rows = list.map(s => {
      const attPct = Number(s.attendance_percentage || 0).toFixed(1);
      const attBadge = attPct < 75 ? 'bg-danger-subtle text-danger' : 'bg-teal-soft text-teal';
      const stBadge = s.student_status === 'active' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary';
      const rowCls = Number(s.student_id) === highlightId ? 'table-primary' : '';

      let actions = `<button type="button" class="btn btn-sm btn-outline-primary view-profile-btn" data-id="\${s.student_id}" title="View Profile"><i class="bi bi-eye"></i></button>
                     <a href="\${Eduvance.url('index.php?page=report_card&student_id=' + s.student_id)}" class="btn btn-sm btn-outline-secondary" title="Report Card"><i class="bi bi-file-earmark-text"></i></a>`;
      if (isAdmin) {
        const nextStatus = s.student_status === 'active' ? 'inactive' : 'active';
        const toggleIcon = s.student_status === 'active' ? 'bi-pause-circle' : 'bi-play-circle';
        actions += ` <button type="button" class="btn btn-sm btn-outline-dark edit-stu-btn" data-id="\${s.student_id}" title="Edit"><i class="bi bi-pencil"></i></button>
                     <button type="button" class="btn btn-sm btn-outline-warning toggle-stu-btn" data-id="\${s.student_id}" data-status="\${nextStatus}" title="Toggle Active/Inactive"><i class="bi \${toggleIcon}"></i></button>
                     <button type="button" class="btn btn-sm btn-outline-danger del-stu-btn" data-id="\${s.student_id}" data-name="\${Eduvance.escapeHtml(s.full_name)}" title="Delete"><i class="bi bi-trash"></i></button>`;
      }

      return `<tr class="\${rowCls}">
        <td>
          <div class="d-flex align-items-center gap-2">
            <img src="\${s.avatar_url}" alt="" class="rounded-circle border" width="36" height="36">
            <div>
              <div class="fw-semibold text-navy">\${Eduvance.escapeHtml(s.full_name)}</div>
              <div class="text-muted small">\${Eduvance.escapeHtml(s.email)}</div>
            </div>
          </div>
        </td>
        <td><span class="font-monospace small">\${Eduvance.escapeHtml(s.admission_no)}</span></td>
        <td>\${Eduvance.escapeHtml((s.class_name || '—') + ' ' + (s.section_name || ''))}</td>
        <td>#\${s.roll_number || '—'}</td>
        <td><span class="badge \${attBadge}">\${attPct}%</span></td>
        <td><span class="badge \${stBadge} text-uppercase">\${Eduvance.escapeHtml(s.student_status)}</span></td>
        <td class="text-end text-nowrap">\${actions}</td>
      </tr>`;
    }).join('');
    $('#studentsTbody').html(rows);
  }

  // Filters
  let searchT = null;
  $('#stuSearch').on('input', function () {
    clearTimeout(searchT);
    searchT = setTimeout(fetchStudents, 240);
  });
  $('#stuFilterClass, #stuFilterSection, #stuFilterStatus').on('change', fetchStudents);

  // Filter sections dropdown in modal by selected class
  function syncSectionOptions(\$classSel, \$secSel) {
    const cid = \$classSel.val();
    \$secSel.find('option').each(function () {
      const oc = $(this).data('class');
      if (!oc || !cid || String(oc) === String(cid)) $(this).show();
      else $(this).hide();
    });
  }
  $('#stuClassId').on('change', function () {
    syncSectionOptions($('#stuClassId'), $('#stuSectionId'));
    $('#stuSectionId').val('');
  });

  // View Profile
  $(document).on('click', '.view-profile-btn', function () {
    const id = $(this).data('id');
    $('#studentProfileBody').html('<div class="text-center py-4 text-muted">Loading profile...</div>');
    profileModal.show();
    Eduvance.apiGet('ajax/students_api.php', { action: 'profile', student_id: id })
      .done(function (res) {
        if (!res.success) return;
        const s = res.student, att = res.attendance, fees = res.fees;
        const parentHtml = res.parents.length
          ? res.parents.map(p => `<div class="small"><strong>\${Eduvance.escapeHtml(p.full_name)}</strong> (\${Eduvance.escapeHtml(p.relationship)}) &bull; \${Eduvance.escapeHtml(p.phone || '')} &bull; \${Eduvance.escapeHtml(p.occupation || '')}</div>`).join('')
          : '<div class="small text-muted">No parent linked.</div>';
        const examsHtml = res.exams.length
          ? res.exams.map(e => `<span class="badge bg-light text-navy border me-1 mb-1">\${Eduvance.escapeHtml(e.exam_name)}: <strong>\${e.avg_pct}%</strong></span>`).join('')
          : '<span class="small text-muted">No exam marks recorded.</span>';

        $('#studentProfileBody').html(`
          <div class="d-flex flex-wrap align-items-center gap-3 pb-3 border-bottom mb-3">
            <img src="\${s.avatar_url}" alt="" class="rounded-circle border" width="68" height="68">
            <div>
              <h3 class="h5 fw-bold text-navy mb-0">\${Eduvance.escapeHtml(s.full_name)}</h3>
              <div class="small text-muted">\${Eduvance.escapeHtml(s.admission_no)} &bull; \${Eduvance.escapeHtml(s.class_name || '')} \${Eduvance.escapeHtml(s.section_name || '')} (Roll #\${s.roll_number || '—'})</div>
              <div class="small text-muted">\${Eduvance.escapeHtml(s.email)} &bull; \${Eduvance.escapeHtml(s.phone || 'No phone')}</div>
            </div>
            <a href="\${Eduvance.url('index.php?page=report_card&student_id=' + s.student_id)}" class="btn btn-sm btn-primary ms-auto">
              <i class="bi bi-printer me-1"></i> Full Report Card
            </a>
          </div>
          <div class="row g-3">
            <div class="col-md-6">
              <div class="p-3 bg-light rounded-3 h-100">
                <div class="small fw-bold text-navy mb-2">Personal Details</div>
                <div class="small"><strong>DOB:</strong> \${Eduvance.escapeHtml(s.date_of_birth)} | <strong>Gender:</strong> \${Eduvance.escapeHtml(s.gender)}</div>
                <div class="small"><strong>Blood Group:</strong> \${Eduvance.escapeHtml(s.blood_group || '—')} | <strong>Admission:</strong> \${Eduvance.escapeHtml(s.admission_date)}</div>
                <div class="small"><strong>Address:</strong> \${Eduvance.escapeHtml(s.address || '—')}</div>
                <div class="small"><strong>Emergency:</strong> \${Eduvance.escapeHtml(s.emergency_contact || '—')}</div>
              </div>
            </div>
            <div class="col-md-6">
              <div class="p-3 bg-light rounded-3 h-100">
                <div class="small fw-bold text-navy mb-2">Parent / Guardian</div>
                \${parentHtml}
                <hr class="my-2">
                <div class="small fw-bold text-navy mb-1">Attendance &amp; Fees</div>
                <div class="small">Attendance: <strong>\${att.attendance_percentage}%</strong> (\${att.present_days}P / \${att.absent_days}A / \${att.late_days}L)</div>
                <div class="small">Fees Paid: <strong>₹\${Number(fees.paid).toLocaleString('en-IN')}</strong> | Pending: <strong class="text-danger">₹\${Number(fees.balance).toLocaleString('en-IN')}</strong></div>
              </div>
            </div>
            <div class="col-12">
              <div class="p-3 border rounded-3">
                <div class="small fw-bold text-navy mb-2">Examination Averages</div>
                \${examsHtml}
              </div>
            </div>
          </div>
        `);
      });
  });

  if (isAdmin) {
    $('#addStudentBtn').on('click', function () {
      $('#studentForm')[0].reset();
      $('#stuFormAction').val('create');
      $('#stuFormId').val('');
      $('#studentModalTitle').text('Add New Student');
      studentModal.show();
    });

    $(document).on('click', '.edit-stu-btn', function () {
      const id = Number($(this).data('id'));
      const s = studentsCache.find(x => Number(x.student_id) === id);
      if (!s) return;
      $('#stuFormAction').val('update');
      $('#stuFormId').val(s.student_id);
      $('#studentModalTitle').text('Edit Student: ' + s.full_name);
      $('#stuFullName').val(s.full_name);
      $('#stuEmail').val(s.email);
      $('#stuAdmNo').val(s.admission_no);
      $('#stuAdmDate').val(s.admission_date);
      $('#stuDob').val(s.date_of_birth);
      $('#stuGender').val(s.gender);
      $('#stuBlood').val(s.blood_group || '');
      $('#stuPhone').val(s.phone || '');
      $('#stuEmergency').val(s.emergency_contact || '');
      $('#stuClassId').val(s.class_id || '');
      syncSectionOptions($('#stuClassId'), $('#stuSectionId'));
      $('#stuSectionId').val(s.section_id || '');
      $('#stuRoll').val(s.roll_number || 0);
      $('#stuAddress').val(s.address || '');
      $('#stuPassword').val('');
      studentModal.show();
    });

    $('#studentForm').on('submit', function (e) {
      e.preventDefault();
      const \$btn = $('#saveStudentBtn');
      Eduvance.setBtnLoading(\$btn, true, 'Saving...');
      const fd = new FormData(this);
      Eduvance.apiPost('ajax/students_api.php', fd)
        .done(function (res) {
          Eduvance.toast(res.message, 'success');
          studentModal.hide();
          fetchStudents();
        })
        .fail(function (xhr) {
          const msg = xhr.responseJSON?.message || 'Unable to save student.';
          Eduvance.toast(msg, 'danger');
        })
        .always(function () {
          Eduvance.setBtnLoading(\$btn, false);
        });
    });

    $(document).on('click', '.toggle-stu-btn', function () {
      const id = $(this).data('id');
      const status = $(this).data('status');
      Eduvance.apiPost('ajax/students_api.php', { action: 'toggle_status', student_id: id, status })
        .done(function (res) {
          Eduvance.toast(res.message, 'info');
          fetchStudents();
        });
    });

    $(document).on('click', '.del-stu-btn', function () {
      const id = $(this).data('id');
      const name = $(this).data('name');
      if (!confirm('Permanently delete student ' + name + '?')) return;
      Eduvance.apiPost('ajax/students_api.php', { action: 'delete', student_id: id })
        .done(function (res) {
          Eduvance.toast(res.message, 'success');
          fetchStudents();
        })
        .fail(function (xhr) {
          Eduvance.toast(xhr.responseJSON?.message || 'Delete failed.', 'danger');
        });
    });
  }

  fetchStudents();
});
JS;
?>
