<?php
/**
 * Database Schema Update Script for PSU SSO Integration
 * รันไฟล์นี้เพื่ออัพเดต database schema สำหรับ PSU SSO
 */

session_start();
require_once 'config.php';

header('Content-Type: application/json');

// ตรวจสอบว่าเป็น admin หรือไม่ (optional security check)
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        // แสดงหน้า UI สำหรับรัน update
        ?>
        <!DOCTYPE html>
        <html lang="th">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Database Update for PSU SSO</title>
            <style>
                body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 40px; }
                .container { max-width: 800px; margin: 0 auto; }
                .warning { background: #fff3cd; border: 1px solid #ffeaa7; padding: 15px; border-radius: 5px; margin: 20px 0; }
                .success { background: #d4edda; border: 1px solid #c3e6cb; padding: 15px; border-radius: 5px; margin: 20px 0; }
                .error { background: #f8d7da; border: 1px solid #f5c6cb; padding: 15px; border-radius: 5px; margin: 20px 0; }
                .btn { background: #007bff; color: white; padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; }
                .btn:hover { background: #0056b3; }
                .code { background: #f8f9fa; padding: 15px; border-radius: 5px; font-family: monospace; white-space: pre-wrap; }
            </style>
        </head>
        <body>
            <div class="container">
                <h1>Database Update for PSU SSO Integration</h1>
                
                <div class="warning">
                    <strong>คำเตือน:</strong> การรันคำสั่งนี้จะแก้ไขโครงสร้างฐานข้อมูล กรุณาสำรองข้อมูลก่อนดำเนินการ
                </div>
                
                <h2>การเปลี่ยนแปลงที่จะเกิดขึ้น:</h2>
                <ul>
                    <li>เพิ่มคอลัมน์ใหม่ในตาราง users สำหรับ SSO integration</li>
                    <li>สร้างตาราง sso_tokens สำหรับเก็บ OAuth tokens</li>
                    <li>สร้างตาราง sso_login_logs สำหรับ audit trail</li>
                    <li>เพิ่ม indexes เพื่อปรับปรุงประสิทธิภาพ</li>
                    <li>สร้าง views สำหรับ reporting</li>
                </ul>
                
                <button class="btn" onclick="runUpdate()">รัน Database Update</button>
                
                <div id="result"></div>
                
                <script>
                function runUpdate() {
                    const resultDiv = document.getElementById('result');
                    resultDiv.innerHTML = '<p>กำลังอัพเดตฐานข้อมูล...</p>';
                    
                    fetch('<?php echo $_SERVER['PHP_SELF']; ?>', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: 'action=update_schema'
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            resultDiv.innerHTML = '<div class="success"><strong>สำเร็จ!</strong> ' + data.message + '</div>';
                            if (data.details) {
                                resultDiv.innerHTML += '<div class="code">' + data.details.join('\n') + '</div>';
                            }
                        } else {
                            resultDiv.innerHTML = '<div class="error"><strong>เกิดข้อผิดพลาด:</strong> ' + data.message + '</div>';
                        }
                    })
                    .catch(error => {
                        resultDiv.innerHTML = '<div class="error"><strong>เกิดข้อผิดพลาด:</strong> ' + error.message + '</div>';
                    });
                }
                </script>
            </div>
        </body>
        </html>
        <?php
        exit();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['action'] === 'update_schema') {
    try {
        $updates = [];
        
        // อ่าน SQL file
        $sqlFile = __DIR__ . '/sql/update_users_for_sso.sql';
        if (!file_exists($sqlFile)) {
            throw new Exception('ไม่พบไฟล์ SQL: ' . $sqlFile);
        }
        
        $sql = file_get_contents($sqlFile);
        if ($sql === false) {
            throw new Exception('ไม่สามารถอ่านไฟล์ SQL ได้');
        }
        
        // แยกคำสั่ง SQL
        $statements = array_filter(
            array_map('trim', explode(';', $sql)),
            function($stmt) {
                return !empty($stmt) && !preg_match('/^--/', $stmt);
            }
        );
        
        // รันคำสั่ง SQL ทีละคำสั่ง
        $conn->autocommit(false); // เริ่ม transaction
        
        foreach ($statements as $statement) {
            if (trim($statement)) {
                $result = $conn->query($statement);
                if ($result === false) {
                    throw new Exception('SQL Error: ' . $conn->error . ' in statement: ' . substr($statement, 0, 100) . '...');
                }
                $updates[] = 'ดำเนินการสำเร็จ: ' . substr($statement, 0, 50) . '...';
            }
        }
        
        $conn->commit(); // commit transaction
        $conn->autocommit(true);
        
        // ตรวจสอบผลลัพธ์
        $result = $conn->query("SHOW COLUMNS FROM users LIKE 'sso_id'");
        if ($result->num_rows === 0) {
            throw new Exception('การอัพเดตไม่สำเร็จ: ไม่พบคอลัมน์ sso_id');
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'อัพเดตฐานข้อมูลสำเร็จ',
            'details' => $updates
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        $conn->autocommit(true);
        
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request method'
    ]);
}
?>