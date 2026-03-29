<?php
session_start();
require_once 'config.php';

// สำหรับทดสอบระบบ cart
echo "<h2>ทดสอบระบบ Cart</h2>";

// 1. ตรวจสอบตาราง
echo "<h3>1. ตรวจสอบตาราง</h3>";
$tables = ['users', 'equipment', 'cart', 'borrow_requests', 'credit_transactions'];
foreach ($tables as $table) {
    $result = $conn->query("SHOW TABLES LIKE '$table'");
    if ($result->num_rows > 0) {
        echo "✅ ตาราง $table มีอยู่<br>";
        
        // แสดงจำนวนข้อมูล
        $count_result = $conn->query("SELECT COUNT(*) as count FROM $table");
        $count = $count_result->fetch_assoc()['count'];
        echo "&nbsp;&nbsp;&nbsp;&nbsp;จำนวนข้อมูล: $count แถว<br>";
    } else {
        echo "❌ ตาราง $table ไม่มี<br>";
    }
}

// 2. ตรวจสอบ session
echo "<h3>2. ตรวจสอบ Session</h3>";
echo "Session ID: " . session_id() . "<br>";
echo "User ID: " . ($_SESSION['user_id'] ?? 'ไม่มี') . "<br>";

// 3. ตรวจสอบข้อมูลผู้ใช้
echo "<h3>3. ข้อมูลผู้ใช้</h3>";
if (isset($_SESSION['user_id'])) {
    $user_id = $_SESSION['user_id'];
    $stmt = $conn->prepare("SELECT id, username, credit FROM users WHERE id = ?");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        echo "✅ พบข้อมูลผู้ใช้<br>";
        echo "&nbsp;&nbsp;&nbsp;&nbsp;ID: " . $user['id'] . "<br>";
        echo "&nbsp;&nbsp;&nbsp;&nbsp;Username: " . $user['username'] . "<br>";
        echo "&nbsp;&nbsp;&nbsp;&nbsp;Credit: ฿" . number_format($user['credit'], 2) . "<br>";
    } else {
        echo "❌ ไม่พบข้อมูลผู้ใช้<br>";
    }
    $stmt->close();
} else {
    echo "❌ ไม่ได้ล็อกอิน<br>";
}

// 4. ตรวจสอบข้อมูลอุปกรณ์
echo "<h3>4. ข้อมูลอุปกรณ์ (5 รายการแรก)</h3>";
$equipment_result = $conn->query("SELECT id, name, type, price, total_amount, remaining_amount FROM equipment LIMIT 5");
if ($equipment_result->num_rows > 0) {
    echo "<table border='1' style='border-collapse:collapse;'>";
    echo "<tr><th>ID</th><th>ชื่อ</th><th>ประเภท</th><th>ราคา</th><th>จำนวนทั้งหมด</th><th>คงเหลือ</th></tr>";
    while ($row = $equipment_result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $row['id'] . "</td>";
        echo "<td>" . $row['name'] . "</td>";
        echo "<td>" . $row['type'] . "</td>";
        echo "<td>฿" . number_format($row['price'] ?? 0, 2) . "</td>";
        echo "<td>" . $row['total_amount'] . "</td>";
        echo "<td>" . $row['remaining_amount'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "❌ ไม่มีข้อมูลอุปกรณ์<br>";
}

// 5. ตรวจสอบข้อมูลในตะกร้า
echo "<h3>5. ข้อมูลในตะกร้า</h3>";
if (isset($_SESSION['user_id'])) {
    $user_id = $_SESSION['user_id'];
    $cart_sql = "SELECT c.id, c.equipment_id, c.borrow_amount, e.name, e.price 
                 FROM cart c 
                 JOIN equipment e ON c.equipment_id = e.id 
                 WHERE c.user_id = ?";
    $stmt = $conn->prepare($cart_sql);
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        echo "<table border='1' style='border-collapse:collapse;'>";
        echo "<tr><th>Cart ID</th><th>Equipment ID</th><th>ชื่ออุปกรณ์</th><th>จำนวนยืม</th><th>ราคา</th></tr>";
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . $row['id'] . "</td>";
            echo "<td>" . $row['equipment_id'] . "</td>";
            echo "<td>" . $row['name'] . "</td>";
            echo "<td>" . $row['borrow_amount'] . "</td>";
            echo "<td>฿" . number_format($row['price'] ?? 0, 2) . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "🛒 ตะกร้าว่าง<br>";
    }
    $stmt->close();
} else {
    echo "❌ ไม่ได้ล็อกอิน - ไม่สามารถตรวจสอบตะกร้าได้<br>";
}

// 6. ตรวจสอบคำขอยืมที่รอดำเนินการ
echo "<h3>6. คำขอยืมที่รอดำเนินการ</h3>";
if (isset($_SESSION['user_id'])) {
    $user_id = $_SESSION['user_id'];
    $request_sql = "SELECT br.id, br.equipment_id, br.borrow_amount, br.status, e.name 
                    FROM borrow_requests br 
                    JOIN equipment e ON br.equipment_id = e.id 
                    WHERE br.user_id = ? AND br.status = 'pending'
                    ORDER BY br.created_at DESC";
    $stmt = $conn->prepare($request_sql);
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        echo "<table border='1' style='border-collapse:collapse;'>";
        echo "<tr><th>Request ID</th><th>ชื่ออุปกรณ์</th><th>จำนวนยืม</th><th>สถานะ</th></tr>";
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . $row['id'] . "</td>";
            echo "<td>" . $row['name'] . "</td>";
            echo "<td>" . $row['borrow_amount'] . "</td>";
            echo "<td>" . $row['status'] . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "📋 ไม่มีคำขอยืมที่รอดำเนินการ<br>";
    }
    $stmt->close();
}

echo "<br><br><a href='../frontend/cart.html'>🔙 กลับไปหน้า Cart</a>";

$conn->close();
?>
