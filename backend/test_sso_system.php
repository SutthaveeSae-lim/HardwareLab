<?php
/**
 * Quick SSO System Test
 * ทดสอบระบบ SSO อย่างรวดเร็ว
 */

require_once 'config.php';
header('Content-Type: application/json; charset=utf-8');

$response = [
    'success' => true,
    'timestamp' => date('Y-m-d H:i:s'),
    'tests' => []
];

try {
    // ทดสอบการเชื่อมต่อฐานข้อมูล
    if ($conn) {
        $response['tests']['database'] = [
            'status' => 'pass',
            'message' => 'Database connected successfully'
        ];
    } else {
        throw new Exception('Database connection failed');
    }
    
    // ตรวจสอบตาราง users และคอลัมน์ SSO
    $result = $conn->query("SHOW COLUMNS FROM users");
    $columns = [];
    while ($row = $result->fetch_assoc()) {
        $columns[] = $row['Field'];
    }
    
    $required_sso_columns = ['sso_id', 'sso_provider', 'last_sso_login'];
    $missing_columns = array_diff($required_sso_columns, $columns);
    
    if (empty($missing_columns)) {
        $response['tests']['users_table'] = [
            'status' => 'pass',
            'message' => 'Users table has all SSO columns',
            'columns' => $columns
        ];
    } else {
        $response['tests']['users_table'] = [
            'status' => 'fail',
            'message' => 'Missing SSO columns in users table',
            'missing' => $missing_columns
        ];
    }
    
    // ตรวจสอบตาราง sso_login_logs
    $table_check = $conn->query("SHOW TABLES LIKE 'sso_login_logs'");
    if ($table_check->num_rows > 0) {
        $response['tests']['sso_login_logs'] = [
            'status' => 'pass',
            'message' => 'sso_login_logs table exists'
        ];
    } else {
        $response['tests']['sso_login_logs'] = [
            'status' => 'fail',
            'message' => 'sso_login_logs table missing'
        ];
    }
    
    // ตรวจสอบตาราง sso_tokens
    $table_check = $conn->query("SHOW TABLES LIKE 'sso_tokens'");
    if ($table_check->num_rows > 0) {
        $response['tests']['sso_tokens'] = [
            'status' => 'pass',
            'message' => 'sso_tokens table exists'
        ];
    } else {
        $response['tests']['sso_tokens'] = [
            'status' => 'fail',
            'message' => 'sso_tokens table missing'
        ];
    }
    
    // ตรวจสอบไฟล์ SSO config
    if (file_exists('sso_config.php')) {
        $response['tests']['sso_config'] = [
            'status' => 'pass',
            'message' => 'SSO configuration file exists'
        ];
    } else {
        $response['tests']['sso_config'] = [
            'status' => 'fail',
            'message' => 'SSO configuration file missing'
        ];
    }
    
    // ตรวจสอบไฟล์ SSO callback
    if (file_exists('sso_callback.php')) {
        $response['tests']['sso_callback'] = [
            'status' => 'pass',
            'message' => 'SSO callback file exists'
        ];
    } else {
        $response['tests']['sso_callback'] = [
            'status' => 'fail',
            'message' => 'SSO callback file missing'
        ];
    }
    
    // คำนวณผลรวม
    $passed = 0;
    $total = count($response['tests']);
    foreach ($response['tests'] as $test) {
        if ($test['status'] === 'pass') {
            $passed++;
        }
    }
    
    $response['summary'] = [
        'passed' => $passed,
        'total' => $total,
        'ready' => $passed === $total
    ];
    
    if ($passed !== $total) {
        $response['success'] = false;
        $response['message'] = 'Some tests failed - system not ready';
    } else {
        $response['message'] = 'All tests passed - SSO system ready!';
    }
    
} catch (Exception $e) {
    $response['success'] = false;
    $response['error'] = $e->getMessage();
    $response['tests']['exception'] = [
        'status' => 'fail',
        'message' => $e->getMessage()
    ];
}

echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
?>