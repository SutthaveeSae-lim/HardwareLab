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

try {
    // ใช้ user_id จาก session เท่านั้น (ห้ามเชื่อ client-side)
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'message' => 'กรุณาเข้าสู่ระบบ'
        ]);
        exit;
    }

    $user_id = (int)$_SESSION['user_id'];
    
    // ตรวจสอบการเชื่อมต่อฐานข้อมูล
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    
    // ดึงข้อมูล credit ของผู้ใช้
    $stmt = $conn->prepare("SELECT credit FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode([
            'success' => false,
            'message' => 'ไม่พบข้อมูลผู้ใช้'
        ]);
        exit;
    }
    
    $user = $result->fetch_assoc();
    
    echo json_encode([
        'success' => true,
        'credit' => floatval($user['credit']),
        'formatted_credit' => number_format($user['credit'], 2)
    ]);
    
    $stmt->close();
    
} catch (Exception $e) {
    error_log("Error in get_user_credit.php: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'เกิดข้อผิดพลาดในการดึงข้อมูล credit: ' . $e->getMessage()
    ]);
}

$conn->close();
?>
