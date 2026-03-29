<?php
require_once 'config.php';

// ตรวจสอบว่ามีผู้ใช้ kq108 หรือไม่
$check_sql = "SELECT * FROM users WHERE username = 'kq108' OR student_id = 'kq108'";
$result = $conn->query($check_sql);

if ($result->num_rows > 0) {
    echo "พบผู้ใช้ kq108 ในระบบแล้ว\n";
    $user = $result->fetch_assoc();
    echo "ข้อมูลผู้ใช้:\n";
    echo "- ID: " . $user['id'] . "\n";
    echo "- Username: " . $user['username'] . "\n";
    echo "- Student ID: " . $user['student_id'] . "\n";
    echo "- ชื่อ: " . $user['first_name'] . " " . $user['last_name'] . "\n";
    echo "- Email: " . $user['email'] . "\n";
    echo "- Role: " . $user['role'] . "\n";
} else {
    echo "ไม่พบผู้ใช้ kq108 ในระบบ\n";
    echo "กำลังสร้างผู้ใช้ kq108...\n";
    
    // สร้างผู้ใช้ kq108
    $password = password_hash('12345678', PASSWORD_DEFAULT); // รหัสผ่านเริ่มต้น
    $insert_sql = "INSERT INTO users (username, password, email, student_id, first_name, last_name, phone, role) VALUES (?, ?, ?, ?, ?, ?, ?, 'admin')";
    $stmt = $conn->prepare($insert_sql);
    
    $username = 'kq108';
    $email = 'kq108@example.com';
    $student_id = 'kq108';
    $first_name = 'Admin';
    $last_name = 'User';
    $phone = '0123456789';
    
    $stmt->bind_param('sssssss', $username, $password, $email, $student_id, $first_name, $last_name, $phone);
    
    if ($stmt->execute()) {
        echo "✓ สร้างผู้ใช้ kq108 สำเร็จ\n";
        echo "ข้อมูลการเข้าสู่ระบบ:\n";
        echo "- Username: kq108\n";
        echo "- Password: 12345678\n";
        echo "- Role: admin\n";
    } else {
        echo "✗ เกิดข้อผิดพลาดในการสร้างผู้ใช้: " . $stmt->error . "\n";
    }
}

// แสดงรายการ admin ทั้งหมด
echo "\n=== รายการ Admin ทั้งหมด ===\n";
$admin_sql = "SELECT username, student_id, first_name, last_name, email FROM users WHERE role = 'admin'";
$admin_result = $conn->query($admin_sql);

if ($admin_result->num_rows > 0) {
    while ($admin = $admin_result->fetch_assoc()) {
        echo "- " . $admin['first_name'] . " " . $admin['last_name'] . " (Username: " . $admin['username'] . ", รหัส: " . $admin['student_id'] . ")\n";
    }
} else {
    echo "ไม่พบ admin ในระบบ\n";
}

$conn->close();
?>
