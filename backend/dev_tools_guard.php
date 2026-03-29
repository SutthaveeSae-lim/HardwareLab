<?php
// Dev/Test tools guard (production safety)
// Include this file at the top of any debug/test/setup script that should not be publicly reachable.
//
// Allowed when:
// - running via CLI
// - env var ALLOW_DEV_TOOLS=1
// - request comes from localhost (127.0.0.1 / ::1)
// - an admin session is present (best-effort: checks $_SESSION['role']==='admin')

if (!function_exists('_isLocalRequest')) {
    function _isLocalRequest(): bool {
        $ip = strval($_SERVER['REMOTE_ADDR'] ?? '');
        return $ip === '127.0.0.1' || $ip === '::1';
    }
}

if (!function_exists('_hasAdminSession')) {
    function _hasAdminSession(): bool {
        if (session_status() !== PHP_SESSION_ACTIVE) return false;
        $role = strtolower(trim(strval($_SESSION['role'] ?? '')));
        return $role === 'admin';
    }
}

if (!function_exists('_devToolsAllowed')) {
    function _devToolsAllowed(): bool {
        if (PHP_SAPI === 'cli') return true;

        $allow = strtolower(trim(strval(getenv('ALLOW_DEV_TOOLS') ?: '')));
        if ($allow === '1' || $allow === 'true' || $allow === 'yes') return true;

        if (_isLocalRequest()) return true;
        if (_hasAdminSession()) return true;

        return false;
    }
}

if (!function_exists('_guardDevToolsIfNeeded')) {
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

            // mock SSO
            'mock_sso_server.php',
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
}

_guardDevToolsIfNeeded();
