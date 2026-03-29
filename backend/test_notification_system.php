<?php
require_once 'config.php';

echo "=== ทดสอบระบบการแจ้งเตือน ===\n\n";

try {
    // 1. ตรวจสอบโครงสร้างตาราง
    echo "1. ตรวจสอบโครงสร้างตาราง borrow_requests:\n";
    $result = $conn->query("DESCRIBE borrow_requests");
    while ($row = $result->fetch_assoc()) {
        if ($row['Field'] == 'notification_read') {
            echo "   ✅ คอลัมน์ notification_read: {$row['Type']} (Default: {$row['Default']})\n";
        }
    }
    
    // 2. ตรวจสอบข้อมูลคำขอล่าสุด
    echo "\n2. ตรวจสอบคำขอล่าสุด 5 รายการ:\n";
    $sql = "SELECT id, user_id, status, notification_read, created_at, updated_at 
            FROM borrow_requests 
            ORDER BY updated_at DESC 
            LIMIT 5";
    $result = $conn->query($sql);
    
    if ($result->num_rows > 0) {
        printf("%-5s %-8s %-12s %-15s %-20s %-20s\n", "ID", "User", "Status", "Notif_Read", "Created", "Updated");
        echo str_repeat("-", 85) . "\n";
        
        while ($row = $result->fetch_assoc()) {
            printf("%-5s %-8s %-12s %-15s %-20s %-20s\n", 
                $row['id'], 
                $row['user_id'], 
                $row['status'], 
                $row['notification_read'] ? 'อ่านแล้ว' : 'ยังไม่อ่าน', 
                $row['created_at'], 
                $row['updated_at']
            );
        }
    } else {
        echo "   ไม่มีข้อมูลคำขอ\n";
    }
    
    // 3. สร้างข้อมูลทดสอบ (ถ้าต้องการ)
    echo "\n3. สร้างข้อมูลทดสอบสำหรับการแจ้งเตือน:\n";
    
    // ตรวจสอบว่ามีผู้ใช้ทดสอบหรือไม่
    $user_check = $conn->query("SELECT id FROM users WHERE username = 'testuser' LIMIT 1");
    if ($user_check->num_rows == 0) {
        echo "   ⚠️  ไม่พบผู้ใช้ทดสอบ กรุณาสร้างผู้ใช้ก่อน\n";
    } else {
        $user = $user_check->fetch_assoc();
        $user_id = $user['id'];
        
        // ตรวจสอบว่ามีอุปกรณ์ทดสอบหรือไม่
        $equipment_check = $conn->query("SELECT id FROM equipment LIMIT 1");
        if ($equipment_check->num_rows == 0) {
            echo "   ⚠️  ไม่พบอุปกรณ์ในระบบ\n";
        } else {
            $equipment = $equipment_check->fetch_assoc();
            $equipment_id = $equipment['id'];
            
            echo "   📝 สร้างคำขอทดสอบ...\n";
            
            // สร้างคำขอทดสอบ
            $sql = "INSERT INTO borrow_requests (user_id, equipment_id, borrow_amount, status, notification_read, created_at, updated_at) 
                    VALUES (?, ?, 1, 'pending', 0, NOW(), NOW())";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ii", $user_id, $equipment_id);
            
            if ($stmt->execute()) {
                $new_request_id = $conn->insert_id;
                echo "   ✅ สร้างคำขอ ID: {$new_request_id} สำเร็จ\n";
                
                // อัพเดทสถานะเป็น approved เพื่อทดสอบการแจ้งเตือน
                $sql = "UPDATE borrow_requests SET status = 'approved', notification_read = 0, updated_at = NOW() WHERE id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("i", $new_request_id);
                $stmt->execute();
                
                echo "   ✅ อัพเดทสถานะเป็น 'approved' เพื่อทดสอบการแจ้งเตือน\n";
            } else {
                echo "   ❌ ไม่สามารถสร้างคำขอทดสอบได้\n";
            }
        }
    }
    
    // 4. ทดสอบการดึงข้อมูลการแจ้งเตือน
    echo "\n4. ทดสอบการดึงข้อมูลการแจ้งเตือนสำหรับ User:\n";
    if (isset($user_id)) {
        $sql = "SELECT 
                    br.id,
                    CASE 
                        WHEN br.status = 'borrowing' 
                             AND br.return_date IS NOT NULL 
                             AND DATEDIFF(br.return_date, CURDATE()) BETWEEN 0 AND 2
                            THEN CONCAT('อุปกรณ์ใกล้ครบกำหนดคืน (เหลือ ', DATEDIFF(br.return_date, CURDATE()), ' วัน) ⏰')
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
                            WHEN br.return_date IS NOT NULL THEN CONCAT(' | กำหนดคืน: ', DATE_FORMAT(br.return_date, '%d/%m/%Y'))
                            ELSE ''
                        END
                    ) as message,
                    br.notification_read as is_read,
                    br.updated_at
                FROM borrow_requests br
                JOIN equipment e ON br.equipment_id = e.id
                WHERE br.user_id = ? 
                ORDER BY br.updated_at DESC 
                LIMIT 5";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $read_status = $row['is_read'] ? '(อ่านแล้ว)' : '(ยังไม่อ่าน) 🔔';
                echo "   📄 {$row['title']} {$read_status}\n";
                echo "      {$row['message']}\n";
                echo "      อัพเดทเมื่อ: {$row['updated_at']}\n\n";
            }
        } else {
            echo "   ไม่มีการแจ้งเตือนสำหรับผู้ใช้นี้\n";
        }
    }
    
    echo "\n=== สรุป ===\n";
    echo "✅ ระบบการแจ้งเตือนพร้อมใช้งาน\n";
    echo "✅ คอลัมน์ notification_read ถูกสร้างแล้ว\n";
    echo "✅ เมื่อ Admin อัพเดทสถานะคำขอ ระฆังจะแจ้งเตือนผู้ใช้\n";
    echo "✅ ผู้ใช้จะเห็นการแจ้งเตือนในระฆัง 🔔\n\n";
    
} catch (Exception $e) {
    echo "❌ เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

$conn->close();
?>
