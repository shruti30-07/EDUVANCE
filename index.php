<?php
/**
 * EDUVANCE – Application Entry Point & Role-Aware Module Router
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';

$user = require_auth();
$pdo = get_db();
$role = $user['role'];

$page = preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($_GET['page'] ?? 'dashboard')));

// Route table: page => [allowed_roles, file_path, page_title]
$routes = [
    'dashboard' => [
        ['admin', 'teacher', 'student', 'parent'],
        ROOT_PATH . '/modules/' . $role . '/dashboard.php',
        ucfirst($role) . ' Dashboard',
    ],
    'students' => [
        ['admin', 'teacher'],
        ROOT_PATH . '/modules/admin/students.php',
        'Student Management',
    ],
    'teachers' => [
        ['admin'],
        ROOT_PATH . '/modules/admin/teachers.php',
        'Teacher Management',
    ],
    'classes' => [
        ['admin'],
        ROOT_PATH . '/modules/admin/classes.php',
        'Classes, Subjects & Sessions',
    ],
    'attendance' => [
        ['admin', 'teacher', 'student', 'parent'],
        ROOT_PATH . '/modules/shared/attendance.php',
        'Attendance Management',
    ],
    'attendance_alerts' => [
        ['admin', 'teacher', 'parent', 'student'],
        ROOT_PATH . '/modules/shared/attendance_alerts.php',
        'Attendance Alert System',
    ],
    'exams' => [
        ['admin', 'teacher', 'student', 'parent'],
        ROOT_PATH . '/modules/shared/exams.php',
        'Examinations & Marks',
    ],
    'report_card' => [
        ['admin', 'teacher', 'student', 'parent'],
        ROOT_PATH . '/modules/shared/report_card.php',
        'Student Report Card',
    ],
    'fees' => [
        ['admin', 'student', 'parent'],
        ROOT_PATH . '/modules/admin/fees.php',
        'Fee Management & Receipts',
    ],
    'timetable' => [
        ['admin', 'teacher', 'student', 'parent'],
        ROOT_PATH . '/modules/shared/timetable.php',
        'Class Timetable',
    ],
    'announcements' => [
        ['admin', 'teacher', 'student', 'parent'],
        ROOT_PATH . '/modules/shared/announcements.php',
        'Announcements & Notices',
    ],
    'calendar' => [
        ['admin', 'teacher', 'student', 'parent'],
        ROOT_PATH . '/modules/shared/calendar.php',
        'School Activity Dashboard',
    ],
    'analytics' => [
        ['admin', 'teacher', 'student', 'parent'],
        ROOT_PATH . '/modules/shared/analytics.php',
        'Smart Student Analytics (Python)',
    ],
    'settings' => [
        ['admin'],
        ROOT_PATH . '/modules/admin/settings.php',
        'System Settings & DBMS Info',
    ],
    'profile' => [
        ['admin', 'teacher', 'student', 'parent'],
        ROOT_PATH . '/modules/shared/profile.php',
        'My Profile & Security',
    ],
];

if (!isset($routes[$page])) {
    $page = 'dashboard';
}

[$allowedRoles, $targetFile, $pageTitle] = $routes[$page];

if (!in_array($role, $allowedRoles, true)) {
    http_response_code(403);
    $pageTitle = 'Access Denied';
    $targetFile = ROOT_PATH . '/modules/shared/unauthorized.php';
}

$currentSession = get_current_session($pdo);
$settings = get_system_settings($pdo);
$unreadNotifs = count_unread_notifications($pdo, (int) $user['id']);
$recentNotifs = get_user_notifications($pdo, (int) $user['id'], 6);

include ROOT_PATH . '/includes/layout_header.php';
include $targetFile;
include ROOT_PATH . '/includes/layout_footer.php';
