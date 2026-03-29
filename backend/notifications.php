<?php
session_start();
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

require_once 'config.php';

// Ensure newer schema field exists (best-effort)
$checkReturnAt = $conn->query("SHOW COLUMNS FROM borrow_requests LIKE 'return_at'");
if ($checkReturnAt && $checkReturnAt->num_rows === 0) {
    $conn->query("ALTER TABLE borrow_requests ADD COLUMN return_at DATETIME NULL AFTER return_date");
}

function usersColumnExists(mysqli $conn, string $column): bool {
    $stmt = $conn->prepare(
        "SELECT 1
         FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = 'users'
           AND column_name = ?
         LIMIT 1"
    );
    if (!$stmt) return false;
    $stmt->bind_param('s', $column);
    $stmt->execute();
    $res = $stmt->get_result();
    $ok = $res && $res->num_rows > 0;
    $stmt->close();
    return $ok;
}

function resolveUserRole(int $userId): string {
    global $conn;

    try {
        if ($userId <= 0) {
            return 'user';
        }
        if (!usersColumnExists($conn, 'role')) {
            return 'user';
        }

        $stmt = $conn->prepare("SELECT role FROM users WHERE id = ? LIMIT 1");
        if (!$stmt) {
            return 'user';
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        $role = strtolower(trim(strval($row['role'] ?? '')));
        $resolved = ($role === 'admin') ? 'admin' : 'user';

        // Keep session role consistent with DB (best-effort)
        $_SESSION['role'] = $resolved;

        return $resolved;
    } catch (Throwable $e) {
        return 'user';
    }
}

// ตรวจสอบการ login (ยึด session เป็นหลัก เพื่อป้องกันการปลอม user_id/role)
$user_id = intval($_SESSION['user_id'] ?? 0);
$user_role = resolveUserRole($user_id);

if (!$user_id) {
    echo json_encode(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบ']);
    exit();
}

$action = $_POST['action'] ?? '';

switch ($action) {
    case 'get_notifications':
        getNotifications();
        break;
    case 'mark_as_read':
        markAsRead();
        break;
    case 'mark_all_as_viewed':
        markAllAsViewed();
        break;
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        break;
}

function getNotifications() {
    global $conn, $user_id, $user_role;
    
    try {
        if ($user_role === 'admin') {
            // สำหรับ admin: แสดงคำขอใหม่ที่ยังไม่ได้ตอบ + คำขอกำลังยืมที่ใกล้ครบกำหนดคืน (< 3 วัน)
            $sql = "
                (SELECT 
                    br.id,
                    CONCAT('คำขอยืมใหม่จาก ', u.first_name, ' ', u.last_name) as title,
                    CONCAT('อุปกรณ์: ', e.name, ' (จำนวน: ', br.borrow_amount, ' ชิ้น)') as message,
                    br.created_at,
                    CASE WHEN br.status = 'pending' THEN 0 ELSE 1 END as is_read
                FROM borrow_requests br
                JOIN users u ON br.user_id = u.id
                JOIN equipment e ON br.equipment_id = e.id
                WHERE br.status = 'pending')
                UNION ALL
                (SELECT
                    br.id,
                    CONCAT('อุปกรณ์ใกล้ครบกำหนดคืนของ ', u.first_name, ' ', u.last_name) as title,
                    CONCAT(
                        'อุปกรณ์: ', e.name,
                        ' (จำนวน: ', br.borrow_amount, ' ชิ้น)',
                        ' | กำหนดคืน: ',
                        IF(br.return_at IS NOT NULL,
                           DATE_FORMAT(br.return_at, '%d/%m/%Y %H:%i'),
                           DATE_FORMAT(br.return_date, '%d/%m/%Y')
                        ),
                        ' (เหลือ ', DATEDIFF(DATE(COALESCE(br.return_at, br.return_date)), CURDATE()), ' วัน)'
                    ) as message,
                    br.return_date as created_at,
                    0 as is_read
                FROM borrow_requests br
                JOIN users u ON br.user_id = u.id
                JOIN equipment e ON br.equipment_id = e.id
                WHERE br.status = 'borrowing'
                                    AND COALESCE(br.return_at, br.return_date) IS NOT NULL
                                    AND DATE(COALESCE(br.return_at, br.return_date)) >= CURDATE()
                                    AND DATEDIFF(DATE(COALESCE(br.return_at, br.return_date)), CURDATE()) < 3)
                ORDER BY created_at DESC
                LIMIT 15";
        } else {
            // สำหรับ user: แสดงการตอบกลับคำขอของตัวเอง + แจ้งเตือนใกล้ถึงกำหนดคืน (สถานะ borrowing เหลือน้อยกว่า 3 วัน)
            $sql = "SELECT 
                        br.id,
                        CASE 
                            WHEN br.status = 'borrowing' 
                                 AND COALESCE(br.return_at, br.return_date) IS NOT NULL 
                                 AND DATEDIFF(DATE(COALESCE(br.return_at, br.return_date)), CURDATE()) BETWEEN 0 AND 2
                                THEN CONCAT('อุปกรณ์ใกล้ครบกำหนดคืน (เหลือ ', DATEDIFF(DATE(COALESCE(br.return_at, br.return_date)), CURDATE()), ' วัน) ⏰')
                            WHEN br.status = 'borrowing' THEN 'กำลังยืมอุปกรณ์อยู่ 📦'
                            WHEN br.status = 'approved' THEN 'คำขอได้รับการอนุมัติ ✅'
                            WHEN br.status = 'rejected' THEN 'คำขอถูกปฏิเสธ ❌'
                            WHEN br.status = 'returned' THEN 'การคืนอุปกรณ์เสร็จสิ้น 📦'
                            WHEN br.status = 'cancelled' THEN 'คำขอถูกยกเลิก 🚫'
                            ELSE 'คำขอกำลังรอการตรวจสอบ ⏳'
                        END as title,
                        CONCAT(
                            'อุปกรณ์: ', e.name, ' (จำนวน: ', br.borrow_amount, ' ชิ้น)',
                            CASE 
                                WHEN COALESCE(br.return_at, br.return_date) IS NOT NULL THEN CONCAT(
                                    ' | กำหนดคืน: ',
                                    IF(br.return_at IS NOT NULL,
                                       DATE_FORMAT(br.return_at, '%d/%m/%Y %H:%i'),
                                       DATE_FORMAT(br.return_date, '%d/%m/%Y')
                                    )
                                )
                                ELSE ''
                            END
                        ) as message,
                        GREATEST(br.updated_at, br.created_at) as created_at,
                        CASE 
                            WHEN br.status = 'pending' THEN 1
                            WHEN br.notification_read = 1 THEN 1
                            ELSE 0 
                        END as is_read
                    FROM borrow_requests br
                    JOIN equipment e ON br.equipment_id = e.id
                    WHERE br.user_id = ? 
                    AND (
                        (br.status != 'pending' AND br.updated_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)) 
                        OR 
                        (br.status = 'pending' AND br.created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR))
                        OR 
                        (br.status = 'borrowing' AND br.return_date IS NOT NULL 
                            AND DATE(COALESCE(br.return_at, br.return_date)) >= CURDATE() 
                            AND DATEDIFF(DATE(COALESCE(br.return_at, br.return_date)), CURDATE()) < 3)
                    )
                    ORDER BY GREATEST(br.updated_at, br.created_at) DESC
                    LIMIT 15";
        }
        
        $stmt = $conn->prepare($sql);
        
        if ($user_role !== 'admin') {
            $stmt->bind_param("i", $user_id);
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        $notifications = [];
        while ($row = $result->fetch_assoc()) {
            $notifications[] = $row;
        }
        
        echo json_encode([
            'success' => true,
            'notifications' => $notifications
        ]);
        
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'message' => 'Error: ' . $e->getMessage()
        ]);
    }
}

