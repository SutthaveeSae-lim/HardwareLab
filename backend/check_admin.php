<?php
session_start();
header('Content-Type: application/json');

require_once 'config.php';

function _normalizeRole(string $role): string {
    $r = strtolower(trim($role));
    if ($r === '') return 'guest';
    if ($r === 'user') return 'student';
    return $r;
}

$userId = intval($_SESSION['user_id'] ?? 0);

if ($userId <= 0) {
    echo json_encode([
        'success' => true,
        'logged_in' => false,
        'user_id' => null,
        'role' => 'guest',
        'is_admin' => false,
        'user' => null,
    ]);
    exit();
}

// Fetch current user basic profile (best-effort)
$userRow = null;
$stmt = $conn->prepare('SELECT id, username, student_id, first_name, last_name, role FROM users WHERE id = ? LIMIT 1');
if ($stmt) {
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $res = $stmt->get_result();
    $userRow = $res ? $res->fetch_assoc() : null;
    $stmt->close();
}

$role = _normalizeRole(strval($userRow['role'] ?? 'guest'));
$isAdmin = ($role === 'admin');

// Keep session role in sync (best-effort)
$_SESSION['role'] = $role;

echo json_encode([
    'success' => true,
    'logged_in' => true,
    'user_id' => $userId,
    'role' => $role,
    'is_admin' => $isAdmin,
    // Backward/forward compatible: include a nested user object too
    'user' => $userRow ? [
        'id' => intval($userRow['id'] ?? $userId),
        'username' => strval($userRow['username'] ?? ''),
        'student_id' => strval($userRow['student_id'] ?? ''),
        'first_name' => strval($userRow['first_name'] ?? ''),
        'last_name' => strval($userRow['last_name'] ?? ''),
    ] : null,
]);
