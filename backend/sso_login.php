<?php
/**
 * PSU SSO Login Handler
 * เริ่มต้นกระบวนการ OAuth flow สำหรับ PSU SSO
 */

session_start();
require_once 'config.php';
require_once 'sso_config.php';

// ตั้งค่า error reporting (log แทนการแสดงบนหน้าเว็บ เพื่อไม่ให้รบกวน header)
error_reporting(E_ALL);
ini_set('display_errors', 0);

// Log function
function log_sso_attempt($message, $data = []) {
    $log_entry = [
        'timestamp' => date('Y-m-d H:i:s'),
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
        'message' => $message,
        'data' => $data
    ];
    
    $log_file = __DIR__ . '/logs/sso_' . date('Y-m-d') . '.log';
    $log_dir = dirname($log_file);

    // ถ้าสร้างโฟลเดอร์หรือเขียนไฟล์ไม่ได้ ให้ข้ามการ log เพื่อไม่ให้เกิด warning
    if (!is_dir($log_dir)) {
        if (!@mkdir($log_dir, 0755, true)) {
            return;
        }
    }

    if (is_writable($log_dir) || (!file_exists($log_file) && is_writable(dirname($log_dir)))) {
        @file_put_contents($log_file, json_encode($log_entry) . "\n", FILE_APPEND | LOCK_EX);
    }
}

try {
    // ตรวจสอบว่ามีการส่ง action มาหรือไม่
    $action = $_GET['action'] ?? $_POST['action'] ?? 'login';
    
    switch ($action) {
        case 'login':
            // เริ่มต้น PSU SSO login flow
            log_sso_attempt('Starting PSU SSO login flow');
            
            // สร้าง authorization URL
            $auth_url = get_psu_authorization_url();
            
            // เก็บข้อมูลเพิ่มเติมใน session หากต้องการ
            $_SESSION['sso_login_started'] = time();
            $_SESSION['original_request_uri'] = $_GET['redirect'] ?? '/ProjectNew/frontend/index.html';
            
            log_sso_attempt('Redirecting to PSU SSO', [
                'auth_url' => $auth_url,
                'redirect_uri' => $sso_config['redirect_uri']
            ]);
            
            // Redirect ไปยัง PSU SSO
            header('Location: ' . $auth_url);
            exit();
            
        case 'check_status':
            // ตรวจสอบสถานะการ login
            header('Content-Type: application/json');
            
            if (isset($_SESSION['user_id'])) {
                echo json_encode([
                    'success' => true,
                    'logged_in' => true,
                    'user_id' => $_SESSION['user_id'],
                    'username' => $_SESSION['username'] ?? '',
                    'login_method' => $_SESSION['login_method'] ?? 'unknown'
                ]);
            } else {
                echo json_encode([
                    'success' => true,
                    'logged_in' => false
                ]);
            }
            exit();
            
        case 'logout':
            // Logout และ clear session
            log_sso_attempt('User logout', [
                'user_id' => $_SESSION['user_id'] ?? null,
                'username' => $_SESSION['username'] ?? null
            ]);
            
            // Clear session
            session_destroy();
            
            // Clear cookies
            if (isset($_COOKIE['remember_user'])) {
                setcookie('remember_user', '', time() - 3600, '/');
            }
            
            // Redirect กลับไปหน้า login
            $redirect_url = $_GET['redirect'] ?? '/ProjectNew/frontend/login.html';
            header('Location: ' . $redirect_url);
            exit();
            
        case 'test_config':
            // ทดสอบการตั้งค่า SSO
            header('Content-Type: application/json');
            
            $config_test = [
                'client_id_set' => !empty($sso_config['client_id']) && $sso_config['client_id'] !== 'YOUR_PSU_CLIENT_ID',
                'client_secret_set' => !empty($sso_config['client_secret']) && $sso_config['client_secret'] !== 'YOUR_PSU_CLIENT_SECRET',
                'endpoints_configured' => !empty($sso_config['authorize_url']) && !empty($sso_config['token_url']),
                'redirect_uri' => $sso_config['redirect_uri'],
                'session_started' => session_status() === PHP_SESSION_ACTIVE,
                'database_connected' => $conn->ping()
            ];
            
            $all_ok = array_reduce($config_test, function($carry, $item) {
                return $carry && $item;
            }, true);
            
            echo json_encode([
                'success' => $all_ok,
                'config_status' => $config_test,
                'message' => $all_ok ? 'การตั้งค่าถูกต้อง' : 'กรุณาตรวจสอบการตั้งค่า'
            ]);
            exit();
            
        default:
            throw new Exception('Invalid action: ' . $action);
    }
    
} catch (Exception $e) {
    log_sso_attempt('SSO login error', [
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString()
    ]);
    
    // ถ้าเป็น AJAX request ให้ return JSON
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
        strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'error' => true,
            'message' => 'เกิดข้อผิดพลาดในการเข้าสู่ระบบด้วย PSU SSO: ' . $e->getMessage()
        ]);
        exit();
    }
    
    // ถ้าไม่ใช่ AJAX ให้ redirect กลับไปหน้า login พร้อม error message
    $error_message = urlencode('เกิดข้อผิดพลาดในการเข้าสู่ระบบด้วย PSU SSO: ' . $e->getMessage());
    header('Location: /ProjectNew/frontend/login.html?error=' . $error_message);
    exit();
}
?>