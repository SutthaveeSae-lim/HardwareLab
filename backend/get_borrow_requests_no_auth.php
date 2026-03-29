<?php
require_once 'config.php';

header('Content-Type: application/json; charset=utf-8');

try {
    // ตรวจสอบว่าตาราง borrow_requests มีอยู่หรือไม่
    $check_table = $conn->query("SHOW TABLES LIKE 'borrow_requests'");
    
    if ($check_table->num_rows == 0) {
        // สร้างตาราง borrow_requests ถ้าไม่มี
        $create_table_sql = "
            CREATE TABLE borrow_requests (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                equipment_id INT DEFAULT NULL,
                borrow_date DATE DEFAULT NULL,
                return_date DATE DEFAULT NULL,
                status ENUM('pending', 'approved', 'borrowing', 'overdue', 'rejected', 'returned', 'cancelled') DEFAULT 'pending',
                remarks TEXT DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_user_id (user_id),
                INDEX idx_equipment_id (equipment_id),
                INDEX idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ";
        
        if (!$conn->query($create_table_sql)) {
            throw new Exception('ไม่สามารถสร้างตารางได้: ' . $conn->error);
        }
    }
    
    // ดึงข้อมูลคำขอยืมพร้อมข้อมูลผู้ใช้และอุปกรณ์
    $sql = "
        SELECT 
            br.id,
            br.user_id,
            br.equipment_id,
            br.borrow_date,
            br.return_date,
            br.status,
            br.remarks,
            br.created_at,
            br.updated_at,
            u.username,
            u.student_id,
            u.first_name,
            u.last_name,
            u.email,
            u.phone,
            e.name as equipment_name,
            e.type as equipment_type
        FROM borrow_requests br
        LEFT JOIN users u ON br.user_id = u.id
        LEFT JOIN equipment e ON br.equipment_id = e.id
        ORDER BY br.created_at DESC
    ";
    
    $result = $conn->query($sql);
    
    if ($result === false) {
        throw new Exception("Database query failed: " . $conn->error);
    }
    
    $requests = [];
    
    while ($row = $result->fetch_assoc()) {
        // รวมชื่อเต็ม
        $full_name = trim($row['first_name'] . ' ' . $row['last_name']);
        if (empty($full_name)) {
            $full_name = $row['username'];
        }
        
        $requests[] = [
            'id' => $row['id'],
            'user_id' => $row['user_id'],
            'equipment_id' => $row['equipment_id'],
            'borrow_date' => $row['borrow_date'],
            'return_date' => $row['return_date'],
            'status' => $row['status'],
            'remarks' => $row['remarks'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
            
            // ข้อมูลผู้ใช้
            'user_name' => $full_name,
            'username' => $row['username'],
            'student_id' => $row['student_id'],
            'first_name' => $row['first_name'],
            'last_name' => $row['last_name'],
            'email' => $row['email'],
            'phone' => $row['phone'],
            
            // ข้อมูลอุปกรณ์
            'equipment_name' => $row['equipment_name'],
            'equipment_type' => $row['equipment_type']
        ];
    }
    
    echo json_encode([
        'success' => true,
        'requests' => $requests,
        'total' => count($requests),
        'debug' => 'API working without auth check'
    ], JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'debug' => 'Exception caught'
    ], JSON_UNESCAPED_UNICODE);
}

$conn->close();
?>
