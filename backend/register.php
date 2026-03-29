<?php
require_once 'config.php';
require_once 'system_settings.php';
session_start();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => true, 'message' => 'Method Not Allowed']);
    exit();
}

// รับข้อมูลจากฟอร์ม
$data = [
    'first_name' => trim($_POST['first_name'] ?? ''),
    'last_name' => trim($_POST['last_name'] ?? ''),
    'student_id' => trim($_POST['student_id'] ?? ''),
    'email' => trim($_POST['email'] ?? ''),
    'phone' => trim($_POST['phone'] ?? ''),
    'username' => trim($_POST['username'] ?? ''),
    'password' => $_POST['password'] ?? '',
    'confirm_password' => $_POST['confirm_password'] ?? ''
];

$errors = [];
// Validate
if ($data['first_name'] === '') $errors['first_name'] = 'กรุณากรอกชื่อ';
if ($data['last_name'] === '') $errors['last_name'] = 'กรุณากรอกนามสกุล';
if (!preg_match('/^\d{10}$/', $data['student_id'])) $errors['student_id'] = 'รหัสนักศึกษาต้องเป็นตัวเลข 10 หลัก';
if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'รูปแบบอีเมลไม่ถูกต้อง';
if (!preg_match('/^[0-9]{9,15}$/', $data['phone'])) $errors['phone'] = 'เบอร์โทรศัพท์ไม่ถูกต้อง';
if ($data['username'] === '') $errors['username'] = 'กรุณากรอกชื่อผู้ใช้';
if (strlen($data['password']) < 8) $errors['password'] = 'รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร';
if ($data['password'] !== $data['confirm_password']) $errors['confirm_password'] = 'รหัสผ่านไม่ตรงกัน';

// Duplicate check
if (empty($errors)) {
    $stmt = $conn->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
    $stmt->bind_param('s', $data['username']);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows > 0) $errors['username'] = 'ชื่อผู้ใช้นี้ถูกใช้แล้ว';
    $stmt->close();

    $stmt = $conn->prepare('SELECT id FROM users WHERE student_id = ? LIMIT 1');
    $stmt->bind_param('s', $data['student_id']);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows > 0) $errors['student_id'] = 'รหัสนักศึกษานี้ถูกใช้แล้ว';
    $stmt->close();

    $stmt = $conn->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $stmt->bind_param('s', $data['email']);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows > 0) $errors['email'] = 'อีเมลนี้ถูกใช้แล้ว';
    $stmt->close();
}

if (!empty($errors)) {
    echo json_encode(['errors' => $errors]);
    exit();
}

// Insert ข้อมูลในตาราง users
$default_credit = getDefaultInitialCredit($conn, 2500.0);
$hashed_password = password_hash($data['password'], PASSWORD_DEFAULT);
$stmt = $conn->prepare('INSERT INTO users (username, password, email, student_id, first_name, last_name, phone, role, credit) VALUES (?, ?, ?, ?, ?, ?, ?, "student", ?)');
$stmt->bind_param('sssssssd', $data['username'], $hashed_password, $data['email'], $data['student_id'], $data['first_name'], $data['last_name'], $data['phone'], $default_credit);
$stmt->execute();
$stmt->close();

// Success
echo json_encode(['success' => true, 'message' => 'สมัครสมาชิกสำเร็จ']);
