<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Include database configuration
require_once 'config.php';
require_once 'system_settings.php';

// Start session
session_start();

// For development - allow access without strict authentication
// In production, you should implement proper admin authentication
$is_authenticated = true;

if (isset($_SESSION['user_id'])) {
    $is_authenticated = true;
} else {
    // For testing purposes, create a temporary session
    $_SESSION['user_id'] = 1; // Default admin user
    $_SESSION['is_admin'] = true;
}

$action = $_POST['action'] ?? '';

try {
    switch ($action) {
        case 'get_all_users':
            getAllUsers();
            break;

        case 'get_default_credit':
            getDefaultCreditSetting();
            break;

        case 'set_default_credit':
            setDefaultCreditSetting();
            break;
            
        case 'update_credit':
            updateUserCredit();
            break;
            
        case 'get_credit_history':
            getCreditHistory();
            break;
            
        default:
            echo json_encode([
                'success' => false, 
                'message' => 'Invalid action: ' . $action,
                'debug' => [
                    'received_action' => $action,
                    'post_data' => $_POST
                ]
            ]);
            break;
    }
} catch (Exception $e) {
    echo json_encode([
        'success' => false, 
        'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage(),
        'debug' => [
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString()
        ]
    ]);
}

function getAllUsers() {
    global $pdo;
    
    try {
        // Get all users with their credit information from the existing users table
        $stmt = $pdo->prepare("
            SELECT 
                u.id as user_id,
                u.student_id,
                u.first_name,
                u.last_name,
                u.email,
                u.username,
                COALESCE(u.credit, 0) as credits,
                u.role
            FROM users u 
            ORDER BY 
                u.role DESC,
                CASE 
                    WHEN (u.first_name IS NULL OR u.first_name = '') AND (u.last_name IS NULL OR u.last_name = '') THEN 1
                    ELSE 0
                END ASC,
                u.first_name ASC,
                u.last_name ASC,
                u.username ASC,
                u.id ASC
        ");
        
        $stmt->execute();
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => true, 
            'users' => $users,
            'count' => count($users)
        ]);
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'ไม่สามารถโหลดข้อมูลผู้ใช้ได้: ' . $e->getMessage()]);
    }
}

function isAdmin(): bool {
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') return true;
    if (isset($_SESSION['is_admin']) && $_SESSION['is_admin']) return true;
    return false;
}

function getDefaultCreditSetting() {
    global $conn;

    $defaultCredit = getDefaultInitialCredit($conn, 2500.0);

    echo json_encode([
        'success' => true,
        'default_credit' => $defaultCredit
    ]);
}

function setDefaultCreditSetting() {
    global $conn;

    if (!isAdmin()) {
        echo json_encode(['success' => false, 'message' => 'ไม่มีสิทธิ์เข้าถึง']);
        return;
    }

    $amount = normalizeFloat($_POST['amount'] ?? null, 2500.0, 0.0, 1000000.0);
    setSystemSetting($conn, 'default_initial_credit', $amount);

    echo json_encode([
        'success' => true,
        'message' => 'บันทึกเครดิตเริ่มต้นเรียบร้อยแล้ว',
        'default_credit' => $amount
    ]);
}

function updateUserCredit() {
    global $pdo;
    
    $user_id = $_POST['user_id'] ?? '';
    $credit_action = $_POST['credit_action'] ?? '';
    $amount = floatval($_POST['amount'] ?? 0);
    $reason = $_POST['reason'] ?? '';
    $admin_id = $_SESSION['user_id'];
    
    if (!$user_id || !$credit_action || $amount <= 0) {
        echo json_encode(['success' => false, 'message' => 'ข้อมูลไม่ครบถ้วน']);
        return;
    }
    
    if ($amount > 10000) {
        echo json_encode(['success' => false, 'message' => 'จำนวนเครดิตต้องไม่เกิน 10,000']);
        return;
    }
    
    try {
        $pdo->beginTransaction();
        
        // Get current user credits using the correct column names
        $stmt = $pdo->prepare("SELECT credit, first_name, last_name FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            throw new Exception('ไม่พบผู้ใช้');
        }
        
        $current_credits = floatval($user['credit'] ?? 0);
        $new_credits = $current_credits;
        
        if ($credit_action === 'add') {
            $new_credits = $current_credits + $amount;
        } elseif ($credit_action === 'remove') {
            $new_credits = max(0, $current_credits - $amount);
        } else {
            throw new Exception('การกระทำไม่ถูกต้อง');
        }
        
        // Update user credits in the correct table
        $stmt = $pdo->prepare("UPDATE users SET credit = ? WHERE id = ?");
        $stmt->execute([$new_credits, $user_id]);
        
        // Log the credit change in existing credit_transactions table
        $description = ($credit_action === 'add' ? 'เพิ่มเครดิต' : 'ลดเครดิต') . 
                     ' จำนวน ' . $amount . 
                     ($reason ? ' - เหตุผล: ' . $reason : '');
                     
        $transaction_amount = ($credit_action === 'add' ? $amount : -$amount);
        
        $stmt = $pdo->prepare("
            INSERT INTO credit_transactions 
            (user_id, amount, description) 
            VALUES (?, ?, ?)
        ");
        $stmt->execute([
            $user_id, 
            $transaction_amount,
            $description
        ]);
        
        $pdo->commit();
        
        echo json_encode([
            'success' => true, 
            'message' => 'อัพเดทเครดิตเรียบร้อยแล้ว',
            'user_name' => $user['first_name'] . ' ' . $user['last_name'],
            'previous_credits' => $current_credits,
            'new_credits' => $new_credits,
            'action' => $credit_action,
            'amount' => $amount
        ]);
        
    } catch (Exception $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function getCreditHistory() {
    global $pdo;
    
    $user_id = $_POST['user_id'] ?? '';
    
    if (!$user_id) {
        echo json_encode(['success' => false, 'message' => 'ไม่พบ ID ผู้ใช้']);
        return;
    }
    
    try {
        // Get credit history for user from existing credit_transactions table
        $stmt = $pdo->prepare("
            SELECT 
                ct.id as history_id,
                ct.user_id,
                CASE 
                    WHEN ct.amount > 0 THEN 'add'
                    ELSE 'remove'
                END as action,
                ABS(ct.amount) as amount,
                ct.description as reason,
                ct.created_at,
                0 as remaining_credits
            FROM credit_transactions ct
            WHERE ct.user_id = ?
            ORDER BY ct.created_at DESC
            LIMIT 50
        ");
        
        $stmt->execute([$user_id]);
        $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Calculate remaining credits for each transaction (working backwards from current credit)
        if (!empty($history)) {
            // Get current credit
            $stmt = $pdo->prepare("SELECT credit FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $current_credit = floatval($stmt->fetchColumn() ?? 0);
            
            $running_credit = $current_credit;
            for ($i = 0; $i < count($history); $i++) {
                $history[$i]['remaining_credits'] = $running_credit;
                // Reverse the transaction to get previous credit
                if ($history[$i]['action'] === 'add') {
                    $running_credit -= $history[$i]['amount'];
                } else {
                    $running_credit += $history[$i]['amount'];
                }
            }
        }
        
        echo json_encode([
            'success' => true, 
            'history' => $history,
            'count' => count($history)
        ]);
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'ไม่สามารถโหลดประวัติได้: ' . $e->getMessage()]);
    }
}
?>