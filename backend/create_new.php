<?php
require_once 'config.php';
header('Content-Type: application/json');

function ensureEquipmentNameEnColumn(mysqli $conn): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;

    $dbRes = $conn->query('SELECT DATABASE() AS db');
    if (!$dbRes) return;
    $dbRow = $dbRes->fetch_assoc();
    $dbName = $dbRow['db'] ?? null;
    if (!$dbName) return;

    $stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'equipment' AND COLUMN_NAME = 'name_en'");
    if (!$stmt) return;
    $stmt->bind_param('s', $dbName);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    if (intval($row['cnt'] ?? 0) === 0) {
        // Optional English name for bilingual search
        $conn->query("ALTER TABLE equipment ADD COLUMN name_en VARCHAR(255) NULL AFTER name");
    }
}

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
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    if (intval($row['cnt'] ?? 0) === 0) {
        // Classification: ครุภัณฑ์ (durable asset) / วัสดุ (consumable material)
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
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    if (intval($row['cnt'] ?? 0) === 0) {
        // For special categories where the return date/time must be fixed.
        $conn->query("ALTER TABLE equipment ADD COLUMN fixed_return_at DATETIME NULL AFTER asset_kind");
    }
}

function ensureEquipmentTypesTable(mysqli $conn): void {
    $conn->query(
        "CREATE TABLE IF NOT EXISTS equipment_types (\n"
        . "  id INT AUTO_INCREMENT PRIMARY KEY,\n"
        . "  name VARCHAR(255) NOT NULL UNIQUE,\n"
        . "  is_active TINYINT(1) NOT NULL DEFAULT 1,\n"
        . "  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP\n"
        . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
}

function syncEquipmentTypesFromEquipment(mysqli $conn): void {
    // Pull any existing equipment.type values into equipment_types
    $conn->query(
        "INSERT IGNORE INTO equipment_types (name) "
        . "SELECT DISTINCT type FROM equipment WHERE type IS NOT NULL AND type <> ''"
    );
}

function upsertEquipmentType(mysqli $conn, string $type): void {
    $t = trim($type);
    if ($t === '') return;
    $stmt = $conn->prepare('INSERT IGNORE INTO equipment_types (name, is_active) VALUES (?, 1)');
    if ($stmt) {
        $stmt->bind_param('s', $t);
        $stmt->execute();
        $stmt->close();
    }
    $stmt2 = $conn->prepare('UPDATE equipment_types SET is_active = 1 WHERE name = ?');
    if ($stmt2) {
        $stmt2->bind_param('s', $t);
        $stmt2->execute();
        $stmt2->close();
    }
}

// API: ดึงข้อมูลอุปกรณ์ทั้งหมด (สำหรับหน้า Create.html)
if (isset($_GET['action']) && $_GET['action'] === 'list') {
    ensureEquipmentNameEnColumn($conn);
    ensureEquipmentAssetKindColumn($conn);
    ensureEquipmentFixedReturnAtColumn($conn);
    $result = $conn->query("SELECT * FROM equipment ORDER BY id DESC");
    $equipment = [];
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $equipment[] = $row;
        }
    }
    echo json_encode($equipment);
    exit();
}

// API: ดึงรายการประเภทอุปกรณ์ (distinct) สำหรับ dropdown
if (isset($_GET['action']) && $_GET['action'] === 'types') {
    ensureEquipmentTypesTable($conn);
    syncEquipmentTypesFromEquipment($conn);
    $result = $conn->query("SELECT name FROM equipment_types WHERE is_active = 1 ORDER BY name ASC");
    $types = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            if (!empty($row['name'])) $types[] = $row['name'];
        }
    }
    echo json_encode($types);
    exit();
}

// API: ดึงรายการประเภทอุปกรณ์พร้อมจำนวนรายการ (สำหรับหน้าจัดการประเภท)
if (isset($_GET['action']) && $_GET['action'] === 'types_with_counts') {
    ensureEquipmentTypesTable($conn);
    syncEquipmentTypesFromEquipment($conn);
    $result = $conn->query(
        "SELECT et.name AS type, COUNT(e.id) AS cnt "
        . "FROM equipment_types et "
        . "LEFT JOIN equipment e ON e.type = et.name "
        . "WHERE et.is_active = 1 "
        . "GROUP BY et.name "
        . "ORDER BY et.name ASC"
    );
    $rows = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = [
                'type' => $row['type'],
                'count' => intval($row['cnt'] ?? 0)
            ];
        }
    }
    echo json_encode($rows);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => true, 'message' => 'Method Not Allowed']);
    exit();
}

// ตรวจสอบว่าเป็น JSON request สำหรับการลบหรือไม่
$input = file_get_contents('php://input');
$jsonData = json_decode($input, true);

