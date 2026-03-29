<?php
session_start();
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

require_once 'config.php';

function ensureBorrowRequestsReturnAtColumn(mysqli $conn): void {
    $check = $conn->query("SHOW COLUMNS FROM borrow_requests LIKE 'return_at'");
    if ($check && $check->num_rows == 0) {
        $conn->query("ALTER TABLE borrow_requests ADD COLUMN return_at DATETIME NULL AFTER return_date");
    }
}

function ensureCartReturnAtColumn(mysqli $conn): void {
    $check = $conn->query("SHOW COLUMNS FROM cart LIKE 'return_at'");
    if ($check && $check->num_rows == 0) {
        $conn->query("ALTER TABLE cart ADD COLUMN return_at DATETIME NULL AFTER return_date");
    }
}

function ensureEquipmentAssetKindColumn(mysqli $conn): void {
    $check = $conn->query("SHOW COLUMNS FROM equipment LIKE 'asset_kind'");
    if ($check && $check->num_rows == 0) {
        $conn->query("ALTER TABLE equipment ADD COLUMN asset_kind VARCHAR(20) NOT NULL DEFAULT 'วัสดุ' AFTER type");
    }
}

function ensureEquipmentFixedReturnAtColumn(mysqli $conn): void {
    $check = $conn->query("SHOW COLUMNS FROM equipment LIKE 'fixed_return_at'");
    if ($check && $check->num_rows == 0) {
        $conn->query("ALTER TABLE equipment ADD COLUMN fixed_return_at DATETIME NULL AFTER asset_kind");
    }
}

// ตรวจสอบการล็อกอิน
$user_id = $_SESSION['user_id'] ?? null;

// ถ้าไม่มี session ให้ลองดึงจาก input
if (!$user_id) {
    $input = json_decode(file_get_contents('php://input'), true);
    $user_id = $input['user_id'] ?? null;
}

$user_id = intval($user_id);

if (!$user_id || $user_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบ']);
    exit;
}

