<?php
// ไฟล์ทดสอบ API สำหรับหน้า ATR.html
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST');
header('Access-Control-Allow-Headers: Content-Type');

// เริ่ม session
session_start();

try {
    // ตรวจสอบการเชื่อมต่อฐานข้อมูล
    require_once 'config.php';
    
    if (!$conn) {
        throw new Exception('ไม่สามารถเชื่อมต่อฐานข้อมูลได้');
    }
    
    // ทดสอบ query พื้นฐาน
    $test_query = $conn->query("SELECT 1 as test");
    if (!$test_query) {
        throw new Exception('ไม่สามารถ query ฐานข้อมูลได้: ' . $conn->error);
    }
    
    // ตรวจสอบตาราง users
    $users_check = $conn->query("SHOW TABLES LIKE 'users'");
    $has_users = $users_check && $users_check->num_rows > 0;
    
    // ตรวจสอบตาราง borrow_requests
    $requests_check = $conn->query("SHOW TABLES LIKE 'borrow_requests'");
    $has_requests = $requests_check && $requests_check->num_rows > 0;
    
    // ตรวจสอบตาราง equipment
    $equipment_check = $conn->query("SHOW TABLES LIKE 'equipment'");
    $has_equipment = $equipment_check && $equipment_check->num_rows > 0;
    
    // สร้างข้อมูลตัวอย่างถ้าไม่มีข้อมูลจริง
    $sample_requests = [
        [
            'id' => 1,
            'user_name' => 'นาย ทดสอบ ระบบ',
            'equipment_name' => 'Arduino Uno R3',
            'borrow_amount' => 2,
            'price' => 350.00,
            'borrow_date' => '2025-01-15',
            'return_date' => '2025-01-22',
            'status' => 'pending',
            'remarks' => 'สำหรับโปรเจค IoT'
        ],
        [
            'id' => 2,
            'user_name' => 'นางสาว ตัวอย่าง ผู้ใช้',
            'equipment_name' => 'Breadboard',
            'borrow_amount' => 3,
            'price' => 150.00,
            'borrow_date' => '2025-01-14',
            'return_date' => '2025-01-21',
            'status' => 'approved',
            'remarks' => 'ใช้สำหรับการทดลอง'
        ],
        [
            'id' => 3,
            'user_name' => 'นาย สมชาย ดีมาก',
            'equipment_name' => 'Raspberry Pi 4',
            'borrow_amount' => 1,
            'price' => 2500.00,
            'borrow_date' => '2025-01-13',
            'return_date' => '2025-01-20',
            'status' => 'returned',
            'remarks' => 'โปรเจคจบ - คืนแล้ว'
        ],
        [
            'id' => 4,
            'user_name' => 'นางสาว รัชนี เก่งมาก',
            'equipment_name' => 'Sensor Kit',
            'borrow_amount' => 1,
            'price' => 800.00,
            'borrow_date' => '2025-01-12',
            'return_date' => '2025-01-19',
            'status' => 'rejected',
            'remarks' => 'ไม่ผ่านเกณฑ์การอนุมัติ'
        ]
    ];
    
    // ถ้ามีตาราง borrow_requests ให้ลองดึงข้อมูลจริง
    $real_requests = [];
    if ($has_requests) {
        try {
            $sql = "
                SELECT 
                    br.id,
                    br.borrow_amount,
                    br.borrow_date,
                    br.return_date,
                    br.status,
                    br.remarks,
                    CONCAT(u.first_name, ' ', u.last_name) as user_name,
                    e.name as equipment_name,
                    e.price
                FROM borrow_requests br
                LEFT JOIN users u ON br.user_id = u.id
                LEFT JOIN equipment e ON br.equipment_id = e.id
                ORDER BY br.created_at DESC
                LIMIT 10
            ";
            
            $result = $conn->query($sql);
            if ($result && $result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    $real_requests[] = $row;
                }
            }
        } catch (Exception $e) {
            // ไม่ต้องทำอะไร ใช้ข้อมูลตัวอย่างแทน
        }
    }
    
    // ใช้ข้อมูลจริงถ้ามี ไม่งั้นใช้ข้อมูลตัวอย่าง
    $requests_data = !empty($real_requests) ? $real_requests : $sample_requests;
    
    echo json_encode([
        'success' => true,
        'requests' => $requests_data,
        'total' => count($requests_data),
        'meta' => [
            'database_connected' => true,
            'has_real_data' => !empty($real_requests),
            'tables_exist' => [
                'users' => $has_users,
                'borrow_requests' => $has_requests,
                'equipment' => $has_equipment
            ]
        ]
    ], JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'requests' => [], // ส่งข้อมูลว่างเพื่อไม่ให้ frontend error
        'total' => 0
    ], JSON_UNESCAPED_UNICODE);
}

if (isset($conn)) {
    $conn->close();
}
?>
