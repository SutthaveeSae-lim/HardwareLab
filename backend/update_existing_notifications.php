<?php
require_once 'config.php';

echo "=== อัพเดทระบบการแจ้งเตือนสำหรับข้อมูลที่มีอยู่ ===\n\n";

try {
    // อัพเดทคำขอที่ได้รับการอนุมัติหรือปฏิเสธแล้วให้แสดงการแจ้งเตือน
    $sql = "UPDATE borrow_requests 
            SET notification_read = 0 
            WHERE status IN ('approved', 'rejected', 'returned', 'cancelled') 
            AND updated_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
    
    $result = $conn->query($sql);
    $affected_rows = $conn->affected_rows;
    
    echo "✅ อัพเดทการแจ้งเตือนสำหรับ {$affected_rows} คำขอ\n";
    echo "   - คำขอที่อัพเดทใน 7 วันที่ผ่านมาจะแสดงการแจ้งเตือน\n\n";
    
    // แสดงสรุปการแจ้งเตือนตาม user
    echo "สรุปการแจ้งเตือนตาม User:\n";
    echo str_repeat("-", 50) . "\n";
    
    $summary_sql = "SELECT 
                        u.id as user_id,
                        u.username,
                        u.first_name,
                        u.last_name,
                        COUNT(br.id) as total_notifications,
                        SUM(CASE WHEN br.notification_read = 0 THEN 1 ELSE 0 END) as unread_count
                    FROM users u
                    LEFT JOIN borrow_requests br ON u.id = br.user_id 
                        AND br.status IN ('approved', 'rejected', 'returned', 'cancelled')
                        AND br.updated_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                    GROUP BY u.id, u.username, u.first_name, u.last_name
                    HAVING total_notifications > 0
                    ORDER BY unread_count DESC";
    
    $result = $conn->query($summary_sql);
    
    printf("%-10s %-15s %-20s %-8s %-8s\n", "User ID", "Username", "ชื่อ-นามสกุล", "ทั้งหมด", "ยังไม่อ่าน");
    echo str_repeat("-", 70) . "\n";
    
    while ($row = $result->fetch_assoc()) {
        $full_name = trim($row['first_name'] . ' ' . $row['last_name']);
        if (empty($full_name)) $full_name = '-';
        
        printf("%-10s %-15s %-20s %-8s %-8s\n", 
            $row['user_id'],
            $row['username'],
            $full_name,
            $row['total_notifications'],
            $row['unread_count']
        );
    }
    
    echo "\n" . str_repeat("=", 70) . "\n";
    echo "📋 การใช้งาน:\n";
    echo "1. เมื่อ Admin อัพเดทสถานะคำขอ -> notification_read จะถูกตั้งเป็น 0\n";
    echo "2. ผู้ใช้จะเห็นระฆังแจ้งเตือนมีสีแดง 🔔\n";
    echo "3. เมื่อผู้ใช้คลิกอ่านแล้ว -> notification_read จะถูกตั้งเป็น 1\n";
    echo "4. ระฆังจะหายไปเมื่ออ่านครบแล้ว\n\n";
    
} catch (Exception $e) {
    echo "❌ เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

$conn->close();
?>