// จัดการประเภทอุปกรณ์ (rename/merge/delete)
if ($jsonData && isset($jsonData['action']) && in_array($jsonData['action'], ['add_type', 'rename_type', 'delete_type'], true)) {
    ensureEquipmentTypesTable($conn);
    syncEquipmentTypesFromEquipment($conn);

    if ($jsonData['action'] === 'add_type') {
        $newType = trim(strval($jsonData['type'] ?? ''));
        if ($newType === '') {
            echo json_encode(['success' => false, 'message' => 'กรุณาระบุประเภท']);
            exit();
        }
        upsertEquipmentType($conn, $newType);
        echo json_encode(['success' => true, 'message' => 'เพิ่มประเภทสำเร็จ']);
        exit();
    }

    $oldType = trim(strval($jsonData['old_type'] ?? ''));
    if ($oldType === '') {
        echo json_encode(['success' => false, 'message' => 'กรุณาระบุประเภทเดิม']);
        exit();
    }

    if ($jsonData['action'] === 'rename_type') {
        $newType = trim(strval($jsonData['new_type'] ?? ''));
        if ($newType === '') {
            echo json_encode(['success' => false, 'message' => 'กรุณาระบุประเภทใหม่']);
            exit();
        }

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare('UPDATE equipment SET type = ? WHERE type = ?');
            if (!$stmt) throw new Exception('Database error');
            $stmt->bind_param('ss', $newType, $oldType);
            $stmt->execute();
            $affected = $stmt->affected_rows;
            $stmt->close();

            upsertEquipmentType($conn, $newType);

            $stmtDel = $conn->prepare('DELETE FROM equipment_types WHERE name = ?');
            if ($stmtDel) {
                $stmtDel->bind_param('s', $oldType);
                $stmtDel->execute();
                $stmtDel->close();
            }

            $conn->commit();
            echo json_encode(['success' => true, 'message' => 'อัปเดตประเภทสำเร็จ', 'affected_rows' => $affected]);
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการอัปเดตประเภท']);
        }
        exit();
    }

    // delete_type: ถ้ามีรายการใช้อยู่ ต้องย้ายไปประเภทใหม่ก่อน
    $countStmt = $conn->prepare('SELECT COUNT(*) AS cnt FROM equipment WHERE type = ?');
    $cnt = 0;
    if ($countStmt) {
        $countStmt->bind_param('s', $oldType);
        $countStmt->execute();
        $res = $countStmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $cnt = intval($row['cnt'] ?? 0);
        $countStmt->close();
    }

    $replacement = isset($jsonData['replacement_type']) ? trim(strval($jsonData['replacement_type'])) : '';
    if ($cnt > 0 && $replacement === '') {
        echo json_encode(['success' => false, 'message' => 'ประเภทนี้ถูกใช้งานอยู่ ต้องระบุประเภทใหม่เพื่อย้ายรายการ']);
        exit();
    }

    $conn->begin_transaction();
    try {
        $affected = 0;
        if ($replacement !== '') {
            $stmt = $conn->prepare('UPDATE equipment SET type = ? WHERE type = ?');
            if (!$stmt) throw new Exception('Database error');
            $stmt->bind_param('ss', $replacement, $oldType);
            $stmt->execute();
            $affected = $stmt->affected_rows;
            $stmt->close();
            upsertEquipmentType($conn, $replacement);
        }

        $stmtDel = $conn->prepare('DELETE FROM equipment_types WHERE name = ?');
        if ($stmtDel) {
            $stmtDel->bind_param('s', $oldType);
            $stmtDel->execute();
            $stmtDel->close();
        }

        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'ลบ/ย้ายประเภทสำเร็จ', 'affected_rows' => $affected]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการลบประเภท']);
    }
    exit();
}

// หากเป็น JSON request สำหรับการลบ
if ($jsonData && isset($jsonData['action']) && $jsonData['action'] === 'delete') {
    $equipmentId = intval($jsonData['id'] ?? 0);
    if ($equipmentId <= 0) {
        echo json_encode(['success' => false, 'message' => 'ID อุปกรณ์ไม่ถูกต้อง']);
        exit();
    }
    
    // ลบข้อมูลจากฐานข้อมูล
    $stmt = $conn->prepare('DELETE FROM equipment WHERE id = ?');
    $stmt->bind_param('i', $equipmentId);
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'ลบอุปกรณ์สำเร็จ']);
    } else {
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการลบ']);
    }
    $stmt->close();
    exit();
}

// หากไม่ใช่ JSON request ให้ทำการเพิ่ม/แก้ไขข้อมูลปกติ
ensureEquipmentNameEnColumn($conn);
ensureEquipmentAssetKindColumn($conn);
ensureEquipmentFixedReturnAtColumn($conn);
ensureEquipmentTypesTable($conn);
syncEquipmentTypesFromEquipment($conn);
$name = trim($_POST['equipment_name'] ?? '');
$name_en_raw = trim($_POST['equipment_name_en'] ?? '');
$name_en = $name_en_raw === '' ? null : $name_en_raw;
$type = trim($_POST['equipment_type'] ?? '');
upsertEquipmentType($conn, $type);
$assetKindRaw = trim($_POST['equipment_asset_kind'] ?? '');
$asset_kind = $assetKindRaw === '' ? 'วัสดุ' : $assetKindRaw;
$allowedAssetKinds = ['ครุภัณฑ์', 'วัสดุ', 'ชุดอุปกรณ์แลป'];
if (!in_array($asset_kind, $allowedAssetKinds, true)) {
    $asset_kind = 'วัสดุ';
}

