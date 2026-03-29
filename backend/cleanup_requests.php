<?php
session_start();
header('Content-Type: application/json');

// CORS (allow credentials when called from dev servers)
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Credentials: true');
} else {
    header('Access-Control-Allow-Origin: *');
}
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/admin_functions.php';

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

function parseIsoDate(string $value): ?string {
    $raw = trim($value);
    if ($raw === '') return null;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) return null;
    return $raw;
}

function computeEligibleCounts(mysqli $conn, string $status, int $days): array {
    $days = max(0, intval($days));
    // MariaDB/MySQL prepared statements do not reliably support parameter markers inside
    // INTERVAL expressions like INTERVAL ? DAY. Inline the validated integer instead.
    $cutoffExpr = "DATE_SUB(NOW(), INTERVAL {$days} DAY)";
    $sql = "SELECT\n"
        . "  COUNT(*) AS rows_to_delete,\n"
        . "  COUNT(DISTINCT CONCAT(br.user_id, '|', br.created_at)) AS groups_to_delete\n"
        . "FROM borrow_requests br\n"
        . "JOIN (\n"
        . "  SELECT user_id, created_at\n"
        . "  FROM borrow_requests\n"
        . "  GROUP BY user_id, created_at\n"
        . "  HAVING SUM(CASE WHEN status <> ? THEN 1 ELSE 0 END) = 0\n"
        . "     AND MAX(updated_at) < {$cutoffExpr}\n"
        . ") g ON br.user_id = g.user_id AND br.created_at = g.created_at";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('s', $status);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    return [
        'rows' => intval($row['rows_to_delete'] ?? 0),
        'groups' => intval($row['groups_to_delete'] ?? 0)
    ];
}

function computeEligibleCountsForTerm(mysqli $conn, string $startDate, string $endDate): array {
    // created_at is TIMESTAMP; use inclusive datetime range
    $startDt = $startDate . ' 00:00:00';
    $endDt = $endDate . ' 23:59:59';

    $sql = "SELECT\n"
        . "  COUNT(*) AS rows_to_delete,\n"
        . "  COUNT(DISTINCT CONCAT(br.user_id, '|', br.created_at)) AS groups_to_delete\n"
        . "FROM borrow_requests br\n"
        . "JOIN (\n"
        . "  SELECT user_id, created_at\n"
        . "  FROM borrow_requests\n"
        . "  WHERE created_at BETWEEN ? AND ?\n"
        . "  GROUP BY user_id, created_at\n"
        . "  HAVING SUM(CASE WHEN status NOT IN ('returned','rejected') THEN 1 ELSE 0 END) = 0\n"
        . ") g ON br.user_id = g.user_id AND br.created_at = g.created_at";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ss', $startDt, $endDt);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    return [
        'rows' => intval($row['rows_to_delete'] ?? 0),
        'groups' => intval($row['groups_to_delete'] ?? 0)
    ];
}

