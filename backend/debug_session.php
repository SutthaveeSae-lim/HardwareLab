<?php
session_start();
header('Content-Type: application/json');
require_once 'config.php';

try {
    // ดึงข้อมูล session ปัจจุบัน
    $session_info = [
        'session_id' => session_id(),
        'session_data' => $_SESSION ?? 'No session data',
        'post_data' => $_POST ?? 'No POST data',
        'get_data' => $_GET ?? 'No GET data'
    ];
    
    // ดึงข้อมูล users ทั้งหมด
    $users_sql = "SELECT id, username, email FROM users ORDER BY id";
    $users_result = $conn->query($users_sql);
    $users = [];
    
    if ($users_result && $users_result->num_rows > 0) {
        while ($row = $users_result->fetch_assoc()) {
            $users[] = $row;
        }
    }
    
    // ดึงคำขอแยกตาม user
    $requests_by_user = [];
    foreach ($users as $user) {
        $sql = "
            SELECT 
                br.id,
                br.equipment_id,
                br.status,
                br.created_at,
                e.name as equipment_name
            FROM borrow_requests br
            LEFT JOIN equipment e ON br.equipment_id = e.id
            WHERE br.user_id = ?
            ORDER BY br.created_at DESC
        ";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('i', $user['id']);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $user_requests = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $user_requests[] = $row;
            }
        }
        
        $requests_by_user[] = [
            'user' => $user,
            'request_count' => count($user_requests),
            'requests' => $user_requests
        ];
    }
    
    echo json_encode([
        'success' => true,
        'session_info' => $session_info,
        'users' => $users,
        'requests_by_user' => $requests_by_user
    ], JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>