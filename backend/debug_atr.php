<?php
require_once 'config.php';

// ตรวจสอบและแสดงข้อมูลการดีบัก
echo "<h2>ตรวจสอบปัญหาการโหลดข้อมูลคำขอยืม</h2>";

try {
    // 1. ตรวจสอบตาราง users และสิทธิ์ admin
    echo "<h3>1. ตรวจสอบผู้ใช้และสิทธิ์ admin</h3>";
    $users_result = $conn->query("SELECT id, username, role, student_id, first_name, last_name FROM users ORDER BY id");
    if ($users_result->num_rows > 0) {
        echo "<table border='1' style='border-collapse:collapse;'>";
        echo "<tr><th>ID</th><th>Username</th><th>Role</th><th>Student ID</th><th>Full Name</th></tr>";
        while ($row = $users_result->fetch_assoc()) {
            $full_name = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
            $role_color = ($row['role'] === 'admin') ? 'color: red; font-weight: bold;' : '';
            echo "<tr>";
            echo "<td>" . $row['id'] . "</td>";
            echo "<td>" . $row['username'] . "</td>";
            echo "<td style='$role_color'>" . ($row['role'] ?? 'student') . "</td>";
            echo "<td>" . ($row['student_id'] ?? '-') . "</td>";
            echo "<td>" . ($full_name ?: '-') . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "❌ ไม่มีผู้ใช้ในระบบ<br>";
    }

    // 2. ตรวจสอบตาราง borrow_requests
    echo "<h3>2. ตรวจสอบตาราง borrow_requests</h3>";
    $check_table = $conn->query("SHOW TABLES LIKE 'borrow_requests'");
    if ($check_table->num_rows > 0) {
        echo "✅ ตาราง borrow_requests มีอยู่<br>";
        
        // นับจำนวนข้อมูล
        $count_result = $conn->query("SELECT COUNT(*) as count FROM borrow_requests");
        $count = $count_result->fetch_assoc()['count'];
        echo "&nbsp;&nbsp;&nbsp;&nbsp;จำนวนคำขอทั้งหมด: $count รายการ<br>";
        
        // แสดงข้อมูล 5 รายการล่าสุด
        if ($count > 0) {
            echo "&nbsp;&nbsp;&nbsp;&nbsp;<strong>คำขอล่าสุด 5 รายการ:</strong><br>";
            $recent_result = $conn->query("SELECT br.id, br.user_id, br.equipment_id, br.status, br.created_at, u.username 
                                         FROM borrow_requests br 
                                         LEFT JOIN users u ON br.user_id = u.id 
                                         ORDER BY br.created_at DESC LIMIT 5");
            
            echo "<table border='1' style='border-collapse:collapse; margin-left: 20px;'>";
            echo "<tr><th>ID</th><th>User</th><th>Equipment ID</th><th>Status</th><th>Created</th></tr>";
            while ($row = $recent_result->fetch_assoc()) {
                echo "<tr>";
                echo "<td>" . $row['id'] . "</td>";
                echo "<td>" . ($row['username'] ?? 'Unknown') . "</td>";
                echo "<td>" . ($row['equipment_id'] ?? 'NULL') . "</td>";
                echo "<td>" . $row['status'] . "</td>";
                echo "<td>" . $row['created_at'] . "</td>";
                echo "</tr>";
            }
            echo "</table>";
        }
    } else {
        echo "❌ ตาราง borrow_requests ไม่มี<br>";
    }

    // 3. ตรวจสอบ session และการล็อกอิน
    echo "<h3>3. ตรวจสอบ Session</h3>";
    session_start();
    echo "Session ID: " . session_id() . "<br>";
    echo "User ID: " . ($_SESSION['user_id'] ?? 'ไม่มี') . "<br>";
    echo "Username: " . ($_SESSION['username'] ?? 'ไม่มี') . "<br>";
    
    // 4. ทดสอบ API get_borrow_requests.php โดยตรง
    echo "<h3>4. ทดสอบ API โดยตรง</h3>";
    
    if (isset($_SESSION['user_id'])) {
        require_once 'admin_functions.php';
        if (isAdmin()) {
            echo "✅ ผู้ใช้มีสิทธิ์ admin<br>";
            
            // ทดสอบ query โดยตรง
            try {
                $sql = "
                    SELECT 
                        br.id,
                        br.user_id,
                        br.equipment_id,
                        br.borrow_amount,
                        br.borrow_date,
                        br.return_date,
                        br.status,
                        br.remarks,
                        br.created_at,
                        br.updated_at,
                        u.username,
                        u.student_id,
                        u.first_name,
                        u.last_name,
                        u.email,
                        u.phone,
                        e.name as equipment_name,
                        e.type as equipment_type,
                        e.price,
                        e.available_quantity
                    FROM borrow_requests br
                    LEFT JOIN users u ON br.user_id = u.id
                    LEFT JOIN equipment e ON br.equipment_id = e.id
                    ORDER BY br.created_at DESC
                    LIMIT 5
                ";
                
                $result = $conn->query($sql);
                
                if ($result === false) {
                    echo "❌ SQL Error: " . $conn->error . "<br>";
                } else {
                    echo "✅ SQL Query ทำงานได้<br>";
                    echo "&nbsp;&nbsp;&nbsp;&nbsp;ผลลัพธ์: " . $result->num_rows . " รายการ<br>";
                    
                    if ($result->num_rows > 0) {
                        echo "&nbsp;&nbsp;&nbsp;&nbsp;<strong>ตัวอย่างข้อมูล:</strong><br>";
                        while ($row = $result->fetch_assoc()) {
                            echo "&nbsp;&nbsp;&nbsp;&nbsp;- ID: " . $row['id'] . 
                                 ", User: " . ($row['username'] ?? 'Unknown') . 
                                 ", Equipment: " . ($row['equipment_name'] ?? 'Unknown') . 
                                 ", Status: " . $row['status'] . "<br>";
                        }
                    }
                }
            } catch (Exception $e) {
                echo "❌ Exception: " . $e->getMessage() . "<br>";
            }
            
        } else {
            echo "❌ ผู้ใช้ไม่มีสิทธิ์ admin<br>";
        }
    } else {
        echo "❌ ผู้ใช้ไม่ได้ล็อกอิน<br>";
    }

    // 5. สร้างผู้ใช้ admin ถ้ายังไม่มี
    echo "<h3>5. สร้างผู้ใช้ admin สำหรับทดสอบ</h3>";
    $admin_check = $conn->query("SELECT id FROM users WHERE role = 'admin' LIMIT 1");
    if ($admin_check->num_rows == 0) {
        // สร้างผู้ใช้ admin
        $admin_password = password_hash('admin123', PASSWORD_DEFAULT);
        $create_admin = $conn->prepare("INSERT INTO users (username, password, role, first_name, last_name, email) VALUES (?, ?, 'admin', 'Admin', 'System', 'admin@test.com')");
        $admin_username = 'admin';
        $create_admin->bind_param('ss', $admin_username, $admin_password);
        
        if ($create_admin->execute()) {
            echo "✅ สร้างผู้ใช้ admin สำเร็จ (username: admin, password: admin123)<br>";
        } else {
            echo "❌ ไม่สามารถสร้างผู้ใช้ admin ได้: " . $conn->error . "<br>";
        }
    } else {
        echo "✅ มีผู้ใช้ admin อยู่แล้ว<br>";
    }

    echo "<br><br><strong>การแก้ไขปัญหา:</strong><br>";
    echo "1. ถ้าไม่มีผู้ใช้ admin: ล็อกอินด้วย username: admin, password: admin123<br>";
    echo "2. ถ้าไม่มีข้อมูลคำขอ: ไปเพิ่มคำขอยืมที่หน้า cart.html ก่อน<br>";
    echo "3. ถ้ายังมีปัญหา: ตรวจสอบ Console ใน Developer Tools<br>";
    
    echo "<br><a href='../frontend/ATR.html'>🔙 กลับไปหน้า ATR</a>";
    echo " | <a href='../frontend/login.html'>🔑 ล็อกอิน</a>";
    echo " | <a href='../frontend/cart.html'>🛒 สร้างคำขอยืม</a>";

} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage();
}

$conn->close();
?>
