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

function ensureEquipmentAssetKindAndFixedReturnColumns(mysqli $conn): void {
    $check1 = $conn->query("SHOW COLUMNS FROM equipment LIKE 'asset_kind'");
    if ($check1 && $check1->num_rows == 0) {
        $conn->query("ALTER TABLE equipment ADD COLUMN asset_kind VARCHAR(20) NOT NULL DEFAULT 'วัสดุ' AFTER type");
    }
    $check2 = $conn->query("SHOW COLUMNS FROM equipment LIKE 'fixed_return_at'");
    if ($check2 && $check2->num_rows == 0) {
        $conn->query("ALTER TABLE equipment ADD COLUMN fixed_return_at DATETIME NULL AFTER asset_kind");
    }
}

try {
    ensureBorrowRequestsReturnAtColumn($conn);
    ensureEquipmentAssetKindAndFixedReturnColumns($conn);

    $input = json_decode(file_get_contents('php://input'), true);
    
    $request_id = intval($input['request_id'] ?? 0);
    $new_status = $input['status'] ?? '';
    $return_date_input = $input['return_date'] ?? null; // ใช้เมื่อยืนยันการยืมและกำหนดวันคืน
    $reason = isset($input['reason']) ? trim($input['reason']) : '';
    $admin_user_id = $_SESSION['user_id'] ?? intval($input['admin_user_id'] ?? 0);
    
    if ($request_id <= 0 || empty($new_status)) {
        echo json_encode(['success' => false, 'message' => 'ข้อมูลไม่ครบถ้วน']);
        exit;
    }
    
    // ตรวจสอบสถานะที่ยอมรับได้ (เพิ่มสถานะ borrowing/overdue)
    $allowed_statuses = ['pending', 'approved', 'borrowing', 'overdue', 'rejected', 'returned', 'cancelled'];
    if (!in_array($new_status, $allowed_statuses)) {
        echo json_encode(['success' => false, 'message' => 'สถานะไม่ถูกต้อง']);
        exit;
    }
    
    // เริ่ม transaction
    $conn->begin_transaction();
    
    try {
        // ระบบมีคำขอแบบหลายชิ้น: borrow_requests จะมีหลายแถวแต่เป็นคำขอเดียวกัน
        // (group โดย user_id + created_at) ดังนั้นต้องอัปเดตสถานะ/stock/เครดิตทั้งกลุ่ม

        // หา group key จาก request_id ที่ส่งมา
        $get_group_sql = "SELECT user_id, created_at FROM borrow_requests WHERE id = ? LIMIT 1";
        $get_group_stmt = $conn->prepare($get_group_sql);
        $get_group_stmt->bind_param('i', $request_id);
        $get_group_stmt->execute();
        $group_res = $get_group_stmt->get_result();
        if (!$group_res || $group_res->num_rows === 0) {
            throw new Exception('ไม่พบคำขอยืมนี้');
        }
        $group_row = $group_res->fetch_assoc();
        $user_id = intval($group_row['user_id']);
        $group_created_at = $group_row['created_at'];

        // Lock user credit row
        $user_sql = "SELECT credit FROM users WHERE id = ? FOR UPDATE";
        $user_stmt = $conn->prepare($user_sql);
        $user_stmt->bind_param('i', $user_id);
        $user_stmt->execute();
        $user_res = $user_stmt->get_result();
        if (!$user_res || $user_res->num_rows === 0) {
            throw new Exception('ไม่พบข้อมูลผู้ใช้');
        }
        $current_credit = floatval(($user_res->fetch_assoc())['credit'] ?? 0);

        // ดึงรายการทั้งหมดในกลุ่มคำขอ (พร้อมข้อมูลอุปกรณ์) และ lock rows
        $group_items_sql = "SELECT br.id, br.status, br.equipment_id, br.borrow_amount, br.borrow_date, br.return_date, br.return_at,
                       e.price, e.name AS equipment_name, e.asset_kind, e.fixed_return_at
                            FROM borrow_requests br
                            JOIN equipment e ON br.equipment_id = e.id
                            WHERE br.user_id = ? AND br.created_at = ?
                            FOR UPDATE";
        $group_items_stmt = $conn->prepare($group_items_sql);
        $group_items_stmt->bind_param('is', $user_id, $group_created_at);
        $group_items_stmt->execute();
        $group_items_res = $group_items_stmt->get_result();
        if (!$group_items_res || $group_items_res->num_rows === 0) {
            throw new Exception('ไม่พบรายการอุปกรณ์ในคำขอนี้');
        }

        $groupItems = [];
        $borrow_date_candidate = null;
        $return_date_candidate = null;
        $return_at_candidate = null;
        $fixedReturnCandidates = [];
        while ($r = $group_items_res->fetch_assoc()) {
            $groupItems[] = $r;
            if ($borrow_date_candidate === null && !empty($r['borrow_date'])) {
                $borrow_date_candidate = $r['borrow_date'];
            }
            if ($return_date_candidate === null && !empty($r['return_date'])) {
                $return_date_candidate = $r['return_date'];
            }
            if ($return_at_candidate === null && !empty($r['return_at'])) {
                $return_at_candidate = $r['return_at'];
            }
            $kind = strval($r['asset_kind'] ?? '');
            $fixed = $r['fixed_return_at'] ?? null;
            if ($kind === 'ชุดอุปกรณ์แลป') {
                if (empty($fixed)) {
                    throw new Exception('พบอุปกรณ์ “ชุดอุปกรณ์แลป” ที่ยังไม่ได้ตั้งวัน-เวลาคืน');
                }
                $fixedReturnCandidates[] = strval($fixed);
            }
        }

        $fixedReturnCandidates = array_values(array_unique(array_filter($fixedReturnCandidates)));
        if (count($fixedReturnCandidates) > 1) {
            throw new Exception('คำขอนี้มี “ชุดอุปกรณ์แลป” หลายรายการที่กำหนดวัน-เวลาคืนไม่ตรงกัน กรุณาแยกคำขอ');
        }

        // อัปเดตสถานะทั้งกลุ่ม + รีเซ็ตการแจ้งเตือน
        if ($new_status === 'borrowing') {
            $borrow_date = $borrow_date_candidate;
            if (empty($borrow_date)) {
                $borrow_date = date('Y-m-d');
            }

            $return_date = $return_date_candidate;

            $return_at = $return_at_candidate;
            if (count($fixedReturnCandidates) === 1) {
                $ts = strtotime($fixedReturnCandidates[0]);
                if ($ts === false || $ts <= time()) {
                    throw new Exception('วัน-เวลาคืนของ “ชุดอุปกรณ์แลป” ไม่ถูกต้องหรือหมดเวลาแล้ว');
                }
                $return_date = date('Y-m-d', $ts);
                $return_at = date('Y-m-d H:i:s', $ts);
            } else {
                if (!empty($return_date_input)) {
                    $return_date = $return_date_input;
                }
                // borrowing status currently stores date-only; keep return_at null
                $return_at = null;
            }

            $update_sql = "UPDATE borrow_requests
                           SET status = ?, borrow_date = ?, return_date = ?, return_at = ?, updated_at = NOW(), notification_read = 0
                           WHERE user_id = ? AND created_at = ?";
            $update_stmt = $conn->prepare($update_sql);
            $update_stmt->bind_param('ssssis', $new_status, $borrow_date, $return_date, $return_at, $user_id, $group_created_at);
            $update_stmt->execute();
        } else {
            if ($new_status === 'rejected') {
                $update_sql = "UPDATE borrow_requests
                               SET status = ?, remarks = ?, updated_at = NOW(), notification_read = 0
                               WHERE user_id = ? AND created_at = ?";
                $update_stmt = $conn->prepare($update_sql);
                $update_stmt->bind_param('ssis', $new_status, $reason, $user_id, $group_created_at);
            } else {
                $update_sql = "UPDATE borrow_requests
                               SET status = ?, updated_at = NOW(), notification_read = 0
                               WHERE user_id = ? AND created_at = ?";
                $update_stmt = $conn->prepare($update_sql);
                $update_stmt->bind_param('sis', $new_status, $user_id, $group_created_at);
            }
            $update_stmt->execute();
        }

        // คำนวณผลกระทบเครดิต/stock แบบรายชิ้น แล้วรวม
        $credit_change_total = 0.0;
        $transactionsToInsert = [];

        $update_equipment_sql = "UPDATE equipment
            SET borrowed_amount = GREATEST(borrowed_amount - ?, 0),
                remaining_amount = remaining_amount + ?
            WHERE id = ?";
        $update_equipment_stmt = $conn->prepare($update_equipment_sql);

        foreach ($groupItems as $item) {
            $item_request_id = intval($item['id']);
            $old_status = $item['status'];
            $equipment_id = intval($item['equipment_id']);
            $equipment_price = floatval($item['price']);
            $borrow_amount = intval($item['borrow_amount'] ?? 1);
            $equipment_name = strval($item['equipment_name'] ?? '');

            if ($old_status === $new_status) {
                continue;
            }

            $item_total_cost = $equipment_price * $borrow_amount;
            $item_credit_change = 0.0;
            $item_credit_desc = '';

            // เครดิต: ให้ตรรกะเหมือนเดิม แต่ทำต่อรายการ
            if ($old_status === 'pending' && $new_status === 'approved') {
                // ไม่ต้องจัดการเครดิต เพราะหักไปแล้วตอนส่งคำขอ
            } elseif (in_array($old_status, ['approved', 'borrowing', 'overdue'], true) && $new_status === 'returned') {
                $item_credit_change = $item_total_cost;
                $item_credit_desc = "คืนเครดิตจากการคืนอุปกรณ์ {$equipment_name} จำนวน {$borrow_amount} ชิ้น";
            } elseif ($old_status === 'approved' && $new_status === 'rejected') {
                $item_credit_change = $item_total_cost;
                $item_credit_desc = "คืนเครดิตจากการปฏิเสธคำขอหลังอนุมัติ {$equipment_name} จำนวน {$borrow_amount} ชิ้น";
            } elseif ($old_status === 'pending' && $new_status === 'rejected') {
                $item_credit_change = $item_total_cost;
                $item_credit_desc = "คืนเครดิตจากการปฏิเสธคำขอยืม {$equipment_name} จำนวน {$borrow_amount} ชิ้น";
            } elseif ($old_status === 'pending' && $new_status === 'cancelled') {
                $item_credit_change = $item_total_cost;
                $item_credit_desc = "คืนเครดิตจากการยกเลิกคำขอยืม {$equipment_name} จำนวน {$borrow_amount} ชิ้น";
            } elseif ($old_status === 'approved' && $new_status === 'cancelled') {
                $item_credit_change = $item_total_cost;
                $item_credit_desc = "คืนเครดิตจากการยกเลิกการยืม {$equipment_name} จำนวน {$borrow_amount} ชิ้น";
            }

            // Stock: คืน stock เมื่อคำขอยุติลง (รายชิ้น)
            if (
                in_array($old_status, ['pending', 'approved', 'borrowing', 'overdue'], true) &&
                in_array($new_status, ['rejected', 'cancelled', 'returned'], true)
            ) {
                $update_equipment_stmt->bind_param('iii', $borrow_amount, $borrow_amount, $equipment_id);
                $update_equipment_stmt->execute();
            }

            if ($item_credit_change != 0) {
                $credit_change_total += $item_credit_change;
                $transactionsToInsert[] = [
                    'request_id' => $item_request_id,
                    'amount' => $item_credit_change,
                    'description' => $item_credit_desc
                ];
            }
        }

        // อัปเดตเครดิตรวม (ครั้งเดียว) + insert transactions แยกรายการ
        $credit_change = 0.0;
        if ($credit_change_total != 0) {
            $credit_change = $credit_change_total;
            $new_credit = $current_credit + $credit_change_total;

            $update_credit_sql = "UPDATE users SET credit = ? WHERE id = ?";
            $update_credit_stmt = $conn->prepare($update_credit_sql);
            $update_credit_stmt->bind_param('di', $new_credit, $user_id);
            $update_credit_stmt->execute();

            $insert_transaction_sql = "INSERT INTO credit_transactions (user_id, request_id, amount, description, created_at)
                                       VALUES (?, ?, ?, ?, NOW())";
            $insert_transaction_stmt = $conn->prepare($insert_transaction_sql);
            foreach ($transactionsToInsert as $tx) {
                $rid = intval($tx['request_id']);
                $amt = floatval($tx['amount']);
                $desc = strval($tx['description']);
                $insert_transaction_stmt->bind_param('iids', $user_id, $rid, $amt, $desc);
                $insert_transaction_stmt->execute();
            }
        }
        
        $conn->commit();
        
        $response = [
            'success' => true,
            'message' => 'อัปเดตสถานะสำเร็จ',
            'status_changed' => true,
            'credit_change' => $credit_change,
            'new_credit' => isset($new_credit) ? $new_credit : $current_credit
        ];
        
        if ($credit_change != 0) {
            $response['credit_message'] = 'คืน/ปรับเครดิตเรียบร้อย';
        }
        
        echo json_encode($response);
        
    } catch (Exception $e) {
        $conn->rollback();
        throw $e;
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()]);
}

$conn->close();
?>
