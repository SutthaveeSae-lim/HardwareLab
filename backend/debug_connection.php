<?php
echo "=== ตรวจสอบการเชื่อมต่อระบบ ===\n\n";

// 1. ตรวจสอบการเชื่อมต่อฐานข้อมูล
echo "1. ตรวจสอบการเชื่อมต่อฐานข้อมูล:\n";
try {
    require_once 'config.php';
    echo "   ✅ เชื่อมต่อฐานข้อมูลสำเร็จ\n";
    echo "   Database: " . $conn->query("SELECT DATABASE()")->fetch_row()[0] . "\n";
} catch (Exception $e) {
    echo "   ❌ ไม่สามารถเชื่อมต่อฐานข้อมูล: " . $e->getMessage() . "\n";
    exit();
}

// 2. ตรวจสอบตาราง users
echo "\n2. ตรวจสอบตาราง users:\n";
$users_check = $conn->query("SELECT COUNT(*) as count FROM users");
if ($users_check) {
    $user_count = $users_check->fetch_assoc()['count'];
    echo "   ✅ ตาราง users มี $user_count ผู้ใช้\n";
    
    // ตรวจสอบ admin kq108
    $admin_check = $conn->query("SELECT username, role FROM users WHERE username = 'kq108'");
    if ($admin_check && $admin_check->num_rows > 0) {
        $admin = $admin_check->fetch_assoc();
        echo "   ✅ ผู้ใช้ kq108 มีอยู่ (สิทธิ์: " . $admin['role'] . ")\n";
    } else {
        echo "   ❌ ไม่พบผู้ใช้ kq108\n";
    }
} else {
    echo "   ❌ ไม่สามารถเข้าถึงตาราง users: " . $conn->error . "\n";
}

// 3. ตรวจสอบการล็อกอิน
echo "\n3. ตรวจสอบระบบล็อกอิน:\n";
if (file_exists('login.php')) {
    echo "   ✅ ไฟล์ login.php มีอยู่\n";
} else {
    echo "   ❌ ไม่พบไฟล์ login.php\n";
}

// 4. ตรวจสอบ admin_functions.php
echo "\n4. ตรวจสอบ admin functions:\n";
if (file_exists('admin_functions.php')) {
    echo "   ✅ ไฟล์ admin_functions.php มีอยู่\n";
    
    // ทดสอบฟังก์ชัน
    try {
        require_once 'admin_functions.php';
        echo "   ✅ โหลด admin_functions.php สำเร็จ\n";
    } catch (Exception $e) {
        echo "   ❌ ไม่สามารถโหลด admin_functions.php: " . $e->getMessage() . "\n";
    }
} else {
    echo "   ❌ ไม่พบไฟล์ admin_functions.php\n";
}

// 5. ทดสอบการล็อกอินจริง
echo "\n5. ทดสอบการล็อกอิน kq108:\n";
session_start();

// ตรวจสอบรหัสผ่าน
$stmt = $conn->prepare("SELECT id, username, password, role FROM users WHERE username = ?");
$stmt->bind_param("s", $username);
$username = 'kq108';
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $user = $result->fetch_assoc();
    $test_password = '12345678';
    
    if (password_verify($test_password, $user['password'])) {
        echo "   ✅ รหัสผ่าน '$test_password' ถูกต้อง\n";
        
        // ทดสอบสร้าง session
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        
        echo "   ✅ สร้าง session สำเร็จ (ID: " . $_SESSION['user_id'] . ")\n";
        
    } else {
        echo "   ❌ รหัสผ่าน '$test_password' ไม่ถูกต้อง\n";
        
        // ลองรหัสผ่านอื่น
        $other_passwords = ['123456', 'admin', 'kq108', 'password'];
        foreach ($other_passwords as $pass) {
            if (password_verify($pass, $user['password'])) {
                echo "   ✅ รหัสผ่านที่ถูกต้องคือ: '$pass'\n";
                break;
            }
        }
    }
} else {
    echo "   ❌ ไม่พบผู้ใช้ kq108\n";
}

// 6. ตรวจสอบ API
echo "\n6. ตรวจสอบ API get_borrow_requests.php:\n";
if (file_exists('get_borrow_requests.php')) {
    echo "   ✅ ไฟล์ get_borrow_requests.php มีอยู่\n";
    
    // ตรวจสอบว่า session ทำงาน
    if (isset($_SESSION['user_id'])) {
        echo "   ✅ Session active (User ID: " . $_SESSION['user_id'] . ")\n";
        
        // ตรวจสอบสิทธิ์ admin
        if (function_exists('isAdmin')) {
            if (isAdmin()) {
                echo "   ✅ ผู้ใช้มีสิทธิ์ admin\n";
            } else {
                echo "   ❌ ผู้ใช้ไม่มีสิทธิ์ admin\n";
            }
        } else {
            echo "   ❌ ไม่พบฟังก์ชัน isAdmin()\n";
        }
    } else {
        echo "   ❌ ไม่มี session\n";
    }
} else {
    echo "   ❌ ไม่พบไฟล์ get_borrow_requests.php\n";
}

echo "\n=== สิ้นสุดการตรวจสอบ ===\n";

$conn->close();
?>
