<?php
/**
 * EDUVANCE – User Profile & Password Security
 */
declare(strict_types=1);
require_auth();
?>

<div class="row g-3">
  <div class="col-md-6">
    <div class="edu-card p-4">
      <h2 class="h6 fw-bold text-navy mb-3"><i class="bi bi-person-circle text-primary me-2"></i>Account Details</h2>
      <form id="profileForm">
        <input type="hidden" name="action" value="update_profile">
        <div class="mb-3">
          <label class="form-label small fw-semibold">Full Name</label>
          <input type="text" name="full_name" class="form-control" value="<?= e($user['full_name']) ?>" required>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Email Address (Login ID)</label>
          <input type="email" class="form-control bg-light" value="<?= e($user['email']) ?>" disabled>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Phone</label>
          <input type="tel" name="phone" class="form-control" value="<?= e($user['phone'] ?? '') ?>">
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Assigned Role</label>
          <input type="text" class="form-control bg-light text-uppercase" value="<?= e($user['role']) ?>" disabled>
        </div>
        <button type="submit" class="btn btn-primary">Update Profile</button>
      </form>
    </div>
  </div>

  <div class="col-md-6">
    <div class="edu-card p-4">
      <h2 class="h6 fw-bold text-navy mb-3"><i class="bi bi-shield-lock-fill text-teal me-2"></i>Change Password</h2>
      <form id="passwordForm">
        <input type="hidden" name="action" value="change_password">
        <div class="mb-3">
          <label class="form-label small fw-semibold">Current Password</label>
          <input type="password" name="current_password" class="form-control" autocomplete="current-password" required>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">New Password (min 8 chars)</label>
          <input type="password" name="new_password" class="form-control" minlength="8" autocomplete="new-password" required>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Confirm New Password</label>
          <input type="password" name="confirm_password" class="form-control" minlength="8" autocomplete="new-password" required>
        </div>
        <button type="submit" class="btn btn-teal">Change Password</button>
      </form>
    </div>
  </div>
</div>

<?php
$pageScript = <<<JS
$(function () {
  $('#profileForm, #passwordForm').on('submit', function (e) {
    e.preventDefault();
    const form = this;
    Eduvance.apiPost('ajax/settings_api.php', $(this).serialize())
      .done(function (res) {
        Eduvance.toast(res.message, 'success');
        if (form.id === 'passwordForm') form.reset();
      })
      .fail(function (xhr) {
        Eduvance.toast(xhr.responseJSON?.message || 'Update failed.', 'danger');
      });
  });
});
JS;
?>
