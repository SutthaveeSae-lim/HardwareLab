<?php
session_start();
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

require_once 'config.php';

try {
    // รับข้อมูลจาก request
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input || !isset($input['user_id']) || !isset($input['amount'])) {
        echo json_encode([
            'success' => false,
            'message' => 'ข้อมูลไม่ครบถ้วน'
        ]);
        exit;
    }
    
    $user_id = $input['user_id'];
    $amount = floatval($input['amount']);
    $transaction_type = $input['transaction_type'] ?? 'deduct'; // deduct หรือ add
    $description = $input['description'] ?? '';
    
    // ตรวจสอบการเชื่อมต่อฐานข้อมูล
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    
    // เริ่ม transaction
    $conn->autocommit(FALSE);
    
    // ดึงข้อมูล credit ปัจจุบัน
    $stmt = $conn->prepare("SELECT credit FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        throw new Exception('ไม่พบข้อมูลผู้ใช้');
    }
    
    $user = $result->fetch_assoc();
    $current_credit = floatval($user['credit']);
    $stmt->close();
    
    // คำนวณ credit ใหม่
    if ($transaction_type === 'deduct') {
        if ($current_credit < $amount) {
            throw new Exception('เครดิตไม่เพียงพอ');
        }
        $new_credit = $current_credit - $amount;
    } else {
        $new_credit = $current_credit + $amount;
    }
    
    // อัปเดต credit ของผู้ใช้
    $update_stmt = $conn->prepare("UPDATE users SET credit = ? WHERE id = ?");
    $update_stmt->bind_param("di", $new_credit, $user_id);
    
    if (!$update_stmt->execute()) {
        throw new Exception('ไม่สามารถอัปเดต credit ได้');
    }
    
    $update_stmt->close();
    
    // บันทึกประวัติการทำธุรกรรม (ถ้ามีตาราง credit_transactions)
    // สร้างตารางถ้ายังไม่มี
    $create_table_sql = "CREATE TABLE IF NOT EXISTS credit_transactions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        amount DECIMAL(10,2) NOT NULL,
        transaction_type ENUM('deduct', 'add') NOT NULL,
        description TEXT,
        balance_before DECIMAL(10,2),
        balance_after DECIMAL(10,2),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id)
    )";
    
    $conn->query($create_table_sql);
    
    // บันทึกประวัติ
    $log_stmt = $conn->prepare("INSERT INTO credit_transactions (user_id, amount, transaction_type, description, balance_before, balance_after) VALUES (?, ?, ?, ?, ?, ?)");
    $log_stmt->bind_param("idssdd", $user_id, $amount, $transaction_type, $description, $current_credit, $new_credit);
    $log_stmt->execute();
    $log_stmt->close();
    
    // Commit transaction
    $conn->commit();
    
    echo json_encode([
        'success' => true,
        'message' => 'อัปเดต credit เรียบร้อยแล้ว',
        'old_credit' => $current_credit,
        'new_credit' => $new_credit,
        'formatted_credit' => number_format($new_credit, 2)
    ]);
    
} catch (Exception $e) {
    // Rollback transaction
    $conn->rollback();
    
    error_log("Error in update_user_credit.php: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'เกิดข้อผิดพลาดในการอัปเดต credit: ' . $e->getMessage()
    ]);
}

$conn->autocommit(TRUE);
$conn->close();
?>
