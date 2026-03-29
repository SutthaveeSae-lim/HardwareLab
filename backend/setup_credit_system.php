<?php
require_once 'config.php';

try {
    // สร้างตาราง credit_transactions
    $create_table_sql = "
    CREATE TABLE IF NOT EXISTS credit_transactions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        request_id INT NULL,
        amount DECIMAL(10,2) NOT NULL,
        description TEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (request_id) REFERENCES borrow_requests(id) ON DELETE SET NULL
    )";
    
    if ($conn->query($create_table_sql) === TRUE) {
        echo "ตาราง credit_transactions ถูกสร้างสำเร็จแล้ว\n";
    } else {
        echo "เกิดข้อผิดพลาดในการสร้างตาราง: " . $conn->error . "\n";
    }
    
    // เพิ่มคอลัมน์ updated_at ในตาราง borrow_requests ถ้ายังไม่มี
    $check_column = $conn->query("SHOW COLUMNS FROM borrow_requests LIKE 'updated_at'");
    if ($check_column->num_rows == 0) {
        $add_column_sql = "ALTER TABLE borrow_requests ADD COLUMN updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP";
        if ($conn->query($add_column_sql) === TRUE) {
            echo "เพิ่มคอลัมน์ updated_at ในตาราง borrow_requests สำเร็จแล้ว\n";
        } else {
            echo "เกิดข้อผิดพลาดในการเพิ่มคอลัมน์: " . $conn->error . "\n";
        }
    }
    
    echo "การตั้งค่าฐานข้อมูลเสร็จสิ้น\n";
    
} catch (Exception $e) {
    echo "เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

$conn->close();
?>
