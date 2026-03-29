<?php
session_start();
$_SESSION['user_id'] = 3; // จำลอง user login

require_once 'config.php';
header('Content-Type: application/json');

echo "Testing cart functionality...\n\n";

// ทดสอบดึงข้อมูลตะกร้า
echo "1. Testing GET cart data:\n";
$user_id = 3;
$sql = "SELECT c.id, c.equipment_id, c.borrow_amount, e.name, e.image, e.total_amount, e.borrowed_amount, e.remaining_amount 
        FROM cart c 
        JOIN equipment e ON c.equipment_id = e.id 
        WHERE c.user_id = ?
        ORDER BY c.id DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $user_id);
$stmt->execute();
$result = $stmt->get_result();

$cart = [];
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $cart[] = $row;
    }
}

echo "Found " . count($cart) . " items in cart:\n";
foreach ($cart as $item) {
    echo "- ID: {$item['id']}, Equipment: {$item['name']}, Quantity: {$item['borrow_amount']}\n";
}
echo "\n";

// ทดสอบดึงข้อมูลอุปกรณ์ทั้งหมด
echo "2. Testing equipment list:\n";
$result = $conn->query("SELECT id, name, type, total_amount, remaining_amount FROM equipment ORDER BY id DESC LIMIT 5");
$equipment = [];
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $equipment[] = $row;
    }
}

echo "Found " . count($equipment) . " equipment items:\n";
foreach ($equipment as $eq) {
    echo "- ID: {$eq['id']}, Name: {$eq['name']}, Type: {$eq['type']}, Remaining: {$eq['remaining_amount']}\n";
}

echo "\nDone!";
?>