try {
    $input = json_decode(file_get_contents('php://input'), true);
    $action = $input['action'] ?? '';

    ensureBorrowRequestsReturnAtColumn($conn);
    ensureCartReturnAtColumn($conn);
    ensureEquipmentAssetKindColumn($conn);
    ensureEquipmentFixedReturnAtColumn($conn);

    if ($action === 'submit_request') {
        // สร้างคำขอยืมใหม่
        
        // เพิ่มคอลัมน์ borrow_amount ถ้ายังไม่มี
        $check_column = $conn->query("SHOW COLUMNS FROM borrow_requests LIKE 'borrow_amount'");
        if ($check_column->num_rows == 0) {
            $conn->query("ALTER TABLE borrow_requests ADD COLUMN borrow_amount INT DEFAULT 1 AFTER equipment_id");
        }
        
        // ดึงข้อมูลจากตะกร้าพร้อมราคา + วันคืน
        $cart_sql = "SELECT c.equipment_id, c.borrow_amount, c.return_date, c.return_at,
                    e.name as equipment_name, e.price, e.asset_kind, e.fixed_return_at
                 FROM cart c 
                 JOIN equipment e ON c.equipment_id = e.id 
                 WHERE c.user_id = ?";
        $cart_stmt = $conn->prepare($cart_sql);
        $cart_stmt->bind_param('i', $user_id);
        $cart_stmt->execute();
        $cart_result = $cart_stmt->get_result();
        
        $cart_items = [];
        $total_cost = 0;
        while ($row = $cart_result->fetch_assoc()) {
            $cart_items[] = $row;
            $total_cost += floatval($row['price']) * intval($row['borrow_amount']);
        }
        
        // Debug information
        error_log("User ID: " . $user_id);
        error_log("Cart items found: " . count($cart_items));
        error_log("Total cost: " . $total_cost);
        
        if (empty($cart_items)) {
            echo json_encode(['success' => false, 'message' => 'ไม่มีอุปกรณ์ในตะกร้า', 'debug' => 'Empty cart for user ' . $user_id]);
            exit;
        }
        
        // ตรวจสอบเครดิตของผู้ใช้
        $credit_sql = "SELECT credit FROM users WHERE id = ?";
        $credit_stmt = $conn->prepare($credit_sql);
        $credit_stmt->bind_param('i', $user_id);
        $credit_stmt->execute();
        $credit_result = $credit_stmt->get_result();
        
        if ($credit_result->num_rows === 0) {
            echo json_encode(['success' => false, 'message' => 'ไม่พบข้อมูลผู้ใช้']);
            exit;
        }
        
        $user_data = $credit_result->fetch_assoc();
        $current_credit = floatval($user_data['credit']);
        
        if ($current_credit < $total_cost) {
            echo json_encode([
                'success' => false, 
                'message' => 'เครดิตไม่เพียงพอสำหรับการยืมอุปกรณ์นี้',
                'required_credit' => $total_cost,
                'current_credit' => $current_credit,
                'shortage' => $total_cost - $current_credit
            ]);
            exit;
        }
        
        // เริ่ม transaction
        $conn->begin_transaction();
        
        try {
            // หักเครดิตทันทีเมื่อส่งคำขอ
            $new_credit = $current_credit - $total_cost;
            $update_credit_sql = "UPDATE users SET credit = ? WHERE id = ?";
            $update_credit_stmt = $conn->prepare($update_credit_sql);
            $update_credit_stmt->bind_param('di', $new_credit, $user_id);
            $update_credit_stmt->execute();
            
            // สร้างคำขอยืมสำหรับแต่ละรายการในตะกร้า และจองจำนวนอุปกรณ์ทันที (ลด stock ตั้งแต่ส่งคำขอ)
            $insert_sql = "INSERT INTO borrow_requests (user_id, equipment_id, borrow_amount, return_date, return_at, status, created_at) 
                          VALUES (?, ?, ?, ?, ?, 'pending', NOW())";
            $insert_stmt = $conn->prepare($insert_sql);
            
            $last_request_id = null;
            foreach ($cart_items as $item) {
                $equipment_id = intval($item['equipment_id']);
                $borrow_amount = intval($item['borrow_amount']);

                $assetKind = strval($item['asset_kind'] ?? '');
                $fixedReturnAt = $item['fixed_return_at'] ?? null;
                $cartReturnDate = strval($item['return_date'] ?? '');
                $cartReturnAt = $item['return_at'] ?? null;

                $returnDateToSave = null;
                $returnAtToSave = null;

                if ($assetKind === 'ชุดอุปกรณ์แลป') {
                    if (empty($fixedReturnAt)) {
                        throw new Exception('อุปกรณ์ “ชุดอุปกรณ์แลป” ยังไม่ได้ตั้งวัน-เวลาคืน');
                    }
                    $ts = strtotime($fixedReturnAt);
                    if ($ts === false || $ts <= time()) {
                        throw new Exception('วัน-เวลาคืนของ “ชุดอุปกรณ์แลป” ไม่ถูกต้องหรือหมดเวลาแล้ว');
                    }
                    $returnDateToSave = date('Y-m-d', $ts);
                    $returnAtToSave = date('Y-m-d H:i:s', $ts);
                } else {
                    // Return date is optional for non-lab items (admin may set later).
                    // If provided, validate it is in the future.
                    if (!empty($cartReturnDate)) {
                        if (strtotime($cartReturnDate) <= strtotime('today')) {
                            throw new Exception('วันที่คืนต้องเป็นวันที่ในอนาคต');
                        }
                        $returnDateToSave = $cartReturnDate;
                    }
                    if (!empty($cartReturnAt)) {
                        $ts = strtotime($cartReturnAt);
                        if ($ts !== false) {
                            $returnAtToSave = date('Y-m-d H:i:s', $ts);
                        }
                    }
                }

                // ตรวจสอบว่าอุปกรณ์มีจำนวนเพียงพอ และจองจำนวนอุปกรณ์ทันที
                $check_equipment_sql = "SELECT remaining_amount FROM equipment WHERE id = ? FOR UPDATE";
                $check_equipment_stmt = $conn->prepare($check_equipment_sql);
                $check_equipment_stmt->bind_param('i', $equipment_id);
                $check_equipment_stmt->execute();
                $equipment_result = $check_equipment_stmt->get_result();

                if ($equipment_result->num_rows === 0) {
                    throw new Exception('ไม่พบอุปกรณ์ที่ต้องการยืม');
                }

                $equipment_data = $equipment_result->fetch_assoc();
                if ($equipment_data['remaining_amount'] < $borrow_amount) {
                    throw new Exception('อุปกรณ์ไม่เพียงพอสำหรับจำนวนที่ต้องการยืม');
                }

                $update_equipment_sql = "UPDATE equipment SET borrowed_amount = borrowed_amount + ?, remaining_amount = remaining_amount - ? WHERE id = ?";
                $update_equipment_stmt = $conn->prepare($update_equipment_sql);
                $update_equipment_stmt->bind_param('iii', $borrow_amount, $borrow_amount, $equipment_id);
                $update_equipment_stmt->execute();

                // บันทึกคำขอสำหรับอุปกรณ์นี้
                $insert_stmt->bind_param('iiiss', $user_id, $equipment_id, $borrow_amount, $returnDateToSave, $returnAtToSave);
                $insert_stmt->execute();
                $last_request_id = $conn->insert_id;
            }
            
            // บันทึกประวัติการหักเครดิต (ใช้ request_id ของรายการสุดท้าย)
            $credit_description = "หักเครดิตสำหรับส่งคำขอยืมอุปกรณ์ " . count($cart_items) . " รายการ";
            $insert_transaction_sql = "INSERT INTO credit_transactions (user_id, request_id, amount, description, created_at) VALUES (?, ?, ?, ?, NOW())";
            $insert_transaction_stmt = $conn->prepare($insert_transaction_sql);
            $credit_change = -$total_cost;
            $insert_transaction_stmt->bind_param('iids', $user_id, $last_request_id, $credit_change, $credit_description);
            $insert_transaction_stmt->execute();
            
            // ลบรายการในตะกร้าหลังจากส่งคำขอแล้ว
            $clear_cart_sql = "DELETE FROM cart WHERE user_id = ?";
            $clear_cart_stmt = $conn->prepare($clear_cart_sql);
            $clear_cart_stmt->bind_param('i', $user_id);
            $clear_cart_stmt->execute();
            
            $conn->commit();
            echo json_encode([
                'success' => true, 
                'message' => 'ส่งคำขอยืมสำเร็จ และหักเครดิตแล้ว',
                'total_cost' => $total_cost,
                'items_count' => count($cart_items),
                'new_credit' => $new_credit,
                'credit_deducted' => true
            ]);
            
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการส่งคำขอ: ' . $e->getMessage()]);
        }
        
    } elseif ($action === 'update_request') {
        // แก้ไขคำขอยืมที่มีอยู่
        
        $request_id = intval($input['request_id'] ?? 0);
        
        if ($request_id <= 0) {
            echo json_encode(['success' => false, 'message' => 'ไม่พบ ID คำขอ']);
            exit;
        }
        
        // เพิ่มคอลัมน์ borrow_amount ถ้ายังไม่มี
        $check_column = $conn->query("SHOW COLUMNS FROM borrow_requests LIKE 'borrow_amount'");
        if ($check_column->num_rows == 0) {
            $conn->query("ALTER TABLE borrow_requests ADD COLUMN borrow_amount INT DEFAULT 1 AFTER equipment_id");
        }
        
        // ตรวจสอบว่าคำขอนี้เป็นของผู้ใช้และมีสถานะ pending
        $check_sql = "SELECT id, user_id, status FROM borrow_requests WHERE id = ? AND user_id = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param('ii', $request_id, $user_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows === 0) {
            echo json_encode(['success' => false, 'message' => 'ไม่พบคำขอยืมนี้']);
            exit;
        }
        
        $request_data = $check_result->fetch_assoc();
        if ($request_data['status'] !== 'pending') {
            echo json_encode(['success' => false, 'message' => 'ไม่สามารถแก้ไขคำขอที่ไม่ได้อยู่ในสถานะรอการอนุมัติ']);
            exit;
        }
        
        // ดึงข้อมูลจากตะกร้า + วันคืน
        $cart_sql = "SELECT c.equipment_id, c.borrow_amount, c.return_date, c.return_at,
                    e.name as equipment_name, e.asset_kind, e.fixed_return_at
                 FROM cart c 
                 JOIN equipment e ON c.equipment_id = e.id 
                 WHERE c.user_id = ?";
        $cart_stmt = $conn->prepare($cart_sql);
        $cart_stmt->bind_param('i', $user_id);
        $cart_stmt->execute();
        $cart_result = $cart_stmt->get_result();
        
        $cart_items = [];
        while ($row = $cart_result->fetch_assoc()) {
            $cart_items[] = $row;
        }
        
        if (empty($cart_items)) {
            echo json_encode(['success' => false, 'message' => 'ไม่มีอุปกรณ์ในตะกร้า']);
            exit;
        }
        
        // เริ่ม transaction
        $conn->begin_transaction();
        
        try {
            // ลบคำขอเดิมที่เกี่ยวข้องกับ request group นี้
            $delete_sql = "DELETE FROM borrow_requests WHERE user_id = ? AND created_at = (
                            SELECT created_at FROM (
                                SELECT created_at FROM borrow_requests WHERE id = ?
                            ) as temp_table
                           )";
            $delete_stmt = $conn->prepare($delete_sql);
            $delete_stmt->bind_param('ii', $user_id, $request_id);
            $delete_stmt->execute();
            
            // สร้างคำขอยืมใหม่จากข้อมูลในตะกร้า
            $insert_sql = "INSERT INTO borrow_requests (user_id, equipment_id, borrow_amount, return_date, return_at, status, created_at) 
                          VALUES (?, ?, ?, ?, ?, 'pending', NOW())";
            $insert_stmt = $conn->prepare($insert_sql);
            
            foreach ($cart_items as $item) {
                $equipment_id = intval($item['equipment_id']);
                $borrow_amount = intval($item['borrow_amount']);

                $assetKind = strval($item['asset_kind'] ?? '');
                $fixedReturnAt = $item['fixed_return_at'] ?? null;
                $cartReturnDate = strval($item['return_date'] ?? '');
                $cartReturnAt = $item['return_at'] ?? null;

                $returnDateToSave = null;
                $returnAtToSave = null;

                if ($assetKind === 'ชุดอุปกรณ์แลป') {
                    if (empty($fixedReturnAt)) {
                        throw new Exception('อุปกรณ์ “ชุดอุปกรณ์แลป” ยังไม่ได้ตั้งวัน-เวลาคืน');
                    }
                    $ts = strtotime($fixedReturnAt);
                    if ($ts === false || $ts <= time()) {
                        throw new Exception('วัน-เวลาคืนของ “ชุดอุปกรณ์แลป” ไม่ถูกต้องหรือหมดเวลาแล้ว');
                    }
                    $returnDateToSave = date('Y-m-d', $ts);
                    $returnAtToSave = date('Y-m-d H:i:s', $ts);
                } else {
                    // Return date is optional for non-lab items (admin may set later).
                    // If provided, validate it is in the future.
                    if (!empty($cartReturnDate)) {
                        if (strtotime($cartReturnDate) <= strtotime('today')) {
                            throw new Exception('วันที่คืนต้องเป็นวันที่ในอนาคต');
                        }
                        $returnDateToSave = $cartReturnDate;
                    }
                    if (!empty($cartReturnAt)) {
                        $ts = strtotime($cartReturnAt);
                        if ($ts !== false) {
                            $returnAtToSave = date('Y-m-d H:i:s', $ts);
                        }
                    }
                }

                $insert_stmt->bind_param('iiiss', $user_id, $equipment_id, $borrow_amount, $returnDateToSave, $returnAtToSave);
                $insert_stmt->execute();
            }
            
            // ลบรายการในตะกร้าหลังจากแก้ไขแล้ว
            $clear_cart_sql = "DELETE FROM cart WHERE user_id = ?";
            $clear_cart_stmt = $conn->prepare($clear_cart_sql);
            $clear_cart_stmt->bind_param('i', $user_id);
            $clear_cart_stmt->execute();
            
            $conn->commit();
            echo json_encode(['success' => true, 'message' => 'แก้ไขคำขอยืมสำเร็จ']);
            
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการแก้ไขคำขอ: ' . $e->getMessage()]);
        }
        
    } else {
        echo json_encode(['success' => false, 'message' => 'ไม่รองรับการดำเนินการนี้']);
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()]);
}

$conn->close();
?>
