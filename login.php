<?php
/**
 * EDUVANCE – Secure Role-Based Login Page
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';

start_secure_session();

if (is_logged_in()) {
    header('Location: ' . asset_url('index.php'));
    exit;
}

$error = '';
$emailInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_or_fail();
    $emailInput = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    $result = attempt_login($emailInput, $password);
    if ($result['success']) {
        header('Location: ' . asset_url('index.php'));
        exit;
    }
    $error = $result['message'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sign In | <?= e(APP_NAME) ?> – <?= e(APP_SUBTITLE) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= e(asset_url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="login-body">
  <main class="login-shell">
    <!-- Left Visual Hero -->
    <section class="login-hero" aria-label="Platform overview">
      <div class="login-hero-inner">
        <div class="brand-lockup">
          <div class="brand-mark" aria-hidden="true">
            <i class="bi bi-mortarboard-fill"></i>
          </div>
          <div>
            <div class="brand-title"><?= e(APP_NAME) ?></div>
            <div class="brand-sub">Smart School Management System</div>
          </div>
        </div>

        <h1 class="hero-headline">Unified Academic Intelligence, Operations &amp; Parent Engagement</h1>
        <p class="hero-copy">
          Designed for modern institutions: track daily attendance, run Python-powered student performance analytics, manage fee receipts, and keep families connected in real time.
        </p>

        <!-- Custom School-Themed SVG Illustration -->
        <div class="hero-illustration" aria-hidden="true">
          <svg viewBox="0 0 460 220" fill="none" xmlns="http://www.w3.org/2000/svg" class="w-100">
            <rect x="12" y="18" width="436" height="184" rx="18" fill="rgba(255,255,255,0.08)" stroke="rgba(255,255,255,0.16)"/>
            <!-- Campus Building -->
            <path d="M56 168V92L116 62L176 92V168H56Z" fill="rgba(255,255,255,0.12)" stroke="rgba(255,255,255,0.35)" stroke-width="2"/>
            <rect x="103" y="124" width="26" height="44" rx="4" fill="#10B981" fill-opacity="0.85"/>
            <rect x="72" y="102" width="18" height="18" rx="3" fill="rgba(255,255,255,0.65)"/>
            <rect x="142" y="102" width="18" height="18" rx="3" fill="rgba(255,255,255,0.65)"/>
            <circle cx="116" cy="82" r="8" fill="#60A5FA"/>
            <!-- Analytics Mini Dashboard Card -->
            <rect x="206" y="42" width="218" height="136" rx="14" fill="rgba(15,37,71,0.75)" stroke="rgba(255,255,255,0.22)"/>
            <text x="224" y="68" fill="#E2E8F0" font-family="Inter,sans-serif" font-size="11" font-weight="600">Performance Trajectory</text>
            <rect x="224" y="80" width="52" height="16" rx="8" fill="rgba(16,185,129,0.2)"/>
            <text x="233" y="92" fill="#34D399" font-family="Inter,sans-serif" font-size="9.5" font-weight="600">+18.4% Avg</text>
            <!-- Trend Line & Bars -->
            <rect x="226" y="138" width="18" height="24" rx="4" fill="#3B82F6" fill-opacity="0.55"/>
            <rect x="254" y="126" width="18" height="36" rx="4" fill="#3B82F6" fill-opacity="0.75"/>
            <rect x="282" y="114" width="18" height="48" rx="4" fill="#60A5FA"/>
            <rect x="310" y="104" width="18" height="58" rx="4" fill="#0D9488"/>
            <rect x="338" y="92" width="18" height="70" rx="4" fill="#10B981"/>
            <path d="M234 132L263 119L291 108L319 98L347 84L388 76" stroke="#34D399" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
            <circle cx="388" cy="76" r="5" fill="#10B981" stroke="#FFFFFF" stroke-width="2"/>
            <!-- Attendance Pill -->
            <rect x="224" y="102" width="18" height="0"/>
          </svg>
        </div>

        <div class="hero-metrics">
          <div class="hero-metric-item">
            <span class="hero-metric-badge"><i class="bi bi-shield-check"></i></span>
            <div>
              <strong>Role-Based Portals</strong>
              <small>Admin, Teacher, Student &amp; Parent</small>
            </div>
          </div>
          <div class="hero-metric-item">
            <span class="hero-metric-badge"><i class="bi bi-graph-up-arrow"></i></span>
            <div>
              <strong>Python Analytics</strong>
              <small>Trend detection &amp; early-risk alerts</small>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- Right Sign-In Form -->
    <section class="login-panel" aria-label="Sign in form">
      <div class="login-card">
        <div class="mb-4">
          <span class="badge rounded-pill text-bg-primary-soft mb-2">Session 2026–2027</span>
          <h2 class="login-title">Welcome back</h2>
          <p class="text-muted mb-0">Sign in to access your EDUVANCE workspace</p>
        </div>

        <?php if ($error !== ''): ?>
          <div class="alert alert-danger d-flex align-items-center gap-2" role="alert">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <span><?= e($error) ?></span>
          </div>
        <?php endif; ?>

        <form method="POST" action="<?= e(asset_url('login.php')) ?>" id="loginForm" novalidate>
          <?= csrf_field() ?>

          <div class="mb-3">
            <label for="email" class="form-label fw-medium">Email Address</label>
            <div class="input-group">
              <span class="input-group-text bg-white"><i class="bi bi-envelope text-muted"></i></span>
              <input
                type="email"
                class="form-control"
                id="email"
                name="email"
                value="<?= e($emailInput) ?>"
                placeholder="you@eduvance.edu"
                autocomplete="username"
                autocorrect="off"
                autocapitalize="none"
                spellcheck="false"
                enterkeyhint="next"
                required
              >
            </div>
            <div class="invalid-feedback">Please enter a valid school email address.</div>
          </div>

          <div class="mb-3">
            <label for="password" class="form-label fw-medium">Password</label>
            <div class="input-group">
              <span class="input-group-text bg-white"><i class="bi bi-lock text-muted"></i></span>
              <input
                type="password"
                class="form-control"
                id="password"
                name="password"
                placeholder="Enter your password"
                autocomplete="current-password"
                enterkeyhint="done"
                required
              >
              <button
                type="button"
                class="btn btn-outline-secondary"
                id="togglePassword"
                aria-pressed="false"
                aria-label="Show password"
              >
                <i class="bi bi-eye" id="togglePasswordIcon"></i>
              </button>
            </div>
            <div class="invalid-feedback">Please enter your password.</div>
          </div>

          <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold mt-2">
            <i class="bi bi-box-arrow-in-right me-1"></i> Sign In
          </button>
        </form>

        <!-- Quick Demo Role Switcher for DBMS Evaluation -->
        <div class="demo-box mt-4">
          <div class="d-flex align-items-center justify-content-between mb-2">
            <span class="small fw-semibold text-navy"><i class="bi bi-lightning-charge-fill text-teal me-1"></i>Demo Accounts (One-Click Fill)</span>
            <span class="badge bg-light text-secondary border">4 Roles</span>
          </div>
          <div class="row g-2">
            <div class="col-6">
              <button type="button" class="btn btn-sm btn-outline-primary w-100 demo-fill-btn" data-email="admin@eduvance.edu" data-pass="Admin@123">
                <i class="bi bi-shield-lock me-1"></i> Admin
              </button>
            </div>
            <div class="col-6">
              <button type="button" class="btn btn-sm btn-outline-primary w-100 demo-fill-btn" data-email="teacher@eduvance.edu" data-pass="Teacher@123">
                <i class="bi bi-person-workspace me-1"></i> Teacher
              </button>
            </div>
            <div class="col-6">
              <button type="button" class="btn btn-sm btn-outline-teal w-100 demo-fill-btn" data-email="student@eduvance.edu" data-pass="Student@123">
                <i class="bi bi-backpack me-1"></i> Student
              </button>
            </div>
            <div class="col-6">
              <button type="button" class="btn btn-sm btn-outline-teal w-100 demo-fill-btn" data-email="parent@eduvance.edu" data-pass="Parent@123">
                <i class="bi bi-people me-1"></i> Parent
              </button>
            </div>
          </div>
          <div class="small text-muted mt-2 text-center" style="font-size: 0.76rem;">
            Passwords hashed with PHP <code>password_hash()</code> (Bcrypt)
          </div>
        </div>
      </div>
    </section>
  </main>

  <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
  <script>
    $(function () {
      $('#togglePassword').on('click', function () {
        const $pwd = $('#password');
        const isText = $pwd.attr('type') === 'text';
        $pwd.attr('type', isText ? 'password' : 'text');
        $(this).attr('aria-pressed', String(!isText)).attr('aria-label', isText ? 'Show password' : 'Hide password');
        $('#togglePasswordIcon').toggleClass('bi-eye bi-eye-slash');
      });

      $('.demo-fill-btn').on('click', function () {
        $('#email').val($(this).data('email'));
        $('#password').val($(this).data('pass'));
        $('#email, #password').removeClass('is-invalid');
      });

      $('#loginForm').on('submit', function (e) {
        if (!this.checkValidity()) {
          e.preventDefault();
          e.stopPropagation();
          $(this).addClass('was-validated');
        }
      });
    });
  </script>
</body>
</html>
