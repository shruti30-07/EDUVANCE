<?php
/**
 * EDUVANCE – Logout Endpoint
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

logout_user();
header('Location: ' . asset_url('login.php'));
exit;
