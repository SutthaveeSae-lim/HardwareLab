<?php
require_once 'config.php';

header('Content-Type: application/json; charset=utf-8');

echo "=== Debug API get_borrow_requests.php ===\n\n";

try {
    // ตรวจสอบตาราง borrow_requests
    echo "1. ตรวจสอบตาราง borrow_requests:\n";
    $check_table = $conn->query("SHOW TABLES LIKE 'borrow_requests'");
    
    if ($check_table->num_rows == 0) {
        echo "   ❌ ตาราง borrow_requests ไม่มี\n";
        // สร้างตาราง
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
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ";
        
        if ($conn->query($create_table_sql)) {
            echo "   ✅ สร้างตาราง borrow_requests แล้ว\n";
        } else {
            echo "   ❌ ไม่สามารถสร้างตาราง: " . $conn->error . "\n";
        }
    } else {
        echo "   ✅ ตาราง borrow_requests มีอยู่\n";
    }
    
    // ตรวจสอบโครงสร้างตาราง
    echo "\n2. โครงสร้างตาราง borrow_requests:\n";
    $describe_result = $conn->query("DESCRIBE borrow_requests");
    while ($row = $describe_result->fetch_assoc()) {
        echo "   - " . $row['Field'] . " (" . $row['Type'] . ")\n";
    }
    
    // นับจำนวนข้อมูล
    echo "\n3. จำนวนข้อมูลในตาราง:\n";
    $count_result = $conn->query("SELECT COUNT(*) as total FROM borrow_requests");
    $count = $count_result->fetch_assoc()['total'];
    echo "   - borrow_requests: $count แถว\n";
    
    $count_users = $conn->query("SELECT COUNT(*) as total FROM users")->fetch_assoc()['total'];
    echo "   - users: $count_users แถว\n";
    
    $count_equipment = $conn->query("SELECT COUNT(*) as total FROM equipment")->fetch_assoc()['total'];
    echo "   - equipment: $count_equipment แถว\n";
    
    // ทดสอบ Query
    echo "\n4. ทดสอบ Query:\n";
    $sql = "
        SELECT 
            br.id,
            br.user_id,
            br.equipment_id,
            br.status,
            br.created_at,
            u.username,
            u.first_name,
            u.last_name,
            e.name as equipment_name
        FROM borrow_requests br
        LEFT JOIN users u ON br.user_id = u.id
        LEFT JOIN equipment e ON br.equipment_id = e.id
        ORDER BY br.created_at DESC
        LIMIT 5
    ";
    
    $result = $conn->query($sql);
    
    if ($result === false) {
        echo "   ❌ Query ล้มเหลว: " . $conn->error . "\n";
    } else {
        echo "   ✅ Query สำเร็จ - พบ " . $result->num_rows . " แถว\n";
        
        if ($result->num_rows > 0) {
            echo "\n5. ตัวอย่างข้อมูล:\n";
            while ($row = $result->fetch_assoc()) {
                echo "   ID: " . $row['id'] . " | ผู้ใช้: " . ($row['username'] ?: 'null') . " | อุปกรณ์: " . ($row['equipment_name'] ?: 'null') . " | สถานะ: " . $row['status'] . "\n";
            }
        } else {
            echo "\n5. ไม่มีข้อมูลในตาราง\n";
        }
    }
    
} catch (Exception $e) {
    echo "❌ เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

$conn->close();
?>
