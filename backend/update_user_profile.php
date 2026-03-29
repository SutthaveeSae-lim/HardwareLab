<?php
session_start();
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

require_once 'config.php';

function columnExists(mysqli $conn, string $table, string $column): bool {
    // MariaDB may not support placeholders in SHOW COLUMNS ... LIKE ?.
    // Use information_schema instead.
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
        return false;
    }
    $stmt = $conn->prepare(
        "SELECT 1
         FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = ?
           AND column_name = ?
         LIMIT 1"
    );
    if (!$stmt) return false;
    $stmt->bind_param('ss', $table, $column);
    $stmt->execute();
    $res = $stmt->get_result();
    $ok = $res && $res->num_rows > 0;
    $stmt->close();
    return $ok;
}

try {
    // รับข้อมูลจาก request
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input || !isset($input['user_id'])) {
        echo json_encode([
            'success' => false,
            'message' => 'ไม่พบ user_id'
        ]);
        exit;
    }
    
    $user_id = $input['user_id'];
    $email = isset($input['email']) ? trim($input['email']) : '';
    $first_name = isset($input['first_name']) ? trim($input['first_name']) : '';
    $last_name = isset($input['last_name']) ? trim($input['last_name']) : '';
    $phone = isset($input['phone']) ? trim($input['phone']) : '';
    $address = isset($input['address']) ? trim($input['address']) : '';
    $change_password = isset($input['change_password']) ? $input['change_password'] : false;
    
    // ตรวจสอบการเชื่อมต่อฐานข้อมูล
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    
    // ตรวจสอบว่าผู้ใช้มีอยู่จริง
    $checkCols = 'id, password';
    $hasSsoId = columnExists($conn, 'users', 'sso_id');
    $hasSsoProvider = columnExists($conn, 'users', 'sso_provider');
    if ($hasSsoId) $checkCols .= ', sso_id';
    if ($hasSsoProvider) $checkCols .= ', sso_provider';

    $check_stmt = $conn->prepare("SELECT {$checkCols} FROM users WHERE id = ?");
    $check_stmt->bind_param("i", $user_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows === 0) {
        echo json_encode([
            'success' => false,
            'message' => 'ไม่พบข้อมูลผู้ใช้'
        ]);
        exit;
    }
    
    $user_data = $check_result->fetch_assoc();
    $check_stmt->close();

    $isSso = false;
    if ($hasSsoId && !empty($user_data['sso_id'])) $isSso = true;
    if ($hasSsoProvider && !empty($user_data['sso_provider'])) $isSso = true;

    if ($change_password && $isSso) {
        echo json_encode([
            'success' => false,
            'message' => 'บัญชีที่เข้าสู่ระบบด้วย PSU SSO ไม่สามารถเปลี่ยนรหัสผ่านในระบบนี้ได้'
        ]);
        exit;
    }
    
    // ตรวจสอบอีเมลซ้ำ (ถ้ามีการเปลี่ยนแปลง)
    if (!empty($email)) {
        $email_check = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $email_check->bind_param("si", $email, $user_id);
        $email_check->execute();
        $email_result = $email_check->get_result();
        
        if ($email_result->num_rows > 0) {
            echo json_encode([
                'success' => false,
                'message' => 'อีเมลนี้ถูกใช้งานแล้ว'
            ]);
            exit;
        }
        $email_check->close();
    }
    
    // หากต้องการเปลี่ยนรหัสผ่าน
    if ($change_password) {
        $current_password = isset($input['current_password']) ? $input['current_password'] : '';
        $new_password = isset($input['new_password']) ? $input['new_password'] : '';
        
        if (empty($current_password) || empty($new_password)) {
            echo json_encode([
                'success' => false,
                'message' => 'กรุณากรอกรหัสผ่านปัจจุบันและรหัสผ่านใหม่'
            ]);
            exit;
        }
        
        // ตรวจสอบรหัสผ่านปัจจุบัน
        if (!password_verify($current_password, $user_data['password'])) {
            echo json_encode([
                'success' => false,
                'message' => 'รหัสผ่านปัจจุบันไม่ถูกต้อง'
            ]);
            exit;
        }
        
        if (strlen($new_password) < 6) {
            echo json_encode([
                'success' => false,
                'message' => 'รหัสผ่านใหม่ต้องมีอย่างน้อย 6 ตัวอักษร'
            ]);
            exit;
        }
        
        // เข้ารหัสรหัสผ่านใหม่
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        
        // อัปเดตข้อมูลพร้อมรหัสผ่าน
        $stmt = $conn->prepare("UPDATE users SET email = ?, first_name = ?, last_name = ?, phone = ?, address = ?, password = ? WHERE id = ?");
        $stmt->bind_param("ssssssi", $email, $first_name, $last_name, $phone, $address, $hashed_password, $user_id);
    } else {
        // อัปเดตข้อมูลโดยไม่เปลี่ยนรหัสผ่าน
        $stmt = $conn->prepare("UPDATE users SET email = ?, first_name = ?, last_name = ?, phone = ?, address = ? WHERE id = ?");
        $stmt->bind_param("sssssi", $email, $first_name, $last_name, $phone, $address, $user_id);
    }
    
    if ($stmt->execute()) {
        echo json_encode([
            'success' => true,
            'message' => 'อัปเดตข้อมูลเรียบร้อยแล้ว'
        ]);
    } else {
        throw new Exception("การอัปเดตล้มเหลว: " . $stmt->error);
    }
    
    $stmt->close();
    
} catch (Exception $e) {
    error_log("Error in update_user_profile.php: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'เกิดข้อผิดพลาดในการอัปเดตข้อมูล: ' . $e->getMessage()
    ]);
}

$conn->close();
?>
