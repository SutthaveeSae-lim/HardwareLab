<?php
require_once 'config.php';

echo "=== สร้างข้อมูลตัวอย่างสำหรับระบบยืม-คืน ===\n\n";

// 1. เพิ่มคอลัมน์ที่จำเป็นในตาราง borrow_requests
$add_columns = [
    "ALTER TABLE borrow_requests ADD COLUMN IF NOT EXISTS equipment_id INT DEFAULT NULL AFTER user_id",
    "ALTER TABLE borrow_requests ADD COLUMN IF NOT EXISTS borrow_date DATE DEFAULT NULL AFTER equipment_id", 
    "ALTER TABLE borrow_requests ADD COLUMN IF NOT EXISTS return_date DATE DEFAULT NULL AFTER borrow_date"
];

foreach ($add_columns as $sql) {
    $conn->query($sql);
}

echo "✓ ตารางพร้อมใช้งาน\n";

// 2. เพิ่มข้อมูลอุปกรณ์ตัวอย่าง (ถ้ายังไม่มี)
$equipment_data = [
    ['โปรเจคเตอร์ Epson', 'โปรเจคเตอร์', 5, 0],
    ['กล้องถ่ายรูป Canon EOS', 'กล้อง', 3, 1],
    ['ไมโครโฟนไร้สาย', 'อุปกรณ์เสียง', 10, 2],
    ['แล็ปท็อป Dell Inspiron', 'คอมพิวเตอร์', 4, 1],
    ['หน้าจอโปรเจคเตอร์', 'อุปกรณ์แสดงผล', 3, 0]
];

foreach ($equipment_data as $equipment) {
    $check_sql = "SELECT id FROM equipment WHERE name = ? LIMIT 1";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param('s', $equipment[0]);
    $check_stmt->execute();
    $result = $check_stmt->get_result();
    
    if ($result->num_rows == 0) {
        $remaining = $equipment[2] - $equipment[3];
        $insert_sql = "INSERT INTO equipment (name, type, total_amount, borrowed_amount, remaining_amount, is_listed) VALUES (?, ?, ?, ?, ?, 1)";
        $stmt = $conn->prepare($insert_sql);
        $stmt->bind_param('ssiii', $equipment[0], $equipment[1], $equipment[2], $equipment[3], $remaining);
        
        if ($stmt->execute()) {
            echo "✓ เพิ่มอุปกรณ์: " . $equipment[0] . "\n";
        }
    }
}

// 3. เพิ่มข้อมูลคำขอยืมตัวอย่าง
$users_result = $conn->query("SELECT id, username, first_name, last_name FROM users WHERE username != 'kq108' LIMIT 3");
$equipment_result = $conn->query("SELECT id, name FROM equipment LIMIT 5");

$users = [];
while ($user = $users_result->fetch_assoc()) {
    $users[] = $user;
}

$equipments = [];
while ($eq = $equipment_result->fetch_assoc()) {
    $equipments[] = $eq;
}

if (count($users) > 0 && count($equipments) > 0) {
    $sample_requests = [
        [
            'user_id' => $users[0]['id'],
            'equipment_id' => $equipments[0]['id'],
            'borrow_date' => date('Y-m-d'),
            'return_date' => date('Y-m-d', strtotime('+7 days')),
            'status' => 'pending',
            'remarks' => 'ขอยืมสำหรับการนำเสนอโครงงาน'
        ]
    ];
    
    if (count($users) > 1 && count($equipments) > 1) {
        $sample_requests[] = [
            'user_id' => $users[1]['id'],
            'equipment_id' => $equipments[1]['id'],
            'borrow_date' => date('Y-m-d', strtotime('+1 day')),
            'return_date' => date('Y-m-d', strtotime('+5 days')),
            'status' => 'approved',
            'remarks' => 'ใช้สำหรับถ่ายภาพกิจกรรมของชมรม'
        ];
    }
    
    if (count($users) > 2 && count($equipments) > 2) {
        $sample_requests[] = [
            'user_id' => count($users) > 2 ? $users[2]['id'] : $users[0]['id'],
            'equipment_id' => $equipments[2]['id'],
            'borrow_date' => date('Y-m-d', strtotime('-2 days')),
            'return_date' => date('Y-m-d', strtotime('+3 days')),
            'status' => 'rejected',
            'remarks' => 'ขอยืมสำหรับงานประชุม'
        ];
    }
    
    foreach ($sample_requests as $request) {
        $check_sql = "SELECT id FROM borrow_requests WHERE user_id = ? AND equipment_id = ? AND borrow_date = ? LIMIT 1";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param('iis', $request['user_id'], $request['equipment_id'], $request['borrow_date']);
        $check_stmt->execute();
        $result = $check_stmt->get_result();
        
        if ($result->num_rows == 0) {
            $insert_sql = "INSERT INTO borrow_requests (user_id, equipment_id, borrow_date, return_date, status, remarks) VALUES (?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($insert_sql);
            $stmt->bind_param('iissss', $request['user_id'], $request['equipment_id'], $request['borrow_date'], $request['return_date'], $request['status'], $request['remarks']);
            
            if ($stmt->execute()) {
                echo "✓ เพิ่มคำขอยืม: ID " . $conn->insert_id . " (สถานะ: " . $request['status'] . ")\n";
            } else {
                echo "✗ ไม่สามารถเพิ่มคำขอยืม: " . $conn->error . "\n";
            }
        }
    }
}

// 4. แสดงสรุปข้อมูล
echo "\n=== สรุปข้อมูลในระบบ ===\n";

$equipment_count = $conn->query("SELECT COUNT(*) as count FROM equipment")->fetch_assoc()['count'];
$requests_count = $conn->query("SELECT COUNT(*) as count FROM borrow_requests")->fetch_assoc()['count'];
$pending_count = $conn->query("SELECT COUNT(*) as count FROM borrow_requests WHERE status = 'pending'")->fetch_assoc()['count'];

echo "- อุปกรณ์ทั้งหมด: $equipment_count รายการ\n";
echo "- คำขอยืมทั้งหมด: $requests_count รายการ\n";
echo "- คำขอรอดำเนินการ: $pending_count รายการ\n";

echo "\n=== เสร็จสิ้น ===\n";
echo "ตอนนี้สามารถทดสอบหน้า ATR.html ได้แล้ว\n";

$conn->close();
?>
