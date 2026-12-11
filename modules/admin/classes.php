<?php
/**
 * EDUVANCE – Class, Section, Subject, Curriculum & Academic Session Management
 */
declare(strict_types=1);
require_auth(['admin']);

$classes = $pdo->query(
    "SELECT c.*, (SELECT COUNT(*) FROM sections s WHERE s.class_id = c.id) AS sec_cnt,
            (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = c.id AND e.status='active') AS stu_cnt
     FROM classes c ORDER BY c.numeric_level"
)->fetchAll();

$sections = $pdo->query(
    "SELECT s.*, c.class_name FROM sections s JOIN classes c ON c.id = s.class_id ORDER BY c.numeric_level, s.section_name"
)->fetchAll();

$subjects = $pdo->query("SELECT * FROM subjects ORDER BY subject_code")->fetchAll();

$classSubjects = $pdo->query(
    "SELECT cs.*, c.class_name, sub.subject_code, sub.subject_name
     FROM class_subjects cs
     JOIN classes c ON c.id = cs.class_id
     JOIN subjects sub ON sub.id = cs.subject_id
     ORDER BY c.numeric_level, sub.subject_name"
)->fetchAll();

$sessions = $pdo->query("SELECT * FROM academic_sessions ORDER BY start_date DESC")->fetchAll();
?>

