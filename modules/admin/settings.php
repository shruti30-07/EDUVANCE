<?php
/**
 * EDUVANCE – System Settings, Configurable Alert Thresholds & DBMS Showcase
 */
declare(strict_types=1);
require_auth(['admin']);

$tablesCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'"
)->fetchColumn();
$viewsCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'VIEW'"
)->fetchColumn();
?>

<div class="row g-3">
  <div class="col-lg-7">
    <div class="edu-card p-4">
      <h2 class="h6 fw-bold text-navy mb-3"><i class="bi bi-sliders2 text-primary me-2"></i>Institution &amp; Alert Configuration</h2>
      <form id="settingsForm">
        <input type="hidden" name="action" value="update_settings">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">School Name</label>
            <input type="text" name="school_name" class="form-control" value="<?= e($settings['school_name'] ?? '') ?>" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Tagline</label>
            <input type="text" name="school_tagline" class="form-control" value="<?= e($settings['school_tagline'] ?? '') ?>">
          </div>
          <div class="col-md-8">
            <label class="form-label small fw-semibold">Campus Address</label>
            <input type="text" name="school_address" class="form-control" value="<?= e($settings['school_address'] ?? '') ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Currency Symbol</label>
            <input type="text" name="currency_symbol" class="form-control" value="<?= e($settings['currency_symbol'] ?? '₹') ?>" maxlength="5">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Official Phone</label>
            <input type="text" name="school_phone" class="form-control" value="<?= e($settings['school_phone'] ?? '') ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Official Email</label>
            <input type="email" name="school_email" class="form-control" value="<?= e($settings['school_email'] ?? '') ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold text-danger">Attendance Alert Threshold (%)</label>
            <input type="number" name="attendance_alert_threshold" min="10" max="100" class="form-control" value="<?= e($settings['attendance_alert_threshold'] ?? '75') ?>" required>
            <div class="form-text">Students below this percentage trigger alerts for teachers &amp; parents.</div>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Default Passing Percentage (%)</label>
            <input type="number" name="passing_percentage" min="10" max="100" class="form-control" value="<?= e($settings['passing_percentage'] ?? '35') ?>" required>
          </div>
        </div>
        <div class="mt-4">
          <button type="submit" class="btn btn-primary" id="saveSettingsBtn">
            <i class="bi bi-check2-circle me-1"></i> Save Settings
          </button>
        </div>
      </form>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="edu-card p-4 h-100">
      <h2 class="h6 fw-bold text-navy mb-3"><i class="bi bi-database-check text-teal me-2"></i>DBMS Architecture Health</h2>
      <div class="row g-2 mb-3">
        <div class="col-6">
          <div class="p-3 bg-light rounded-3 text-center">
            <div class="h4 fw-bold text-navy mb-0"><?= $tablesCount ?></div>
            <div class="small text-muted">3NF Base Tables</div>
          </div>
        </div>
        <div class="col-6">
          <div class="p-3 bg-light rounded-3 text-center">
            <div class="h4 fw-bold text-teal mb-0"><?= $viewsCount ?></div>
            <div class="small text-muted">Relational Views</div>
          </div>
        </div>
      </div>
      <ul class="list-group list-group-flush small">
        <li class="list-group-item px-0"><i class="bi bi-check-circle-fill text-success me-2"></i>Prepared Statements via PHP PDO (`ATTR_EMULATE_PREPARES = false`)</li>
        <li class="list-group-item px-0"><i class="bi bi-check-circle-fill text-success me-2"></i>Unique constraints prevent duplicate attendance &amp; timetable slots</li>
        <li class="list-group-item px-0"><i class="bi bi-check-circle-fill text-success me-2"></i>ACID Transactions on Admissions, Marks, and Fee Payments</li>
        <li class="list-group-item px-0"><i class="bi bi-check-circle-fill text-success me-2"></i>Python Engine: <?= resolve_python_binary() ? '<span class="text-teal fw-semibold">Detected (' . e(resolve_python_binary()) . ')</span>' : '<span class="text-danger">Not found on PATH</span>' ?></li>
      </ul>
      <div class="mt-3 p-3 bg-light rounded-3 small text-muted">
        See <code>database/queries_showcase.sql</code>, <code>docs/er_diagram.md</code>, and <code>docs/database_schema.md</code> for complete academic DBMS documentation.
      </div>
    </div>
  </div>
</div>

<?php
$pageScript = <<<JS
$(function () {
  $('#settingsForm').on('submit', function (e) {
    e.preventDefault();
    const \$btn = $('#saveSettingsBtn');
    Eduvance.setBtnLoading(\$btn, true, 'Saving...');
    Eduvance.apiPost('ajax/settings_api.php', $(this).serialize())
      .done(function (res) {
        Eduvance.toast(res.message, 'success');
      })
      .fail(function (xhr) {
        Eduvance.toast(xhr.responseJSON?.message || 'Update failed.', 'danger');
      })
      .always(function () {
        Eduvance.setBtnLoading(\$btn, false);
      });
  });
});
JS;
?>
