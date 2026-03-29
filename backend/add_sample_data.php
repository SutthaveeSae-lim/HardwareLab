<?php
require_once 'config.php';

echo "<h2>สร้างข้อมูลทดสอบสำหรับ ATR</h2>";

try {
    // 1. สร้างผู้ใช้ admin ถ้ายังไม่มี
    $admin_check = $conn->query("SELECT id FROM users WHERE username = 'admin'");
    if ($admin_check->num_rows == 0) {
        $admin_password = password_hash('admin123', PASSWORD_DEFAULT);
        $create_admin = $conn->prepare("INSERT INTO users (username, password, role, first_name, last_name, email, student_id) VALUES (?, ?, 'admin', 'Admin', 'System', 'admin@test.com', 'ADMIN001')");
        $admin_username = 'admin';
        $create_admin->bind_param('ss', $admin_username, $admin_password);
        
        if ($create_admin->execute()) {
            echo "✅ สร้างผู้ใช้ admin สำเร็จ<br>";
        }
    } else {
        echo "✅ ผู้ใช้ admin มีอยู่แล้ว<br>";
    }

    // 2. สร้างผู้ใช้ทั่วไปสำหรับทดสอบ
    $test_users = [
        ['username' => 'student1', 'password' => 'test123', 'first_name' => 'สมชาย', 'last_name' => 'ใจดี', 'student_id' => 'STU001'],
        ['username' => 'student2', 'password' => 'test123', 'first_name' => 'สมศรี', 'last_name' => 'รักเรียน', 'student_id' => 'STU002'],
        ['username' => 'student3', 'password' => 'test123', 'first_name' => 'สมปอง', 'last_name' => 'ขยัน', 'student_id' => 'STU003'],
    ];

    foreach ($test_users as $user) {
        $check_user = $conn->prepare("SELECT id FROM users WHERE username = ?");
        $check_user->bind_param('s', $user['username']);
        $check_user->execute();
        $result = $check_user->get_result();
        
        if ($result->num_rows == 0) {
            $password_hash = password_hash($user['password'], PASSWORD_DEFAULT);
            $create_user = $conn->prepare("INSERT INTO users (username, password, role, first_name, last_name, email, student_id, credit) VALUES (?, ?, 'student', ?, ?, ?, ?, 1000.00)");
            $email = $user['username'] . '@test.com';
            $create_user->bind_param('ssssss', $user['username'], $password_hash, $user['first_name'], $user['last_name'], $email, $user['student_id']);
            
            if ($create_user->execute()) {
                echo "✅ สร้างผู้ใช้ " . $user['username'] . " สำเร็จ<br>";
            }
        }
    }

// เพิ่มข้อมูลอุปกรณ์ตัวอย่าง
$equipment_data = [
    ['Arduino Uno R3', 'arduino_uno.jpg', 'Microcontroller', 250.00, 10, 2, 8],
    ['Breadboard 830 จุด', 'breadboard.jpg', 'Breadboard', 120.00, 20, 5, 15],
    ['LED สีแดง 5mm', 'led_red.jpg', 'LED', 5.00, 100, 5, 95],
    ['ตัวต้านทาน 330Ω', 'resistor_330.jpg', 'Resistor', 2.00, 200, 20, 180],
    ['Jumper Wire ชาย-หญิง', 'jumper_wire.jpg', 'Cable', 45.00, 50, 10, 40]
];

    // 3. เพิ่มข้อมูลอุปกรณ์ตัวอย่าง
    echo "<h3>เพิ่มข้อมูลอุปกรณ์ตัวอย่าง</h3>";
    foreach ($equipment_data as $item) {
        $check_equipment = $conn->prepare("SELECT id FROM equipment WHERE name = ?");
        $check_equipment->bind_param('s', $item[0]);
        $check_equipment->execute();
        $result = $check_equipment->get_result();
        
        if ($result->num_rows == 0) {
            $stmt = $conn->prepare("INSERT INTO equipment (name, image, type, price, total_amount, borrowed_amount, remaining_amount, available_quantity) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sssdiiii", $item[0], $item[1], $item[2], $item[3], $item[4], $item[5], $item[6], $item[6]);
            if ($stmt->execute()) {
                echo "✅ เพิ่มอุปกรณ์: {$item[0]} สำเร็จ<br>";
            } else {
                echo "❌ เกิดข้อผิดพลาดในการเพิ่ม: {$item[0]} - " . $stmt->error . "<br>";
            }
        } else {
            echo "⚠️ อุปกรณ์ {$item[0]} มีอยู่แล้ว<br>";
        }
    }

    // 4. สร้างคำขอยืมตัวอย่าง
    echo "<h3>สร้างคำขอยืมตัวอย่าง</h3>";
    
    // ดึงข้อมูลผู้ใช้และอุปกรณ์
    $users_result = $conn->query("SELECT id FROM users WHERE role = 'student' LIMIT 3");
    $equipment_result = $conn->query("SELECT id FROM equipment LIMIT 5");
    
    $users = [];
    while ($row = $users_result->fetch_assoc()) {
        $users[] = $row['id'];
    }
    
    $equipment = [];
    while ($row = $equipment_result->fetch_assoc()) {
        $equipment[] = $row['id'];
    }
    
    if (!empty($users) && !empty($equipment)) {
        $sample_requests = [
            ['user_id' => $users[0], 'equipment_id' => $equipment[0], 'borrow_amount' => 1, 'status' => 'pending'],
            ['user_id' => $users[0], 'equipment_id' => $equipment[1], 'borrow_amount' => 2, 'status' => 'pending'],
            ['user_id' => isset($users[1]) ? $users[1] : $users[0], 'equipment_id' => $equipment[2], 'borrow_amount' => 5, 'status' => 'approved'],
            ['user_id' => isset($users[1]) ? $users[1] : $users[0], 'equipment_id' => $equipment[3], 'borrow_amount' => 10, 'status' => 'approved'],
            ['user_id' => isset($users[2]) ? $users[2] : $users[0], 'equipment_id' => $equipment[4], 'borrow_amount' => 1, 'status' => 'pending'],
            ['user_id' => isset($users[2]) ? $users[2] : $users[0], 'equipment_id' => $equipment[0], 'borrow_amount' => 1, 'status' => 'rejected'],
        ];
        
        foreach ($sample_requests as $request) {
            $create_request = $conn->prepare("INSERT INTO borrow_requests (user_id, equipment_id, borrow_amount, status, created_at) VALUES (?, ?, ?, ?, NOW())");
            $create_request->bind_param('iiis', $request['user_id'], $request['equipment_id'], $request['borrow_amount'], $request['status']);
            
            if ($create_request->execute()) {
                echo "✅ สร้างคำขอยืม ID: " . $conn->insert_id . " สำเร็จ<br>";
            }
        }
    }

    echo "<h3>สรุปข้อมูลที่สร้าง</h3>";
    
    // แสดงสถิติ
    $user_count = $conn->query("SELECT COUNT(*) as count FROM users")->fetch_assoc()['count'];
    $admin_count = $conn->query("SELECT COUNT(*) as count FROM users WHERE role = 'admin'")->fetch_assoc()['count'];
    $equipment_count = $conn->query("SELECT COUNT(*) as count FROM equipment")->fetch_assoc()['count'];
    $request_count = $conn->query("SELECT COUNT(*) as count FROM borrow_requests")->fetch_assoc()['count'];
    
    echo "👥 ผู้ใช้ทั้งหมด: $user_count คน (Admin: $admin_count คน)<br>";
    echo "🔧 อุปกรณ์ทั้งหมด: $equipment_count รายการ<br>";
    echo "📋 คำขอยืมทั้งหมด: $request_count รายการ<br>";
    
    echo "<br><strong>ข้อมูลสำหรับทดสอบ:</strong><br>";
    echo "🔑 Admin: username=admin, password=admin123<br>";
    echo "👤 Student: username=student1, password=test123<br>";
    echo "👤 Student: username=student2, password=test123<br>";
    echo "👤 Student: username=student3, password=test123<br>";
    
    echo "<br><a href='../frontend/login.html'>🔑 ล็อกอินด้วย admin</a>";
    echo " | <a href='../frontend/ATR.html'>📋 ไปหน้า ATR</a>";
    echo " | <a href='debug_atr.php'>🔍 ตรวจสอบปัญหา</a>";

} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage();
}

$conn->close();
?>
