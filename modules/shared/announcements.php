<?php
/**
 * EDUVANCE – Announcements & Notice Board
 */
declare(strict_types=1);
require_auth(['admin', 'teacher', 'student', 'parent']);

$role = $user['role'];
$canPost = in_array($role, ['admin', 'teacher'], true);
$sessionId = (int) $currentSession['id'];

$classes = [];
if ($role === 'admin') {
    $classes = $pdo->query("SELECT id, class_name FROM classes ORDER BY numeric_level")->fetchAll();
} elseif ($role === 'teacher') {
    $tid = (int) ($user['meta']['teacher_id'] ?? 0);
    $st = $pdo->prepare("SELECT DISTINCT c.id, c.class_name, c.numeric_level FROM teacher_subjects ts JOIN classes c ON c.id = ts.class_id WHERE ts.teacher_id = ? AND ts.session_id = ? ORDER BY c.numeric_level");
    $st->execute([$tid, $sessionId]);
    $classes = $st->fetchAll();
}

// Role-filtered announcements
$where = ['1=1'];
$params = [];
if ($role === 'student') {
    $cid = (int) ($user['meta']['class_id'] ?? 0);
    $where[] = "(a.audience IN ('all','students') OR (a.audience = 'class' AND a.target_class_id = ?))";
    $params[] = $cid;
} elseif ($role === 'parent') {
    $where[] = "a.audience IN ('all','parents','class')";
} elseif ($role === 'teacher') {
    $where[] = "a.audience IN ('all','teachers','class')";
}

$sql = "SELECT a.*, u.full_name AS author_name, u.role AS author_role, c.class_name
        FROM announcements a
        JOIN users u ON u.id = a.created_by
        LEFT JOIN classes c ON c.id = a.target_class_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY a.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$announcements = $stmt->fetchAll();
?>

<div class="row g-3">
  <?php if ($canPost): ?>
  <div class="col-lg-4">
    <div class="edu-card p-3">
      <h2 class="h6 fw-bold text-navy mb-3"><i class="bi bi-megaphone-fill text-primary me-2"></i>Publish Announcement</h2>
      <form id="publishAnnForm">
        <input type="hidden" name="action" value="publish_announcement">
        <div class="mb-3">
          <label class="form-label small fw-semibold">Title *</label>
          <input type="text" name="title" class="form-control" placeholder="Announcement headline" required>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Audience *</label>
          <select name="audience" id="annAudience" class="form-select">
            <?php if ($role === 'admin'): ?>
              <option value="all">Entire School (All Roles)</option>
              <option value="teachers">Teachers Only</option>
              <option value="students">Students Only</option>
              <option value="parents">Parents Only</option>
            <?php endif; ?>
            <option value="class" <?= $role === 'teacher' ? 'selected' : '' ?>>Specific Class</option>
          </select>
        </div>
        <div class="mb-3 <?= $role === 'teacher' ? '' : 'd-none' ?>" id="annClassGroup">
          <label class="form-label small fw-semibold">Target Class *</label>
          <select name="target_class_id" class="form-select">
            <option value="">Select class...</option>
            <?php foreach ($classes as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['class_name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label small fw-semibold">Priority</label>
            <select name="priority" class="form-select">
              <option value="normal">Normal</option>
              <option value="important">Important</option>
              <option value="urgent">Urgent</option>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold">Expires On</label>
            <input type="date" name="expires_at" class="form-control">
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Message *</label>
          <textarea name="content" rows="4" class="form-control" placeholder="Write clear details..." required></textarea>
        </div>
        <button type="submit" class="btn btn-primary w-100" id="publishAnnBtn">
          <i class="bi bi-send-fill me-1"></i> Publish &amp; Notify
        </button>
      </form>
    </div>
  </div>
  <?php endif; ?>

  <div class="<?= $canPost ? 'col-lg-8' : 'col-12' ?>">
    <div class="edu-card p-3">
      <h2 class="h6 fw-bold text-navy mb-3">Notice Board</h2>
      <?php if (empty($announcements)): ?>
        <div class="empty-state py-4">No announcements posted yet.</div>
      <?php else: ?>
        <div class="d-flex flex-column gap-3">
          <?php foreach ($announcements as $ann): ?>
            <?php
              $pCls = $ann['priority'] === 'urgent' ? 'border-danger' : ($ann['priority'] === 'important' ? 'border-warning' : 'border-primary');
              $bCls = $ann['priority'] === 'urgent' ? 'bg-danger' : ($ann['priority'] === 'important' ? 'bg-warning text-dark' : 'bg-primary');
            ?>
            <div class="p-3 rounded-3 border bg-light border-start border-4 <?= $pCls ?>">
              <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                <div>
                  <h3 class="h6 fw-bold text-navy mb-0"><?= e($ann['title']) ?></h3>
                  <div class="small text-muted">
                    By <?= e($ann['author_name']) ?> (<?= e(ucfirst($ann['author_role'])) ?>) &bull; <?= e(format_date_human($ann['created_at'])) ?>
                    &bull; Audience: <strong><?= e($ann['audience'] === 'class' ? ($ann['class_name'] ?? 'Class') : ucfirst($ann['audience'])) ?></strong>
                  </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                  <span class="badge <?= $bCls ?> text-uppercase"><?= e($ann['priority']) ?></span>
                  <?php if ($role === 'admin' || (int)$ann['created_by'] === (int)$user['id']): ?>
                    <button type="button" class="btn btn-sm btn-outline-danger del-ann-btn" data-id="<?= (int)$ann['id'] ?>" title="Delete"><i class="bi bi-trash"></i></button>
                  <?php endif; ?>
                </div>
              </div>
              <p class="small mb-0 mt-2 text-body"><?= nl2br(e($ann['content'])) ?></p>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php
$pageScript = <<<JS
$(function () {
  $('#annAudience').on('change', function () {
    $('#annClassGroup').toggleClass('d-none', $(this).val() !== 'class');
  });

  $('#publishAnnForm').on('submit', function (e) {
    e.preventDefault();
    const \$btn = $('#publishAnnBtn');
    Eduvance.setBtnLoading(\$btn, true, 'Publishing...');
    Eduvance.apiPost('ajax/announcements_api.php', $(this).serialize())
      .done(function (res) {
        Eduvance.toast(res.message, 'success');
        setTimeout(() => location.reload(), 600);
      })
      .fail(function (xhr) {
        Eduvance.toast(xhr.responseJSON?.message || 'Failed to publish.', 'danger');
      })
      .always(function () {
        Eduvance.setBtnLoading(\$btn, false);
      });
  });

  $('.del-ann-btn').on('click', function () {
    if (!confirm('Delete this announcement?')) return;
    Eduvance.apiPost('ajax/announcements_api.php', { action: 'delete_announcement', id: $(this).data('id') })
      .done(function (res) {
        Eduvance.toast(res.message, 'info');
        setTimeout(() => location.reload(), 500);
      });
  });
});
JS;
?>
