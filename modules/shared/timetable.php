<?php
/**
 * EDUVANCE – Conflict-Free Class & Teacher Timetable Management
 */
declare(strict_types=1);
require_auth(['admin', 'teacher', 'student', 'parent']);

$isAdmin = ($user['role'] === 'admin');
$sessionId = (int) $currentSession['id'];

$sections = $pdo->query("SELECT s.id, s.section_name, s.room_number, c.class_name FROM sections s JOIN classes c ON c.id = s.class_id ORDER BY c.numeric_level, s.section_name")->fetchAll();
$subjects = $isAdmin ? $pdo->query("SELECT id, subject_code, subject_name FROM subjects ORDER BY subject_name")->fetchAll() : [];
$teachers = $isAdmin ? $pdo->query("SELECT t.id, u.full_name FROM teachers t JOIN users u ON u.id = t.user_id ORDER BY u.full_name")->fetchAll() : [];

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

<div class="edu-card p-3 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2 no-print">
  <div class="d-flex flex-wrap align-items-center gap-2">
    <h2 class="h6 fw-bold text-navy mb-0 me-2"><i class="bi bi-clock-history text-primary me-2"></i>Weekly Timetable</h2>
    <?php if ($isAdmin || $user['role'] === 'teacher'): ?>
      <select id="ttSectionFilter" class="form-select form-select-sm" style="width:auto;">
        <?php if ($user['role'] === 'teacher'): ?><option value="0">My Teaching Schedule</option><?php endif; ?>
        <?php foreach ($sections as $sec): ?>
          <option value="<?= (int)$sec['id'] ?>"><?= e($sec['class_name'] . ' ' . $sec['section_name']) ?></option>
        <?php endforeach; ?>
      </select>
    <?php elseif (!empty($children)): ?>
      <select id="ttStudentFilter" class="form-select form-select-sm" style="width:auto;">
        <?php foreach ($children as $ch): ?>
          <option value="<?= (int)$ch['student_id'] ?>" <?= $preStudentId === (int)$ch['student_id'] ? 'selected' : '' ?>>
            <?= e($ch['full_name']) ?> (<?= e($ch['class_name'] . ' ' . $ch['section_name']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    <?php endif; ?>
  </div>
  <div class="d-flex gap-2">
    <button type="button" class="btn btn-sm btn-light border" onclick="window.print()"><i class="bi bi-printer me-1"></i> Print</button>
    <?php if ($isAdmin): ?>
      <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addSlotModal">
        <i class="bi bi-plus-circle me-1"></i> Add Period Slot
      </button>
    <?php endif; ?>
  </div>
</div>

<!-- Weekly Timetable Matrix -->
<div class="edu-card p-3">
  <div class="table-responsive">
    <table class="table table-bordered align-middle text-center" id="timetableMatrix">
      <thead class="table-light">
        <tr>
          <th style="width:110px;">Period</th>
          <th>Monday</th>
          <th>Tuesday</th>
          <th>Wednesday</th>
          <th>Thursday</th>
          <th>Friday</th>
        </tr>
      </thead>
      <tbody id="ttMatrixBody">
        <tr><td colspan="6" class="py-4 text-muted">Loading timetable...</td></tr>
      </tbody>
    </table>
  </div>
</div>

<?php if ($isAdmin): ?>
<div class="modal fade" id="addSlotModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" id="addSlotForm">
      <div class="modal-header bg-navy text-white">
        <h2 class="modal-title h6 fw-bold">Schedule Timetable Period (Conflict-Checked)</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="action" value="save_slot">
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label small fw-semibold">Class &amp; Section *</label>
            <select name="section_id" id="slotSection" class="form-select" required>
              <?php foreach ($sections as $sec): ?>
                <option value="<?= (int)$sec['id'] ?>" data-room="<?= e($sec['room_number']) ?>"><?= e($sec['class_name'] . ' ' . $sec['section_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold">Subject *</label>
            <select name="subject_id" class="form-select" required>
              <?php foreach ($subjects as $sub): ?><option value="<?= (int)$sub['id'] ?>"><?= e($sub['subject_name']) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Teacher *</label>
          <select name="teacher_id" class="form-select" required>
            <?php foreach ($teachers as $t): ?><option value="<?= (int)$t['id'] ?>"><?= e($t['full_name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-4">
            <label class="form-label small fw-semibold">Day *</label>
            <select name="day_of_week" class="form-select" required>
              <option>Monday</option><option>Tuesday</option><option>Wednesday</option><option>Thursday</option><option>Friday</option>
            </select>
          </div>
          <div class="col-4">
            <label class="form-label small fw-semibold">Period (1–6) *</label>
            <input type="number" name="period_number" min="1" max="6" value="1" class="form-control" required>
          </div>
          <div class="col-4">
            <label class="form-label small fw-semibold">Room *</label>
            <input type="text" name="room_number" id="slotRoom" class="form-control" value="R-101" required>
          </div>
        </div>
        <div class="row g-2">
          <div class="col-6"><label class="form-label small fw-semibold">Start Time *</label><input type="time" name="start_time" class="form-control" value="08:30" required></div>
          <div class="col-6"><label class="form-label small fw-semibold">End Time *</label><input type="time" name="end_time" class="form-control" value="09:20" required></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary">Save &amp; Validate Conflicts</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php
$isAdminJs = $isAdmin ? 'true' : 'false';
$pageScript = <<<JS
$(function () {
  const isAdmin = {$isAdminJs};
  const days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];

  function loadTimetable() {
    Eduvance.apiGet('ajax/timetable_api.php', {
      action: 'get',
      section_id: $('#ttSectionFilter').length ? $('#ttSectionFilter').val() : 0,
      student_id: $('#ttStudentFilter').length ? $('#ttStudentFilter').val() : 0
    }).done(function (res) {
      const slots = res.slots || [];
      const maxP = Math.max(5, ...slots.map(s => Number(s.period_number)));
      let html = '';
      for (let p = 1; p <= maxP; p++) {
        html += `<tr><th class="bg-light text-navy small">Period \${p}</th>`;
        days.forEach(d => {
          const matches = slots.filter(s => s.day_of_week === d && Number(s.period_number) === p);
          if (!matches.length) {
            html += `<td class="text-muted small">—</td>`;
          } else {
            html += `<td class="text-start">` + matches.map(m => `
              <div class="tt-cell mb-1 position-relative">
                <div class="tt-cell-subject">\${Eduvance.escapeHtml(m.subject_name)}</div>
                <div class="tt-cell-meta">\${Eduvance.escapeHtml(m.teacher_name)}</div>
                <div class="tt-cell-meta">\${Eduvance.escapeHtml(m.class_name + ' ' + m.section_name)} &bull; \${Eduvance.escapeHtml(m.room_number)} (\${m.start_time.slice(0,5)})</div>
                \${isAdmin ? `<button type="button" class="btn btn-sm btn-link text-danger p-0 position-absolute top-0 end-0 me-1 del-slot-btn no-print" data-id="\${m.id}" title="Remove slot"><i class="bi bi-x"></i></button>` : ''}
              </div>
            `).join('') + `</td>`;
          }
        });
        html += `</tr>`;
      }
      $('#ttMatrixBody').html(html);
    });
  }

  $('#ttSectionFilter, #ttStudentFilter').on('change', loadTimetable);

  if (isAdmin) {
    $('#slotSection').on('change', function () {
      const room = $(this).find(':selected').data('room');
      if (room) $('#slotRoom').val(room);
    });

    $('#addSlotForm').on('submit', function (e) {
      e.preventDefault();
      Eduvance.apiPost('ajax/timetable_api.php', $(this).serialize())
        .done(function (res) {
          Eduvance.toast(res.message, 'success');
          bootstrap.Modal.getInstance('#addSlotModal').hide();
          loadTimetable();
        })
        .fail(function (xhr) {
          Eduvance.toast(xhr.responseJSON?.message || 'Conflict detected.', 'danger');
        });
    });

    $(document).on('click', '.del-slot-btn', function () {
      if (!confirm('Remove this timetable slot?')) return;
      Eduvance.apiPost('ajax/timetable_api.php', { action: 'delete_slot', id: $(this).data('id') })
        .done(function (res) {
          Eduvance.toast(res.message, 'info');
          loadTimetable();
        });
    });
  }

  loadTimetable();
});
JS;
?>