$fixedReturnAtRaw = trim($_POST['fixed_return_at'] ?? '');
$fixed_return_at = $fixedReturnAtRaw === '' ? null : $fixedReturnAtRaw;

if ($asset_kind === 'ชุดอุปกรณ์แลป') {
    if ($fixed_return_at === null) {
        echo json_encode(['success' => false, 'message' => 'กรุณาระบุวัน-เวลาคืนสำหรับ “ชุดอุปกรณ์แลป”']);
        exit();
    }

    $ts = strtotime($fixed_return_at);
    if ($ts === false) {
        echo json_encode(['success' => false, 'message' => 'รูปแบบวัน-เวลาคืนไม่ถูกต้อง']);
        exit();
    }
    if ($ts <= time()) {
        echo json_encode(['success' => false, 'message' => 'วัน-เวลาคืนต้องเป็นเวลาในอนาคต']);
        exit();
    }

    // Normalize to MySQL DATETIME
    $fixed_return_at = date('Y-m-d H:i:s', $ts);
} else {
    // Non-lab-kit items should not keep a fixed return.
    $fixed_return_at = null;
}
$price = floatval($_POST['equipment_price'] ?? 0);
$total = intval($_POST['total_amount'] ?? 0);
$borrowed = intval($_POST['borrowed_amount'] ?? 0);
$remaining = intval($_POST['remaining_amount'] ?? 0);
$equipmentId = intval($_POST['equipment_id'] ?? 0);
$isUpdate = isset($_POST['update_equipment']) && $equipmentId > 0;

// Debug logging
error_log("Received data: name=$name, type=$type, asset_kind=$asset_kind, price=$price, total=$total, borrowed=$borrowed, remaining=$remaining, id=$equipmentId, isUpdate=" . ($isUpdate ? 'true' : 'false'));

// จัดการรูปภาพ
$image = '';
$imageUpdated = false;

if (isset($_FILES['equipment_image']) && $_FILES['equipment_image']['error'] === UPLOAD_ERR_OK) {
    $imgName = uniqid('eq_') . '_' . basename($_FILES['equipment_image']['name']);
    $targetPath = __DIR__ . '/uploads/' . $imgName;
    if (move_uploaded_file($_FILES['equipment_image']['tmp_name'], $targetPath)) {
        $image = $imgName;
        $imageUpdated = true;
    } else {
        echo json_encode(['success' => false, 'message' => 'อัปโหลดรูปภาพไม่สำเร็จ']);
        exit();
    }
} else if (!$isUpdate) {
    // เฉพาะการเพิ่มใหม่เท่านั้นที่จำเป็นต้องมีรูป
    echo json_encode(['success' => false, 'message' => 'กรุณาเลือกรูปภาพ']);
    exit();
}

// Validate
if ($name === '' || $total < 0 || $borrowed < 0 || $remaining < 0) {
    echo json_encode(['success' => false, 'message' => 'ข้อมูลไม่ครบถ้วนหรือไม่ถูกต้อง']);
    exit();
}

if ($isUpdate) {
    // UPDATE existing equipment
    if ($imageUpdated) {
        // อัปเดตรวมรูปภาพด้วย
        $stmt = $conn->prepare('UPDATE equipment SET name=?, name_en=?, type=?, asset_kind=?, fixed_return_at=?, price=?, image=?, total_amount=?, borrowed_amount=?, remaining_amount=? WHERE id=?');
        $stmt->bind_param('sssssdsiiii', $name, $name_en, $type, $asset_kind, $fixed_return_at, $price, $image, $total, $borrowed, $remaining, $equipmentId);
    } else {
        // อัปเดตไม่รวมรูปภาพ
        $stmt = $conn->prepare('UPDATE equipment SET name=?, name_en=?, type=?, asset_kind=?, fixed_return_at=?, price=?, total_amount=?, borrowed_amount=?, remaining_amount=? WHERE id=?');
        $stmt->bind_param('sssssdiiii', $name, $name_en, $type, $asset_kind, $fixed_return_at, $price, $total, $borrowed, $remaining, $equipmentId);
    }
    
    if ($stmt->execute()) {
        if ($stmt->affected_rows > 0) {
            echo json_encode(['success' => true, 'message' => 'อัปเดตข้อมูลอุปกรณ์สำเร็จ']);
        } else {
            echo json_encode(['success' => false, 'message' => 'ไม่พบอุปกรณ์ที่ต้องการอัปเดต']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการอัปเดต: ' . $stmt->error]);
    }
} else {
    // INSERT new equipment
    $stmt = $conn->prepare('INSERT INTO equipment (name, name_en, type, asset_kind, fixed_return_at, price, image, total_amount, borrowed_amount, remaining_amount) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->bind_param('sssssdsiii', $name, $name_en, $type, $asset_kind, $fixed_return_at, $price, $image, $total, $borrowed, $remaining);
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'เพิ่มข้อมูลอุปกรณ์สำเร็จ']);
    } else {
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการบันทึก: ' . $stmt->error]);
    }
}

$stmt->close();
?>
