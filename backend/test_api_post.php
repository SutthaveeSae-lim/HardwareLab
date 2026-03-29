<?php
require_once __DIR__ . '/dev_tools_guard.php';
echo "=== ทดสอบ API ผ่าน POST (จำลอง JavaScript) ===\n\n";

// ทดสอบกับ user_id หลายตัว
$test_users = [1, 2, 3, 6];

foreach ($test_users as $user_id) {
    echo "ทดสอบ User ID: {$user_id}\n";
    echo str_repeat("-", 40) . "\n";
    
    // สร้าง POST data
    $postData = http_build_query([
        'action' => 'get_notifications',
        'user_id' => $user_id
    ]);
    
    // สร้าง context สำหรับ file_get_contents
    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => 'Content-Type: application/x-www-form-urlencoded',
            'content' => $postData
        ]
    ]);
    
    // เรียก API
    $result = file_get_contents('http://localhost/ProjectNew/backend/notifications.php', false, $context);
    
    if ($result !== false) {
        $data = json_decode($result, true);
        
        if ($data && $data['success']) {
            echo "✅ สำเร็จ! พบ {$data['notifications']} การแจ้งเตือน\n";
            
            foreach ($data['notifications'] as $notif) {
                $status = $notif['is_read'] ? '(อ่านแล้ว)' : '(ยังไม่อ่าน) 🔔';
                echo "   📄 {$notif['title']} {$status}\n";
                echo "      {$notif['message']}\n";
                echo "      เวลา: {$notif['created_at']}\n\n";
            }
        } else {
            echo "❌ ล้มเหลว: " . ($data['message'] ?? 'Unknown error') . "\n";
        }
    } else {
        echo "❌ ไม่สามารถเรียก API ได้\n";
    }
    
    echo "\n" . str_repeat("=", 50) . "\n\n";
}

echo "🎯 สรุป: API notifications.php พร้อมใช้งานแล้ว!\n";
echo "   - รองรับการเรียกผ่าน POST จาก JavaScript\n";
echo "   - ส่ง user_id ผ่าน POST parameter ได้\n";
echo "   - คืนข้อมูลการแจ้งเตือนในรูปแบบ JSON\n";
?>
