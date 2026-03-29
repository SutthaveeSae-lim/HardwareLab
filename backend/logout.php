<?php
session_start();

// ทำลาย session ทั้งหมด
$_SESSION = array();

// ลบ session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// ลบ remember me cookie
setcookie('remember_user', '', time() - 3600, '/');

// ทำลาย session
session_destroy();

// ส่ง response
header('Content-Type: application/json');
echo json_encode(['success' => true, 'message' => 'ออกจากระบบสำเร็จ']);
?>
