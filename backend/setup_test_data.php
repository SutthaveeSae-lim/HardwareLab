<?php
require_once 'config.php';

echo "<h2>เพิ่มข้อมูลทดสอบ</h2>";

try {
    // เพิ่มเครดิตให้ผู้ใช้ทุกคน
    $update_credit = "UPDATE users SET credit = 1000.00 WHERE credit = 0 OR credit IS NULL";
    if ($conn->query($update_credit) === TRUE) {
        echo "✅ เพิ่มเครดิต 1000 บาทให้ผู้ใช้ทุกคนแล้ว<br>";
    }

    // เพิ่มราคาให้อุปกรณ์ที่ไม่มีราคา
    $update_prices = [
        "UPDATE equipment SET price = 10.00 WHERE type LIKE '%Resistor%' AND (price = 0 OR price IS NULL)",
        "UPDATE equipment SET price = 15.00 WHERE type LIKE '%Capacitor%' AND (price = 0 OR price IS NULL)",
        "UPDATE equipment SET price = 20.00 WHERE type LIKE '%LED%' AND (price = 0 OR price IS NULL)",
        "UPDATE equipment SET price = 50.00 WHERE type LIKE '%IC%' AND (price = 0 OR price IS NULL)",
        "UPDATE equipment SET price = 100.00 WHERE type LIKE '%Arduino%' AND (price = 0 OR price IS NULL)",
        "UPDATE equipment SET price = 200.00 WHERE type LIKE '%Breadboard%' AND (price = 0 OR price IS NULL)",
        "UPDATE equipment SET price = 25.00 WHERE (price = 0 OR price IS NULL)"
    ];
    
    foreach ($update_prices as $sql) {
        if ($conn->query($sql) === TRUE) {
            $affected = $conn->affected_rows;
            if ($affected > 0) {
                echo "✅ อัปเดตราคาอุปกรณ์ $affected รายการ<br>";
            }
        }
    }

    // แสดงข้อมูลผู้ใช้และเครดิต
    echo "<h3>ข้อมูลผู้ใช้และเครดิต</h3>";
    $users_result = $conn->query("SELECT id, username, credit FROM users ORDER BY id");
    if ($users_result->num_rows > 0) {
        echo "<table border='1' style='border-collapse:collapse;'>";
        echo "<tr><th>User ID</th><th>Username</th><th>Credit</th></tr>";
        while ($row = $users_result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . $row['id'] . "</td>";
            echo "<td>" . $row['username'] . "</td>";
            echo "<td>฿" . number_format($row['credit'], 2) . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }

    // แสดงอุปกรณ์และราคา
    echo "<h3>อุปกรณ์และราคา (10 รายการแรก)</h3>";
    $equipment_result = $conn->query("SELECT id, name, type, price, remaining_amount FROM equipment ORDER BY id LIMIT 10");
    if ($equipment_result->num_rows > 0) {
        echo "<table border='1' style='border-collapse:collapse;'>";
        echo "<tr><th>ID</th><th>ชื่อ</th><th>ประเภท</th><th>ราคา</th><th>คงเหลือ</th></tr>";
        while ($row = $equipment_result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . $row['id'] . "</td>";
            echo "<td>" . $row['name'] . "</td>";
            echo "<td>" . $row['type'] . "</td>";
            echo "<td>฿" . number_format($row['price'], 2) . "</td>";
            echo "<td>" . $row['remaining_amount'] . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }

    echo "<br><br><a href='../frontend/cart.html'>🛒 ไปทดสอบหน้า Cart</a>";
    echo " | <a href='test_cart_system.php'>🔍 ทดสอบระบบ Cart</a>";

} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage();
}

$conn->close();
?>
