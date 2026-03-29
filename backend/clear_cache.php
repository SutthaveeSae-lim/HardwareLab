<?php
require_once __DIR__ . '/dev_tools_guard.php';
// ล้าง OPcache
if (function_exists('opcache_reset')) {
    opcache_reset();
    echo "OPcache cleared\n";
}

// แสดงเวลาปัจจุบันของไฟล์
echo "Current time: " . date('Y-m-d H:i:s') . "\n";
echo "create.php modified: " . date('Y-m-d H:i:s', filemtime('create.php')) . "\n";

// ทดสอบ syntax
$syntax_check = shell_exec('php -l create.php');
echo "Syntax check: " . $syntax_check;
?>
