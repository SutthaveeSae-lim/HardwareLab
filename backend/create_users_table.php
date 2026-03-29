<?php
require_once 'config.php';

try {
    // สร้างตาราง users
    $sql = "CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) UNIQUE NOT NULL,
        password VARCHAR(255) NOT NULL,
        email VARCHAR(100) UNIQUE,
        first_name VARCHAR(100),
        last_name VARCHAR(100),
        phone VARCHAR(20),
        role ENUM('admin', 'user') DEFAULT 'user',
        credit DECIMAL(10,2) DEFAULT 2500.00,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )";
    
    if ($conn->query($sql) === TRUE) {
        echo "ตาราง users ถูกสร้างเรียบร้อยแล้ว\n";
        
        // เพิ่มผู้ใช้ admin ตัวอย่าง
        $admin_username = 'admin';
        $admin_password = password_hash('admin123', PASSWORD_DEFAULT);
        $admin_email = 'admin@example.com';
        
        $insert_admin = "INSERT INTO users (username, password, email, first_name, last_name, role) 
                        VALUES (?, ?, ?, 'Admin', 'System', 'admin')
                        ON DUPLICATE KEY UPDATE id=id";
        
        $stmt = $conn->prepare($insert_admin);
        $stmt->bind_param("sss", $admin_username, $admin_password, $admin_email);
        
        if ($stmt->execute()) {
            echo "ผู้ใช้ admin ถูกสร้างเรียบร้อยแล้ว (username: admin, password: admin123)\n";
        } else {
            echo "เกิดข้อผิดพลาดในการสร้างผู้ใช้ admin: " . $stmt->error . "\n";
        }
        
        $stmt->close();
        
        // เพิ่มผู้ใช้ทดสอบ
        $test_username = 'testuser';
        $test_password = password_hash('test123', PASSWORD_DEFAULT);
        $test_email = 'test@example.com';
        
        $insert_test = "INSERT INTO users (username, password, email, first_name, last_name, phone, role) 
                       VALUES (?, ?, ?, 'ทดสอบ', 'ผู้ใช้', '0812345678', 'user')
                       ON DUPLICATE KEY UPDATE id=id";
        
        $stmt2 = $conn->prepare($insert_test);
        $stmt2->bind_param("sss", $test_username, $test_password, $test_email);
        
        if ($stmt2->execute()) {
            echo "ผู้ใช้ทดสอบถูกสร้างเรียบร้อยแล้ว (username: testuser, password: test123)\n";
        } else {
            echo "เกิดข้อผิดพลาดในการสร้างผู้ใช้ทดสอบ: " . $stmt2->error . "\n";
        }
        
        $stmt2->close();
        
    } else {
        echo "เกิดข้อผิดพลาดในการสร้างตาราง: " . $conn->error . "\n";
    }
    
} catch (Exception $e) {
    echo "เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

$conn->close();
?>
