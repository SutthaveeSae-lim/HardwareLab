<?php
require_once 'config.php';

echo "=== เปลี่ยนรหัสผ่าน KQ108 ===\n\n";

// สร้าง hash ใหม่สำหรับรหัสผ่าน 12345678
$new_password = '12345678';
$new_hash = password_hash($new_password, PASSWORD_DEFAULT);

echo "รหัสผ่านใหม่: $new_password\n";
echo "Hash ใหม่: $new_hash\n\n";

// อัปเดตรหัสผ่าน
$stmt = $conn->prepare('UPDATE users SET password = ? WHERE username = ?');
$username = 'KQ108';
$stmt->bind_param('ss', $new_hash, $username);

if ($stmt->execute()) {
    echo "✅ เปลี่ยนรหัสผ่านสำเร็จ\n\n";
    
    // ทดสอบรหัสผ่านใหม่
    $check_stmt = $conn->prepare('SELECT password FROM users WHERE username = ? LIMIT 1');
    $check_stmt->bind_param('s', $username);
    $check_stmt->execute();
    $result = $check_stmt->get_result();
    
    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        if (password_verify($new_password, $user['password'])) {
            echo "✅ ยืนยันรหัสผ่านใหม่สำเร็จ\n";
            echo "\nข้อมูลสำหรับ Login:\n";
            echo "- Username: KQ108\n";
            echo "- Password: 12345678\n";
        } else {
            echo "❌ ยืนยันรหัสผ่านใหม่ไม่สำเร็จ\n";
        }
    }
} else {
    echo "❌ เปลี่ยนรหัสผ่านไม่สำเร็จ: " . $stmt->error . "\n";
}

$conn->close();
?>
