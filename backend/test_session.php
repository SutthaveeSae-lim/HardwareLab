<?php
echo "=== ตรวจสอบ Session Configuration ===\n\n";

// แสดงการตั้งค่า session
echo "Session Configuration:\n";
echo "- session.name: " . ini_get('session.name') . "\n";
echo "- session.save_path: " . ini_get('session.save_path') . "\n";
echo "- session.cookie_lifetime: " . ini_get('session.cookie_lifetime') . "\n";
echo "- session.cookie_path: " . ini_get('session.cookie_path') . "\n";
echo "- session.cookie_domain: " . ini_get('session.cookie_domain') . "\n";

// เริ่ม session และทดสอบ
echo "\n=== ทดสอบ Session ===\n";
session_start();

// ตั้งค่า test session
$_SESSION['test'] = 'test_value';
$_SESSION['timestamp'] = time();

echo "Session ID: " . session_id() . "\n";
echo "Session Status: " . session_status() . " (1=disabled, 2=enabled)\n";
echo "Test Session Data: " . print_r($_SESSION, true) . "\n";

// ทดสอบการทำงานของ admin_functions
require_once 'config.php';
require_once 'admin_functions.php';

// หาข้อมูล KQ108
$stmt = $conn->prepare('SELECT id, username, role FROM users WHERE username = ? LIMIT 1');
$username = 'KQ108';
$stmt->bind_param('s', $username);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $user = $result->fetch_assoc();
    echo "\nUser KQ108 Data:\n";
    echo "- ID: " . $user['id'] . "\n";
    echo "- Username: " . $user['username'] . "\n";
    echo "- Role: " . $user['role'] . "\n";
    
    // ทดสอบ isAdmin function
    if (isAdmin($conn, $user['id'])) {
        echo "✓ isAdmin() function: KQ108 is admin\n";
    } else {
        echo "✗ isAdmin() function: KQ108 is NOT admin\n";
    }
    
    // จำลอง session สำหรับ KQ108
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'];
    
    echo "\nSimulated Session for KQ108:\n";
    echo print_r($_SESSION, true);
    
    // ทดสอบ requireAdmin function (ควรไม่ exit)
    echo "Testing requireAdmin() function...\n";
    ob_start();
    try {
        // ไม่สามารถทดสอบ requireAdmin ได้เพราะมัน exit()
        echo "Cannot test requireAdmin() as it calls exit()\n";
    } catch (Exception $e) {
        echo "Error: " . $e->getMessage() . "\n";
    }
    $output = ob_get_clean();
    echo $output;
    
} else {
    echo "✗ ไม่พบผู้ใช้ KQ108\n";
}

$conn->close();
?>
