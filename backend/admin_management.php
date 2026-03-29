<?php
require_once 'config.php';
require_once 'admin_functions.php';
require_once 'system_settings.php';
header('Content-Type: application/json');

// ตรวจสอบ HTTP Method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => true, 'message' => 'Method Not Allowed']);
    exit();
}

// ตรวจสอบสิทธิ์ admin
requireAdmin($conn);

$action = $_POST['action'] ?? '';

switch ($action) {
    case 'get_user_role':
        // ส่งคืนบทบาทของผู้ใช้ปัจจุบัน
        $user_id = $_SESSION['user_id'] ?? 0;
        if ($user_id) {
            $role = getUserRole($conn, $user_id);
            echo json_encode(['success' => true, 'role' => $role]);
        } else {
            echo json_encode(['success' => false, 'message' => 'ไม่ได้เข้าสู่ระบบ']);
        }
        break;

    case 'get_all_users':
        // ดึงรายชื่อผู้ใช้ทั้งหมด
        $users = getAllUsers($conn);
        echo json_encode(['success' => true, 'users' => $users]);
        break;

    case 'change_user_role':
        // เปลี่ยนสิทธิ์ผู้ใช้
        $user_id = intval($_POST['user_id'] ?? 0);
        $new_role = trim($_POST['new_role'] ?? '');
        
        if ($user_id <= 0) {
            echo json_encode(['error' => true, 'message' => 'รหัสผู้ใช้ไม่ถูกต้อง']);
            exit();
        }
        
        // ระบบนี้ใช้ role หลักเป็น 'admin' และ 'student'
        // รองรับค่าเดิมจากหน้าบ้าน 'user' โดย map เป็น 'student'
        if ($new_role === 'user') {
            $new_role = 'student';
        }

        if (!in_array($new_role, ['admin', 'student'], true)) {
            echo json_encode(['error' => true, 'message' => 'สิทธิ์ไม่ถูกต้อง']);
            exit();
        }
        
        if (changeUserRole($conn, $user_id, $new_role)) {
            echo json_encode(['success' => true, 'message' => 'เปลี่ยนสิทธิ์ผู้ใช้สำเร็จ']);
        } else {
            echo json_encode(['error' => true, 'message' => 'ไม่สามารถเปลี่ยนสิทธิ์ผู้ใช้ได้ (อาจเป็น Admin หลัก หรือข้อมูลไม่เปลี่ยนแปลง)']);
        }
        break;

    case 'get_admins':
        $admins = getAllAdmins($conn);
        echo json_encode(['success' => true, 'admins' => $admins]);
        break;
        
    case 'search_users':
        $search_term = trim($_POST['search'] ?? '');
        if ($search_term === '') {
            echo json_encode(['error' => true, 'message' => 'กรุณาใส่คำค้นหา']);
            exit();
        }
        
        $users = searchUsers($conn, $search_term);
        echo json_encode(['success' => true, 'users' => $users]);
        break;

    case 'create_user':
        // สร้างผู้ใช้ใหม่ (สำหรับ admin)
        $username = trim($_POST['username'] ?? '');
        $password = trim($_POST['password'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $role     = trim($_POST['role'] ?? 'student');

        if ($username === '' || $password === '') {
            echo json_encode(['error' => true, 'message' => 'กรุณากรอกชื่อผู้ใช้และรหัสผ่าน']);
            exit();
        }

        // ปรับค่า role จาก front-end ให้ตรงกับค่าที่ใช้จริงในฐานข้อมูล
        // ในระบบนี้ role หลักที่ใช้คือ 'admin' และ 'student'
        if ($role === 'user') {
            $role = 'student';
        }

        if (!in_array($role, ['admin', 'student'], true)) {
            $role = 'student';
        }

        // ตรวจสอบชื่อผู้ใช้ซ้ำ
        $stmt = $conn->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows > 0) {
            $stmt->close();
            echo json_encode(['error' => true, 'message' => 'ชื่อผู้ใช้นี้ถูกใช้แล้ว']);
            exit();
        }
        $stmt->close();

        // ตรวจสอบอีเมลซ้ำ (ถ้ามีระบุ)
        if ($email !== '') {
            $stmt = $conn->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 0) {
                $stmt->close();
                echo json_encode(['error' => true, 'message' => 'อีเมลนี้ถูกใช้แล้ว']);
                exit();
            }
            $stmt->close();
        }

        $hashed_password = password_hash($password, PASSWORD_DEFAULT);

        // บางฐานข้อมูลตั้งค่า email เป็น NOT NULL และไม่มีค่า default
        // เพื่อหลีกเลี่ยง error "Field 'email' doesn't have a default value"
        // ให้บันทึก email เป็นสตริงว่างเมื่อผู้ใช้ไม่กรอก
        if ($email === '') {
            $email = '';
        }

        // ให้ผู้ใช้ใหม่ได้รับเครดิตเริ่มต้นตามการตั้งค่าระบบ
        $default_credit = getDefaultInitialCredit($conn, 2500.0);

        $stmt = $conn->prepare('INSERT INTO users (username, password, email, role, credit) VALUES (?, ?, ?, ?, ?)');
        $stmt->bind_param('ssssd', $username, $hashed_password, $email, $role, $default_credit);

        if ($stmt->execute()) {
            $new_id = $stmt->insert_id;
            $stmt->close();
            echo json_encode(['success' => true, 'message' => 'สร้างผู้ใช้ใหม่สำเร็จ', 'user_id' => $new_id]);
        } else {
            $error_message = $stmt->error;
            $stmt->close();
            echo json_encode(['error' => true, 'message' => 'ไม่สามารถสร้างผู้ใช้ใหม่ได้: ' . $error_message]);
        }
        break;

    case 'delete_user':
        // ลบผู้ใช้ (สำหรับ admin)
        $user_id = intval($_POST['user_id'] ?? 0);

        if ($user_id <= 0) {
            echo json_encode(['error' => true, 'message' => 'รหัสผู้ใช้ไม่ถูกต้อง']);
            exit();
        }

        // ป้องกันไม่ให้ลบตัวเอง
        if (isset($_SESSION['user_id']) && $user_id === intval($_SESSION['user_id'])) {
            echo json_encode(['error' => true, 'message' => 'ไม่สามารถลบผู้ใช้ที่กำลังใช้งานอยู่ได้']);
            exit();
        }

        // ตรวจสอบชื่อผู้ใช้ เพื่อป้องกันการลบ admin หลัก
        $stmt = $conn->prepare('SELECT username FROM users WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0) {
            $stmt->close();
            echo json_encode(['error' => true, 'message' => 'ไม่พบผู้ใช้ที่ต้องการลบ']);
            exit();
        }

        $user = $result->fetch_assoc();
        $stmt->close();

        if ($user['username'] === 'admin') {
            echo json_encode(['error' => true, 'message' => 'ไม่สามารถลบ Admin หลักของระบบได้']);
            exit();
        }

        $stmt = $conn->prepare('DELETE FROM users WHERE id = ?');
        $stmt->bind_param('i', $user_id);
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            $stmt->close();
            echo json_encode(['success' => true, 'message' => 'ลบผู้ใช้เรียบร้อยแล้ว']);
        } else {
            $error_message = $stmt->error;
            $stmt->close();
            echo json_encode(['error' => true, 'message' => 'ไม่สามารถลบผู้ใช้ได้: ' . $error_message]);
        }
        break;
        
    case 'promote_admin':
        $user_id = intval($_POST['user_id'] ?? 0);
        if ($user_id <= 0) {
            echo json_encode(['error' => true, 'message' => 'รหัสผู้ใช้ไม่ถูกต้อง']);
            exit();
        }
        
        if (promoteToAdmin($conn, $user_id)) {
            echo json_encode(['success' => true, 'message' => 'กำหนดเป็น admin สำเร็จ']);
        } else {
            echo json_encode(['error' => true, 'message' => 'ไม่สามารถกำหนดเป็น admin ได้']);
        }
        break;
        
    case 'demote_admin':
        $user_id = intval($_POST['user_id'] ?? 0);
        if ($user_id <= 0) {
            echo json_encode(['error' => true, 'message' => 'รหัสผู้ใช้ไม่ถูกต้อง']);
            exit();
        }
        
        // ป้องกันไม่ให้ยกเลิกสิทธิ์ตัวเอง
        if ($user_id == $_SESSION['user_id']) {
            echo json_encode(['error' => true, 'message' => 'คุณไม่สามารถยกเลิกสิทธิ์ admin ของตัวเองได้']);
            exit();
        }
        
        if (demoteFromAdmin($conn, $user_id)) {
            echo json_encode(['success' => true, 'message' => 'ยกเลิกสิทธิ์ admin สำเร็จ']);
        } else {
            echo json_encode(['error' => true, 'message' => 'ไม่สามารถยกเลิกสิทธิ์ admin ได้']);
        }
        break;
        
    case 'get_user_role':
        // ตรวจสอบ role ของผู้ใช้ปัจจุบัน
        $user_id = $_SESSION['user_id'];
        $stmt = $conn->prepare('SELECT role FROM users WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            echo json_encode(['success' => true, 'role' => $user['role']]);
        } else {
            echo json_encode(['error' => true, 'message' => 'ไม่พบข้อมูลผู้ใช้']);
        }
        break;
        
    default:
        echo json_encode(['error' => true, 'message' => 'Action ไม่ถูกต้อง']);
        break;
}

$conn->close();
?>
