<?php
require_once 'config.php';

echo "=== ตรวจสอบและลบคำขอ ID 13 ===\n\n";

try {
    // 1. ตรวจสอบข้อมูลคำขอ ID 13
    echo "1. ตรวจสอบข้อมูลคำขอ ID 13:\n";
    $sql = "SELECT br.*, u.username, e.name as equipment_name 
            FROM borrow_requests br 
            LEFT JOIN users u ON br.user_id = u.id 
            LEFT JOIN equipment e ON br.equipment_id = e.id 
            WHERE br.id = 13";
    
    $result = $conn->query($sql);
    
    if ($result->num_rows > 0) {
        $request = $result->fetch_assoc();
        echo "   ✅ พบคำขอ ID 13:\n";
        echo "   - ผู้ใช้: {$request['username']} (ID: {$request['user_id']})\n";
        echo "   - อุปกรณ์: {$request['equipment_name']} (ID: {$request['equipment_id']})\n";
        echo "   - จำนวน: {$request['borrow_amount']}\n";
        echo "   - สถานะ: {$request['status']}\n";
        echo "   - สร้างเมื่อ: {$request['created_at']}\n";
        echo "   - อัพเดทเมื่อ: {$request['updated_at']}\n\n";
        
        // 2. ลบคำขอ
        echo "2. ลบคำขอ ID 13:\n";
        $delete_sql = "DELETE FROM borrow_requests WHERE id = 13";
        
        if ($conn->query($delete_sql)) {
            $affected_rows = $conn->affected_rows;
            if ($affected_rows > 0) {
                echo "   ✅ ลบคำขอ ID 13 สำเร็จ ({$affected_rows} รายการ)\n";
            } else {
                echo "   ⚠️  ไม่มีรายการที่ถูกลบ (อาจถูกลบไปแล้ว)\n";
            }
        } else {
            echo "   ❌ เกิดข้อผิดพลาดในการลบ: " . $conn->error . "\n";
        }
        
    } else {
        echo "   ❌ ไม่พบคำขอ ID 13 ในฐานข้อมูล\n";
        
        // ตรวจสอบคำขอที่มีอยู่ใกล้เคียง
        echo "\n3. คำขอที่มีอยู่ใกล้เคียง:\n";
        $nearby_sql = "SELECT id, user_id, equipment_id, status, created_at 
                       FROM borrow_requests 
                       WHERE id BETWEEN 10 AND 16 
                       ORDER BY id";
        
        $nearby_result = $conn->query($nearby_sql);
        
        if ($nearby_result->num_rows > 0) {
            printf("%-5s %-8s %-12s %-12s %-20s\n", "ID", "User", "Equipment", "Status", "Created");
            echo str_repeat("-", 60) . "\n";
            
            while ($row = $nearby_result->fetch_assoc()) {
                printf("%-5s %-8s %-12s %-12s %-20s\n", 
                    $row['id'], 
                    $row['user_id'], 
                    $row['equipment_id'], 
                    $row['status'], 
                    $row['created_at']
                );
            }
        } else {
            echo "   ไม่มีคำขอในช่วง ID 10-16\n";
        }
    }
    
    // 4. ตรวจสอบข้อมูลหลังลบ
    echo "\n4. สรุปคำขอทั้งหมดหลังการลบ:\n";
    $summary_sql = "SELECT COUNT(*) as total, 
                           COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending,
                           COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved,
                           COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected
                    FROM borrow_requests";
    
    $summary_result = $conn->query($summary_sql);
    $summary = $summary_result->fetch_assoc();
    
    echo "   📊 สถิติคำขอ:\n";
    echo "   - ทั้งหมด: {$summary['total']} คำขอ\n";
    echo "   - รอการตรวจสอบ: {$summary['pending']} คำขอ\n";
    echo "   - อนุมัติแล้ว: {$summary['approved']} คำขอ\n";
    echo "   - ปฏิเสธแล้ว: {$summary['rejected']} คำขอ\n";
    
    echo "\n✅ การลบคำขอ ID 13 เสร็จสิ้น\n";
    
} catch (Exception $e) {
    echo "❌ เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

$conn->close();
?>
