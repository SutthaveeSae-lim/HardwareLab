<?php
require_once 'config.php';

try {
    // เพิ่มคอลัมน์ notification_read ถ้ายังไม่มี
    $sql = 'ALTER TABLE borrow_requests ADD COLUMN notification_read TINYINT(1) DEFAULT 0';
    $conn->query($sql);
    echo 'เพิ่มคอลัมน์ notification_read สำเร็จ' . PHP_EOL;
} catch (Exception $e) {
    if (strpos($e->getMessage(), 'Duplicate column') !== false) {
        echo 'คอลัมน์ notification_read มีอยู่แล้ว' . PHP_EOL;
    } else {
        echo 'Error: ' . $e->getMessage() . PHP_EOL;
    }
}
?>
