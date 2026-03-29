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
        $conn->query("ALTER TABLE equipment ADD COLUMN fixed_return_at DATETIME NULL AFTER asset_kind");
    }
}

try {
    ensureEquipmentNameEnColumn($conn);
    ensureEquipmentAssetKindColumn($conn);
    ensureEquipmentFixedReturnAtColumn($conn);
    // รองรับทั้ง GET และ POST
    $input = file_get_contents('php://input');
    $jsonData = json_decode($input, true);
    
    $id = 0;
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $jsonData && isset($jsonData['id'])) {
        $id = intval($jsonData['id']);
    } else if (isset($_GET['id'])) {
        $id = intval($_GET['id']);
    }
    
    if ($id <= 0) {
        error_log('get_equipment.php: Invalid equipment id: ' . $id);
        echo json_encode(['success' => false, 'message' => 'Invalid equipment id']);
        exit();
    }

    // ดึงข้อมูลครบทุก field ที่ต้องการ
    $stmt = $conn->prepare("SELECT id, name, name_en, type, asset_kind, fixed_return_at, price, image, total_amount, borrowed_amount, remaining_amount FROM equipment WHERE id = ?");
    if (!$stmt) {
        error_log('get_equipment.php: Prepare failed: ' . $conn->error);
        echo json_encode(['success' => false, 'message' => 'Database error']);
        exit();
    }
    
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        echo json_encode([
            'success' => true,
            'data' => [
                'id' => $row['id'],
                'name' => $row['name'],
                'name_en' => $row['name_en'] ?? null,
                'type' => $row['type'],
                'asset_kind' => $row['asset_kind'] ?? 'วัสดุ',
                'fixed_return_at' => $row['fixed_return_at'] ?? null,
                'price' => $row['price'],
                'image_path' => $row['image'],
                'total_amount' => $row['total_amount'],
                'borrowed_amount' => $row['borrowed_amount'],
                'remaining_amount' => $row['remaining_amount']
            ]
        ]);
    } else {
        error_log('get_equipment.php: Not found id: ' . $id);
        echo json_encode(['success' => false, 'message' => 'Equipment not found']);
    }
    
    $stmt->close();
    $conn->close();
} catch(Exception $e) {
    error_log('get_equipment.php: Exception: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Exception: ' . $e->getMessage()]);
}
