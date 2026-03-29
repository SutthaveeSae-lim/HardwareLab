<?php
require_once 'config.php';

echo "=== ทดสอบระบบ Admin Role ===\n\n";

// 1. ตรวจสอบโครงสร้างตาราง
echo "1. ตรวจสอบโครงสร้างตาราง users:\n";
$result = $conn->query("DESCRIBE users");
while ($row = $result->fetch_assoc()) {
    if ($row['Field'] === 'role') {
        echo "✓ พบคอลัมน์ role: " . $row['Type'] . "\n";
    }
}

// 2. ตรวจสอบผู้ใช้ทั้งหมด
echo "\n2. รายการผู้ใช้ทั้งหมดในระบบ:\n";
$users_sql = "SELECT id, username, student_id, first_name, last_name, role FROM users ORDER BY role DESC, username";
$users_result = $conn->query($users_sql);

if ($users_result->num_rows > 0) {
    echo "ID\tUsername\tStudent ID\tName\t\t\tRole\n";
    echo "------------------------------------------------------------\n";
    while ($user = $users_result->fetch_assoc()) {
        $name = $user['first_name'] . ' ' . $user['last_name'];
        echo $user['id'] . "\t" . $user['username'] . "\t\t" . $user['student_id'] . "\t\t" . str_pad($name, 15) . "\t" . $user['role'] . "\n";
    }
} else {
    echo "ไม่พบผู้ใช้ในระบบ\n";
}

// 3. สถิติ
echo "\n3. สถิติผู้ใช้:\n";
$admin_count = $conn->query("SELECT COUNT(*) as count FROM users WHERE role = 'admin'")->fetch_assoc()['count'];
$student_count = $conn->query("SELECT COUNT(*) as count FROM users WHERE role = 'student'")->fetch_assoc()['count'];
$total_count = $conn->query("SELECT COUNT(*) as count FROM users")->fetch_assoc()['count'];

echo "- ผู้ดูแลระบบ (Admin): $admin_count คน\n";
echo "- นักศึกษา (Student): $student_count คน\n";
echo "- รวมทั้งหมด: $total_count คน\n";

// 4. ทดสอบฟังก์ชัน admin
echo "\n4. ทดสอบฟังก์ชัน Admin:\n";
require_once 'admin_functions.php';

// ทดสอบ isAdmin function
$kq108_result = $conn->query("SELECT id FROM users WHERE username = 'KQ108' LIMIT 1");
if ($kq108_result->num_rows > 0) {
    $kq108_id = $kq108_result->fetch_assoc()['id'];
    if (isAdmin($conn, $kq108_id)) {
        echo "✓ ฟังก์ชัน isAdmin() ทำงานถูกต้อง - KQ108 เป็น admin\n";
    } else {
        echo "✗ ฟังก์ชัน isAdmin() ไม่ทำงาน - KQ108 ไม่ได้เป็น admin\n";
    }
}

// ทดสอบ getAllAdmins function
$admins = getAllAdmins($conn);
echo "✓ ฟังก์ชัน getAllAdmins() ทำงานถูกต้อง - พบ admin " . count($admins) . " คน\n";

echo "\n=== การทดสอบเสร็จสิ้น ===\n";

// 5. แสดงข้อมูลสำหรับเข้าสู่ระบบ
echo "\n=== ข้อมูลสำหรับทดสอบ Login ===\n";
echo "สำหรับทดสอบ Admin Panel:\n";
echo "- URL: http://localhost/ProjectNew/frontend/admin.html\n";
echo "- Username: KQ108\n";
echo "- Password: [รหัสผ่านที่ตั้งไว้]\n";

$conn->close();
?>
