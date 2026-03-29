<?php
session_start();
require_once 'config.php';
header('Content-Type: application/json');

function ensureEquipmentAssetKindColumn(mysqli $conn): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;

    $dbRes = $conn->query('SELECT DATABASE() AS db');
    if (!$dbRes) return;
    $dbRow = $dbRes->fetch_assoc();
    $dbName = $dbRow['db'] ?? null;
    if (!$dbName) return;

    $stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'equipment' AND COLUMN_NAME = 'asset_kind'");
    if (!$stmt) return;
    $stmt->bind_param('s', $dbName);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    if (intval($row['cnt'] ?? 0) === 0) {
        $conn->query("ALTER TABLE equipment ADD COLUMN asset_kind VARCHAR(20) NOT NULL DEFAULT 'วัสดุ' AFTER type");
    }
}

function ensureEquipmentFixedReturnAtColumn(mysqli $conn): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;

    $dbRes = $conn->query('SELECT DATABASE() AS db');
    if (!$dbRes) return;
    $dbRow = $dbRes->fetch_assoc();
    $dbName = $dbRow['db'] ?? null;
    if (!$dbName) return;

    $stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'equipment' AND COLUMN_NAME = 'fixed_return_at'");
    if (!$stmt) return;
    $stmt->bind_param('s', $dbName);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    if (intval($row['cnt'] ?? 0) === 0) {
        $conn->query("ALTER TABLE equipment ADD COLUMN fixed_return_at DATETIME NULL AFTER asset_kind");
    }
}

function ensureCartReturnAtColumn(mysqli $conn): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;

    $check = $conn->query("SHOW COLUMNS FROM cart LIKE 'return_at'");
    if ($check && $check->num_rows === 0) {
        $conn->query("ALTER TABLE cart ADD COLUMN return_at DATETIME NULL AFTER return_date");
    }
}

