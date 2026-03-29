<?php
require_once 'config.php';

echo "โครงสร้างตาราง borrow_requests:\n";
echo str_repeat("=", 60) . "\n";

$result = $conn->query("DESCRIBE borrow_requests");
while ($row = $result->fetch_assoc()) {
    printf("%-20s | %-15s | %-5s | %-10s\n", 
        $row['Field'], 
        $row['Type'], 
        $row['Null'], 
        $row['Default'] ?? 'NULL'
    );
}

$conn->close();
?>
