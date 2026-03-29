<?php
require_once 'config.php';

echo "=== ตรวจสอบรหัสผ่าน KQ108 ===\n\n";

$stmt = $conn->prepare('SELECT id, username, password FROM users WHERE username = ? LIMIT 1');
$username = 'KQ108';
$stmt->bind_param('s', $username);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $user = $result->fetch_assoc();
    echo "ข้อมูล KQ108:\n";
    echo "- ID: " . $user['id'] . "\n";
    echo "- Username: " . $user['username'] . "\n";
    echo "- Password Hash: " . $user['password'] . "\n\n";
    
    // ทดสอบรหัสผ่านต่างๆ
    $passwords_to_test = ['12345678', '123456', 'kq108', 'KQ108', 'password', 'admin'];
    
    echo "ทดสอบรหัสผ่าน:\n";
    foreach ($passwords_to_test as $test_password) {
        if (password_verify($test_password, $user['password'])) {
            echo "✅ รหัสผ่านที่ถูกต้อง: '$test_password'\n";
            
            // ทดสอบ login
            echo "\nทดสอบ login process:\n";
            session_start();
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = 'admin';
            
            echo "Session ถูกตั้งค่า:\n";
            echo "- user_id: " . $_SESSION['user_id'] . "\n";
            echo "- username: " . $_SESSION['username'] . "\n";
            echo "- role: " . $_SESSION['role'] . "\n";
            break;
        } else {
            echo "❌ รหัสผ่านผิด: '$test_password'\n";
        }
    }
} else {
    echo "❌ ไม่พบผู้ใช้ KQ108\n";
}

$conn->close();
?>
