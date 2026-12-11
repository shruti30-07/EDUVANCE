<?php
/**
 * EDUVANCE – Shared Layout Footer & Scripts
 */
declare(strict_types=1);
?>
      </main>

      <footer class="app-footer no-print">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 small text-muted">
          <span>&copy; <?= date('Y') ?> <strong><?= e(APP_NAME) ?></strong> – <?= e($settings['school_name'] ?? 'Eduvance International Academy') ?></span>
          <span>PHP &amp; MySQL 3NF DBMS &bull; Bootstrap 5 &bull; jQuery AJAX &bull; Python Analytics</span>
        </div>
      </footer>
    </div>
  </div>

  <!-- Global Accessible Toast Container -->
  <div class="toast-container position-fixed bottom-0 end-0 p-3 no-print" id="toastContainer" aria-live="polite" aria-atomic="true"></div>

  <!-- Scripts -->
  <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
  <script src="<?= e(asset_url('assets/js/app.js')) ?>"></script>
  <?php if (!empty($pageScript)): ?>
    <script><?= $pageScript ?></script>
  <?php endif; ?>
</body>
</html>
