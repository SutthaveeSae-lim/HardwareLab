<?php
session_start();
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

require_once 'config.php';

function tableExists(mysqli $conn, string $tableName): bool {
    $sql = "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return false;
    $stmt->bind_param('s', $tableName);
    $stmt->execute();
    $res = $stmt->get_result();
    return $res && $res->num_rows > 0;
}

function autoRejectExpiredApprovedRequests(mysqli $conn, int $days): void {
    $days = max(1, intval($days));
    $reason = 'เกินกำหนดวันนัดหมายรับอุปกรณ์';
    $reasonSql = $conn->real_escape_string($reason);

    $cutoffExpr = "DATE_SUB(NOW(), INTERVAL {$days} DAY)";
    $groupsSubquery = "SELECT user_id, created_at\n"
        . "FROM borrow_requests\n"
        . "WHERE status = 'approved'\n"
        . "GROUP BY user_id, created_at\n"
        . "HAVING MAX(COALESCE(updated_at, created_at)) < {$cutoffExpr}";

    $check = $conn->query("SELECT 1 FROM ({$groupsSubquery}) g LIMIT 1");
    if (!$check || $check->num_rows === 0) {
        return;
    }

    $hasCredit = tableExists($conn, 'credit_transactions');

    $conn->begin_transaction();
    try {
        if ($hasCredit) {
            $insertTxSql = "INSERT INTO credit_transactions (user_id, request_id, amount, description, created_at)\n"
                . "SELECT br.user_id, br.id, (e.price * br.borrow_amount) AS amount,\n"
                . "       CONCAT('คืนเครดิตจากการยกเลิกอัตโนมัติ (', '{$reasonSql}', ') ', e.name, ' จำนวน ', br.borrow_amount, ' ชิ้น') AS description,\n"
                . "       NOW()\n"
                . "FROM borrow_requests br\n"
                . "JOIN equipment e ON br.equipment_id = e.id\n"
                . "JOIN ({$groupsSubquery}) g ON br.user_id = g.user_id AND br.created_at = g.created_at\n"
                . "WHERE br.status = 'approved'";
            if ($conn->query($insertTxSql) === false) {
                throw new Exception('Insert credit transactions failed: ' . $conn->error);
            }
        }

        $refundSql = "UPDATE users u\n"
            . "JOIN (\n"
            . "  SELECT br.user_id, SUM(e.price * br.borrow_amount) AS refund\n"
            . "  FROM borrow_requests br\n"
            . "  JOIN equipment e ON br.equipment_id = e.id\n"
            . "  JOIN ({$groupsSubquery}) g ON br.user_id = g.user_id AND br.created_at = g.created_at\n"
            . "  WHERE br.status = 'approved'\n"
            . "  GROUP BY br.user_id\n"
            . ") r ON u.id = r.user_id\n"
            . "SET u.credit = u.credit + r.refund";
        if ($conn->query($refundSql) === false) {
            throw new Exception('Refund credit failed: ' . $conn->error);
        }

        $stockSql = "UPDATE equipment e\n"
            . "JOIN (\n"
            . "  SELECT br.equipment_id, SUM(br.borrow_amount) AS qty\n"
            . "  FROM borrow_requests br\n"
            . "  JOIN ({$groupsSubquery}) g ON br.user_id = g.user_id AND br.created_at = g.created_at\n"
            . "  WHERE br.status = 'approved'\n"
            . "  GROUP BY br.equipment_id\n"
            . ") s ON e.id = s.equipment_id\n"
            . "SET e.borrowed_amount = GREATEST(e.borrowed_amount - s.qty, 0),\n"
            . "    e.remaining_amount = e.remaining_amount + s.qty";
        if ($conn->query($stockSql) === false) {
            throw new Exception('Restore stock failed: ' . $conn->error);
        }

        $updateReqSql = "UPDATE borrow_requests br\n"
            . "JOIN ({$groupsSubquery}) g ON br.user_id = g.user_id AND br.created_at = g.created_at\n"
            . "SET br.status = 'rejected',\n"
            . "    br.remarks = CASE\n"
            . "        WHEN br.remarks IS NULL OR br.remarks = '' THEN '{$reasonSql}'\n"
            . "        WHEN br.remarks LIKE CONCAT('%', '{$reasonSql}', '%') THEN br.remarks\n"
            . "        ELSE CONCAT(br.remarks, ' | {$reasonSql}')\n"
            . "    END,\n"
            . "    br.updated_at = NOW(),\n"
            . "    br.notification_read = 0\n"
            . "WHERE br.status = 'approved'";
        if ($conn->query($updateReqSql) === false) {
            throw new Exception('Update requests failed: ' . $conn->error);
        }

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        // best-effort: do not break user JSON if maintenance fails
    }
}

// Ensure newer schema fields exist (best-effort)
// Guarded to avoid mysqli exceptions/warnings breaking JSON responses.
function ensureColumnExists(mysqli $conn, string $table, string $column, string $alterSql): void {
    try {
        $check = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
        if ($check && $check->num_rows === 0) {
            $conn->query($alterSql);
        }
    } catch (Throwable $e) {
        // ignore (best-effort)
    }
}

