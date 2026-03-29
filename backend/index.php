<?php
require_once 'config.php';
header('Content-Type: application/json');

// รับ user_id จาก query string หรือ request body
$user_id = 0;
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $user_id = intval($_GET['user_id'] ?? 0);
} else if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    $user_id = intval($input['user_id'] ?? 0);
}

if ($user_id > 0) {
    // ดึงข้อมูลผู้ใช้จากตาราง users
    $stmt = $conn->prepare("SELECT student_id, first_name, last_name, email, phone, role FROM users WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();
    echo json_encode($user ? [$user] : []);
} else {
    // ไม่ระบุ user_id ให้แสดงข้อมูลนักศึกษาทั้งหมด
    $stmt = $conn->prepare("SELECT student_id, first_name, last_name, email, phone, role FROM users ORDER BY student_id ASC");
    $stmt->execute();
    $result = $stmt->get_result();
    $users = [];
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
    }
    $stmt->close();
    echo json_encode($users);
}
