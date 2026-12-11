<?php
/**
 * EDUVANCE – School Activity Dashboard (Unified Calendar of Exams, Events, Holidays & Notices)
 */
declare(strict_types=1);
require_auth(['admin', 'teacher', 'student', 'parent']);

$sessionId = (int) $currentSession['id'];
$canManage = in_array($user['role'], ['admin', 'teacher'], true);
$filterType = trim((string) ($_GET['type'] ?? 'all'));

// Merge school_events + examinations + recent announcements into one unified timeline
$eventsStmt = $pdo->prepare(
    "SELECT id, title, event_type, event_date, end_date, description, 'school_events' AS source
     FROM school_events WHERE session_id = ?
     ORDER BY event_date ASC"
);
$eventsStmt->execute([$sessionId]);
$events = $eventsStmt->fetchAll();

$examsStmt = $pdo->prepare(
    "SELECT id, exam_name AS title, 'exam' AS event_type, start_date AS event_date, end_date, description, 'examinations' AS source
     FROM examinations WHERE session_id = ?
     ORDER BY start_date ASC"
);
$examsStmt->execute([$sessionId]);
$exams = $examsStmt->fetchAll();

$annStmt = $pdo->query(
    "SELECT id, title, 'announcement' AS event_type, DATE(created_at) AS event_date, expires_at AS end_date, content AS description, 'announcements' AS source
     FROM announcements ORDER BY created_at DESC LIMIT 8"
);
$notices = $annStmt->fetchAll();

$timeline = array_merge($events, $exams, $notices);
if ($filterType !== 'all') {
    $timeline = array_values(array_filter($timeline, fn($item) => $item['event_type'] === $filterType));
}
usort($timeline, fn($a, $b) => strcmp($a['event_date'], $b['event_date']));

$counts = ['exam' => 0, 'holiday' => 0, 'event' => 0, 'meeting' => 0, 'announcement' => 0];
foreach (array_merge($events, $exams, $notices) as $it) {
    $t = $it['event_type'];
    if (isset($counts[$t])) $counts[$t]++;
}
?>

<!-- Summary Filter Pills -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="kpi-card py-3">
      <div><div class="kpi-label">Examinations</div><div class="kpi-value text-primary"><?= $counts['exam'] ?></div></div>
      <span class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-journal-check"></i></span>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="kpi-card py-3">
      <div><div class="kpi-label">School Events</div><div class="kpi-value text-teal"><?= $counts['event'] + $counts['meeting'] ?></div></div>
      <span class="kpi-icon bg-teal-soft text-teal"><i class="bi bi-stars"></i></span>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="kpi-card py-3">
      <div><div class="kpi-label">Holidays</div><div class="kpi-value text-success"><?= $counts['holiday'] ?></div></div>
      <span class="kpi-icon bg-success-subtle text-success"><i class="bi bi-sun-fill"></i></span>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="kpi-card py-3">
      <div><div class="kpi-label">Announcements</div><div class="kpi-value text-warning"><?= $counts['announcement'] ?></div></div>
      <span class="kpi-icon bg-warning-subtle text-warning"><i class="bi bi-megaphone-fill"></i></span>
    </div>
  </div>
</div>

<div class="edu-card p-3 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
  <div class="btn-group btn-group-sm" role="group" aria-label="Filter calendar items">
    <?php foreach (['all' => 'All Activity', 'exam' => 'Exams', 'event' => 'Events', 'holiday' => 'Holidays', 'meeting' => 'Meetings', 'announcement' => 'Notices'] as $k => $lbl): ?>
      <a href="<?= e(asset_url('index.php?page=calendar&type=' . $k)) ?>" class="btn <?= $filterType === $k ? 'btn-primary' : 'btn-outline-primary' ?>"><?= e($lbl) ?></a>
    <?php endforeach; ?>
  </div>
  <?php if ($canManage): ?>
    <button type="button" class="btn btn-sm btn-teal" data-bs-toggle="modal" data-bs-target="#addEventModal">
      <i class="bi bi-calendar-plus me-1"></i> Add Event / Holiday
    </button>
  <?php endif; ?>
</div>