ensureColumnExists($conn, 'borrow_requests', 'return_at', "ALTER TABLE borrow_requests ADD COLUMN return_at DATETIME NULL AFTER return_date");
ensureColumnExists($conn, 'equipment', 'asset_kind', "ALTER TABLE equipment ADD COLUMN asset_kind VARCHAR(20) NOT NULL DEFAULT 'วัสดุ' AFTER type");
ensureColumnExists($conn, 'equipment', 'fixed_return_at', "ALTER TABLE equipment ADD COLUMN fixed_return_at DATETIME NULL AFTER asset_kind");

try {
    $user_id = $_POST['user_id'] ?? null;
    
    if (!$user_id) {
        echo json_encode(['success' => false, 'message' => 'ไม่พบ User ID']);
        exit;
    }

    // อัปเดตสถานะอัตโนมัติ: borrowing -> overdue เมื่อเกินกำหนดคืน
    // Ensure schema supports the new status (ignore failures for non-ENUM schemas)
    $conn->query("ALTER TABLE borrow_requests MODIFY status ENUM('pending','approved','borrowing','overdue','rejected','returned','cancelled') DEFAULT 'pending'");

    // อัปเดตสถานะอัตโนมัติ: approved -> rejected เมื่ออนุมัติแล้วเกิน 3 วันแต่ยังไม่ยืนยันการยืม
    autoRejectExpiredApprovedRequests($conn, 3);

    $mark_overdue_stmt = $conn->prepare(
        "UPDATE borrow_requests "
        . "SET status = 'overdue', updated_at = NOW(), notification_read = 0 "
        . "WHERE user_id = ? AND status = 'borrowing' AND ("
        . " (return_at IS NOT NULL AND return_at < NOW()) OR "
        . " (return_at IS NULL AND return_date IS NOT NULL AND return_date < CURDATE())"
        . ")"
    );
    if ($mark_overdue_stmt) {
        $uid = intval($user_id);
        $mark_overdue_stmt->bind_param('i', $uid);
        $mark_overdue_stmt->execute();
        $mark_overdue_stmt->close();
    }
    
    // เพิ่มคอลัมน์ borrow_amount ถ้ายังไม่มี
    $check_column = $conn->query("SHOW COLUMNS FROM borrow_requests LIKE 'borrow_amount'");
    if ($check_column->num_rows == 0) {
        $conn->query("ALTER TABLE borrow_requests ADD COLUMN borrow_amount INT DEFAULT 1 AFTER equipment_id");
    }

    // เพิ่มคอลัมน์ extension_used สำหรับบันทึกการขยายเวลาคืน (0 = ยังไม่ใช้, 1 = ใช้แล้ว) ถ้ายังไม่มี
    $check_extension_column = $conn->query("SHOW COLUMNS FROM borrow_requests LIKE 'extension_used'");
    if ($check_extension_column->num_rows == 0) {
        $conn->query("ALTER TABLE borrow_requests ADD COLUMN extension_used TINYINT(1) NOT NULL DEFAULT 0 AFTER return_date");
    }
    
    // ดึงข้อมูลคำขอของผู้ใช้
    $sql = "
        SELECT 
            br.id,
            br.user_id,
            br.equipment_id,
            br.borrow_amount,
            br.borrow_date,
            br.return_date,
            br.return_at,
            br.extension_used,
            br.status,
            br.remarks,
            br.created_at,
            br.updated_at,
            e.name as equipment_name,
            e.type as equipment_type,
            e.asset_kind as equipment_asset_kind,
            e.fixed_return_at as equipment_fixed_return_at,
            e.image as equipment_image
        FROM borrow_requests br
        LEFT JOIN equipment e ON br.equipment_id = e.id
        WHERE br.user_id = ?
        ORDER BY br.created_at DESC
    ";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $requests = [];
    $requestGroups = [];
    
    // Group requests by created_at timestamp
    while ($row = $result->fetch_assoc()) {
        $timestamp = $row['created_at'];
        
        if (!isset($requestGroups[$timestamp])) {
            $requestGroups[$timestamp] = [
                'id' => $row['id'], // Use first request ID as group ID
                'user_id' => $row['user_id'],
                'status' => $row['status'],
                'remarks' => $row['remarks'],
                'return_date' => $row['return_date'],
                'return_at' => $row['return_at'],
                'return_locked' => (
                    strval($row['equipment_asset_kind'] ?? '') === 'ชุดอุปกรณ์แลป'
                    && !empty($row['equipment_fixed_return_at'])
                ) ? 1 : 0,
                'extension_used' => isset($row['extension_used']) ? (int)$row['extension_used'] : 0,
                'created_at' => $row['created_at'],
                'updated_at' => $row['updated_at'],
                'items' => []
            ];
        }
        
        // Add equipment item to the group
        if ($row['equipment_id']) {
            $requestGroups[$timestamp]['items'][] = [
                'equipment_id' => $row['equipment_id'],
                'name' => $row['equipment_name'],
                'type' => $row['equipment_type'],
                'asset_kind' => $row['equipment_asset_kind'] ?? null,
                'fixed_return_at' => $row['equipment_fixed_return_at'] ?? null,
                'image' => $row['equipment_image'],
                'quantity' => $row['borrow_amount']
            ];
        }
    }
    
    // Convert to array
    $requests = array_values($requestGroups);
    
    echo json_encode([
        'success' => true,
        'requests' => $requests
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()
    ]);
}

$conn->close();
?>
