<?php
/**
 * EDUVANCE – MySQL PDO Database Connection
 * Loads optional local .env file and environment variables without hardcoding secrets.
 */

declare(strict_types=1);

/**
 * Load key=value pairs from project root .env into getenv() / $_ENV
 * without overwriting environment variables that are already defined.
 */
function load_env_file(string $envPath): void
{
    if (!is_file($envPath) || !is_readable($envPath)) {
        return;
    }

    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }
        $eqPos = strpos($trimmed, '=');
        if ($eqPos === false) {
            continue;
        }
        $key = trim(substr($trimmed, 0, $eqPos));
        $val = trim(substr($trimmed, $eqPos + 1));

        // Strip matching surrounding single or double quotes
        if (strlen($val) >= 2 && (
            ($val[0] === '"' && $val[strlen($val) - 1] === '"') ||
            ($val[0] === "'" && $val[strlen($val) - 1] === "'")
        )) {
            $val = substr($val, 1, -1);
        }

        if ($key !== '' && getenv($key) === false) {
            putenv("{$key}={$val}");
            $_ENV[$key] = $val;
        }
    }
}

load_env_file(dirname(__DIR__) . '/.env');

function db_env(string $key, string $default): string
{
    $val = getenv($key);
    return ($val !== false) ? (string) $val : $default;
}

define('DB_HOST', db_env('EDUVANCE_DB_HOST', '127.0.0.1'));
define('DB_PORT', db_env('EDUVANCE_DB_PORT', '3306'));
define('DB_NAME', db_env('EDUVANCE_DB_NAME', 'eduvance_db'));
define('DB_USER', db_env('EDUVANCE_DB_USER', 'root'));
define('DB_PASS', db_env('EDUVANCE_DB_PASS', ''));
define('DB_SOCKET', db_env('EDUVANCE_DB_SOCKET', '/tmp/mysql.sock'));
define('DB_CHARSET', 'utf8mb4');

/**
 * Returns a shared PDO instance connected to eduvance_db.
 */
function get_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    $tcpDsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    try {
        $pdo = new PDO($tcpDsn, DB_USER, DB_PASS, $options);
        return $pdo;
    } catch (PDOException $e) {
        // On macOS, if TCP connection to localhost fails (2002) and a local socket exists, try unix_socket
        $errCode = (int) ($e->errorInfo[1] ?? 0);
        if ($errCode === 2002 && DB_HOST === '127.0.0.1' && DB_SOCKET !== '' && file_exists(DB_SOCKET)) {
            try {
                $sockDsn = sprintf(
                    'mysql:unix_socket=%s;dbname=%s;charset=%s',
                    DB_SOCKET,
                    DB_NAME,
                    DB_CHARSET
                );
                $pdo = new PDO($sockDsn, DB_USER, DB_PASS, $options);
                return $pdo;
            } catch (PDOException $sockEx) {
                $e = $sockEx;
                $errCode = (int) ($e->errorInfo[1] ?? 0);
            }
        }

        error_log('[EDUVANCE DB ERROR] ' . $e->getMessage());

        $userMessage = match ($errCode) {
            1045 => sprintf(
                'Database authentication failed for MySQL user "%s". Set your MySQL password in .env (EDUVANCE_DB_PASS) or pass EDUVANCE_DB_PASS when starting PHP.',
                htmlspecialchars(DB_USER, ENT_QUOTES, 'UTF-8')
            ),
            1049 => sprintf(
                'Database "%s" was not found. Import database/eduvance_full.sql into MySQL.',
                htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8')
            ),
            2002 => 'Cannot reach MySQL server on 127.0.0.1:3306 or /tmp/mysql.sock. Ensure MySQL is running.',
            default => 'Database connection error. Please ensure MySQL is running and database/eduvance_full.sql has been imported.',
        };

        if (defined('IS_AJAX_REQUEST') && IS_AJAX_REQUEST) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'message' => strip_tags($userMessage),
            ]);
            exit;
        }

        http_response_code(500);
        die($userMessage);
    }
}
