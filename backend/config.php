<?php
// Use Thailand timezone for all date/time operations in PHP.
// This prevents 7-hour offsets when the container/DB runs in UTC.
date_default_timezone_set('Asia/Bangkok');

// --- Dev/Test tools guard (production safety) ---
// Many scripts in /backend are for debug/test/setup/migrations and should not be publicly reachable.
// This guard blocks those scripts unless one of the following is true:
// - running via CLI
// - env var ALLOW_DEV_TOOLS=1
// - request comes from localhost (127.0.0.1 / ::1)
// - an admin session is present (best-effort: checks $_SESSION['role']==='admin')
function _isLocalRequest(): bool {
    $ip = strval($_SERVER['REMOTE_ADDR'] ?? '');
    return $ip === '127.0.0.1' || $ip === '::1';
}

function _hasAdminSession(): bool {
    if (session_status() !== PHP_SESSION_ACTIVE) return false;
    $role = strtolower(trim(strval($_SESSION['role'] ?? '')));
    return $role === 'admin';
}

function _devToolsAllowed(): bool {
    if (PHP_SAPI === 'cli') return true;

    $allow = strtolower(trim(strval(getenv('ALLOW_DEV_TOOLS') ?: '')));
    if ($allow === '1' || $allow === 'true' || $allow === 'yes') return true;

    if (_isLocalRequest()) return true;
    if (_hasAdminSession()) return true;

    return false;
}

function _guardDevToolsIfNeeded(): void {
    $script = basename(strval($_SERVER['SCRIPT_FILENAME'] ?? ''));
    if ($script === '') return;

    $protected = [
        // debug endpoints
        'debug_api.php',
        'debug_atr.php',
        'debug_connection.php',
        'debug_full_notification.php',
        'debug_notifications.php',
        'debug_requests.php',
        'debug_session.php',

        // test endpoints
        'test_admin_system.php',
        'test_api.php',
        'test_api_post.php',
        'test_atr_api.php',
        'test_atr_data.php',
        'test_bind_param_fix.php',
        'test_cart.php',
        'test_cart_system.php',
        'test_db.php',
        'test_insert.php',
        'test_login.php',
        'test_notification_system.php',
        'test_notifications.php',
        'test_session.php',
        'test_sso_system.php',

        // setup / one-off tools
        'add_notification_column.php',
        'add_sample_data.php',
        'create.php',
        'create_admin.php',
        'create_borrow_tables.php',
        'create_cart_table.php',
        'create_sample_data.php',
        'create_test_notifications.php',
        'create_users_table.php',
        'database_check.php',
        'delete_request_13.php',
        'fix_sso_database.php',
        'get_borrow_requests_no_auth.php',
        'quick_sso_fix.php',
        'reset_kq108_password.php',
        'setup_admin.php',
        'setup_credit_system.php',
        'setup_kq108.php',
        'setup_test_data.php',
        'update_database.php',
        'update_database_for_sso.php',
        'update_equipment_table.php',
        'update_existing_notifications.php',
        'update_old_equipment.php',

        // schema/check tools
        'check_schema.php',
        'check_tables.php',
        'check_table_structure.php',
        'check_requests.php',
    ];

    if (!in_array($script, $protected, true)) return;
    if (_devToolsAllowed()) return;

    if (!headers_sent()) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo 'Not Found';
    exit;
}

_guardDevToolsIfNeeded();

// ตั้งค่าการเชื่อมต่อฐานข้อมูล (mysqli)
// ใช้ environment variables ถ้ามี (set โดย Docker Compose)
// ถ้าไม่ตั้งค่า env ไว้ จะใช้ค่า default ให้ตรงกับ docker-compose.yml
$dbHostEnv = getenv('DB_HOST');
$dbUserEnv = getenv('DB_USER');
$dbPassEnv = getenv('DB_PASSWORD');
$dbNameEnv = getenv('DB_NAME');

$db_host = $dbHostEnv ?: 'db';
$db_user = $dbUserEnv ?: 'psu_user';
$db_pass = $dbPassEnv ?: 'psu_pass';
$db_name = $dbNameEnv ?: 'student_db';

// Try connect with configured host, and if running outside Docker with defaults,
// fall back to localhost/127.0.0.1 to reduce common setup friction.
$conn = @new mysqli($db_host, $db_user, $db_pass, $db_name);
if ($conn->connect_error) {
    $resolvedHost = $db_host;
    if (!$dbHostEnv && $db_host === 'db') {
        foreach (['127.0.0.1', 'localhost'] as $fallbackHost) {
            $tryConn = @new mysqli($fallbackHost, $db_user, $db_pass, $db_name);
            if (!$tryConn->connect_error) {
                $conn = $tryConn;
                $resolvedHost = $fallbackHost;
                break;
            }
        }
    }

    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }

    // Keep PDO host consistent with successful mysqli host
    $db_host = $resolvedHost;
}

$conn->set_charset('utf8mb4');

// Ensure MySQL session timezone matches Thailand (+07:00)
// Use numeric offset (works even when timezone tables are not loaded).
try {
    @$conn->query("SET time_zone = '+07:00'");
} catch (Throwable $e) {
    // best-effort
}

// ตั้งค่าการเชื่อมต่อฐานข้อมูล (PDO) สำหรับระบบเครดิต
try {
    $pdo = new PDO("mysql:host={$db_host};dbname={$db_name};charset=utf8mb4", $db_user, $db_pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);

    // Ensure PDO session timezone matches Thailand (+07:00)
    try {
        $pdo->exec("SET time_zone = '+07:00'");
    } catch (Throwable $e) {
        // best-effort
    }
} catch (PDOException $e) {
    die("PDO Connection failed: " . $e->getMessage());
}
