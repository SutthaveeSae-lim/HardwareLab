<?php
/**
 * User Synchronization Script for PSU SSO
 * ระบบซิงค์ข้อมูลผู้ใช้จาก PSU SSO และจัดการข้อมูลผู้ใช้
 */

session_start();
require_once 'config.php';
require_once 'sso_config.php';

header('Content-Type: application/json');

// ตรวจสอบสิทธิ์ admin (เฉพาะ admin เท่านั้นที่ใช้ได้)
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'ไม่มีสิทธิ์เข้าถึง']);
    exit();
}

/**
 * ฟังก์ชันดึงข้อมูล SSO users ทั้งหมด
 */
function get_all_sso_users() {
    global $conn;
    
    $stmt = $conn->prepare('
        SELECT 
            id, username, email, first_name, last_name, student_id,
            department, faculty, user_type, sso_id, sso_provider,
            role, last_sso_login, sso_created_at, created_at
        FROM users 
        WHERE sso_id IS NOT NULL 
        ORDER BY last_sso_login DESC, sso_created_at DESC
    ');
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    return $result->fetch_all(MYSQLI_ASSOC);
}

/**
 * ฟังก์ชันดึงสถิติ SSO users
 */
function get_sso_statistics() {
    global $conn;
    
    // สถิติทั่วไป
    $stats = [];
    
    // จำนวน users แต่ละประเภท
    $stmt = $conn->prepare('
        SELECT 
            COUNT(*) as total_users,
            SUM(CASE WHEN sso_id IS NOT NULL THEN 1 ELSE 0 END) as sso_users,
            SUM(CASE WHEN password IS NOT NULL AND sso_id IS NULL THEN 1 ELSE 0 END) as local_users,
            SUM(CASE WHEN password IS NOT NULL AND sso_id IS NOT NULL THEN 1 ELSE 0 END) as hybrid_users
        FROM users
    ');
    $stmt->execute();
    $stats['user_counts'] = $stmt->get_result()->fetch_assoc();
    
    // SSO logins ในช่วง 7 วันที่ผ่านมา
    $stmt = $conn->prepare('
        SELECT COUNT(*) as recent_sso_logins
        FROM sso_login_logs 
        WHERE login_time >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        AND success = 1
    ');
    $stmt->execute();
    $stats['recent_logins'] = $stmt->get_result()->fetch_assoc()['recent_sso_logins'];
    
    // Top departments
    $stmt = $conn->prepare('
        SELECT department, COUNT(*) as count
        FROM users 
        WHERE sso_id IS NOT NULL AND department IS NOT NULL
        GROUP BY department 
        ORDER BY count DESC 
        LIMIT 10
    ');
    $stmt->execute();
    $stats['top_departments'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
    // Login errors ใน 24 ชั่วโมงที่ผ่านมา
    $stmt = $conn->prepare('
        SELECT COUNT(*) as login_errors
        FROM sso_login_logs 
        WHERE login_time >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
        AND success = 0
    ');
    $stmt->execute();
    $stats['login_errors'] = $stmt->get_result()->fetch_assoc()['login_errors'];
    
    return $stats;
}

/**
 * ฟังก์ชันอัพเดตข้อมูลผู้ใช้ SSO
 */
function update_sso_user($user_id, $data) {
    global $conn;
    
    $allowed_fields = ['email', 'first_name', 'last_name', 'department', 'faculty', 'user_type', 'role'];
    $update_fields = [];
    $values = [];
    $types = '';
    
    foreach ($allowed_fields as $field) {
        if (isset($data[$field])) {
            $update_fields[] = "$field = ?";
            $values[] = $data[$field];
            $types .= 's';
        }
    }
    
    if (empty($update_fields)) {
        throw new Exception('ไม่มีข้อมูลที่ต้องอัพเดต');
    }
    
    $sql = 'UPDATE users SET ' . implode(', ', $update_fields) . ' WHERE id = ? AND sso_id IS NOT NULL';
    $values[] = $user_id;
    $types .= 'i';
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$values);
    
    if (!$stmt->execute()) {
        throw new Exception('ไม่สามารถอัพเดตข้อมูลได้: ' . $conn->error);
    }
    
    return $stmt->affected_rows > 0;
}

/**
 * ฟังก์ชันลบผู้ใช้ SSO
 */
function delete_sso_user($user_id) {
    global $conn;
    
    // ตรวจสอบว่าเป็น SSO user
    $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? AND sso_id IS NOT NULL');
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    
    if ($stmt->get_result()->num_rows === 0) {
        throw new Exception('ไม่พบผู้ใช้ SSO นี้');
    }
    
    // ลบข้อมูล (cascade delete จะจัดการ related tables)
    $stmt = $conn->prepare('DELETE FROM users WHERE id = ? AND sso_id IS NOT NULL');
    $stmt->bind_param('i', $user_id);
    
    if (!$stmt->execute()) {
        throw new Exception('ไม่สามารถลบผู้ใช้ได้: ' . $conn->error);
    }
    
    return $stmt->affected_rows > 0;
}

/**
 * ฟังก์ชันทำความสะอาดข้อมูล expired tokens
 */
function cleanup_expired_tokens() {
    global $conn;
    
    $stmt = $conn->prepare('DELETE FROM sso_tokens WHERE expires_at < NOW()');
    $stmt->execute();
    
    return $stmt->affected_rows;
}

/**
 * ฟังก์ชันทำความสะอาด old login logs (เก็บแค่ 90 วัน)
 */
function cleanup_old_logs() {
    global $conn;
    
    $stmt = $conn->prepare('DELETE FROM sso_login_logs WHERE login_time < DATE_SUB(NOW(), INTERVAL 90 DAY)');
    $stmt->execute();
    
    return $stmt->affected_rows;
}

// Main logic
try {
    $action = $_GET['action'] ?? $_POST['action'] ?? 'list';
    
    switch ($action) {
        case 'list':
            // ดึงรายชื่อผู้ใช้ SSO ทั้งหมด
            $users = get_all_sso_users();
            echo json_encode([
                'success' => true,
                'users' => $users,
                'total' => count($users)
            ]);
            break;
            
        case 'stats':
            // ดึงสถิติ
            $stats = get_sso_statistics();
            echo json_encode([
                'success' => true,
                'statistics' => $stats
            ]);
            break;
            
        case 'update':
            // อัพเดตข้อมูลผู้ใช้
            $user_id = $_POST['user_id'] ?? 0;
            $data = json_decode($_POST['data'] ?? '{}', true);
            
            if (!$user_id) {
                throw new Exception('กรุณาระบุ User ID');
            }
            
            $updated = update_sso_user($user_id, $data);
            echo json_encode([
                'success' => true,
                'updated' => $updated,
                'message' => $updated ? 'อัพเดตข้อมูลสำเร็จ' : 'ไม่มีการเปลี่ยนแปลงข้อมูล'
            ]);
            break;
            
        case 'delete':
            // ลบผู้ใช้
            $user_id = $_POST['user_id'] ?? 0;
            
            if (!$user_id) {
                throw new Exception('กรุณาระบุ User ID');
            }
            
            $deleted = delete_sso_user($user_id);
            echo json_encode([
                'success' => true,
                'deleted' => $deleted,
                'message' => 'ลบผู้ใช้สำเร็จ'
            ]);
            break;
            
        case 'cleanup':
            // ทำความสะอาดข้อมูล
            $cleanup_type = $_POST['type'] ?? 'all';
            $results = [];
            
            if ($cleanup_type === 'tokens' || $cleanup_type === 'all') {
                $results['expired_tokens'] = cleanup_expired_tokens();
            }
            
            if ($cleanup_type === 'logs' || $cleanup_type === 'all') {
                $results['old_logs'] = cleanup_old_logs();
            }
            
            echo json_encode([
                'success' => true,
                'cleanup_results' => $results,
                'message' => 'ทำความสะอาดข้อมูลสำเร็จ'
            ]);
            break;
            
        case 'export':
            // ส่งออกข้อมูลผู้ใช้ SSO
            $users = get_all_sso_users();
            $stats = get_sso_statistics();
            
            $export_data = [
                'export_date' => date('Y-m-d H:i:s'),
                'statistics' => $stats,
                'users' => $users
            ];
            
            header('Content-Type: application/json');
            header('Content-Disposition: attachment; filename="psu_sso_users_' . date('Y-m-d') . '.json"');
            echo json_encode($export_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            break;
            
        default:
            throw new Exception('Invalid action: ' . $action);
    }
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => true,
        'message' => $e->getMessage()
    ]);
}
?>