function runCleanupForStatus(mysqli $conn, string $status, int $days, bool $dryRun): array {
    if ($days <= 0) {
        return ['status' => $status, 'days' => $days, 'dry_run' => $dryRun, 'groups_deleted' => 0, 'rows_deleted' => 0];
    }

    $days = max(0, intval($days));
    $cutoffExpr = "DATE_SUB(NOW(), INTERVAL {$days} DAY)";

    $counts = computeEligibleCounts($conn, $status, $days);

    if ($dryRun || $counts['rows'] === 0) {
        return [
            'status' => $status,
            'days' => $days,
            'dry_run' => $dryRun,
            'groups_deleted' => 0,
            'rows_deleted' => 0,
            'eligible_groups' => $counts['groups'],
            'eligible_rows' => $counts['rows']
        ];
    }

    $hasCredit = tableExists($conn, 'credit_transactions');
    $hasDetails = tableExists($conn, 'borrow_request_details');

    // Wrap per-status cleanup in transaction
    $conn->begin_transaction();
    try {
        if ($hasCredit) {
            // Null out credit_transactions.request_id for rows we are about to delete (init.sql may not have FK)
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
            // Delete any details bound to the borrow_requests rows being deleted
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

        return [
            'status' => $status,
            'days' => $days,
            'dry_run' => $dryRun,
            'eligible_groups' => $counts['groups'],
            'eligible_rows' => $counts['rows'],
            'groups_deleted' => $counts['groups'],
            'rows_deleted' => $rowsDeleted
        ];

    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

function runCleanupForTerm(mysqli $conn, int $termId, string $startDate, string $endDate, bool $dryRun): array {
    $counts = computeEligibleCountsForTerm($conn, $startDate, $endDate);

    if ($dryRun) {
        return [
            'term_id' => $termId,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'dry_run' => $dryRun,
            'eligible_groups' => $counts['groups'],
            'eligible_rows' => $counts['rows'],
            'groups_deleted' => 0,
            'rows_deleted' => 0
        ];
    }

    if ($counts['rows'] === 0) {
        // Nothing to delete, but we still mark term as cleaned on a real run.
        $stmt = $conn->prepare('UPDATE cleanup_terms SET cleaned_at = NOW() WHERE id = ?');
        $stmt->bind_param('i', $termId);
        $stmt->execute();

        return [
            'term_id' => $termId,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'dry_run' => false,
            'eligible_groups' => $counts['groups'],
            'eligible_rows' => $counts['rows'],
            'groups_deleted' => 0,
            'rows_deleted' => 0
        ];
    }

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

        // Mark term cleaned
        $stmt = $conn->prepare('UPDATE cleanup_terms SET cleaned_at = NOW() WHERE id = ?');
        $stmt->bind_param('i', $termId);
        $stmt->execute();

        $conn->commit();

        return [
            'term_id' => $termId,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'dry_run' => $dryRun,
            'eligible_groups' => $counts['groups'],
            'eligible_rows' => $counts['rows'],
            'groups_deleted' => $counts['groups'],
            'rows_deleted' => $rowsDeleted
        ];

    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

function listCleanupTerms(mysqli $conn): array {
    ensureCleanupTermsTable($conn);
    $terms = [];
    $res = $conn->query('SELECT id, name, start_date, end_date, cleaned_at, created_at, updated_at FROM cleanup_terms ORDER BY start_date DESC, id DESC');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $terms[] = $row;
        }
    }
    return $terms;
}

function saveCleanupTerm(mysqli $conn, array $payload): array {
    ensureCleanupTermsTable($conn);
    $termId = intval($payload['term_id'] ?? 0);
    $name = trim(strval($payload['name'] ?? ''));
    $start = parseIsoDate(strval($payload['start_date'] ?? ''));
    $end = parseIsoDate(strval($payload['end_date'] ?? ''));
    if ($name === '') {
        throw new Exception('กรุณากรอกชื่อเทอม');
    }
    if (!$start || !$end) {
        throw new Exception('กรุณากรอกวันเริ่ม/สิ้นสุด (รูปแบบ YYYY-MM-DD)');
    }
    if ($start > $end) {
        throw new Exception('วันเริ่มต้นต้องไม่มากกว่าวันสิ้นสุด');
    }

    if ($termId > 0) {
        $stmt = $conn->prepare('UPDATE cleanup_terms SET name = ?, start_date = ?, end_date = ? WHERE id = ?');
        $stmt->bind_param('sssi', $name, $start, $end, $termId);
        $stmt->execute();
    } else {
        $stmt = $conn->prepare('INSERT INTO cleanup_terms (name, start_date, end_date) VALUES (?, ?, ?)');
        $stmt->bind_param('sss', $name, $start, $end);
        $stmt->execute();
        $termId = intval($stmt->insert_id);
    }

    $stmt = $conn->prepare('SELECT id, name, start_date, end_date, cleaned_at, created_at, updated_at FROM cleanup_terms WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $termId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    if (!$row) {
        throw new Exception('บันทึกเทอมไม่สำเร็จ');
    }
    return $row;
}

function deleteCleanupTerm(mysqli $conn, int $termId): void {
    ensureCleanupTermsTable($conn);
    $stmt = $conn->prepare('DELETE FROM cleanup_terms WHERE id = ?');
    $stmt->bind_param('i', $termId);
    $stmt->execute();
}

function getCleanupSettings(mysqli $conn): array {
    ensureSettingsTable($conn);

    $enabled = normalizeBool(getSetting($conn, 'auto_cleanup_enabled', '0'), false);
    $mode = normalizeCleanupMode(getSetting($conn, 'auto_cleanup_mode', 'days'), 'days');
    $termId = intval(getSetting($conn, 'auto_cleanup_term_id', '0'));
    $returnedDays = normalizeInt(getSetting($conn, 'auto_cleanup_returned_days', '365'), 365, 1, 3650);
    $rejectedDays = normalizeInt(getSetting($conn, 'auto_cleanup_rejected_days', '365'), 365, 1, 3650);
    $lastRunAt = getSetting($conn, 'auto_cleanup_last_run_at', '');

    return [
        'enabled' => $enabled,
        'mode' => $mode,
        'term_id' => $termId > 0 ? $termId : null,
        'returned_days' => $returnedDays,
        'rejected_days' => $rejectedDays,
        'last_run_at' => $lastRunAt
    ];
}

function saveCleanupSettings(mysqli $conn, array $payload): array {
    ensureSettingsTable($conn);

    $enabled = normalizeBool($payload['enabled'] ?? null, false);
    $mode = normalizeCleanupMode($payload['mode'] ?? null, 'days');
    $termId = intval($payload['term_id'] ?? 0);
    $returnedDays = normalizeInt($payload['returned_days'] ?? null, 365, 1, 3650);
    $rejectedDays = normalizeInt($payload['rejected_days'] ?? null, 365, 1, 3650);

    setSetting($conn, 'auto_cleanup_enabled', $enabled ? '1' : '0');
    setSetting($conn, 'auto_cleanup_mode', $mode);
    setSetting($conn, 'auto_cleanup_term_id', strval($termId));
    setSetting($conn, 'auto_cleanup_returned_days', strval($returnedDays));
    setSetting($conn, 'auto_cleanup_rejected_days', strval($rejectedDays));

    return getCleanupSettings($conn);
}

function runCleanup(mysqli $conn, int $returnedDays, int $rejectedDays, bool $dryRun): array {
    $resultReturned = runCleanupForStatus($conn, 'returned', $returnedDays, $dryRun);
    $resultRejected = runCleanupForStatus($conn, 'rejected', $rejectedDays, $dryRun);

    return [
        'dry_run' => $dryRun,
        'returned' => $resultReturned,
        'rejected' => $resultRejected,
        'total_rows_deleted' => intval(($resultReturned['rows_deleted'] ?? 0) + ($resultRejected['rows_deleted'] ?? 0))
    ];
}

function runCleanupByMode(mysqli $conn, array $payload): array {
    $settings = getCleanupSettings($conn);
    $mode = normalizeCleanupMode($payload['mode'] ?? $settings['mode'] ?? 'days', 'days');

    if ($mode === 'term') {
        ensureCleanupTermsTable($conn);
        $termId = intval($payload['term_id'] ?? ($settings['term_id'] ?? 0));
        if ($termId <= 0) {
            throw new Exception('กรุณาเลือกเทอม');
        }
        $stmt = $conn->prepare('SELECT id, name, start_date, end_date, cleaned_at FROM cleanup_terms WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $termId);
        $stmt->execute();
        $res = $stmt->get_result();
        $term = $res ? $res->fetch_assoc() : null;
        if (!$term) {
            throw new Exception('ไม่พบเทอมที่เลือก');
        }

        $dryRun = normalizeBool($payload['dry_run'] ?? null, false);
        $termRun = runCleanupForTerm($conn, $termId, strval($term['start_date']), strval($term['end_date']), $dryRun);

        // Re-fetch term for latest cleaned_at
        $stmt = $conn->prepare('SELECT id, name, start_date, end_date, cleaned_at FROM cleanup_terms WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $termId);
        $stmt->execute();
        $res = $stmt->get_result();
        $termAfter = $res ? $res->fetch_assoc() : null;
        if ($termAfter) {
            $term = $termAfter;
        }
        return [
            'mode' => 'term',
            'dry_run' => $dryRun,
            'term' => array_merge($term, $termRun),
            'total_rows_deleted' => intval($termRun['rows_deleted'] ?? 0)
        ];
    }

    // days mode
    $returnedDays = normalizeInt($payload['returned_days'] ?? $settings['returned_days'], $settings['returned_days'], 1, 3650);
    $rejectedDays = normalizeInt($payload['rejected_days'] ?? $settings['rejected_days'], $settings['rejected_days'], 1, 3650);
    $dryRun = normalizeBool($payload['dry_run'] ?? null, false);

    $run = runCleanup($conn, $returnedDays, $rejectedDays, $dryRun);
    $run['mode'] = 'days';
    return $run;
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        echo json_encode(['success' => true]);
        exit;
    }

    requireAdmin($conn);

    ensureSettingsTable($conn);

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $settings = getCleanupSettings($conn);
        echo json_encode(['success' => true, 'settings' => $settings], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $raw = file_get_contents('php://input');
    $payload = json_decode($raw, true);
    if (!is_array($payload)) {
        $payload = [];
    }

    $action = strval($payload['action'] ?? '');

    if ($action === 'save') {
        $settings = saveCleanupSettings($conn, $payload);
        echo json_encode(['success' => true, 'settings' => $settings, 'message' => 'บันทึกการตั้งค่าเรียบร้อย'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'list_terms') {
        $terms = listCleanupTerms($conn);
        echo json_encode(['success' => true, 'terms' => $terms], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'save_term') {
        $term = saveCleanupTerm($conn, $payload);
        echo json_encode(['success' => true, 'term' => $term, 'terms' => listCleanupTerms($conn), 'message' => 'บันทึกเทอมเรียบร้อย'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'delete_term') {
        $termId = intval($payload['term_id'] ?? 0);
        if ($termId <= 0) throw new Exception('กรุณาระบุเทอม');
        deleteCleanupTerm($conn, $termId);
        echo json_encode(['success' => true, 'terms' => listCleanupTerms($conn), 'message' => 'ลบเทอมเรียบร้อย'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'run') {
        $run = runCleanupByMode($conn, $payload);
        $dryRun = normalizeBool($payload['dry_run'] ?? null, false);
        if (!$dryRun) {
            setSetting($conn, 'auto_cleanup_last_run_at', date('c'));
        }
        $settings = getCleanupSettings($conn);

        echo json_encode([
            'success' => true,
            'settings' => $settings,
            'run' => $run,
            'message' => $dryRun ? 'คำนวณรายการที่จะลบ (ยังไม่ลบจริง)' : 'ลบข้อมูลคำขอเก่าเรียบร้อย'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Default: return settings
    $settings = getCleanupSettings($conn);
    echo json_encode(['success' => true, 'settings' => $settings], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}

$conn->close();
