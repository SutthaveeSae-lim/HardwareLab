<?php
/**
 * Quick Database Check for SSO
 * ตรวจสอบสถานะ database สำหรับ SSO integration
 */

require_once 'config.php';

echo "<h1>🔍 Database Check for SSO</h1>";

// ตรวจสอบว่าตาราง users มี SSO columns หรือไม่
echo "<h2>📋 ตรวจสอบโครงสร้างตาราง users</h2>";

$result = $conn->query("SHOW COLUMNS FROM users");
$columns = [];
while ($row = $result->fetch_assoc()) {
    $columns[] = $row['Field'];
}

$required_columns = ['sso_id', 'sso_provider', 'email', 'student_id', 'first_name', 'last_name'];
$missing_columns = [];

echo "<ul>";
foreach ($required_columns as $column) {
    if (in_array($column, $columns)) {
        echo "<li>✅ $column - มีอยู่</li>";
    } else {
        echo "<li>❌ $column - <strong>ไม่มี</strong></li>";
        $missing_columns[] = $column;
    }
}
echo "</ul>";

if (empty($missing_columns)) {
    echo "<p style='color: green;'>✅ <strong>Database พร้อมสำหรับ SSO!</strong></p>";
} else {
    echo "<p style='color: red;'>❌ <strong>Database ยังไม่พร้อม</strong> - ขาด columns: " . implode(', ', $missing_columns) . "</p>";
    echo "<p><a href='update_database_for_sso.php' style='background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>🔧 รัน Database Update</a></p>";
}

// ตรวจสอบว่ามีตาราง sso_tokens หรือไม่
echo "<h2>📋 ตรวจสอบตาราง SSO เพิ่มเติม</h2>";

$tables_check = [
    'sso_tokens' => 'เก็บ OAuth tokens',
    'sso_login_logs' => 'บันทึก login attempts'
];

foreach ($tables_check as $table => $description) {
    $result = $conn->query("SHOW TABLES LIKE '$table'");
    if ($result->num_rows > 0) {
        echo "<p>✅ <strong>$table</strong> - $description (มีอยู่)</p>";
    } else {
        echo "<p>❌ <strong>$table</strong> - $description (<strong>ไม่มี</strong>)</p>";
    }
}

// แสดง SSO users ที่มีอยู่ (ถ้ามี)
if (empty($missing_columns)) {
    echo "<h2>👥 ผู้ใช้ SSO ที่มีอยู่</h2>";
    
    $result = $conn->query("SELECT id, username, email, sso_id, sso_provider, user_type FROM users WHERE sso_id IS NOT NULL ORDER BY id DESC LIMIT 10");
    
    if ($result->num_rows > 0) {
        echo "<table border='1' cellpadding='5' cellspacing='0'>";
        echo "<tr><th>ID</th><th>Username</th><th>Email</th><th>SSO ID</th><th>Provider</th><th>Type</th></tr>";
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>{$row['id']}</td>";
            echo "<td>{$row['username']}</td>";
            echo "<td>{$row['email']}</td>";
            echo "<td>{$row['sso_id']}</td>";
            echo "<td>{$row['sso_provider']}</td>";
            echo "<td>{$row['user_type']}</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p>ยังไม่มีผู้ใช้ SSO</p>";
    }
}

echo "<hr>";
echo "<p><a href='../frontend/sso_test.html'>🧪 กลับไปหน้าทดสอบ SSO</a></p>";
echo "<p><a href='../frontend/login.html'>🔐 ไปหน้า Login</a></p>";
?>