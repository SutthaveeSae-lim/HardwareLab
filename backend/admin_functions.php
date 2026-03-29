<?php
require_once 'config.php';

// เริ่ม session หากยังไม่ได้เริ่ม
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ฟังก์ชันตรวจสอบว่าผู้ใช้เป็น admin หรือไม่
function isAdmin($conn = null, $user_id = null) {
    // ถ้าไม่ส่ง parameter ให้ใช้ค่าจาก global และ session
    if ($conn === null) {
        global $conn;
    }
    if ($user_id === null) {
        $user_id = $_SESSION['user_id'] ?? null;
    }
    
    if (!$user_id) {
        return false;
    }
    
    $stmt = $conn->prepare('SELECT role FROM users WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        return $user['role'] === 'admin';
    }
    return false;
}

// ฟังก์ชันตรวจสอบสิทธิ์ admin (ใช้ใน API)
function requireAdmin($conn = null) {
    if ($conn === null) {
        global $conn;
    }
    
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode(['error' => true, 'message' => 'กรุณาเข้าสู่ระบบ']);
        exit();
    }
    
    if (!isAdmin($conn, $_SESSION['user_id'])) {
        http_response_code(403);
        echo json_encode(['error' => true, 'message' => 'คุณไม่มีสิทธิ์ในการเข้าถึง']);
        exit();
    }
}

// ฟังก์ชันดึงข้อมูล admin ทั้งหมด
function getAllAdmins($conn) {
    $sql = "SELECT id, username, student_id, first_name, last_name, email, phone FROM users WHERE role = 'admin' ORDER BY first_name, last_name";
    $result = $conn->query($sql);
    
    $admins = [];
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $admins[] = $row;
        }
    }
    return $admins;
}

// ฟังก์ชันกำหนดผู้ใช้เป็น admin
function promoteToAdmin($conn, $user_id) {
    $stmt = $conn->prepare('UPDATE users SET role = "admin" WHERE id = ?');
    $stmt->bind_param('i', $user_id);
    
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        return true;
    }
    return false;
}

// ฟังก์ชันยกเลิกสิทธิ์ admin (ลดกลับเป็น student)
function demoteFromAdmin($conn, $user_id) {
    $stmt = $conn->prepare('UPDATE users SET role = "student" WHERE id = ?');
    $stmt->bind_param('i', $user_id);
    
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        return true;
    }
    return false;
}

// ฟังก์ชันค้นหาผู้ใช้
function searchUsers($conn, $search_term) {
    $search_term = trim(preg_replace('/\s+/', ' ', $search_term));
    $search_pattern = "%$search_term%";
    $search_pattern_no_space = "%" . str_replace(' ', '', $search_term) . "%";

    $stmt = $conn->prepare(
        'SELECT id, username, student_id, first_name, last_name, email, role
         FROM users
         WHERE username LIKE ?
            OR student_id LIKE ?
            OR email LIKE ?
            OR first_name LIKE ?
            OR last_name LIKE ?
            OR CONCAT_WS(" ", first_name, last_name) LIKE ?
            OR CONCAT_WS(" ", last_name, first_name) LIKE ?
            OR REPLACE(CONCAT_WS(" ", first_name, last_name), " ", "") LIKE ?
            OR REPLACE(CONCAT_WS(" ", last_name, first_name), " ", "") LIKE ?
         ORDER BY role DESC, first_name, last_name'
    );
    $stmt->bind_param(
        'sssssssss',
        $search_pattern,
        $search_pattern,
        $search_pattern,
        $search_pattern,
        $search_pattern,
        $search_pattern,
        $search_pattern,
        $search_pattern_no_space,
        $search_pattern_no_space
    );
    $stmt->execute();
    $result = $stmt->get_result();
    
    $users = [];
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $users[] = $row;
        }
    }
    return $users;
}

// ฟังก์ชันดึงรายชื่อผู้ใช้ทั้งหมด
function getAllUsers($conn) {
    $stmt = $conn->prepare('SELECT id, username, student_id, first_name, last_name, email, role FROM users ORDER BY role DESC, first_name, last_name');
    $stmt->execute();
    $result = $stmt->get_result();
    
    $users = [];
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $users[] = $row;
        }
    }
    return $users;
}

// ฟังก์ชันดึงบทบาทของผู้ใช้
function getUserRole($conn, $user_id) {
    $stmt = $conn->prepare('SELECT role FROM users WHERE id = ?');
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        return $row['role'] ?? 'student';
    }
    return 'student';
}

// ฟังก์ชันเปลี่ยนสิทธิ์ผู้ใช้
function changeUserRole($conn, $user_id, $new_role) {
    // รองรับค่าเดิม 'user' โดย map เป็น 'student'
    if ($new_role === 'user') {
        $new_role = 'student';
    }

    if (!in_array($new_role, ['admin', 'student'], true)) {
        return false;
    }

    // ตรวจสอบว่าผู้ใช้มีอยู่จริง
    $check_stmt = $conn->prepare('SELECT id, username FROM users WHERE id = ?');
    $check_stmt->bind_param('i', $user_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows === 0) {
        return false; // ไม่พบผู้ใช้
    }
    
    $user_data = $check_result->fetch_assoc();
    
    // ป้องกันการเปลี่ยนสิทธิ์ของ admin หลัก
    if ($user_data['username'] === 'admin' && $new_role !== 'admin') {
        return false;
    }
    
    // อัปเดตสิทธิ์
    $stmt = $conn->prepare('UPDATE users SET role = ? WHERE id = ?');
    $stmt->bind_param('si', $new_role, $user_id);
    
    if ($stmt->execute()) {
        return $stmt->affected_rows > 0;
    }
    
    return false;
}
?>
