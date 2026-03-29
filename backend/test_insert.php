<?php
require_once 'config.php';
header('Content-Type: application/json');

// ทดสอบการ insert ข้อมูล
$name = "Test Equipment";
$type = "BOARD";
$price = 100.50;
$image = "test.jpg";
$total = 5;
$borrowed = 0;
$remaining = 5;

try {
    echo "Testing INSERT statement...\n";
    
    $stmt = $conn->prepare('INSERT INTO equipment (name, type, price, image, total_amount, borrowed_amount, remaining_amount) VALUES (?, ?, ?, ?, ?, ?, ?)');
    
    if (!$stmt) {
        echo "Prepare failed: " . $conn->error . "\n";
        exit;
    }
    
    echo "Parameters: name=$name, type=$type, price=$price, image=$image, total=$total, borrowed=$borrowed, remaining=$remaining\n";
    echo "Bind param types: ssdsiii (7 parameters)\n";
    
    $result = $stmt->bind_param('ssdsiii', $name, $type, $price, $image, $total, $borrowed, $remaining);
    
    if (!$result) {
        echo "Bind param failed: " . $stmt->error . "\n";
        exit;
    }
    
    $result = $stmt->execute();
    
    if ($result) {
        echo "SUCCESS: Data inserted with ID " . $conn->insert_id . "\n";
    } else {
        echo "Execute failed: " . $stmt->error . "\n";
    }
    
    $stmt->close();
    
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}
?>
