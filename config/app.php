<?php
/**
 * EDUVANCE – Application Configuration
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Kolkata');

define('APP_NAME', 'EDUVANCE');
define('APP_SUBTITLE', 'Smart School Management System');
define('APP_VERSION', '1.0.0');

// Paths
define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_STUDENTS_DIR', ROOT_PATH . '/uploads/students');
define('REPORTS_DIR', ROOT_PATH . '/reports');
define('PYTHON_SCRIPT_PATH', ROOT_PATH . '/python/analytics_engine.py');

// Python executable candidates (XAMPP/MAMP/macOS/Linux/Windows)
define('PYTHON_BIN_CANDIDATES', [
    '/Library/Frameworks/Python.framework/Versions/3.13/bin/python3',
    '/opt/homebrew/bin/python3',
    '/usr/local/bin/python3',
    '/usr/bin/python3',
    'python3',
    'python',
]);

// Security & Uploads
define('MAX_UPLOAD_BYTES', 2 * 1024 * 1024); // 2 MB
define('ALLOWED_IMAGE_MIMES', [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
]);

/**
 * Compute base URL dynamically so the project works in any XAMPP/MAMP subfolder.
 */
function app_base_url(): string
{
    static $baseUrl = null;
    if ($baseUrl !== null) {
        return $baseUrl;
    }
    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
    $dir = str_replace('\\', '/', dirname($scriptName));
    // If called inside /ajax/ or /modules/... strip subpaths
    $dir = preg_replace('#/(ajax|modules(/.*)?)$#', '', $dir);
    $baseUrl = rtrim($dir, '/');
    return $baseUrl;
}

function asset_url(string $relativePath): string
{
    $base = app_base_url();
    return ($base === '' ? '' : $base) . '/' . ltrim($relativePath, '/');
}
