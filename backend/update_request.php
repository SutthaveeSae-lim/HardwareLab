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

try {
    ensureBorrowRequestsReturnAtColumn($conn);
    ensureEquipmentAssetKindColumn($conn);
    ensureEquipmentFixedReturnAtColumn($conn);

    // รับข้อมูล JSON
    $input = json_decode(file_get_contents('php://input'), true);
    
    $request_id = intval($input['request_id'] ?? 0);
    $return_date = $input['return_date'] ?? '';
    $equipment_items = $input['equipment_items'] ?? [];
    
    if ($request_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'ID คำขอไม่ถูกต้อง']);
        exit;
    }
    
    // return_date might be overridden by fixed schedules (lab kits)
    $return_at = null;
    
    if (empty($equipment_items)) {
        echo json_encode(['success' => false, 'message' => 'ไม่พบข้อมูลอุปกรณ์']);
        exit;
    }
    
    // Determine if any selected equipment forces a fixed return schedule
    $fixedCandidates = [];
    $eqStmt = $conn->prepare('SELECT asset_kind, fixed_return_at FROM equipment WHERE id = ? LIMIT 1');
    foreach ($equipment_items as $it) {
        $eid = intval($it['equipment_id'] ?? 0);
        if ($eid <= 0) continue;
        if ($eqStmt) {
            $eqStmt->bind_param('i', $eid);
            $eqStmt->execute();
            $eqRes = $eqStmt->get_result();
            $eqRow = $eqRes ? $eqRes->fetch_assoc() : null;
            $kind = strval($eqRow['asset_kind'] ?? '');
            $fixed = $eqRow['fixed_return_at'] ?? null;
            if ($kind === 'ชุดอุปกรณ์แลป') {
                if (empty($fixed)) {
                    echo json_encode(['success' => false, 'message' => 'พบอุปกรณ์ “ชุดอุปกรณ์แลป” ที่ยังไม่ได้ตั้งวัน-เวลาคืน กรุณาติดต่อแอดมิน']);
                    exit;
                }
                $fixedCandidates[] = strval($fixed);
            }
        }
    }
    if ($eqStmt) $eqStmt->close();

    $fixedCandidates = array_values(array_unique(array_filter($fixedCandidates)));
    if (count($fixedCandidates) > 1) {
        echo json_encode(['success' => false, 'message' => 'คำขอนี้มี “ชุดอุปกรณ์แลป” หลายรายการที่กำหนดวัน-เวลาคืนไม่ตรงกัน กรุณาแยกคำขอ']);
        exit;
    }

    if (count($fixedCandidates) === 1) {
        $ts = strtotime($fixedCandidates[0]);
        if ($ts === false || $ts <= time()) {
            echo json_encode(['success' => false, 'message' => 'วัน-เวลาคืนของ “ชุดอุปกรณ์แลป” ไม่ถูกต้องหรือหมดเวลาแล้ว']);
            exit;
        }
        $return_at = date('Y-m-d H:i:s', $ts);
        $return_date = date('Y-m-d', $ts);
    } else {
        // Non-lab items: return date is optional while request is still pending.
        if (empty($return_date)) {
            $return_date = null;
            $return_at = null;
        } else {
            // ตรวจสอบว่าวันที่คืนเป็นอนาคต
            if (strtotime($return_date) <= strtotime('today')) {
                echo json_encode(['success' => false, 'message' => 'วันที่คืนต้องเป็นวันที่ในอนาคต']);
                exit;
            }
        }
    }
    
    // ตรวจสอบสิทธิ์ - ดูว่าคำขอนี้เป็นของผู้ใช้คนนี้หรือไม่
    $user_id = $_SESSION['user_id'] ?? null;
    if (!$user_id) {
        echo json_encode(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบ']);
        exit;
    }
    
    // ตรวจสอบว่าคำขอนี้เป็นของผู้ใช้และอยู่ในสถานะ pending
    $check_sql = "SELECT id, status FROM borrow_requests WHERE id = ? AND user_id = ? LIMIT 1";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param('ii', $request_id, $user_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'ไม่พบคำขอหรือคุณไม่มีสิทธิ์แก้ไข']);
        exit;
    }
    
    $request_data = $check_result->fetch_assoc();
    if ($request_data['status'] !== 'pending') {
        echo json_encode(['success' => false, 'message' => 'สามารถแก้ไขได้เฉพาะคำขอที่รอการอนุมัติเท่านั้น']);
        exit;
    }
    
    // เริ่ม transaction
    $conn->begin_transaction();
    
    try {
        // ดึงเครดิตปัจจุบันของผู้ใช้ (lock row)
        $credit_sql = "SELECT credit FROM users WHERE id = ? FOR UPDATE";
        $credit_stmt = $conn->prepare($credit_sql);
        $credit_stmt->bind_param('i', $user_id);
        $credit_stmt->execute();
        $credit_result = $credit_stmt->get_result();

        if ($credit_result->num_rows === 0) {
            throw new Exception('ไม่พบข้อมูลผู้ใช้');
        }

        $user_data = $credit_result->fetch_assoc();
        $current_credit = floatval($user_data['credit']);

        // 1) คืนจำนวนอุปกรณ์ที่ถูกจองไว้เดิมสำหรับคำขอกลุ่มนี้ และคำนวณค่าใช้จ่ายเดิม
        $group_items_sql = "SELECT br.equipment_id, br.borrow_amount, e.price 
                            FROM borrow_requests br
                            JOIN equipment e ON br.equipment_id = e.id
                            WHERE br.user_id = ? AND br.created_at = (
                                SELECT created_at FROM (
                                    SELECT created_at FROM borrow_requests WHERE id = ?
                                ) AS temp
                            )";
        $group_items_stmt = $conn->prepare($group_items_sql);
        $group_items_stmt->bind_param('ii', $user_id, $request_id);
        $group_items_stmt->execute();
        $group_result = $group_items_stmt->get_result();

        $old_quantities = [];
        $old_total_cost = 0;
        while ($row = $group_result->fetch_assoc()) {
            $eq_id = intval($row['equipment_id']);
            $qty = intval($row['borrow_amount']);
            $price = floatval($row['price']);

            if ($eq_id > 0 && $qty > 0) {
                if (!isset($old_quantities[$eq_id])) {
                    $old_quantities[$eq_id] = 0;
                }
                $old_quantities[$eq_id] += $qty;
                $old_total_cost += $price * $qty;
            }
        }

        foreach ($old_quantities as $eq_id => $qty) {
            $update_equipment_sql = "UPDATE equipment 
                SET borrowed_amount = GREATEST(borrowed_amount - ?, 0), 
                    remaining_amount = remaining_amount + ? 
                WHERE id = ?";
            $update_equipment_stmt = $conn->prepare($update_equipment_sql);
            $update_equipment_stmt->bind_param('iii', $qty, $qty, $eq_id);
            $update_equipment_stmt->execute();
        }

        // 2) ลบคำขอเก่าทั้งหมดที่มี created_at เดียวกัน
        $delete_sql = "DELETE FROM borrow_requests 
                       WHERE user_id = ? AND created_at = (
                           SELECT created_at FROM (
                               SELECT created_at FROM borrow_requests WHERE id = ?
                           ) as temp
                       )";
        $delete_stmt = $conn->prepare($delete_sql);
        $delete_stmt->bind_param('ii', $user_id, $request_id);
        $delete_stmt->execute();
        
        // 3) สร้างคำขอใหม่สำหรับแต่ละอุปกรณ์ และจองจำนวนใหม่ พร้อมคำนวณค่าใช้จ่ายใหม่
        $current_time = date('Y-m-d H:i:s');
        $insert_sql = "INSERT INTO borrow_requests (user_id, equipment_id, borrow_amount, return_date, return_at, status, created_at, updated_at) 
               VALUES (?, ?, ?, ?, ?, 'pending', ?, ?)";
        $insert_stmt = $conn->prepare($insert_sql);
        $new_total_cost = 0;
        $first_new_request_id = null;

        foreach ($equipment_items as $item) {
            $equipment_id = intval($item['equipment_id']);
            $quantity = intval($item['quantity']);
            
            if ($equipment_id <= 0 || $quantity <= 0) {
                throw new Exception('ข้อมูลอุปกรณ์ไม่ถูกต้อง');
            }
            
            // ตรวจสอบว่าอุปกรณ์มีจำนวนเพียงพอ (หลังคืนของเดิมแล้ว) และจองจำนวนใหม่ทันที
            $check_equipment_sql = "SELECT remaining_amount, price FROM equipment WHERE id = ? FOR UPDATE";
            $check_equipment_stmt = $conn->prepare($check_equipment_sql);
            $check_equipment_stmt->bind_param('i', $equipment_id);
            $check_equipment_stmt->execute();
            $equipment_result = $check_equipment_stmt->get_result();
            
            if ($equipment_result->num_rows === 0) {
                throw new Exception('ไม่พบอุปกรณ์ที่ต้องการยืม');
            }
            
            $equipment_data = $equipment_result->fetch_assoc();
            if ($equipment_data['remaining_amount'] < $quantity) {
                throw new Exception('อุปกรณ์ไม่เพียงพอสำหรับจำนวนที่ต้องการ');
            }

            $price = floatval($equipment_data['price'] ?? 0);
            $new_total_cost += $price * $quantity;

            $update_equipment_sql = "UPDATE equipment SET borrowed_amount = borrowed_amount + ?, remaining_amount = remaining_amount - ? WHERE id = ?";
            $update_equipment_stmt = $conn->prepare($update_equipment_sql);
            $update_equipment_stmt->bind_param('iii', $quantity, $quantity, $equipment_id);
            $update_equipment_stmt->execute();
            
            // เพิ่มคำขอใหม่
            $insert_stmt->bind_param('iiissss', $user_id, $equipment_id, $quantity, $return_date, $return_at, $current_time, $current_time);
            $insert_stmt->execute();

            // เก็บ ID ของคำขอใหม่ตัวแรกเพื่อนำไปผูกกับ credit_transactions
            if ($first_new_request_id === null) {
                $first_new_request_id = $conn->insert_id;
            }
        }
        
        // 4) ปรับเครดิตตามส่วนต่างของค่าใช้จ่ายเดิมและใหม่
        $credit_diff = $old_total_cost - $new_total_cost; // >0 = คืนเครดิต, <0 = หักเพิ่ม

        if (abs($credit_diff) > 0.00001) {
            // ตรวจสอบเครดิตเพียงพอเมื่อจำเป็นต้องหักเพิ่ม
            if ($credit_diff < 0 && $current_credit < -$credit_diff) {
                throw new Exception('เครดิตไม่เพียงพอสำหรับการแก้ไขคำขอนี้');
            }

            $new_credit = $current_credit + $credit_diff;

            $update_credit_sql = "UPDATE users SET credit = ? WHERE id = ?";
            $update_credit_stmt = $conn->prepare($update_credit_sql);
            $update_credit_stmt->bind_param('di', $new_credit, $user_id);
            $update_credit_stmt->execute();

            $description = 'ปรับเครดิตจากการแก้ไขคำขอยืม (เดิม ' . number_format($old_total_cost, 2) . ' บาท, ใหม่ ' . number_format($new_total_cost, 2) . ' บาท)';

            // ใช้ request_id ของคำขอใหม่ตัวแรก เพื่อไม่ให้ชนกับ foreign key
            $transaction_request_id = $first_new_request_id ?? $request_id;

            $insert_transaction_sql = "INSERT INTO credit_transactions (user_id, request_id, amount, description, created_at) VALUES (?, ?, ?, ?, NOW())";
            $insert_transaction_stmt = $conn->prepare($insert_transaction_sql);
            $insert_transaction_stmt->bind_param('iids', $user_id, $transaction_request_id, $credit_diff, $description);
            $insert_transaction_stmt->execute();
        }

        // commit transaction
        $conn->commit();
        
        echo json_encode([
            'success' => true, 
            'message' => 'แก้ไขคำขอสำเร็จ',
            'credit_diff' => isset($credit_diff) ? $credit_diff : 0
        ]);
        
    } catch (Exception $e) {
        // rollback transaction
        $conn->rollback();
        throw $e;
    }
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()
    ]);
}

$conn->close();
?>
