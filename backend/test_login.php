<?php
session_start();
require_once 'config.php';
header('Content-Type: application/json');

// ทดสอบ login ด้วย KQ108
$username = 'KQ108';
$password = '123456'; // รหัสผ่านเริ่มต้น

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

echo json_encode([
    'debug' => true,
    'username' => $username,
    'password_input' => $password,
    'user_data' => $user,
    'password_verify' => password_verify($password, $user['password']),
    'session_before' => $_SESSION
]);

// ถ้ารหัสผ่านถูกต้อง ให้ set session
if (password_verify($password, $user['password'])) {
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'];
    
    echo json_encode([
        'success' => true,
        'user_id' => $user['id'],
        'username' => $user['username'],
        'role' => $user['role'],
        'session_after' => $_SESSION
    ]);
} else {
    echo json_encode(['error' => true, 'message' => 'รหัสผ่านไม่ถูกต้อง', 'stored_password' => $user['password']]);
}
?>