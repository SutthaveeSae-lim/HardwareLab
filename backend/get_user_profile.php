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

function columnExists(mysqli $conn, string $table, string $column): bool {
    // MariaDB may not support placeholders in SHOW COLUMNS ... LIKE ?.
    // Use information_schema instead.
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
        return false;
    }
    $stmt = $conn->prepare(
        "SELECT 1
         FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = ?
           AND column_name = ?
         LIMIT 1"
    );
    if (!$stmt) return false;
    $stmt->bind_param('ss', $table, $column);
    $stmt->execute();
    $res = $stmt->get_result();
    $ok = $res && $res->num_rows > 0;
    $stmt->close();
    return $ok;
}

try {
    // รับข้อมูลจาก request
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input || !isset($input['user_id'])) {
        echo json_encode([
            'success' => false,
            'message' => 'ไม่พบ user_id'
        ]);
        exit;
    }
    
    $user_id = $input['user_id'];
    
    // ตรวจสอบการเชื่อมต่อฐานข้อมูล
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    
    // ดึงข้อมูลผู้ใช้จากฐานข้อมูล
    $selectCols = 'id, username, email, first_name, last_name, phone, address, credit';
    $hasSsoId = columnExists($conn, 'users', 'sso_id');
    $hasSsoProvider = columnExists($conn, 'users', 'sso_provider');
    if ($hasSsoId) $selectCols .= ', sso_id';
    if ($hasSsoProvider) $selectCols .= ', sso_provider';

    $stmt = $conn->prepare("SELECT {$selectCols} FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode([
            'success' => false,
            'message' => 'ไม่พบข้อมูลผู้ใช้'
        ]);
        exit;
    }
    
    $user = $result->fetch_assoc();

    $ssoId = $hasSsoId ? ($user['sso_id'] ?? null) : null;
    $ssoProvider = $hasSsoProvider ? ($user['sso_provider'] ?? null) : null;
    $isSso = (!empty($ssoId) || !empty($ssoProvider));
    
    // ส่งข้อมูลผู้ใช้กลับ (ไม่รวมรหัสผ่าน)
    echo json_encode([
        'success' => true,
        'user' => [
            'id' => $user['id'],
            'username' => $user['username'],
            'email' => $user['email'],
            'first_name' => $user['first_name'],
            'last_name' => $user['last_name'],
            'phone' => $user['phone'],
            'address' => $user['address'],
            'credit' => floatval($user['credit']),
            'formatted_credit' => number_format($user['credit'], 2),
            'is_sso' => $isSso,
            'sso_provider' => $ssoProvider
        ]
    ]);
    
    $stmt->close();
    
} catch (Exception $e) {
    error_log("Error in get_user_profile.php: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'เกิดข้อผิดพลาดในการดึงข้อมูลผู้ใช้: ' . $e->getMessage()
    ]);
}

$conn->close();
?>
