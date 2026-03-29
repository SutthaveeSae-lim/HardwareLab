<?php
/**
 * Add Missing Columns to Users Table for SSO
 * เพิ่มคอลัมน์ที่จำเป็นในตาราง users สำหรับ SSO
 */

require_once 'config.php';

header('Content-Type: text/html; charset=utf-8');

echo "<h1>🔧 Add Missing Columns for SSO</h1>";

try {
    // ตรวจสอบโครงสร้างตาราง users
    echo "<h2>📋 ตรวจสอบตาราง users</h2>";
    
    $result = $conn->query("SHOW COLUMNS FROM users");
    $existing_columns = [];
    while ($row = $result->fetch_assoc()) {
        $existing_columns[] = $row['Field'];
    }
    
    echo "<p><strong>Columns ที่มีอยู่:</strong> " . implode(', ', $existing_columns) . "</p>";
    
    // คอลัมน์ที่จำเป็นสำหรับ SSO
    $required_columns = [
        'sso_id' => 'VARCHAR(255) UNIQUE',
        'sso_provider' => 'VARCHAR(50) DEFAULT "psu"',
        'last_sso_login' => 'TIMESTAMP NULL',
        'sso_created_at' => 'TIMESTAMP NULL'
    ];
    
    // เพิ่มคอลัมน์ที่ขาดหายไป
    $added_columns = [];
    foreach ($required_columns as $column => $definition) {
        if (!in_array($column, $existing_columns)) {
            $sql = "ALTER TABLE users ADD COLUMN $column $definition";
            if ($conn->query($sql)) {
                echo "<p>✅ เพิ่มคอลัมน์ <strong>$column</strong> สำเร็จ</p>";
                $added_columns[] = $column;
            } else {
                echo "<p>❌ เกิดข้อผิดพลาดในการเพิ่มคอลัมน์ $column: " . $conn->error . "</p>";
            }
        } else {
            echo "<p>✅ คอลัมน์ <strong>$column</strong> มีอยู่แล้ว</p>";
        }
    }
    
    // ตรวจสอบและสร้างตาราง sso_login_logs
    echo "<h2>📋 ตรวจสอบตาราง sso_login_logs</h2>";
    
    $table_check = $conn->query("SHOW TABLES LIKE 'sso_login_logs'");
    if ($table_check->num_rows == 0) {
        $sql_sso_logs = "
            CREATE TABLE sso_login_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT,
                sso_id VARCHAR(255),
                login_method VARCHAR(20) DEFAULT 'sso',
                ip_address VARCHAR(45),
                user_agent TEXT,
                success BOOLEAN DEFAULT TRUE,
                error_message TEXT NULL,
                login_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                
                INDEX idx_sso_logs_user_id (user_id),
                INDEX idx_sso_logs_sso_id (sso_id),
                INDEX idx_sso_logs_login_time (login_time)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ";
        
        if ($conn->query($sql_sso_logs)) {
            echo "<p>✅ สร้างตาราง <strong>sso_login_logs</strong> สำเร็จ</p>";
        } else {
            echo "<p>❌ เกิดข้อผิดพลาดในการสร้างตาราง sso_login_logs: " . $conn->error . "</p>";
        }
    } else {
        echo "<p>✅ ตาราง <strong>sso_login_logs</strong> มีอยู่แล้ว</p>";
    }
    
    // ตรวจสอบและสร้างตาราง sso_tokens
    echo "<h2>📋 ตรวจสอบตาราง sso_tokens</h2>";
    
    $table_check = $conn->query("SHOW TABLES LIKE 'sso_tokens'");
    if ($table_check->num_rows == 0) {
        $sql_sso_tokens = "
            CREATE TABLE sso_tokens (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                access_token TEXT,
                refresh_token TEXT,
                token_type VARCHAR(20) DEFAULT 'Bearer',
                expires_at TIMESTAMP NULL,
                scope TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                INDEX idx_sso_tokens_user_id (user_id),
                INDEX idx_sso_tokens_expires_at (expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ";
        
        if ($conn->query($sql_sso_tokens)) {
            echo "<p>✅ สร้างตาราง <strong>sso_tokens</strong> สำเร็จ</p>";
        } else {
            echo "<p>❌ เกิดข้อผิดพลาดในการสร้างตาราง sso_tokens: " . $conn->error . "</p>";
        }
    } else {
        echo "<p>✅ ตาราง <strong>sso_tokens</strong> มีอยู่แล้ว</p>";
    }
    
    echo "<hr>";
    echo "<h2>🎉 การปรับปรุงฐานข้อมูลเสร็จสิ้น</h2>";
    echo "<div style='background: #d4edda; padding: 15px; border-radius: 8px; margin: 15px 0;'>";
    echo "<p>✅ <strong>ฐานข้อมูลพร้อมสำหรับ PSU SSO!</strong></p>";
    echo "<p>🔧 คอลัมน์และตารางที่จำเป็นถูกสร้างเรียบร้อยแล้ว</p>";
    echo "</div>";
    
    echo "<div style='text-align: center; margin-top: 30px;'>";
    echo "<a href='../frontend/login.html' style='background: #007bff; color: white; padding: 15px 30px; text-decoration: none; border-radius: 8px; margin: 0 10px; font-weight: bold;'>🔐 ทดสอบ PSU SSO Login</a>";
    echo "<a href='../frontend/complete_sso_test.html' style='background: #28a745; color: white; padding: 15px 30px; text-decoration: none; border-radius: 8px; margin: 0 10px; font-weight: bold;'>🧪 หน้าทดสอบครบถ้วน</a>";
    echo "</div>";
    
} catch (Exception $e) {
    echo "<div style='background: #f8d7da; color: #721c24; padding: 15px; border-radius: 8px;'>";
    echo "<strong>❌ เกิดข้อผิดพลาด:</strong> " . $e->getMessage();
    echo "</div>";
}

$conn->close();
?>