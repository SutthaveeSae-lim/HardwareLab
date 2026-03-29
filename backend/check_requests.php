<?php
require_once 'config.php';

echo "<h2>ตรวจสอบคำขอยืมในฐานข้อมูล</h2>";

try {
    // 1. ตรวจสอบตาราง borrow_requests
    echo "<h3>1. ตรวจสอบตาราง borrow_requests</h3>";
    $check_table = $conn->query("SHOW TABLES LIKE 'borrow_requests'");
    if ($check_table->num_rows > 0) {
        echo "✅ ตาราง borrow_requests มีอยู่<br>";
        
        // นับจำนวนคำขอ
        $count_result = $conn->query("SELECT COUNT(*) as count FROM borrow_requests");
        $total_count = $count_result->fetch_assoc()['count'];
        echo "📊 จำนวนคำขอทั้งหมด: $total_count รายการ<br><br>";
        
        if ($total_count > 0) {
            // แสดงคำขอล่าสุด 10 รายการ
            echo "<h4>คำขอล่าสุด 10 รายการ:</h4>";
            $recent_sql = "
                SELECT 
                    br.id,
                    br.user_id,
                    br.equipment_id,
                    br.borrow_amount,
                    br.status,
                    br.created_at,
                    u.username,
                    u.first_name,
                    u.last_name,
                    e.name as equipment_name
                FROM borrow_requests br
                LEFT JOIN users u ON br.user_id = u.id
                LEFT JOIN equipment e ON br.equipment_id = e.id
                ORDER BY br.created_at DESC
                LIMIT 10
            ";
            
            $recent_result = $conn->query($recent_sql);
            if ($recent_result->num_rows > 0) {
                echo "<table border='1' style='border-collapse:collapse; width:100%;'>";
                echo "<tr style='background:#f0f0f0;'>
                        <th>ID</th>
                        <th>ผู้ใช้</th>
                        <th>อุปกรณ์</th>
                        <th>จำนวน</th>
                        <th>สถานะ</th>
                        <th>วันที่สร้าง</th>
                      </tr>";
                
                while ($row = $recent_result->fetch_assoc()) {
                    $user_name = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')) ?: ($row['username'] ?? 'Unknown');
                    $status_color = '';
                    switch($row['status']) {
                        case 'pending': $status_color = 'background:#fff3cd; color:#856404;'; break;
                        case 'approved': $status_color = 'background:#d1edff; color:#0c5460;'; break;
                        case 'rejected': $status_color = 'background:#f8d7da; color:#721c24;'; break;
                    }
                    
                    echo "<tr>";
                    echo "<td>" . $row['id'] . "</td>";
                    echo "<td>" . $user_name . "</td>";
                    echo "<td>" . ($row['equipment_name'] ?? 'ไม่ระบุ') . "</td>";
                    echo "<td>" . ($row['borrow_amount'] ?? 1) . "</td>";
                    echo "<td style='$status_color'><strong>" . $row['status'] . "</strong></td>";
                    echo "<td>" . $row['created_at'] . "</td>";
                    echo "</tr>";
                }
                echo "</table><br>";
            }
            
            // สถิติตามสถานะ
            echo "<h4>สถิติตามสถานะ:</h4>";
            $stats_sql = "SELECT status, COUNT(*) as count FROM borrow_requests GROUP BY status";
            $stats_result = $conn->query($stats_sql);
            
            echo "<table border='1' style='border-collapse:collapse;'>";
            echo "<tr style='background:#f0f0f0;'><th>สถานะ</th><th>จำนวน</th></tr>";
            while ($stat = $stats_result->fetch_assoc()) {
                echo "<tr><td>" . $stat['status'] . "</td><td>" . $stat['count'] . "</td></tr>";
            }
            echo "</table><br>";
            
        } else {
            echo "⚠️ <strong>ไม่มีคำขอยืมในฐานข้อมูล</strong><br>";
            echo "สาเหตุที่เป็นไปได้:<br>";
            echo "- ยังไม่มีการส่งคำขอยืมจากหน้า cart.html<br>";
            echo "- การส่งคำขอไม่สำเร็จ<br>";
            echo "- มีปัญหาในการบันทึกข้อมูล<br><br>";
        }
        
    } else {
        echo "❌ <strong>ไม่พบตาราง borrow_requests</strong><br>";
        echo "กำลังสร้างตาราง...<br>";
        
        $create_table_sql = "
            CREATE TABLE IF NOT EXISTS borrow_requests (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                equipment_id INT DEFAULT NULL,
                borrow_amount INT DEFAULT 1,
                borrow_date DATE DEFAULT NULL,
                return_date DATE DEFAULT NULL,
                status ENUM('pending', 'approved', 'borrowing', 'overdue', 'rejected', 'returned', 'cancelled') DEFAULT 'pending',
                remarks TEXT DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_user_id (user_id),
                INDEX idx_equipment_id (equipment_id),
                INDEX idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ";
        
        if ($conn->query($create_table_sql)) {
            echo "✅ สร้างตาราง borrow_requests สำเร็จ<br>";
        } else {
            echo "❌ ไม่สามารถสร้างตารางได้: " . $conn->error . "<br>";
        }
    }

    // 2. ตรวจสอบตาราง cart
    echo "<h3>2. ตรวจสอบตาราง cart</h3>";
    $cart_check = $conn->query("SHOW TABLES LIKE 'cart'");
    if ($cart_check->num_rows > 0) {
        $cart_count = $conn->query("SELECT COUNT(*) as count FROM cart")->fetch_assoc()['count'];
        echo "✅ ตาราง cart มีอยู่ ($cart_count รายการ)<br>";
        
        if ($cart_count > 0) {
            echo "<h4>รายการในตะกร้าปัจจุบัน:</h4>";
            $cart_sql = "
                SELECT 
                    c.id,
                    c.user_id,
                    c.equipment_id,
                    c.borrow_amount,
                    u.username,
                    e.name as equipment_name
                FROM cart c
                LEFT JOIN users u ON c.user_id = u.id
                LEFT JOIN equipment e ON c.equipment_id = e.id
                ORDER BY c.id DESC
            ";
            
            $cart_result = $conn->query($cart_sql);
            echo "<table border='1' style='border-collapse:collapse;'>";
            echo "<tr style='background:#f0f0f0;'><th>Cart ID</th><th>ผู้ใช้</th><th>อุปกรณ์</th><th>จำนวน</th></tr>";
            while ($cart_row = $cart_result->fetch_assoc()) {
                echo "<tr>";
                echo "<td>" . $cart_row['id'] . "</td>";
                echo "<td>" . ($cart_row['username'] ?? 'Unknown') . "</td>";
                echo "<td>" . ($cart_row['equipment_name'] ?? 'Unknown') . "</td>";
                echo "<td>" . $cart_row['borrow_amount'] . "</td>";
                echo "</tr>";
            }
            echo "</table><br>";
        }
        
    } else {
        echo "❌ ไม่พบตาราง cart<br>";
    }

    // 3. ตรวจสอบผู้ใช้และ session
    echo "<h3>3. ตรวจสอบ Session</h3>";
    session_start();
    echo "Session ID: " . session_id() . "<br>";
    echo "User ID ใน Session: " . ($_SESSION['user_id'] ?? 'ไม่มี') . "<br>";
    
    if (isset($_SESSION['user_id'])) {
        $user_id = $_SESSION['user_id'];
        $user_sql = "SELECT id, username, first_name, last_name, role FROM users WHERE id = ?";
        $stmt = $conn->prepare($user_sql);
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $user_result = $stmt->get_result();
        
        if ($user_result->num_rows > 0) {
            $user = $user_result->fetch_assoc();
            echo "✅ ข้อมูลผู้ใช้ปัจจุบัน:<br>";
            echo "&nbsp;&nbsp;&nbsp;&nbsp;ID: " . $user['id'] . "<br>";
            echo "&nbsp;&nbsp;&nbsp;&nbsp;Username: " . $user['username'] . "<br>";
            echo "&nbsp;&nbsp;&nbsp;&nbsp;ชื่อ: " . $user['first_name'] . " " . $user['last_name'] . "<br>";
            echo "&nbsp;&nbsp;&nbsp;&nbsp;สิทธิ์: " . ($user['role'] ?? 'student') . "<br>";
        }
    }

    echo "<h3>4. คำแนะนำในการแก้ไข</h3>";
    echo "<div style='background:#e3f2fd; padding:15px; border-radius:5px;'>";
    echo "<strong>หากไม่มีคำขอในฐานข้อมูล:</strong><br>";
    echo "1. ไปที่ <a href='../frontend/cart.html'>หน้า Cart</a><br>";
    echo "2. เพิ่มอุปกรณ์ลงตะกร้า<br>";
    echo "3. กดปุ่มรถเข็น (ด้านขวาบน)<br>";
    echo "4. กด 'ยืนยันการยืม'<br>";
    echo "5. ตรวจสอบ Console (F12) หากมี error<br><br>";
    
    echo "<strong>หากมีคำขอแต่ไม่แสดงใน ATR:</strong><br>";
    echo "1. ล็อกอินเป็น admin ที่ <a href='../frontend/login.html'>หน้า Login</a><br>";
    echo "2. Username: admin, Password: admin123<br>";
    echo "3. ไปที่ <a href='../frontend/ATR.html'>หน้า ATR</a><br>";
    echo "4. เปิด Developer Tools (F12) ดู Console<br>";
    echo "</div>";

    echo "<br><a href='../frontend/ATR.html'>🔙 ไปหน้า ATR</a>";
    echo " | <a href='../frontend/cart.html'>🛒 ไปหน้า Cart</a>";
    echo " | <a href='add_sample_data.php'>📝 สร้างข้อมูลทดสอบ</a>";

} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage();
}

$conn->close();
?>
