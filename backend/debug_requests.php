<?php
header('Content-Type: application/json');
require_once 'config.php';

try {
    // ดึงคำขอทั้งหมดพร้อม user info
    $sql = "
        SELECT 
            br.id,
            br.user_id,
            br.equipment_id,
            br.borrow_amount,
            br.borrow_date,
            br.return_date,
            br.status,
            br.created_at,
            e.name as equipment_name,
            u.username
        FROM borrow_requests br
        LEFT JOIN equipment e ON br.equipment_id = e.id
        LEFT JOIN users u ON br.user_id = u.id
        ORDER BY br.created_at DESC
        LIMIT 20
    ";
    
    $result = $conn->query($sql);
    $requests = [];
    
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $requests[] = $row;
        }
    }
    
    // ดึงจำนวน users
    $user_count = $conn->query("SELECT COUNT(*) as count FROM users")->fetch_assoc();
    
    echo json_encode([
        'success' => true,
        'total_requests' => count($requests),
        'total_users' => $user_count['count'],
        'requests' => $requests
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>