<div class="edu-card p-3">
  <h2 class="h6 fw-bold text-navy mb-3"><i class="bi bi-calendar3-event text-primary me-2"></i>Unified Academic Activity Calendar</h2>
  <?php if (empty($timeline)): ?>
    <div class="empty-state py-4">No scheduled activities match this filter.</div>
  <?php else: ?>
    <div class="row g-3">
      <?php foreach ($timeline as $item): ?>
        <?php
          $badgeMap = [
            'exam' => 'bg-primary',
            'holiday' => 'bg-success',
            'event' => 'bg-info text-dark',
            'meeting' => 'bg-secondary',
            'announcement' => 'bg-warning text-dark',
          ];
          $bCls = $badgeMap[$item['event_type']] ?? 'bg-primary';
          $ts = strtotime($item['event_date']);
        ?>
        <div class="col-md-6 col-xl-4">
          <div class="p-3 border rounded-4 h-100 d-flex gap-3 bg-white shadow-sm">
            <div class="text-center rounded-3 bg-light border px-3 py-2 align-self-start" style="min-width:68px;">
              <div class="small text-uppercase fw-bold text-primary"><?= $ts ? date('M', $ts) : '' ?></div>
              <div class="h4 fw-bold text-navy mb-0"><?= $ts ? date('d', $ts) : '' ?></div>
            </div>
            <div class="flex-grow-1 min-w-0">
              <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                <span class="badge <?= $bCls ?> text-uppercase" style="font-size:0.65rem;"><?= e($item['event_type']) ?></span>
                <?php if ($user['role'] === 'admin' && $item['source'] === 'school_events'): ?>
                  <button type="button" class="btn btn-sm btn-link text-danger p-0 del-ev-btn" data-id="<?= (int)$item['id'] ?>"><i class="bi bi-trash"></i></button>
                <?php endif; ?>
              </div>
              <h3 class="h6 fw-bold text-navy mb-1"><?= e($item['title']) ?></h3>
              <p class="small text-muted mb-1"><?= e(mb_strimwidth((string)($item['description'] ?? ''), 0, 120, '...')) ?></p>
              <?php if (!empty($item['end_date']) && $item['end_date'] !== $item['event_date']): ?>
                <div class="small text-teal fw-medium">Until <?= e(format_date_human($item['end_date'])) ?></div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php if ($canManage): ?>
<div class="modal fade" id="addEventModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" id="addEventForm">
      <div class="modal-header bg-navy text-white">
        <h2 class="modal-title h6 fw-bold">Add Calendar Event or Holiday</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="action" value="create_event">
        <div class="mb-3">
          <label class="form-label small fw-semibold">Title *</label>
          <input type="text" name="title" class="form-control" placeholder="Annual Sports Day" required>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Category *</label>
          <select name="event_type" class="form-select">
            <option value="event">School Event</option>
            <option value="holiday">Holiday</option>
            <option value="meeting">Parent/Staff Meeting</option>
            <option value="exam">Exam Milestone</option>
          </select>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6"><label class="form-label small fw-semibold">Start Date *</label><input type="date" name="event_date" class="form-control" required></div>
          <div class="col-6"><label class="form-label small fw-semibold">End Date (Optional)</label><input type="date" name="end_date" class="form-control"></div>
        </div>
        <div>
          <label class="form-label small fw-semibold">Description</label>
          <textarea name="description" rows="2" class="form-control"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-teal">Save to Calendar</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php
$pageScript = <<<JS
$(function () {
  $('#addEventForm').on('submit', function (e) {
    e.preventDefault();
    Eduvance.apiPost('ajax/announcements_api.php', $(this).serialize())
      .done(function (res) {
        Eduvance.toast(res.message, 'success');
        setTimeout(() => location.reload(), 550);
      })
      .fail(function (xhr) {
        Eduvance.toast(xhr.responseJSON?.message || 'Failed to add event.', 'danger');
      });
  });

  $('.del-ev-btn').on('click', function () {
    if (!confirm('Remove this event from calendar?')) return;
    Eduvance.apiPost('ajax/announcements_api.php', { action: 'delete_event', id: $(this).data('id') })
      .done(function (res) {
        Eduvance.toast(res.message, 'info');
        setTimeout(() => location.reload(), 500);
      });
  });
});
JS;
?>