function markAsRead() {
    global $conn;
    
    $notification_id = $_POST['notification_id'] ?? 0;
    $user_id = intval($_SESSION['user_id'] ?? 0);
    if ($user_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบ']);
        return;
    }
    
    try {
        // อัพเดทสถานะการอ่านสำหรับ user
        $sql = "UPDATE borrow_requests 
                SET notification_read = 1 
                WHERE id = ? AND user_id = ?";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $notification_id, $user_id);
        $stmt->execute();
        
        echo json_encode(['success' => true]);
        
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'message' => 'Error: ' . $e->getMessage()
        ]);
    }
}

function markAllAsViewed() {
    global $conn;
    
    $user_id = intval($_SESSION['user_id'] ?? 0);
    if ($user_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบ']);
        return;
    }
    
    try {
        // ทำเครื่องหมายการแจ้งเตือนทั้งหมดของ user ว่าถูกดูแล้ว
        $sql = "UPDATE borrow_requests 
            SET notification_read = 1 
            WHERE user_id = ? 
            AND status IN ('approved', 'borrowing', 'rejected', 'returned', 'cancelled')
            AND notification_read = 0";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        
        $affected_rows = $stmt->affected_rows;
        
        echo json_encode([
            'success' => true,
            'message' => "Marked {$affected_rows} notifications as viewed"
        ]);
        
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'message' => 'Error: ' . $e->getMessage()
        ]);
    }
}
?>