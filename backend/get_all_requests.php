<?php
session_start();
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST');
header('Access-Control-Allow-Headers: Content-Type');

require_once 'config.php';
require_once 'admin_functions.php';

// Ensure newer schema fields exist (best-effort)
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

function ensureSettingsTable(mysqli $conn): void {
    $conn->query(
        "CREATE TABLE IF NOT EXISTS system_settings (\n"
        . "  setting_key VARCHAR(100) NOT NULL PRIMARY KEY,\n"
        . "  setting_value TEXT NULL,\n"
        . "  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP\n"
        . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
    );
}

function ensureCleanupTermsTable(mysqli $conn): void {
    $conn->query(
        "CREATE TABLE IF NOT EXISTS cleanup_terms (\n"
        . "  id INT AUTO_INCREMENT PRIMARY KEY,\n"
        . "  name VARCHAR(100) NOT NULL,\n"
        . "  start_date DATE NOT NULL,\n"
        . "  end_date DATE NOT NULL,\n"
        . "  cleaned_at DATETIME NULL,\n"
        . "  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,\n"
        . "  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,\n"
        . "  INDEX idx_range (start_date, end_date),\n"
        . "  INDEX idx_cleaned_at (cleaned_at)\n"
        . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
    );
}

function getSetting(mysqli $conn, string $key, $default = null) {
    $stmt = $conn->prepare('SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1');
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $res->num_rows > 0) {
        $row = $res->fetch_assoc();
        return $row['setting_value'];
    }
    return $default;
}

function setSetting(mysqli $conn, string $key, string $value): void {
    $stmt = $conn->prepare('REPLACE INTO system_settings (setting_key, setting_value) VALUES (?, ?)');
    $stmt->bind_param('ss', $key, $value);
    $stmt->execute();
}

function normalizeInt($value, int $default, int $min, int $max): int {
    if ($value === null || $value === '') return $default;
    $intValue = intval($value);
    if ($intValue < $min) return $min;
    if ($intValue > $max) return $max;
    return $intValue;
}

function normalizeBool($value, bool $default): bool {
    if ($value === null) return $default;
    if (is_bool($value)) return $value;
    $str = strtolower(trim(strval($value)));
    if (in_array($str, ['1', 'true', 'yes', 'on'], true)) return true;
    if (in_array($str, ['0', 'false', 'no', 'off'], true)) return false;
    return $default;
}

function normalizeCleanupMode($value, string $default = 'days'): string {
    $mode = strtolower(trim(strval($value ?? '')));
    if ($mode === 'term') return 'term';
    if ($mode === 'days') return 'days';
    return $default;
}

function tableExists(mysqli $conn, string $tableName): bool {
    $sql = "SELECT 1
        FROM information_schema.tables
        WHERE table_schema = DATABASE() AND table_name = ?
        LIMIT 1";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('s', $tableName);
    $stmt->execute();
    $res = $stmt->get_result();
    return $res && $res->num_rows > 0;
}

