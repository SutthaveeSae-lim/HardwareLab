<?php
session_start();
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

require_once 'config.php';

try {
    $input = json_decode(file_get_contents('php://input'), true);
    
    $request_id = intval($input['request_id'] ?? 0);
    $user_id = $_SESSION['user_id'] ?? intval($input['user_id'] ?? 0);
    
    if ($request_id <= 0 || $user_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'ข้อมูลไม่ครบถ้วน']);
        exit;
    }
    
    // เริ่ม transaction
    $conn->begin_transaction();
    
    try {
        // หา created_at ของกลุ่มคำขอที่ต้องการยกเลิก
        $group_info_sql = "SELECT created_at FROM borrow_requests WHERE id = ? AND user_id = ? LIMIT 1";
        $group_info_stmt = $conn->prepare($group_info_sql);
        $group_info_stmt->bind_param('ii', $request_id, $user_id);
        $group_info_stmt->execute();
        $group_info_result = $group_info_stmt->get_result();

        if ($group_info_result->num_rows === 0) {
            throw new Exception('ไม่พบคำขอยืมนี้หรือคุณไม่มีสิทธิ์');
        }

        $group_info = $group_info_result->fetch_assoc();
        $group_created_at = $group_info['created_at'];

        // ดึงคำขอทั้งหมดในกลุ่มนั้นพร้อมราคา
        $group_sql = "SELECT br.id, br.equipment_id, br.borrow_amount, br.status, e.price, e.name 
                      FROM borrow_requests br 
                      JOIN equipment e ON br.equipment_id = e.id 
                      WHERE br.user_id = ? AND br.created_at = ?";
        $group_stmt = $conn->prepare($group_sql);
        $group_stmt->bind_param('is', $user_id, $group_created_at);
        $group_stmt->execute();
        $group_result = $group_stmt->get_result();

        if ($group_result->num_rows === 0) {
            throw new Exception('ไม่พบคำขอยืมในกลุ่มนี้');
        }

        // ตรวจสอบสถานะทั้งหมดในกลุ่มว่าพอยกเลิกได้หรือไม่
        $group_rows = [];
        $allowed_statuses = ['pending', 'approved'];
        while ($row = $group_result->fetch_assoc()) {
            if (!in_array($row['status'], $allowed_statuses)) {
                throw new Exception('ไม่สามารถยกเลิกคำขอนี้ได้ในสถานะปัจจุบัน');
            }
            $group_rows[] = $row;
        }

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

        // รวมจำนวนเครดิตที่ต้องคืน และจำนวนอุปกรณ์ต่อชิ้นเพื่อคืน stock
        $total_cost = 0;
        $equipment_totals = [];
        foreach ($group_rows as $row) {
            $price = floatval($row['price']);
            $qty = intval($row['borrow_amount'] ?? 1);
            $total_cost += $price * $qty;

            $eq_id = intval($row['equipment_id']);
            if ($eq_id > 0 && $qty > 0) {
                if (!isset($equipment_totals[$eq_id])) {
                    $equipment_totals[$eq_id] = 0;
                }
                $equipment_totals[$eq_id] += $qty;
            }
        }

        // คืนเครดิตรวมของทั้งกลุ่ม (เพราะหักไปแล้วตอนส่งคำขอ)
        $credit_change = $total_cost;
        $new_credit = $current_credit + $credit_change;

        $update_credit_sql = "UPDATE users SET credit = ? WHERE id = ?";
        $update_credit_stmt = $conn->prepare($update_credit_sql);
        $update_credit_stmt->bind_param('di', $new_credit, $user_id);
        $update_credit_stmt->execute();

        $credit_description = "คืนเครดิตจากการยกเลิกคำขอยืมอุปกรณ์จำนวน " . count($group_rows) . " รายการ";

        // บันทึกประวัติการเปลี่ยนแปลงเครดิต (ใช้ request_id ตัวแรกในกลุ่ม)
        $first_request_id = $group_rows[0]['id'];
        $insert_transaction_sql = "INSERT INTO credit_transactions (user_id, request_id, amount, description, created_at) VALUES (?, ?, ?, ?, NOW())";
        $insert_transaction_stmt = $conn->prepare($insert_transaction_sql);
        $insert_transaction_stmt->bind_param('iids', $user_id, $first_request_id, $credit_change, $credit_description);
        $insert_transaction_stmt->execute();

        // คืน stock อุปกรณ์สำหรับทุกชิ้นในกลุ่ม
        foreach ($equipment_totals as $eq_id => $qty) {
            $update_equipment_sql = "UPDATE equipment 
                SET borrowed_amount = GREATEST(borrowed_amount - ?, 0), 
                    remaining_amount = remaining_amount + ? 
                WHERE id = ?";
            $update_equipment_stmt = $conn->prepare($update_equipment_sql);
            $update_equipment_stmt->bind_param('iii', $qty, $qty, $eq_id);
            $update_equipment_stmt->execute();
        }

        // อัปเดตสถานะเป็น cancelled สำหรับทุกคำขอในกลุ่ม
        $update_sql = "UPDATE borrow_requests SET status = 'cancelled', updated_at = NOW() WHERE user_id = ? AND created_at = ?";
        $update_stmt = $conn->prepare($update_sql);
        $update_stmt->bind_param('is', $user_id, $group_created_at);
        $update_stmt->execute();
        
        $conn->commit();
        
        $response = [
            'success' => true,
            'message' => 'ยกเลิกคำขอยืมสำเร็จ',
            'credit_returned' => $credit_change > 0,
            'credit_amount' => $credit_change,
            'new_credit' => $new_credit,
            'credit_message' => $credit_description
        ];
        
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
