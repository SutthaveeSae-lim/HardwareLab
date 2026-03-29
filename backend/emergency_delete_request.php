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
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    exit;
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/admin_functions.php';

function tableExists(mysqli $conn, string $tableName): bool {
    $sql = "SELECT 1
        FROM information_schema.tables
        WHERE table_schema = DATABASE() AND table_name = ?
        LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return false;
    $stmt->bind_param('s', $tableName);
    $stmt->execute();
    $res = $stmt->get_result();
    $stmt->close();
    return $res && $res->num_rows > 0;
}

function normalizeBool($value, bool $default): bool {
    if ($value === null) return $default;
    if (is_bool($value)) return $value;
    $str = strtolower(trim(strval($value)));
    if (in_array($str, ['1', 'true', 'yes', 'on'], true)) return true;
    if (in_array($str, ['0', 'false', 'no', 'off'], true)) return false;
    return $default;
}

try {
    requireAdmin($conn);

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        echo json_encode(['success' => false, 'message' => 'ข้อมูลไม่ถูกต้อง']);
        exit;
    }

    $requestId = intval($input['request_id'] ?? 0);
    $restoreStock = normalizeBool($input['restore_stock'] ?? null, true);
    $restoreCredit = normalizeBool($input['restore_credit'] ?? null, true);
    $reason = trim(strval($input['reason'] ?? ''));

    if ($requestId <= 0) {
        echo json_encode(['success' => false, 'message' => 'request_id ไม่ถูกต้อง']);
        exit;
    }

    $allowedStatuses = ['pending', 'approved', 'borrowing', 'overdue'];

    $conn->begin_transaction();
    try {
        $warnings = [];

        // Resolve group key
        $stmt = $conn->prepare('SELECT user_id, created_at FROM borrow_requests WHERE id = ? LIMIT 1 FOR UPDATE');
        $stmt->bind_param('i', $requestId);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if (!$row) {
            throw new Exception('ไม่พบคำขอ');
        }

        $userIdRaw = strval($row['user_id']);
        $userIdInt = intval($row['user_id']);
        $groupCreatedAt = strval($row['created_at']);

        // Best-effort: lock user credit row (some old/broken requests may reference missing users)
        $userFound = false;
        $userPk = null;
        $currentCredit = 0.0;
        if ($restoreCredit) {
            // 1) try by users.id (expected)
            if ($userIdInt > 0) {
                $stmt = $conn->prepare('SELECT id, credit FROM users WHERE id = ? LIMIT 1 FOR UPDATE');
                $stmt->bind_param('i', $userIdInt);
                $stmt->execute();
                $res = $stmt->get_result();
                $userRow = $res ? $res->fetch_assoc() : null;
                $stmt->close();
                if ($userRow) {
                    $userFound = true;
                    $userPk = intval($userRow['id']);
                    $currentCredit = floatval($userRow['credit'] ?? 0);
                }
            }

            // 2) fallback by student_id / username (in case borrow_requests.user_id stores another identifier)
            if (!$userFound && $userIdRaw !== '') {
                $stmt = $conn->prepare('SELECT id, credit FROM users WHERE student_id = ? OR username = ? LIMIT 1 FOR UPDATE');
                if ($stmt) {
                    $stmt->bind_param('ss', $userIdRaw, $userIdRaw);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    $userRow = $res ? $res->fetch_assoc() : null;
                    $stmt->close();
                    if ($userRow) {
                        $userFound = true;
                        $userPk = intval($userRow['id']);
                        $currentCredit = floatval($userRow['credit'] ?? 0);
                    }
                }
            }

            if (!$userFound) {
                $warnings[] = 'ไม่พบข้อมูลผู้ใช้ในตาราง users สำหรับคำขอนี้ (จะลบคำขอและคืนสต็อกให้ แต่จะไม่คืนเครดิต)';
                $restoreCredit = false;
            }
        }

        // Load all items in group + equipment price (lock rows)
        $items = [];
        $statusSet = [];
        $refundTotal = 0.0;

        $stmt = $conn->prepare(
            "SELECT br.id, br.status, br.equipment_id, br.borrow_amount, COALESCE(e.price, 0) AS price, COALESCE(e.name, '') AS equipment_name\n"
            . "FROM borrow_requests br\n"
            . "LEFT JOIN equipment e ON br.equipment_id = e.id\n"
            . "WHERE br.user_id = ? AND br.created_at = ?\n"
            . "FOR UPDATE"
        );
        $stmt->bind_param('ss', $userIdRaw, $groupCreatedAt);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($res && ($r = $res->fetch_assoc())) {
            $items[] = $r;
            $st = strval($r['status'] ?? '');
            $statusSet[$st] = true;
            $qty = intval($r['borrow_amount'] ?? 1);
            $price = floatval($r['price'] ?? 0);
            $refundTotal += ($price * $qty);
        }
        $stmt->close();

        if (count($items) === 0) {
            throw new Exception('ไม่พบรายการในคำขอ');
        }

        $statuses = array_keys($statusSet);
        foreach ($statuses as $st) {
            if (!in_array($st, $allowedStatuses, true)) {
                throw new Exception('คำขอนี้มีสถานะที่ไม่รองรับการลบฉุกเฉิน: ' . $st);
            }
        }

        // Restore stock
        if ($restoreStock) {
            $stmtUpdEq = $conn->prepare(
                'UPDATE equipment '
                . 'SET borrowed_amount = GREATEST(borrowed_amount - ?, 0), '
                . '    remaining_amount = remaining_amount + ? '
                . 'WHERE id = ?'
            );
            foreach ($items as $it) {
                $qty = intval($it['borrow_amount'] ?? 1);
                $eid = intval($it['equipment_id'] ?? 0);
                if ($eid <= 0 || $qty <= 0) continue;
                $stmtUpdEq->bind_param('iii', $qty, $qty, $eid);
                $stmtUpdEq->execute();
            }
            $stmtUpdEq->close();
        }

        // Restore credit (single aggregated transaction)
        $newCredit = $currentCredit;
        if ($restoreCredit && $refundTotal > 0 && $userFound && $userPk !== null) {
            $newCredit = $currentCredit + $refundTotal;
            $stmt = $conn->prepare('UPDATE users SET credit = ? WHERE id = ?');
            $stmt->bind_param('di', $newCredit, $userPk);
            $stmt->execute();
            $stmt->close();

            if (tableExists($conn, 'credit_transactions')) {
                $desc = 'คืนเครดิตจากการลบคำขอฉุกเฉิน';
                if ($reason !== '') {
                    $desc .= ' (' . $reason . ')';
                }
                $desc .= ' [created_at=' . $groupCreatedAt . ']';

                // request_id = NULL because we are about to delete the request rows
                $stmt = $conn->prepare('INSERT INTO credit_transactions (user_id, request_id, amount, description, created_at) VALUES (?, NULL, ?, ?, NOW())');
                $stmt->bind_param('ids', $userPk, $refundTotal, $desc);
                $stmt->execute();
                $stmt->close();
            }
        }

        // Detach existing credit_transactions that reference this group's request rows
        if (tableExists($conn, 'credit_transactions')) {
            $stmt = $conn->prepare(
                'UPDATE credit_transactions ct '
                . 'JOIN borrow_requests br ON ct.request_id = br.id '
                . 'SET ct.request_id = NULL '
                . 'WHERE br.user_id = ? AND br.created_at = ?'
            );
            $stmt->bind_param('ss', $userIdRaw, $groupCreatedAt);
            $stmt->execute();
            $stmt->close();
        }

        // Delete details bound to these request rows
        if (tableExists($conn, 'borrow_request_details')) {
            $stmt = $conn->prepare(
                'DELETE brd FROM borrow_request_details brd '
                . 'JOIN borrow_requests br ON brd.request_id = br.id '
                . 'WHERE br.user_id = ? AND br.created_at = ?'
            );
            $stmt->bind_param('ss', $userIdRaw, $groupCreatedAt);
            $stmt->execute();
            $stmt->close();
        }

        // Finally delete request rows
        $stmt = $conn->prepare('DELETE FROM borrow_requests WHERE user_id = ? AND created_at = ?');
        $stmt->bind_param('ss', $userIdRaw, $groupCreatedAt);
        $stmt->execute();
        $rowsDeleted = $stmt->affected_rows;
        $stmt->close();

        $conn->commit();

        $payload = [
            'success' => true,
            'message' => 'ลบคำขอฉุกเฉินเรียบร้อยแล้ว',
            'rows_deleted' => $rowsDeleted,
            'refunded_credit' => ($restoreCredit && $userFound) ? $refundTotal : 0,
            'restore_stock' => $restoreStock,
            'restore_credit' => $restoreCredit,
            'statuses' => $statuses,
            'user_found' => $userFound,
            'warnings' => $warnings,
        ];
        if ($restoreCredit && $userFound) {
            $payload['new_credit'] = $newCredit;
        }
        echo json_encode($payload);

    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage(),
    ]);
}

$conn->close();
