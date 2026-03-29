<?php
session_start();
require_once 'config.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => true, 'message' => 'Method Not Allowed']);
    exit();
}

$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';
$remember = isset($_POST['remember']) ? $_POST['remember'] : false;

if ($username === '' || $password === '') {
    echo json_encode(['error' => true, 'message' => 'กรุณากรอกชื่อผู้ใช้และรหัสผ่าน']);
    exit();
}

// ตรวจสอบผู้ใช้
$stmt = $conn->prepare('SELECT id, username, password, role FROM users WHERE username = ? LIMIT 1');
$stmt->bind_param('s', $username);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['error' => true, 'message' => 'ไม่พบชื่อผู้ใช้นี้']);
    exit();
}

$user = $result->fetch_assoc();
if (!password_verify($password, $user['password'])) {
    echo json_encode(['error' => true, 'message' => 'รหัสผ่านไม่ถูกต้อง']);
    exit();
}

// เข้าสู่ระบบสำเร็จ
$_SESSION['user_id'] = $user['id'];
$_SESSION['username'] = $user['username'];
$_SESSION['role'] = $user['role'];

// Remember me (cookie 7 วัน)
if ($remember) {
    // Disabled: storing raw user_id in a cookie is insecure (can be used to impersonate users).
    // If you need "remember me", implement a random selector+validator token stored server-side.
}

echo json_encode([
    'success' => true,
    'user_id' => $user['id'],
    'username' => $user['username'],
    'role' => $user['role']
]);
