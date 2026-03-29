<?php
session_start();

// จำลองการ login ของ user
$_SESSION['user_id'] = 3;  // ใช้ user_id ที่มีข้อมูลจริง
$_SESSION['role'] = 'user';

echo "=== ทดสอบการเรียก notifications.php ===\n";
echo "User ID: {$_SESSION['user_id']}\n";
echo "Role: {$_SESSION['role']}\n\n";

// ทดสอบการเรียก API
$_POST['action'] = 'get_notifications';

// รวมไฟล์และแสดงผล
ob_start();
include 'notifications.php';
$output = ob_get_clean();

echo "ผลลัพธ์จาก notifications.php:\n";
echo $output . "\n";

// แปลง JSON เพื่อดูง่ายขึ้น
$decoded = json_decode($output, true);
if ($decoded) {
    echo "\n=== การแจ้งเตือนที่ได้รับ ===\n";
    if ($decoded['success'] && isset($decoded['notifications'])) {
        foreach ($decoded['notifications'] as $i => $notif) {
            echo ($i + 1) . ". {$notif['title']}\n";
            echo "   {$notif['message']}\n";
            echo "   สถานะ: " . ($notif['is_read'] ? 'อ่านแล้ว' : 'ยังไม่อ่าน') . "\n";
            echo "   เวลา: {$notif['created_at']}\n\n";
        }
    } else {
        echo "ไม่มีการแจ้งเตือน\n";
    }
}
?>