<div class="row g-3">
  <!-- Classes & Sections -->
  <div class="col-lg-6">
    <div class="edu-card p-3 h-100">
      <h2 class="h6 fw-bold text-navy mb-3">1. Classes (Grade Levels)</h2>
      <form class="row g-2 mb-3 ajax-cls-form">
        <input type="hidden" name="action" value="create_class">
        <div class="col-5"><input type="text" name="class_name" class="form-control form-control-sm" placeholder="e.g. Grade 12" required></div>
        <div class="col-3"><input type="number" name="numeric_level" class="form-control form-control-sm" placeholder="Level (12)" min="1" max="15" required></div>
        <div class="col-4"><button type="submit" class="btn btn-sm btn-primary w-100">Add Class</button></div>
      </form>
      <div class="table-wrapper" style="max-height:240px;">
        <table class="table table-sm align-middle">
          <thead><tr><th>Class</th><th>Level</th><th>Sections</th><th>Students</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($classes as $c): ?>
              <tr>
                <td><strong><?= e($c['class_name']) ?></strong></td>
                <td><?= (int)$c['numeric_level'] ?></td>
                <td><?= (int)$c['sec_cnt'] ?></td>
                <td><?= (int)$c['stu_cnt'] ?></td>
                <td class="text-end">
                  <button type="button" class="btn btn-sm btn-link text-danger p-0 cls-del-btn" data-action="delete_class" data-id="<?= (int)$c['id'] ?>"><i class="bi bi-trash"></i></button>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <hr class="my-3">
      <h3 class="h6 fw-bold text-navy mb-2">2. Sections</h3>
      <form class="row g-2 mb-3 ajax-cls-form">
        <input type="hidden" name="action" value="create_section">
        <div class="col-4">
          <select name="class_id" class="form-select form-select-sm" required>
            <?php foreach ($classes as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['class_name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-2"><input type="text" name="section_name" class="form-control form-control-sm" placeholder="C" maxlength="10" required></div>
        <div class="col-3"><input type="text" name="room_number" class="form-control form-control-sm" placeholder="Room"></div>
        <div class="col-3"><button type="submit" class="btn btn-sm btn-outline-primary w-100">Add Section</button></div>
      </form>
      <div class="table-wrapper" style="max-height:220px;">
        <table class="table table-sm align-middle">
          <thead><tr><th>Class</th><th>Section</th><th>Room</th><th>Capacity</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($sections as $s): ?>
              <tr>
                <td><?= e($s['class_name']) ?></td>
                <td><span class="badge bg-primary-subtle text-primary"><?= e($s['section_name']) ?></span></td>
                <td><?= e($s['room_number'] ?? '—') ?></td>
                <td><?= (int)$s['capacity'] ?></td>
                <td class="text-end">
                  <button type="button" class="btn btn-sm btn-link text-danger p-0 cls-del-btn" data-action="delete_section" data-id="<?= (int)$s['id'] ?>"><i class="bi bi-trash"></i></button>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Subjects & Curriculum Mapping -->
  <div class="col-lg-6">
    <div class="edu-card p-3 h-100">
      <h2 class="h6 fw-bold text-navy mb-3">3. Subjects Catalog</h2>
      <form class="row g-2 mb-3 ajax-cls-form">
        <input type="hidden" name="action" value="create_subject">
        <div class="col-3"><input type="text" name="subject_code" class="form-control form-control-sm" placeholder="BIO108" required></div>
        <div class="col-4"><input type="text" name="subject_name" class="form-control form-control-sm" placeholder="Biology" required></div>
        <div class="col-3"><input type="text" name="department" class="form-control form-control-sm" placeholder="Sciences" value="Sciences"></div>
        <div class="col-2"><button type="submit" class="btn btn-sm btn-primary w-100">Add</button></div>
      </form>
      <div class="table-wrapper" style="max-height:220px;">
        <table class="table table-sm align-middle">
          <thead><tr><th>Code</th><th>Subject Name</th><th>Department</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($subjects as $sub): ?>
              <tr>
                <td><span class="font-monospace small"><?= e($sub['subject_code']) ?></span></td>
                <td><strong><?= e($sub['subject_name']) ?></strong></td>
                <td><?= e($sub['department']) ?></td>
                <td class="text-end">
                  <button type="button" class="btn btn-sm btn-link text-danger p-0 cls-del-btn" data-action="delete_subject" data-id="<?= (int)$sub['id'] ?>"><i class="bi bi-trash"></i></button>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <hr class="my-3">
      <h3 class="h6 fw-bold text-navy mb-2">4. Assign Subject to Class (Curriculum)</h3>
      <form class="row g-2 mb-3 ajax-cls-form">
        <input type="hidden" name="action" value="map_class_subject">
        <div class="col-4">
          <select name="class_id" class="form-select form-select-sm" required>
            <?php foreach ($classes as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['class_name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-4">
          <select name="subject_id" class="form-select form-select-sm" required>
            <?php foreach ($subjects as $sub): ?><option value="<?= (int)$sub['id'] ?>"><?= e($sub['subject_name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-2"><input type="number" name="max_marks" class="form-control form-control-sm" value="100" title="Max Marks"></div>
        <div class="col-2"><button type="submit" class="btn btn-sm btn-teal w-100">Link</button></div>
      </form>
      <div class="table-wrapper" style="max-height:220px;">
        <table class="table table-sm align-middle">
          <thead><tr><th>Class</th><th>Subject</th><th>Max / Pass</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($classSubjects as $cs): ?>
              <tr>
                <td><?= e($cs['class_name']) ?></td>
                <td><?= e($cs['subject_name']) ?></td>
                <td><?= (int)$cs['max_marks'] ?> / <?= (int)$cs['pass_marks'] ?></td>
                <td class="text-end">
                  <button type="button" class="btn btn-sm btn-link text-danger p-0 cls-del-btn" data-action="unmap_class_subject" data-id="<?= (int)$cs['id'] ?>"><i class="bi bi-x-circle"></i></button>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Academic Sessions -->
  <div class="col-12">
    <div class="edu-card p-3">
      <h2 class="h6 fw-bold text-navy mb-3">5. Academic Sessions</h2>
      <form class="row g-2 mb-3 ajax-cls-form align-items-end">
        <input type="hidden" name="action" value="create_session">
        <div class="col-md-3">
          <label class="form-label small mb-1">Session Name</label>
          <input type="text" name="session_name" class="form-control form-control-sm" placeholder="2027-2028" required>
        </div>
        <div class="col-md-3">
          <label class="form-label small mb-1">Start Date</label>
          <input type="date" name="start_date" class="form-control form-control-sm" required>
        </div>
        <div class="col-md-3">
          <label class="form-label small mb-1">End Date</label>
          <input type="date" name="end_date" class="form-control form-control-sm" required>
        </div>
        <div class="col-md-3">
          <button type="submit" class="btn btn-sm btn-primary w-100">Create Academic Session</button>
        </div>
      </form>
      <div class="table-wrapper">
        <table class="table table-sm align-middle">
          <thead><tr><th>Session</th><th>Start</th><th>End</th><th>Status</th><th class="text-end">Action</th></tr></thead>
          <tbody>
            <?php foreach ($sessions as $sess): ?>
              <tr>
                <td><strong><?= e($sess['session_name']) ?></strong></td>
                <td><?= e(format_date_human($sess['start_date'])) ?></td>
                <td><?= e(format_date_human($sess['end_date'])) ?></td>
                <td><?= $sess['is_current'] ? '<span class="badge bg-success">Active Current</span>' : '<span class="badge bg-light text-secondary border">Archived</span>' ?></td>
                <td class="text-end">
                  <?php if (!$sess['is_current']): ?>
                    <button type="button" class="btn btn-sm btn-outline-primary set-cur-sess-btn" data-id="<?= (int)$sess['id'] ?>">Set Current</button>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php
$pageScript = <<<JS
$(function () {
  $('.ajax-cls-form').on('submit', function (e) {
    e.preventDefault();
    Eduvance.apiPost('ajax/classes_api.php', $(this).serialize())
      .done(function (res) {
        Eduvance.toast(res.message, 'success');
        setTimeout(() => location.reload(), 550);
      })
      .fail(function (xhr) {
        Eduvance.toast(xhr.responseJSON?.message || 'Action failed.', 'danger');
      });
  });

  $('.cls-del-btn').on('click', function () {
    if (!confirm('Delete this item?')) return;
    Eduvance.apiPost('ajax/classes_api.php', { action: $(this).data('action'), id: $(this).data('id') })
      .done(function (res) {
        Eduvance.toast(res.message, 'info');
        setTimeout(() => location.reload(), 550);
      })
      .fail(function (xhr) {
        Eduvance.toast(xhr.responseJSON?.message || 'Cannot delete item.', 'danger');
      });
  });

  $('.set-cur-sess-btn').on('click', function () {
    Eduvance.apiPost('ajax/classes_api.php', { action: 'set_current_session', id: $(this).data('id') })
      .done(function (res) {
        Eduvance.toast(res.message, 'success');
        setTimeout(() => location.reload(), 550);
      });
  });
});
JS;
?>
