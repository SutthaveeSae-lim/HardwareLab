<?php
/**
 * Quick Test SSO Callback
 * ทดสอบ SSO callback อย่างรวดเร็วโดยไม่ต้องผ่าน PSU
 */

// Mock POST data สำหรับทดสอบ
$_POST['code'] = 'test_code_12345';
$_POST['state'] = 'test_state';

// Mock user data ที่จะได้รับจาก PSU
$mock_user_data = [
    'sub' => 'test_sso_id_12345',
    'email' => 'test.user@psu.ac.th',
    'given_name' => 'Test',
    'family_name' => 'User',
    'student_id' => '6510000001'
];

echo "<h1>🧪 SSO Callback Test</h1>";

try {
    require_once 'config.php';
    
    echo "<h2>📋 Test Data:</h2>";
    echo "<pre>" . json_encode($mock_user_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "</pre>";
    
    // ทดสอบการสร้าง/อัพเดต user
    echo "<h2>🔄 Testing User Creation...</h2>";
    
    $sanitized_data = [
        'sso_id' => $mock_user_data['sub'],
        'email' => $mock_user_data['email'],
        'first_name' => $mock_user_data['given_name'],
        'last_name' => $mock_user_data['family_name'],
        'student_id' => $mock_user_data['student_id'] ?? '',
        'username' => $mock_user_data['email']
    ];
    
    // ตรวจสอบว่ามี user นี้อยู่แล้วหรือไม่
    $stmt = $conn->prepare('SELECT id, username, role FROM users WHERE sso_id = ? LIMIT 1');
    $sso_id = $sanitized_data['sso_id'];
    $stmt->bind_param('s', $sso_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        // อัพเดต user ที่มีอยู่แล้ว
        echo "<p>✅ พบผู้ใช้เดิม - จะอัพเดตข้อมูล</p>";
        $existing_user = $result->fetch_assoc();
        
        $update_stmt = $conn->prepare('
            UPDATE users SET 
                email = ?, first_name = ?, last_name = ?, student_id = ?, 
                last_sso_login = NOW()
            WHERE sso_id = ?
        ');
        
        // กำหนดตัวแปรสำหรับ bind_param
        $email = $sanitized_data['email'];
        $first_name = $sanitized_data['first_name'];
        $last_name = $sanitized_data['last_name'];
        $student_id = $sanitized_data['student_id'];
        $sso_id_update = $sanitized_data['sso_id'];
        
        $update_stmt->bind_param('sssss',
            $email,
            $first_name,
            $last_name,
            $student_id,
            $sso_id_update
        );
        
        if ($update_stmt->execute()) {
            echo "<p>✅ อัพเดตข้อมูลผู้ใช้สำเร็จ</p>";
        } else {
            throw new Exception('ไม่สามารถอัพเดตข้อมูลผู้ใช้ได้: ' . $conn->error);
        }
        
        $user_info = [
            'id' => $existing_user['id'],
            'username' => $existing_user['username'],
            'role' => $existing_user['role']
        ];
        
    } else {
        // สร้าง user ใหม่
        echo "<p>🆕 ไม่พบผู้ใช้เดิม - จะสร้างผู้ใช้ใหม่</p>";
        
        $username = $sanitized_data['username'] ?: $sanitized_data['student_id'] ?: $sanitized_data['email'];
        
        // ตรวจสอบ username ซ้ำ
        $check_stmt = $conn->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        $check_stmt->bind_param('s', $username);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            // สร้าง username ใหม่
            $original_username = $username;
            $counter = 1;
            do {
                $username = $original_username . '_' . $counter;
                $check_stmt = $conn->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
                $check_stmt->bind_param('s', $username);
                $check_stmt->execute();
                $check_result = $check_stmt->get_result();
                $counter++;
            } while ($check_result->num_rows > 0 && $counter < 100);
        }
        
        $insert_stmt = $conn->prepare('
            INSERT INTO users (
                username, email, first_name, last_name, student_id, 
                sso_id, sso_provider, role, last_sso_login, sso_created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
        ');
        
        $role = 'student'; // default role
        $sso_provider = 'psu';
        
        // กำหนดตัวแปรสำหรับ bind_param
        $email_insert = $sanitized_data['email'];
        $first_name_insert = $sanitized_data['first_name'];
        $last_name_insert = $sanitized_data['last_name'];
        $student_id_insert = $sanitized_data['student_id'];
        $sso_id_insert = $sanitized_data['sso_id'];
        
        $insert_stmt->bind_param('ssssssss',
            $username,
            $email_insert,
            $first_name_insert,
            $last_name_insert,
            $student_id_insert,
            $sso_id_insert,
            $sso_provider,
            $role
        );
        
        if ($insert_stmt->execute()) {
            echo "<p>✅ สร้างผู้ใช้ใหม่สำเร็จ</p>";
        } else {
            throw new Exception('ไม่สามารถสร้างผู้ใช้ใหม่ได้: ' . $conn->error);
        }
        
        $new_user_id = $conn->insert_id;
        
        $user_info = [
            'id' => $new_user_id,
            'username' => $username,
            'role' => $role
        ];
    }
    
    echo "<h2>✅ ผลลัพธ์การทดสอบ:</h2>";
    echo "<div style='background: #d4edda; padding: 15px; border-radius: 8px;'>";
    echo "<p><strong>✅ การทดสอบ bind_param สำเร็จ!</strong></p>";
    echo "<p>👤 User ID: " . $user_info['id'] . "</p>";
    echo "<p>📧 Username: " . $user_info['username'] . "</p>";
    echo "<p>🔐 Role: " . $user_info['role'] . "</p>";
    echo "</div>";
    
    echo "<hr>";
    echo "<div style='text-align: center; margin-top: 30px;'>";
    echo "<a href='../frontend/login.html' style='background: #007bff; color: white; padding: 15px 30px; text-decoration: none; border-radius: 8px; margin: 0 10px; font-weight: bold;'>🔐 ทดสอบ PSU SSO จริง</a>";
    echo "<a href='test_sso_system.php' style='background: #28a745; color: white; padding: 15px 30px; text-decoration: none; border-radius: 8px; margin: 0 10px; font-weight: bold;'>🧪 ทดสอบระบบ</a>";
    echo "</div>";
    
} catch (Exception $e) {
    echo "<div style='background: #f8d7da; color: #721c24; padding: 15px; border-radius: 8px;'>";
    echo "<strong>❌ เกิดข้อผิดพลาด:</strong> " . $e->getMessage();
    echo "<br><br><strong>Stack Trace:</strong>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
    echo "</div>";
}

$conn->close();
?>