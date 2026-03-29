<?php
session_start();
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

require_once 'config.php';

// Ensure newer schema fields exist (best-effort)
$conn->query("ALTER TABLE borrow_requests ADD COLUMN return_at DATETIME NULL AFTER return_date");
$conn->query("ALTER TABLE equipment ADD COLUMN asset_kind VARCHAR(20) NOT NULL DEFAULT 'วัสดุ' AFTER type");
$conn->query("ALTER TABLE equipment ADD COLUMN fixed_return_at DATETIME NULL AFTER asset_kind");

try {
    // ตรวจสอบการล็อกอินจาก session
    $user_id = $_SESSION['user_id'] ?? null;
    if (!$user_id) {
        echo json_encode([
            'success' => false,
            'message' => 'กรุณาเข้าสู่ระบบก่อนทำรายการขยายเวลาคืน'
        ]);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    $request_id = intval($input['request_id'] ?? 0);

    if ($request_id <= 0) {
        echo json_encode([
            'success' => false,
            'message' => 'ID คำขอไม่ถูกต้อง'
        ]);
        exit;
    }

    // เพิ่มคอลัมน์ extension_used ถ้ายังไม่มี (กันกรณีเรียก API นี้ก่อนหน้า get_user_requests)
    $check_extension_column = $conn->query("SHOW COLUMNS FROM borrow_requests LIKE 'extension_used'");
    if ($check_extension_column->num_rows == 0) {
        $conn->query("ALTER TABLE borrow_requests ADD COLUMN extension_used TINYINT(1) NOT NULL DEFAULT 0 AFTER return_date");
    }

    // ตรวจสอบว่าคำขอนี้เป็นของผู้ใช้และดึงข้อมูลที่จำเป็น
    $check_sql = "SELECT id, user_id, status, return_date, return_at, extension_used, created_at FROM borrow_requests WHERE id = ? AND user_id = ? LIMIT 1";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param('ii', $request_id, $user_id);
    $check_stmt->execute();
    $result = $check_stmt->get_result();

    if ($result->num_rows === 0) {
        echo json_encode([
            'success' => false,
            'message' => 'ไม่พบคำขอหรือคุณไม่มีสิทธิ์จัดการคำขอนี้'
        ]);
        exit;
    }

    $request = $result->fetch_assoc();

    // อนุญาตให้ขยายเฉพาะคำขอที่อนุมัติแล้วหรือกำลังยืมอยู่
    if (!in_array($request['status'], ['approved', 'borrowing'], true)) {
        echo json_encode([
            'success' => false,
            'message' => 'สามารถขยายวันคืนได้เฉพาะคำขอที่อนุมัติแล้วหรือกำลังยืมอยู่เท่านั้น'
        ]);
        exit;
    }

    // ตรวจสอบว่าขยายมาแล้วหรือยัง
    if (!empty($request['extension_used']) && intval($request['extension_used']) === 1) {
        echo json_encode([
            'success' => false,
            'message' => 'คุณได้ขยายวันคืนแล้ว 1 ครั้ง หากต้องการเพิ่มระยะเวลา กรุณาติดต่อเจ้าหน้าที่'
        ]);
        exit;
    }

    // Block extension for locked-return (lab kit) requests
    $lock_sql = "SELECT COUNT(*) AS cnt FROM borrow_requests br JOIN equipment e ON br.equipment_id = e.id 
                 WHERE br.user_id = ? AND br.created_at = ? AND e.asset_kind = 'ชุดอุปกรณ์แลป' AND e.fixed_return_at IS NOT NULL";
    $lock_stmt = $conn->prepare($lock_sql);
    if ($lock_stmt) {
        $lock_stmt->bind_param('is', $user_id, $request['created_at']);
        $lock_stmt->execute();
        $lock_res = $lock_stmt->get_result();
        $lock_row = $lock_res ? $lock_res->fetch_assoc() : null;
        $lock_stmt->close();
        if (intval($lock_row['cnt'] ?? 0) > 0) {
            echo json_encode([
                'success' => false,
                'message' => 'คำขอนี้มีรายการ “ชุดอุปกรณ์แลป” ซึ่งล็อควัน-เวลาคืนไว้ ไม่สามารถขยายวันคืนได้'
            ]);
            exit;
        }
    }

    if (empty($request['return_date']) && empty($request['return_at'])) {
        echo json_encode([
            'success' => false,
            'message' => 'ไม่พบข้อมูลวันคืนของคำขอนี้ กรุณาติดต่อเจ้าหน้าที่'
        ]);
        exit;
    }

    // คำนวณวันคืนใหม่ (เพิ่ม 3 วันจากกำหนดเดิม)
    $base = !empty($request['return_at']) ? $request['return_at'] : $request['return_date'];
    $current_return = DateTime::createFromFormat('Y-m-d H:i:s', strval($base));
    if (!$current_return) {
        // กรณีรูปแบบไม่ตรง ลองให้ DateTime แปลงทั่วไป
        try {
            $current_return = new DateTime(strval($base));
        } catch (Exception $e) {
            echo json_encode([
                'success' => false,
                'message' => 'รูปแบบวันคืนไม่ถูกต้อง กรุณาติดต่อเจ้าหน้าที่'
            ]);
            exit;
        }
    }

    $current_return->modify('+3 days');
    $new_return_date = $current_return->format('Y-m-d');
    $new_return_at = !empty($request['return_at']) ? $current_return->format('Y-m-d H:i:s') : null;

    // อัปเดตวันคืนใหม่ให้กับคำขอทั้งหมดในกลุ่มเดียวกัน (created_at เดียวกัน)
    $conn->begin_transaction();

    try {
        $update_sql = "UPDATE borrow_requests 
                        SET return_date = ?, return_at = ?, extension_used = 1, updated_at = NOW()
                        WHERE user_id = ? 
                          AND created_at = (
                              SELECT created_at FROM (
                                  SELECT created_at FROM borrow_requests WHERE id = ?
                              ) AS t
                          )";
        $update_stmt = $conn->prepare($update_sql);
        $update_stmt->bind_param('ssii', $new_return_date, $new_return_at, $user_id, $request_id);
        $update_stmt->execute();

        if ($update_stmt->affected_rows <= 0) {
            throw new Exception('ไม่สามารถอัปเดตวันคืนได้ กรุณาลองใหม่หรือติดต่อเจ้าหน้าที่');
        }

        $conn->commit();

        echo json_encode([
            'success' => true,
            'message' => 'ขยายวันคืนสำเร็จ (+3 วัน) หากต้องการเพิ่มระยะเวลามากกว่านี้ กรุณาติดต่อเจ้าหน้าที่',
            'new_return_date' => $new_return_date,
            'new_return_at' => $new_return_at
        ]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode([
            'success' => false,
            'message' => 'เกิดข้อผิดพลาดในการขยายวันคืน: ' . $e->getMessage()
        ]);
    }

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()
    ]);
}

$conn->close();
?>
