<?php
require_once 'config.php';
header('Content-Type: application/json');

// API: ดึงข้อมูลอุปกรณ์ทั้งหมด (สำหรับหน้า Create.html)
if (isset($_GET['action']) && $_GET['action'] === 'list') {
    $result = $conn->query("SELECT * FROM equipment ORDER BY id DESC");
    $equipment = [];
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $equipment[] = $row;
        }
    }
    echo json_encode($equipment);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => true, 'message' => 'Method Not Allowed']);
    exit();
}

// ตรวจสอบว่าเป็น JSON request สำหรับการลบหรือไม่
$input = file_get_contents('php://input');
$jsonData = json_decode($input, true);

// หากเป็น JSON request สำหรับการลบ
if ($jsonData && isset($jsonData['action']) && $jsonData['action'] === 'delete') {
    $equipmentId = intval($jsonData['id'] ?? 0);
    if ($equipmentId <= 0) {
        echo json_encode(['success' => false, 'message' => 'ID อุปกรณ์ไม่ถูกต้อง']);
        exit();
    }
    
    // ลบข้อมูลจากฐานข้อมูล
    $stmt = $conn->prepare('DELETE FROM equipment WHERE id = ?');
    $stmt->bind_param('i', $equipmentId);
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'ลบอุปกรณ์สำเร็จ']);
    } else {
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการลบ']);
    }
    $stmt->close();
    exit();
}

// หากไม่ใช่ JSON request ให้ทำการเพิ่มข้อมูลปกติ
$name = trim($_POST['equipment_name'] ?? '');
$type = trim($_POST['equipment_type'] ?? '');
$price = floatval($_POST['equipment_price'] ?? 0);
$total = intval($_POST['total_amount'] ?? 0);
$borrowed = intval($_POST['borrowed_amount'] ?? 0);
$remaining = intval($_POST['remaining_amount'] ?? 0);
$image = '';

// Debug logging
error_log("Received data: name=$name, type=$type, price=$price, total=$total, borrowed=$borrowed, remaining=$remaining");

// อัปโหลดรูปภาพ
if (isset($_FILES['equipment_image']) && $_FILES['equipment_image']['error'] === UPLOAD_ERR_OK) {
    $imgName = uniqid('eq_') . '_' . basename($_FILES['equipment_image']['name']);
    $targetPath = __DIR__ . '/uploads/' . $imgName;
    if (move_uploaded_file($_FILES['equipment_image']['tmp_name'], $targetPath)) {
        $image = $imgName;
    } else {
        echo json_encode(['error' => true, 'message' => 'อัปโหลดรูปภาพไม่สำเร็จ']);
        exit();
    }
} else {
    echo json_encode(['error' => true, 'message' => 'กรุณาเลือกรูปภาพ']);
    exit();
}

// Validate
if ($name === '' || $total < 0 || $borrowed < 0 || $remaining < 0) {
    echo json_encode(['error' => true, 'message' => 'ข้อมูลไม่ครบถ้วนหรือไม่ถูกต้อง']);
    exit();
}

// Insert
$stmt = $conn->prepare('INSERT INTO equipment (name, type, price, image, total_amount, borrowed_amount, remaining_amount) VALUES (?, ?, ?, ?, ?, ?, ?)');
$stmt->bind_param('ssdsiii', $name, $type, $price, $image, $total, $borrowed, $remaining);
$stmt->execute();
$stmt->close();

echo json_encode(['success' => true, 'message' => 'เพิ่มข้อมูลอุปกรณ์สำเร็จ']);
