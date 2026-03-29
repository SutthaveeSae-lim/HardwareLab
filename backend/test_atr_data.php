<?php
require_once 'config.php';

echo "<h2>ทดสอบการดึงข้อมูลสำหรับ ATR.html</h2>";

try {
    session_start();
    
    // 1. ตรวจสอบ session
    echo "<h3>1. Session Information</h3>";
    echo "Session ID: " . session_id() . "<br>";
    echo "User ID: " . ($_SESSION['user_id'] ?? 'ไม่มี') . "<br><br>";

    // 2. ทดสอบการดึงรายชื่อผู้ใช้ทั้งหมด
    echo "<h3>2. รายชื่อผู้ใช้ทั้งหมด</h3>";
    $users_sql = "SELECT id, username, first_name, last_name, student_id, email, phone, role FROM users ORDER BY role DESC, id";
    $users_result = $conn->query($users_sql);
    
    if ($users_result->num_rows > 0) {
        echo "<table border='1' style='border-collapse:collapse;'>";
        echo "<tr><th>ID</th><th>Username</th><th>ชื่อ-นามสกุล</th><th>Student ID</th><th>Email</th><th>Role</th></tr>";
        
        $all_users = [];
        while ($row = $users_result->fetch_assoc()) {
            $all_users[] = $row;
            $full_name = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')) ?: $row['username'];
            $role_color = ($row['role'] === 'admin') ? 'style="background-color: #ffebee; font-weight: bold;"' : '';
            
            echo "<tr $role_color>";
            echo "<td>" . $row['id'] . "</td>";
            echo "<td>" . $row['username'] . "</td>";
            echo "<td>" . $full_name . "</td>";
            echo "<td>" . ($row['student_id'] ?? '-') . "</td>";
            echo "<td>" . ($row['email'] ?? '-') . "</td>";
            echo "<td>" . ($row['role'] ?? 'student') . "</td>";
            echo "</tr>";
        }
        echo "</table><br>";
        
        // 3. ดึงคำขอของแต่ละคน
        echo "<h3>3. คำขอยืมของแต่ละผู้ใช้</h3>";
        
        $total_requests = 0;
        foreach ($all_users as $user) {
            echo "<h4>ผู้ใช้: {$user['username']} ({$user['first_name']} {$user['last_name']})</h4>";
            
            // ดึงคำขอของผู้ใช้นี้
            $user_requests_sql = "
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
                    e.name as equipment_name,
                    e.type as equipment_type,
                    e.image as equipment_image
                FROM borrow_requests br
                LEFT JOIN equipment e ON br.equipment_id = e.id
                WHERE br.user_id = ?
                ORDER BY br.created_at DESC
            ";
            
            $stmt = $conn->prepare($user_requests_sql);
            $stmt->bind_param('i', $user['id']);
            $stmt->execute();
            $user_requests_result = $stmt->get_result();
            
            if ($user_requests_result->num_rows > 0) {
                echo "<table border='1' style='border-collapse:collapse; margin-left: 20px;'>";
                echo "<tr><th>Request ID</th><th>อุปกรณ์</th><th>จำนวน</th><th>สถานะ</th><th>วันที่สร้าง</th></tr>";
                
                $request_groups = [];
                while ($req = $user_requests_result->fetch_assoc()) {
                    $timestamp = $req['created_at'];
                    
                    if (!isset($request_groups[$timestamp])) {
                        $request_groups[$timestamp] = [
                            'id' => $req['id'],
                            'user_id' => $req['user_id'],
                            'status' => $req['status'],
                            'remarks' => $req['remarks'],
                            'created_at' => $req['created_at'],
                            'updated_at' => $req['updated_at'],
                            'items' => []
                        ];
                    }
                    
                    if ($req['equipment_id']) {
                        $request_groups[$timestamp]['items'][] = [
                            'equipment_id' => $req['equipment_id'],
                            'name' => $req['equipment_name'],
                            'type' => $req['equipment_type'],
                            'image' => $req['equipment_image'],
                            'quantity' => $req['borrow_amount']
                        ];
                    }
                }
                
                foreach ($request_groups as $group) {
                    $total_requests++;
                    $equipment_list = implode(', ', array_map(function($item) {
                        return $item['name'] . ' (' . $item['quantity'] . ' ชิ้น)';
                    }, $group['items']));
                    
                    echo "<tr>";
                    echo "<td>" . $group['id'] . "</td>";
                    echo "<td>" . ($equipment_list ?: 'ไม่ระบุ') . "</td>";
                    echo "<td>" . count($group['items']) . " รายการ</td>";
                    echo "<td>" . $group['status'] . "</td>";
                    echo "<td>" . $group['created_at'] . "</td>";
                    echo "</tr>";
                }
                
                echo "</table><br>";
            } else {
                echo "<p style='margin-left: 20px; color: #666;'>ไม่มีคำขอยืม</p>";
            }
        }
        
        echo "<h3>4. สรุป</h3>";
        echo "จำนวนผู้ใช้ทั้งหมด: " . count($all_users) . " คน<br>";
        echo "จำนวนคำขอทั้งหมด: $total_requests คำขอ<br><br>";
        
        echo "<h3>5. ทดสอบ API</h3>";
        echo "<p>การทดสอบ API จะต้องทำผ่าน JavaScript ใน ATR.html</p>";
        echo "<p>1. ล็อกอินเป็น admin ที่ <a href='../frontend/login.html'>หน้า Login</a></p>";
        echo "<p>2. เข้าไปที่ <a href='../frontend/ATR.html'>หน้า ATR</a></p>";
        echo "<p>3. เปิด Developer Tools (F12) ดู Console สำหรับข้อมูล debug</p>";
        
    } else {
        echo "❌ ไม่มีผู้ใช้ในระบบ<br>";
    }

} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage();
}

$conn->close();
?>
