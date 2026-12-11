<?php
/**
 * EDUVANCE – 403 Unauthorized View
 */
declare(strict_types=1);
?>
<div class="card border-0 shadow-sm rounded-4 p-5 text-center my-4">
  <div class="mx-auto mb-3 text-danger" style="font-size: 3rem;">
    <i class="bi bi-shield-exclamation"></i>
  </div>
  <h2 class="h4 fw-bold text-navy">Access Restricted</h2>
  <p class="text-muted mb-4">Your current role does not have permission to access this module.</p>
  <div>
    <a href="<?= e(asset_url('index.php?page=dashboard')) ?>" class="btn btn-primary">
      <i class="bi bi-arrow-left me-1"></i> Return to Dashboard
    </a>
  </div>
</div>