// เพิ่มอุปกรณ์ลงตะกร้า (cart)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ensureEquipmentAssetKindColumn($conn);
    ensureEquipmentFixedReturnAtColumn($conn);
    ensureCartReturnAtColumn($conn);

    // รับข้อมูล JSON จาก request body
    $input = json_decode(file_get_contents('php://input'), true);
    // อัพเดทวันที่คืนในตะกร้า
    if (isset($input['action']) && $input['action'] === 'update_return_date') {
        $cart_id = intval($input['id'] ?? 0);
        $return_date = $input['return_date'] ?? '';
        $user_id = $_SESSION['user_id'] ?? null;
        
        if (!$user_id) {
            echo json_encode(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบ']);
            exit();
        }
        
        if ($cart_id <= 0) {
            echo json_encode(['success' => false, 'message' => 'ID ไม่ถูกต้อง']);
            exit();
        }
        
        if (empty($return_date)) {
            echo json_encode(['success' => false, 'message' => 'กรุณาระบุวันที่คืน']);
            exit();
        }
        
        // ตรวจสอบว่าวันที่คืนอยู่ในอนาคต
        if (strtotime($return_date) <= strtotime('today')) {
            echo json_encode(['success' => false, 'message' => 'วันที่คืนต้องเป็นวันที่ในอนาคต']);
            exit();
        }
        
        // Block changes for locked-return items (lab kits)
        $lockStmt = $conn->prepare(
            "SELECT e.asset_kind, e.fixed_return_at FROM cart c "
            . "JOIN equipment e ON c.equipment_id = e.id "
            . "WHERE c.id = ? AND c.user_id = ? LIMIT 1"
        );
        if ($lockStmt) {
            $lockStmt->bind_param('ii', $cart_id, $user_id);
            $lockStmt->execute();
            $lockRes = $lockStmt->get_result();
            $lockRow = $lockRes ? $lockRes->fetch_assoc() : null;
            $lockStmt->close();

            $assetKind = strval($lockRow['asset_kind'] ?? '');
            $fixedReturnAt = $lockRow['fixed_return_at'] ?? null;
            if ($assetKind === 'ชุดอุปกรณ์แลป' && !empty($fixedReturnAt)) {
                echo json_encode(['success' => false, 'message' => 'รายการ “ชุดอุปกรณ์แลป” ถูกล็อควัน-เวลาคืน ไม่สามารถเปลี่ยนได้']);
                exit();
            }
        }

        // อัพเดทวันที่คืนเฉพาะรายการของ user นี้ (non-locked items)
        $stmt = $conn->prepare('UPDATE cart SET return_date = ?, return_at = NULL WHERE id = ? AND user_id = ?');
        $stmt->bind_param('sii', $return_date, $cart_id, $user_id);
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'อัพเดทวันที่คืนสำเร็จ']);
        } else {
            echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการอัพเดท: ' . $stmt->error]);
        }
        $stmt->close();
        exit();
    }
    
    // ลบรายการในตะกร้า
    if (isset($input['action']) && $input['action'] === 'delete') {
        $cart_id = intval($input['id'] ?? 0);
        $user_id = $_SESSION['user_id'] ?? null;
        
        if (!$user_id) {
            echo json_encode(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบ']);
            exit();
        }
        
        if ($cart_id <= 0) {
            echo json_encode(['success' => false, 'message' => 'ID ไม่ถูกต้อง']);
            exit();
        }
        
        // ลบเฉพาะรายการของ user นี้
        $stmt = $conn->prepare('DELETE FROM cart WHERE id = ? AND user_id = ?');
        $stmt->bind_param('ii', $cart_id, $user_id);
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'ลบรายการสำเร็จ']);
        } else {
            echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการลบ: ' . $stmt->error]);
        }
        $stmt->close();
        exit();
    }
    // เพิ่มอุปกรณ์ลงตะกร้า
    $equipment_id = intval($input['equipment_id'] ?? 0);
    $borrow_amount = intval($input['borrow_amount'] ?? 1);
    
    // ลองใช้ user_id จาก session ก่อน แล้วค่อยลองจาก input
    $user_id = $_SESSION['user_id'] ?? $input['user_id'] ?? null;
    $user_id = intval($user_id);
    
    // Debug information
    error_log("Session data: " . print_r($_SESSION, true));
    error_log("User ID from session: " . ($_SESSION['user_id'] ?? 'null'));
    error_log("User ID from input: " . ($input['user_id'] ?? 'null'));
    error_log("Final User ID: " . ($user_id ?? 'null'));
    
    if (!$user_id || $user_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบ', 'debug' => 'No valid user_id']);
        exit();
    }
    
    if ($equipment_id <= 0 || $borrow_amount <= 0) {
        echo json_encode(['success' => false, 'message' => 'ข้อมูลไม่ถูกต้อง: equipment_id=' . $equipment_id . ', borrow_amount=' . $borrow_amount]);
        exit();
    }

    // If this equipment is a lab kit, lock its return date/time from equipment.fixed_return_at
    $eqStmt = $conn->prepare('SELECT asset_kind, fixed_return_at FROM equipment WHERE id = ? LIMIT 1');
    $assetKind = '';
    $fixedReturnAt = null;
    if ($eqStmt) {
        $eqStmt->bind_param('i', $equipment_id);
        $eqStmt->execute();
        $eqRes = $eqStmt->get_result();
        $eqRow = $eqRes ? $eqRes->fetch_assoc() : null;
        $assetKind = strval($eqRow['asset_kind'] ?? '');
        $fixedReturnAt = $eqRow['fixed_return_at'] ?? null;
        $eqStmt->close();
    }

    if ($assetKind === 'ชุดอุปกรณ์แลป') {
        if (empty($fixedReturnAt)) {
            echo json_encode(['success' => false, 'message' => 'อุปกรณ์นี้อยู่ในหมวด “ชุดอุปกรณ์แลป” แต่ยังไม่ได้ตั้งวัน-เวลาคืน (fixed). กรุณาให้แอดมินตั้งค่าที่หน้าจัดการอุปกรณ์ก่อน']);
            exit();
        }
        $ts = strtotime($fixedReturnAt);
        if ($ts === false || $ts <= time()) {
            echo json_encode(['success' => false, 'message' => 'วัน-เวลาคืนของ “ชุดอุปกรณ์แลป” ไม่ถูกต้องหรือหมดเวลาแล้ว กรุณาให้แอดมินแก้ไขวัน-เวลาคืน']);
            exit();
        }
        $returnDate = date('Y-m-d', $ts);
        $returnAt = date('Y-m-d H:i:s', $ts);
        $stmt = $conn->prepare('INSERT INTO cart (equipment_id, user_id, borrow_amount, return_date, return_at) VALUES (?, ?, ?, ?, ?)');
        $stmt->bind_param('iiiss', $equipment_id, $user_id, $borrow_amount, $returnDate, $returnAt);
    } else {
        $stmt = $conn->prepare('INSERT INTO cart (equipment_id, user_id, borrow_amount) VALUES (?, ?, ?)');
        $stmt->bind_param('iii', $equipment_id, $user_id, $borrow_amount);
    }
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'เพิ่มลงตะกร้าสำเร็จ']);
    } else {
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการบันทึกข้อมูล: ' . $stmt->error]);
    }
    $stmt->close();
    exit();
}

// ดึงข้อมูลอุปกรณ์ในตะกร้าทั้งหมด (GET request)
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    ensureEquipmentAssetKindColumn($conn);
    ensureEquipmentFixedReturnAtColumn($conn);
    ensureCartReturnAtColumn($conn);

    // ตรวจสอบ user_id จาก session หรือ query parameter
    $user_id = $_SESSION['user_id'] ?? $_GET['user_id'] ?? null;
    $user_id = intval($user_id);
    
    if (!$user_id || $user_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบ', 'cart' => []]);
        exit();
    }
    
        // ดึงข้อมูลตะกร้าของ user นี้เท่านั้น
        // Include equipment.type and equipment.price so UI can show totals
        $sql = "SELECT c.id,
               c.equipment_id,
               c.borrow_amount,
               c.return_date,
             c.return_at,
               e.name,
               e.type,
             e.asset_kind,
             e.fixed_return_at,
               e.price,
               e.image,
               e.total_amount,
               e.borrowed_amount,
               e.remaining_amount
            FROM cart c
            JOIN equipment e ON c.equipment_id = e.id
            WHERE c.user_id = ?
            ORDER BY c.id DESC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $cart = [];
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $row['is_return_locked'] = (!empty($row['fixed_return_at']) && strval($row['asset_kind'] ?? '') === 'ชุดอุปกรณ์แลป') ? 1 : 0;
            $cart[] = $row;
        }
    }
    echo json_encode($cart);
}
