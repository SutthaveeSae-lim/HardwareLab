<?php
require_once '../backend/config.php';
require_once '../backend/admin_functions.php';

// ตรวจสอบว่าผู้ใช้ login และเป็น admin หรือไม่
if (!isset($_SESSION['user_id'])) {
    // ถ้ายังไม่ login ให้ redirect ไปหน้า login
    header('Location: /frontend/login.html');
    exit();
}

if (!isAdmin($conn, $_SESSION['user_id'])) {
    // ถ้าไม่ใช่ admin ให้ redirect ไปหน้าหลัก
    header('Location: index.html');
    exit();
}

// ถ้าเป็น admin ให้ redirect ไปหน้า admin panel
header('Location: admin.html');
exit();
?>
