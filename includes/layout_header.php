<?php
/**
 * EDUVANCE – Shared Authenticated Layout Header (Sidebar + Topbar)
 */
declare(strict_types=1);

$navGroups = [
    'Overview' => [
        ['page' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'bi-grid-1x2-fill', 'roles' => ['admin', 'teacher', 'student', 'parent']],
        ['page' => 'calendar',  'label' => 'Activity Calendar', 'icon' => 'bi-calendar3-event', 'roles' => ['admin', 'teacher', 'student', 'parent']],
        ['page' => 'analytics', 'label' => 'Smart Analytics (Py)', 'icon' => 'bi-cpu-fill', 'roles' => ['admin', 'teacher', 'student', 'parent']],
    ],
    'Academics' => [
        ['page' => 'students',  'label' => 'Students', 'icon' => 'bi-mortarboard-fill', 'roles' => ['admin', 'teacher']],
        ['page' => 'teachers',  'label' => 'Teachers', 'icon' => 'bi-person-badge-fill', 'roles' => ['admin']],
        ['page' => 'classes',   'label' => 'Classes & Subjects', 'icon' => 'bi-diagram-3-fill', 'roles' => ['admin']],
        ['page' => 'timetable', 'label' => 'Timetable', 'icon' => 'bi-clock-history', 'roles' => ['admin', 'teacher', 'student', 'parent']],
    ],
    'Evaluation & Attendance' => [
        ['page' => 'attendance',        'label' => 'Attendance', 'icon' => 'bi-calendar-check-fill', 'roles' => ['admin', 'teacher', 'student', 'parent']],
        ['page' => 'attendance_alerts', 'label' => 'Attendance Alerts', 'icon' => 'bi-exclamation-diamond-fill', 'roles' => ['admin', 'teacher', 'student', 'parent']],
        ['page' => 'exams',             'label' => 'Exams & Marks', 'icon' => 'bi-journal-check', 'roles' => ['admin', 'teacher', 'student', 'parent']],
        ['page' => 'report_card',       'label' => 'Report Card', 'icon' => 'bi-file-earmark-richtext-fill', 'roles' => ['admin', 'teacher', 'student', 'parent']],
    ],
    'Administration' => [
        ['page' => 'fees',          'label' => 'Fees & Receipts', 'icon' => 'bi-credit-card-2-front-fill', 'roles' => ['admin', 'student', 'parent']],
        ['page' => 'announcements', 'label' => 'Announcements', 'icon' => 'bi-megaphone-fill', 'roles' => ['admin', 'teacher', 'student', 'parent']],
        ['page' => 'settings',      'label' => 'Settings & DBMS', 'icon' => 'bi-sliders2', 'roles' => ['admin']],
    ],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <meta name="base-url" content="<?= e(app_base_url()) ?>">
  <title><?= e($pageTitle ?? 'Dashboard') ?> | <?= e(APP_NAME) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= e(asset_url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="app-body">
  <a href="#main-content" class="skip-link visually-hidden-focusable">Skip to main content</a>

  <div class="app-shell">
    <!-- Sidebar Backdrop (Mobile) -->
    <div class="sidebar-backdrop d-lg-none" id="sidebarBackdrop"></div>

    <!-- Sidebar Navigation -->
    <aside class="app-sidebar no-print" id="appSidebar" aria-label="Primary Sidebar Navigation">
      <div class="sidebar-brand">
        <a href="<?= e(asset_url('index.php')) ?>" class="d-flex align-items-center gap-2 text-decoration-none text-white">
          <span class="sidebar-logo-icon"><i class="bi bi-mortarboard-fill"></i></span>
          <span>
            <strong class="d-block lh-1" style="font-size:1.05rem; letter-spacing:0.03em;"><?= e(APP_NAME) ?></strong>
            <small class="text-white-50" style="font-size:0.7rem;">Smart School ERP</small>
          </span>
        </a>
        <button type="button" class="btn btn-sm btn-link text-white-50 d-lg-none ms-auto" id="closeSidebarBtn" aria-label="Close navigation menu">
          <i class="bi bi-x-lg"></i>
        </button>
      </div>

      <div class="sidebar-session-pill mx-3 mb-2">
        <span class="dot-live"></span>
        <span class="small text-white-50">Session:</span>
        <strong class="small text-white ms-auto"><?= e($currentSession['session_name'] ?? '2026-2027') ?></strong>
      </div>

      <nav class="sidebar-nav" aria-label="Main modules">
        <?php foreach ($navGroups as $groupLabel => $items): ?>
          <?php
            $visibleItems = array_filter($items, fn($item) => in_array($role, $item['roles'], true));
            if (empty($visibleItems)) continue;
          ?>
          <div class="nav-group-label"><?= e($groupLabel) ?></div>
          <ul class="nav flex-column gap-1 px-2 mb-2">
            <?php foreach ($visibleItems as $item): ?>
              <?php $active = ($page === $item['page']); ?>
              <li class="nav-item">
                <a
                  href="<?= e(asset_url('index.php?page=' . $item['page'])) ?>"
                  class="nav-link sidebar-link <?= $active ? 'active' : '' ?>"
                  <?= $active ? 'aria-current="page"' : '' ?>
                >
                  <i class="bi <?= e($item['icon']) ?>"></i>
                  <span><?= e($item['label']) ?></span>
                </a>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endforeach; ?>
      </nav>

      <div class="sidebar-footer p-3 mt-auto">
        <div class="d-flex align-items-center gap-2">
          <img src="<?= e(student_avatar_url($user['avatar_path'] ?? null, $user['full_name'])) ?>" alt="" class="rounded-circle" width="36" height="36">
          <div class="overflow-hidden">
            <div class="text-white small fw-semibold text-truncate"><?= e($user['full_name']) ?></div>
            <span class="badge bg-teal-soft text-teal-light text-uppercase" style="font-size:0.65rem;"><?= e($role) ?></span>
          </div>
          <a href="<?= e(asset_url('logout.php')) ?>" class="btn btn-sm btn-outline-light ms-auto" title="Sign Out" aria-label="Sign out">
            <i class="bi bi-box-arrow-right"></i>
          </a>
        </div>
      </div>
    </aside>

    <!-- Main Workspace -->
    <div class="app-main-wrap">
      <!-- Top Navigation Bar -->
      <header class="app-topbar no-print">
        <div class="d-flex align-items-center gap-3">
          <button
            type="button"
            class="btn btn-light border d-lg-none"
            id="openSidebarBtn"
            aria-label="Open navigation menu"
            aria-controls="appSidebar"
            aria-expanded="false"
          >
            <i class="bi bi-list fs-5"></i>
          </button>
          <div>
            <h1 class="h5 mb-0 fw-bold text-navy"><?= e($pageTitle ?? 'Dashboard') ?></h1>
            <div class="small text-muted d-none d-sm-block"><?= e($settings['school_name'] ?? 'Eduvance International Academy') ?></div>
          </div>
        </div>

        <!-- Global AJAX Search -->
        <search class="topbar-search d-none d-md-block position-relative">
          <div class="input-group input-group-sm">
            <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
            <input
              type="search"
              class="form-control bg-light border-start-0"
              id="globalSearchInput"
              placeholder="Search students, subjects, notices..."
              aria-label="Global quick search"
              autocomplete="off"
              spellcheck="false"
            >
          </div>
          <div class="global-search-results shadow-lg d-none" id="globalSearchResults" role="region" aria-label="Search results"></div>
        </search>

        <!-- Right Controls: Notifications & Profile -->
        <div class="d-flex align-items-center gap-2">
          <!-- Notifications Dropdown -->
          <div class="dropdown">
            <button
              type="button"
              class="btn btn-light border position-relative"
              data-bs-toggle="dropdown"
              aria-expanded="false"
              aria-label="Notifications"
              id="notifDropdownBtn"
            >
              <i class="bi bi-bell"></i>
              <?php if ($unreadNotifs > 0): ?>
                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" id="notifBadgeCount">
                  <?= $unreadNotifs > 9 ? '9+' : $unreadNotifs ?>
                </span>
              <?php endif; ?>
            </button>
            <div class="dropdown-menu dropdown-menu-end notif-dropdown p-0 shadow-lg border-0">
              <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom bg-light rounded-top">
                <strong class="small text-navy">Notifications</strong>
                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="markAllReadBtn">Mark all read</button>
              </div>
              <div class="notif-list" id="notifListBody">
                <?php if (empty($recentNotifs)): ?>
                  <div class="p-4 text-center text-muted small">No notifications yet.</div>
                <?php else: ?>
                  <?php foreach ($recentNotifs as $nf): ?>
                    <a
                      href="<?= e(asset_url($nf['link_url'] ?: 'index.php?page=announcements')) ?>"
                      class="dropdown-item notif-item <?= !$nf['is_read'] ? 'unread' : '' ?>"
                      data-notif-id="<?= (int) $nf['id'] ?>"
                    >
                      <div class="d-flex justify-content-between gap-2">
                        <strong class="small text-wrap"><?= e($nf['title']) ?></strong>
                        <?php if (!$nf['is_read']): ?><span class="badge bg-primary rounded-pill align-self-start">New</span><?php endif; ?>
                      </div>
                      <div class="small text-muted text-wrap mt-1"><?= e($nf['message']) ?></div>
                    </a>
                  <?php endforeach; ?>
                <?php endif; ?>
              </div>
              <div class="p-2 border-top text-center">
                <a href="<?= e(asset_url('index.php?page=announcements')) ?>" class="small text-decoration-none fw-medium">View all announcements &amp; alerts</a>
              </div>
            </div>
          </div>

          <!-- Profile Dropdown -->
          <div class="dropdown">
            <button type="button" class="btn btn-light border d-flex align-items-center gap-2" data-bs-toggle="dropdown" aria-expanded="false">
              <img src="<?= e(student_avatar_url($user['avatar_path'] ?? null, $user['full_name'])) ?>" alt="" class="rounded-circle" width="26" height="26">
              <span class="d-none d-sm-inline small fw-semibold"><?= e($user['full_name']) ?></span>
              <i class="bi bi-chevron-down small text-muted"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow border-0">
              <li class="px-3 py-2 border-bottom">
                <div class="small fw-bold text-navy"><?= e($user['full_name']) ?></div>
                <div class="small text-muted"><?= e($user['email']) ?></div>
              </li>
              <li><a class="dropdown-item py-2" href="<?= e(asset_url('index.php?page=profile')) ?>"><i class="bi bi-person-gear me-2"></i>Profile &amp; Password</a></li>
              <?php if ($role === 'admin'): ?>
                <li><a class="dropdown-item py-2" href="<?= e(asset_url('index.php?page=settings')) ?>"><i class="bi bi-sliders2 me-2"></i>System Settings</a></li>
              <?php endif; ?>
              <li><hr class="dropdown-divider"></li>
              <li><a class="dropdown-item py-2 text-danger" href="<?= e(asset_url('logout.php')) ?>"><i class="bi bi-box-arrow-right me-2"></i>Sign Out</a></li>
            </ul>
          </div>
        </div>
      </header>

      <!-- Main Page Content -->
      <main class="app-content" id="main-content" tabindex="-1">
