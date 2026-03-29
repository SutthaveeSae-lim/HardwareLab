<?php
require_once 'config.php';

// สร้างฟังก์ชันเพื่อกำหนด admin role
function createAdminRole($conn) {
    // ตรวจสอบโครงสร้างตาราง users ว่ามี role column หรือไม่
    $result = $conn->query("SHOW COLUMNS FROM users LIKE 'role'");
    if ($result->num_rows == 0) {
        // เพิ่ม role column หากยังไม่มี
        $sql = "ALTER TABLE users ADD COLUMN role ENUM('student', 'admin') DEFAULT 'student'";
        if ($conn->query($sql) === TRUE) {
            echo "✓ เพิ่มคอลัมน์ role สำเร็จ\n";
        } else {
            echo "✗ เกิดข้อผิดพลาดในการเพิ่มคอลัมน์ role: " . $conn->error . "\n";
            return false;
        }
    } else {
        // อัปเดต role column ให้รองรับ admin
        $sql = "ALTER TABLE users MODIFY COLUMN role ENUM('student', 'admin') DEFAULT 'student'";
        if ($conn->query($sql) === TRUE) {
            echo "✓ อัปเดตคอลัมน์ role สำเร็จ\n";
        } else {
            echo "✗ เกิดข้อผิดพลาดในการอัปเดตคอลัมน์ role: " . $conn->error . "\n";
        }
    }
    
    return true;
}

function setUserAsAdmin($conn, $identifier) {
    // ตรวจสอบว่า identifier เป็น student_id หรือ username
    $sql = "UPDATE users SET role = 'admin' WHERE student_id = ? OR username = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ss', $identifier, $identifier);
    
    if ($stmt->execute()) {
        if ($stmt->affected_rows > 0) {
            echo "✓ กำหนด $identifier เป็น admin สำเร็จ\n";
            
            // แสดงข้อมูลผู้ใช้ที่ถูกอัปเดต
            $check_sql = "SELECT username, student_id, first_name, last_name, role FROM users WHERE student_id = ? OR username = ?";
            $check_stmt = $conn->prepare($check_sql);
            $check_stmt->bind_param('ss', $identifier, $identifier);
            $check_stmt->execute();
            $result = $check_stmt->get_result();
            
            if ($result->num_rows > 0) {
                $user = $result->fetch_assoc();
                echo "ข้อมูล Admin:\n";
                echo "- ชื่อผู้ใช้: " . $user['username'] . "\n";
                echo "- รหัสนักศึกษา: " . $user['student_id'] . "\n";
                echo "- ชื่อ-นามสกุล: " . $user['first_name'] . " " . $user['last_name'] . "\n";
                echo "- Role: " . $user['role'] . "\n";
            }
            
            return true;
        } else {
            echo "✗ ไม่พบผู้ใช้ที่มี student_id หรือ username = $identifier\n";
            return false;
        }
    } else {
        echo "✗ เกิดข้อผิดพลาดในการอัปเดต: " . $stmt->error . "\n";
        return false;
    }
}

// เริ่มการทำงาน
echo "=== การสร้าง Admin Role ===\n\n";

// ขั้นตอนที่ 1: สร้าง/อัปเดต role column
echo "1. กำลังสร้าง/อัปเดต role column...\n";
if (!createAdminRole($conn)) {
    exit("หยุดการทำงานเนื่องจากเกิดข้อผิดพลาด\n");
}

// ขั้นตอนที่ 2: กำหนด kq108 เป็น admin
echo "\n2. กำลังกำหนด kq108 เป็น admin...\n";
setUserAsAdmin($conn, 'kq108');

// ขั้นตอนที่ 3: แสดงรายการ admin ทั้งหมด
echo "\n3. รายการ Admin ทั้งหมดในระบบ:\n";
$admin_sql = "SELECT username, student_id, first_name, last_name, email FROM users WHERE role = 'admin'";
$admin_result = $conn->query($admin_sql);

if ($admin_result->num_rows > 0) {
    while ($admin = $admin_result->fetch_assoc()) {
        echo "- " . $admin['first_name'] . " " . $admin['last_name'] . " (Username: " . $admin['username'] . ", รหัส: " . $admin['student_id'] . ")\n";
    }
} else {
    echo "ไม่พบ admin ในระบบ\n";
}

echo "\n=== เสร็จสิ้น ===\n";
$conn->close();
?>
