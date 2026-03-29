<?php
/**
 * Quick Database Fix for Missing SSO Tables
 * แก้ไขปัญหาตารางที่ขาดหายไปสำหรับ SSO
 */

require_once 'config.php';

header('Content-Type: text/html; charset=utf-8');

echo "<h1>🔧 Quick Database Fix for SSO</h1>";

try {
    // ตรวจสอบตารางที่มีอยู่
    echo "<h2>📋 ตรวจสอบตาราง SSO</h2>";
    
    $tables_to_check = [
        'sso_tokens' => 'เก็บ OAuth tokens',
        'sso_login_logs' => 'บันทึก login attempts'
    ];
    
    $missing_tables = [];
    
    foreach ($tables_to_check as $table => $description) {
        $result = $conn->query("SHOW TABLES LIKE '$table'");
        if ($result->num_rows > 0) {
            echo "<p>✅ <strong>$table</strong> - $description (มีอยู่)</p>";
        } else {
            echo "<p>❌ <strong>$table</strong> - $description (<strong>ไม่มี</strong>)</p>";
            $missing_tables[] = $table;
        }
    }
    
    // สร้างตารางที่ขาดหายไป
    if (!empty($missing_tables)) {
        echo "<h2>🛠️ สร้างตารางที่ขาดหายไป</h2>";
        
        // สร้างตาราง sso_tokens
        if (in_array('sso_tokens', $missing_tables)) {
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
        }
        
        // สร้างตาราง sso_login_logs
        if (in_array('sso_login_logs', $missing_tables)) {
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
        }
        
    } else {
        echo "<p style='color: green;'>✅ <strong>ตาราง SSO ครบถ้วนแล้ว!</strong></p>";
    }
    
    // ตรวจสอบคอลัมน์ในตาราง users
    echo "<h2>📋 ตรวจสอบคอลัมน์ในตาราง users</h2>";
    
    $result = $conn->query("SHOW COLUMNS FROM users");
    $existing_columns = [];
    while ($row = $result->fetch_assoc()) {
        $existing_columns[] = $row['Field'];
    }
    
    $required_columns = [
        'sso_id' => 'VARCHAR(255) UNIQUE',
        'sso_provider' => 'VARCHAR(50) DEFAULT "psu"',
        'email' => 'VARCHAR(255)',
        'student_id' => 'VARCHAR(20)',
        'first_name' => 'VARCHAR(100)',
        'last_name' => 'VARCHAR(100)'
    ];
    
    $missing_columns = [];
    foreach ($required_columns as $column => $definition) {
        if (in_array($column, $existing_columns)) {
            echo "<p>✅ <strong>$column</strong> - มีอยู่</p>";
        } else {
            echo "<p>❌ <strong>$column</strong> - <strong>ไม่มี</strong></p>";
            $missing_columns[$column] = $definition;
        }
    }
    
    // เพิ่มคอลัมน์ที่ขาดหายไป
    if (!empty($missing_columns)) {
        echo "<h3>🛠️ เพิ่มคอลัมน์ที่ขาดหายไป</h3>";
        
        foreach ($missing_columns as $column => $definition) {
            $sql = "ALTER TABLE users ADD COLUMN $column $definition";
            if ($conn->query($sql)) {
                echo "<p>✅ เพิ่มคอลัมน์ <strong>$column</strong> สำเร็จ</p>";
            } else {
                echo "<p>❌ เกิดข้อผิดพลาดในการเพิ่มคอลัมน์ $column: " . $conn->error . "</p>";
            }
        }
    }
    
    echo "<hr>";
    echo "<h2>🎉 การแก้ไขเสร็จสิ้น</h2>";
    echo "<p>✅ ระบบ SSO พร้อมใช้งานแล้ว!</p>";
    echo "<p><a href='../frontend/login.html' style='background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>ทดสอบ PSU SSO Login</a></p>";
    echo "<p><a href='../frontend/complete_sso_test.html' style='background: #28a745; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>หน้าทดสอบครบถ้วน</a></p>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'><strong>❌ เกิดข้อผิดพลาด:</strong> " . $e->getMessage() . "</p>";
}
?>