function runCleanupForStatus(mysqli $conn, string $status, int $days): int {
    if ($days <= 0) return 0;

    $days = max(0, intval($days));
    // MariaDB/MySQL prepared statements may fail with parameter markers inside INTERVAL.
    // Inline the validated integer day count to avoid SQL syntax errors near '?'.
    $cutoffExpr = "DATE_SUB(NOW(), INTERVAL {$days} DAY)";

    $hasCredit = tableExists($conn, 'credit_transactions');
    $hasDetails = tableExists($conn, 'borrow_request_details');

    $conn->begin_transaction();
    try {
        if ($hasCredit) {
            $sqlUpdateCredit = "UPDATE credit_transactions ct\n"
                . "JOIN borrow_requests br ON ct.request_id = br.id\n"
                . "JOIN (\n"
                . "  SELECT user_id, created_at\n"
                . "  FROM borrow_requests\n"
                . "  GROUP BY user_id, created_at\n"
                . "  HAVING SUM(CASE WHEN status <> ? THEN 1 ELSE 0 END) = 0\n"
                . "     AND MAX(updated_at) < {$cutoffExpr}\n"
                . ") g ON br.user_id = g.user_id AND br.created_at = g.created_at\n"
                . "SET ct.request_id = NULL";
            $stmt = $conn->prepare($sqlUpdateCredit);
            $stmt->bind_param('s', $status);
            $stmt->execute();
        }

        if ($hasDetails) {
            $sqlDeleteDetails = "DELETE brd FROM borrow_request_details brd\n"
                . "JOIN borrow_requests br ON brd.request_id = br.id\n"
                . "JOIN (\n"
                . "  SELECT user_id, created_at\n"
                . "  FROM borrow_requests\n"
                . "  GROUP BY user_id, created_at\n"
                . "  HAVING SUM(CASE WHEN status <> ? THEN 1 ELSE 0 END) = 0\n"
                . "     AND MAX(updated_at) < {$cutoffExpr}\n"
                . ") g ON br.user_id = g.user_id AND br.created_at = g.created_at";
            $stmt = $conn->prepare($sqlDeleteDetails);
            $stmt->bind_param('s', $status);
            $stmt->execute();
        }

        $sqlDeleteRequests = "DELETE br FROM borrow_requests br\n"
            . "JOIN (\n"
            . "  SELECT user_id, created_at\n"
            . "  FROM borrow_requests\n"
            . "  GROUP BY user_id, created_at\n"
            . "  HAVING SUM(CASE WHEN status <> ? THEN 1 ELSE 0 END) = 0\n"
            . "     AND MAX(updated_at) < {$cutoffExpr}\n"
            . ") g ON br.user_id = g.user_id AND br.created_at = g.created_at";
        $stmt = $conn->prepare($sqlDeleteRequests);
        $stmt->bind_param('s', $status);
        $stmt->execute();
        $rowsDeleted = $stmt->affected_rows;

        $conn->commit();
        return $rowsDeleted;
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

function runCleanupForTermRange(mysqli $conn, string $startDate, string $endDate): int {
    $startDt = $startDate . ' 00:00:00';
    $endDt = $endDate . ' 23:59:59';

    $hasCredit = tableExists($conn, 'credit_transactions');
    $hasDetails = tableExists($conn, 'borrow_request_details');

    $conn->begin_transaction();
    try {
        if ($hasCredit) {
            $sqlUpdateCredit = "UPDATE credit_transactions ct\n"
                . "JOIN borrow_requests br ON ct.request_id = br.id\n"
                . "JOIN (\n"
                . "  SELECT user_id, created_at\n"
                . "  FROM borrow_requests\n"
                . "  WHERE created_at BETWEEN ? AND ?\n"
                . "  GROUP BY user_id, created_at\n"
                . "  HAVING SUM(CASE WHEN status NOT IN ('returned','rejected') THEN 1 ELSE 0 END) = 0\n"
                . ") g ON br.user_id = g.user_id AND br.created_at = g.created_at\n"
                . "SET ct.request_id = NULL";
            $stmt = $conn->prepare($sqlUpdateCredit);
            $stmt->bind_param('ss', $startDt, $endDt);
            $stmt->execute();
        }

        if ($hasDetails) {
            $sqlDeleteDetails = "DELETE brd FROM borrow_request_details brd\n"
                . "JOIN borrow_requests br ON brd.request_id = br.id\n"
                . "JOIN (\n"
                . "  SELECT user_id, created_at\n"
                . "  FROM borrow_requests\n"
                . "  WHERE created_at BETWEEN ? AND ?\n"
                . "  GROUP BY user_id, created_at\n"
                . "  HAVING SUM(CASE WHEN status NOT IN ('returned','rejected') THEN 1 ELSE 0 END) = 0\n"
                . ") g ON br.user_id = g.user_id AND br.created_at = g.created_at";
            $stmt = $conn->prepare($sqlDeleteDetails);
            $stmt->bind_param('ss', $startDt, $endDt);
            $stmt->execute();
        }

        $sqlDeleteRequests = "DELETE br FROM borrow_requests br\n"
            . "JOIN (\n"
            . "  SELECT user_id, created_at\n"
            . "  FROM borrow_requests\n"
            . "  WHERE created_at BETWEEN ? AND ?\n"
            . "  GROUP BY user_id, created_at\n"
            . "  HAVING SUM(CASE WHEN status NOT IN ('returned','rejected') THEN 1 ELSE 0 END) = 0\n"
            . ") g ON br.user_id = g.user_id AND br.created_at = g.created_at";
        $stmt = $conn->prepare($sqlDeleteRequests);
        $stmt->bind_param('ss', $startDt, $endDt);
        $stmt->execute();
        $rowsDeleted = $stmt->affected_rows;

        $conn->commit();
        return $rowsDeleted;
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

function maybeRunAutoCleanup(mysqli $conn): void {
    ensureSettingsTable($conn);

    $enabled = normalizeBool(getSetting($conn, 'auto_cleanup_enabled', '0'), false);
    if (!$enabled) return;

    $lastRun = strval(getSetting($conn, 'auto_cleanup_last_run_at', ''));
    $today = date('Y-m-d');
    if ($lastRun !== '' && substr($lastRun, 0, 10) === $today) {
        return; // already ran today
    }

    $mode = normalizeCleanupMode(getSetting($conn, 'auto_cleanup_mode', 'days'), 'days');

    if ($mode === 'term') {
        ensureCleanupTermsTable($conn);
        $termId = intval(getSetting($conn, 'auto_cleanup_term_id', '0'));
        if ($termId <= 0) return;

        $stmt = $conn->prepare('SELECT id, start_date, end_date, cleaned_at FROM cleanup_terms WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $termId);
        $stmt->execute();
        $res = $stmt->get_result();
        $term = $res ? $res->fetch_assoc() : null;
        if (!$term) return;

        if (!empty($term['cleaned_at'])) {
            return;
        }

        // Only auto-clean after term ended
        $today = date('Y-m-d');
        if (strval($today) <= strval($term['end_date'])) {
            return;
        }

        runCleanupForTermRange($conn, strval($term['start_date']), strval($term['end_date']));

        $stmt = $conn->prepare('UPDATE cleanup_terms SET cleaned_at = NOW() WHERE id = ?');
        $stmt->bind_param('i', $termId);
        $stmt->execute();

        setSetting($conn, 'auto_cleanup_last_run_at', date('c'));
        return;
    }

    // days mode
    $returnedDays = normalizeInt(getSetting($conn, 'auto_cleanup_returned_days', '365'), 365, 1, 3650);
    $rejectedDays = normalizeInt(getSetting($conn, 'auto_cleanup_rejected_days', '365'), 365, 1, 3650);

    runCleanupForStatus($conn, 'returned', $returnedDays);
    runCleanupForStatus($conn, 'rejected', $rejectedDays);

    setSetting($conn, 'auto_cleanup_last_run_at', date('c'));
}

function markOverdueRequests(mysqli $conn): void {
    // Ensure schema supports the new status (ignore failures for non-ENUM schemas)
    $conn->query("ALTER TABLE borrow_requests MODIFY status ENUM('pending','approved','borrowing','overdue','rejected','returned','cancelled') DEFAULT 'pending'");

    // Move borrowing -> overdue when past return_date
    // return_date is DATE in most setups
    $conn->query(
        "UPDATE borrow_requests "
        . "SET status = 'overdue', updated_at = NOW(), notification_read = 0 "
        . "WHERE status = 'borrowing' AND return_date IS NOT NULL AND return_date < CURDATE()"
    );
}

function autoRejectExpiredApprovedRequests(mysqli $conn, int $days): void {
    $days = max(1, intval($days));
    $reason = 'เกินกำหนดวันนัดหมายรับอุปกรณ์';
    $reasonSql = $conn->real_escape_string($reason);

    // Use updated_at as approval timestamp (set on status updates); fallback to created_at.
    $cutoffExpr = "DATE_SUB(NOW(), INTERVAL {$days} DAY)";
    $groupsSubquery = "SELECT user_id, created_at\n"
        . "FROM borrow_requests\n"
        . "WHERE status = 'approved'\n"
        . "GROUP BY user_id, created_at\n"
        . "HAVING MAX(COALESCE(updated_at, created_at)) < {$cutoffExpr}";

    // Short-circuit quickly if no matches.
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
                . "JOIN users u ON u.id = br.user_id\n"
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
        throw $e;
    }
}

try {
    // ตรวจสอบสิทธิ์ admin
    requireAdmin($conn);

    // Auto cleanup old returned/rejected requests (runs at most once per day)
    try {
        maybeRunAutoCleanup($conn);
    } catch (Throwable $e) {
        // Best-effort: never break the main list API
        error_log('[get_all_requests] maybeRunAutoCleanup failed: ' . $e->getMessage());
    }

    // Auto mark overdue requests before returning list
    try {
        markOverdueRequests($conn);
    } catch (Throwable $e) {
        error_log('[get_all_requests] markOverdueRequests failed: ' . $e->getMessage());
    }

    // Auto reject approved requests that were not picked up within 3 days
    try {
        autoRejectExpiredApprovedRequests($conn, 3);
    } catch (Throwable $e) {
        // Best-effort: never break the main list API
        error_log('[get_all_requests] autoRejectExpiredApprovedRequests failed: ' . $e->getMessage());
    }
    
    // ดึงข้อมูลคำขอยืมทั้งหมด พร้อมข้อมูลผู้ใช้และอุปกรณ์
    $sql = "
        SELECT 
            br.id,
            br.user_id,
            br.equipment_id,
            br.borrow_amount,
            br.borrow_date,
            br.return_date,
            br.return_at,
            br.status,
            br.remarks,
            br.created_at,
            br.updated_at,
            u.username,
            u.student_id,
            u.first_name,
            u.last_name,
            u.email,
            u.phone,
            e.name as equipment_name,
            e.type as equipment_type,
            e.asset_kind as equipment_asset_kind,
            e.fixed_return_at as equipment_fixed_return_at,
            e.price,
            e.image as equipment_image
        FROM borrow_requests br
        LEFT JOIN users u ON br.user_id = u.id
        LEFT JOIN equipment e ON br.equipment_id = e.id
        ORDER BY br.created_at DESC
    ";
    
    $result = $conn->query($sql);
    
    if ($result === false) {
        throw new Exception("Database query failed: " . $conn->error);
    }
    
    $requests = [];
    $requestGroups = [];
    
    // จัดกลุ่มคำขอตาม created_at timestamp เพื่อรวมอุปกรณ์หลายชิ้นในคำขอเดียว
    while ($row = $result->fetch_assoc()) {
        $timestamp = $row['created_at'];
        $userId = $row['user_id'];
        $groupKey = $userId . '_' . $timestamp; // ใช้ user_id + timestamp เป็น key
        
        if (!isset($requestGroups[$groupKey])) {
            // สร้างข้อมูลผู้ใช้
            $full_name = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
            $user_name = $full_name ?: ($row['username'] ?? 'ไม่ระบุชื่อ');
            
            $requestGroups[$groupKey] = [
                'id' => $row['id'], // ใช้ ID ของคำขอแรกเป็น group ID
                'user_id' => $row['user_id'],
                'user_name' => $user_name,
                'username' => $row['username'],
                'student_id' => $row['student_id'],
                'first_name' => $row['first_name'],
                'last_name' => $row['last_name'],
                'email' => $row['email'],
                'phone' => $row['phone'],
                'status' => $row['status'],
                'remarks' => $row['remarks'],
                'created_at' => $row['created_at'],
                'updated_at' => $row['updated_at'],
                'borrow_date' => $row['borrow_date'],
                'return_date' => $row['return_date'],
                'return_at' => $row['return_at'],
                'return_locked' => 0,
                'has_lab_kit' => 0,
                'items' => []
            ];
        }
        
        // เพิ่มอุปกรณ์เข้าในกลุ่ม (ถ้ามี)
        if ($row['equipment_id']) {
            $assetKind = strval($row['equipment_asset_kind'] ?? '');
            $fixedReturnAt = $row['equipment_fixed_return_at'] ?? null;
            if ($assetKind === 'ชุดอุปกรณ์แลป') {
                $requestGroups[$groupKey]['has_lab_kit'] = 1;
                if (!empty($fixedReturnAt)) {
                    $requestGroups[$groupKey]['return_locked'] = 1;
                }
            }
            $requestGroups[$groupKey]['items'][] = [
                'equipment_id' => $row['equipment_id'],
                'name' => $row['equipment_name'],
                'type' => $row['equipment_type'],
                'asset_kind' => $row['equipment_asset_kind'] ?? null,
                'fixed_return_at' => $row['equipment_fixed_return_at'] ?? null,
                'image' => $row['equipment_image'],
                'quantity' => intval($row['borrow_amount'] ?? 1),
                'price' => floatval($row['price'] ?? 0)
            ];
        }
    }
    
    // แปลงเป็น array และเรียงลำดับ
    $requests = array_values($requestGroups);
    
    // เรียงลำดับตามวันที่สร้างใหม่ก่อน
    usort($requests, function($a, $b) {
        return strtotime($b['created_at']) - strtotime($a['created_at']);
    });
    
    // สถิติ
    $stats = [
        'total' => count($requests),
        'pending' => 0,
        'approved' => 0,
        'borrowing' => 0,
        'overdue' => 0,
        'rejected' => 0,
        'returned' => 0,
        'cancelled' => 0
    ];
    
    foreach ($requests as $request) {
        if (isset($stats[$request['status']])) {
            $stats[$request['status']]++;
        }
    }
    
    echo json_encode([
        'success' => true,
        'requests' => $requests,
        'stats' => $stats,
        'total' => count($requests),
        'message' => 'ดึงข้อมูลสำเร็จ'
    ], JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'requests' => [],
        'stats' => [
            'total' => 0,
            'pending' => 0,
            'approved' => 0,
            'borrowing' => 0,
            'overdue' => 0,
            'rejected' => 0,
            'returned' => 0,
            'cancelled' => 0
        ]
    ], JSON_UNESCAPED_UNICODE);
}

$conn->close();
?>
