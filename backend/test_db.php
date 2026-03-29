<?php
require_once 'config.php';
header('Content-Type: application/json');

try {
    // ทดสอบการเชื่อมต่อ
    echo "Database connection: ";
    if ($conn->connect_error) {
        echo "FAILED - " . $conn->connect_error . "\n";
    } else {
        echo "SUCCESS\n";
    }
    
    // ทดสอบการดึงข้อมูล
    echo "Testing equipment table:\n";
    $result = $conn->query("SELECT id, name, type, price FROM equipment LIMIT 3");
    if ($result) {
        echo "Query SUCCESS - Found " . $result->num_rows . " rows:\n";
        while ($row = $result->fetch_assoc()) {
            echo "ID: {$row['id']}, Name: {$row['name']}, Type: {$row['type']}, Price: {$row['price']}\n";
        }
    } else {
        echo "Query FAILED: " . $conn->error . "\n";
    }
    
    // ทดสอบโครงสร้างตาราง
    echo "\nTable structure:\n";
    $result = $conn->query("DESCRIBE equipment");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            echo "{$row['Field']} - {$row['Type']}\n";
        }
    }
    
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage();
}
?>
