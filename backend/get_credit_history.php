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
    $input = json_decode(file_get_contents('php://input'), true);
    $user_id = $input['user_id'] ?? $_SESSION['user_id'] ?? null;
    
    if (!$user_id) {
        echo json_encode(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบ']);
        exit;
    }
    
    // ดึงประวัติการเปลี่ยนแปลงเครดิต
    $sql = "SELECT ct.*, br.status as request_status, e.name as equipment_name 
            FROM credit_transactions ct 
            LEFT JOIN borrow_requests br ON ct.request_id = br.id 
            LEFT JOIN equipment e ON br.equipment_id = e.id 
            WHERE ct.user_id = ? 
            ORDER BY ct.created_at DESC";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $transactions = [];
    while ($row = $result->fetch_assoc()) {
        $transactions[] = [
            'id' => $row['id'],
            'amount' => floatval($row['amount']),
            'formatted_amount' => number_format($row['amount'], 2),
            'description' => $row['description'],
            'equipment_name' => $row['equipment_name'],
            'request_status' => $row['request_status'],
            'created_at' => $row['created_at'],
            'created_at_formatted' => date('d/m/Y H:i', strtotime($row['created_at']))
        ];
    }
    
    // ดึงเครดิตปัจจุบัน
    $credit_sql = "SELECT credit FROM users WHERE id = ?";
    $credit_stmt = $conn->prepare($credit_sql);
    $credit_stmt->bind_param('i', $user_id);
    $credit_stmt->execute();
    $credit_result = $credit_stmt->get_result();
    $current_credit = 0;
    
    if ($credit_result->num_rows > 0) {
        $credit_data = $credit_result->fetch_assoc();
        $current_credit = floatval($credit_data['credit']);
    }
    
    echo json_encode([
        'success' => true,
        'current_credit' => $current_credit,
        'formatted_credit' => number_format($current_credit, 2),
        'transactions' => $transactions,
        'total_transactions' => count($transactions)
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()
    ]);
}

$conn->close();
?>
