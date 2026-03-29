<?php
require_once 'config.php';

try {
    // สร้างตาราง cart ถ้ายังไม่มี
    $create_cart_table = "CREATE TABLE IF NOT EXISTS cart (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        equipment_id INT NOT NULL,
        borrow_amount INT DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (equipment_id) REFERENCES equipment(id) ON DELETE CASCADE,
        UNIQUE KEY unique_user_equipment (user_id, equipment_id)
    )";

    if ($conn->query($create_cart_table) === TRUE) {
        echo "สร้างตาราง cart สำเร็จ\n";
    } else {
        echo "Error creating cart table: " . $conn->error . "\n";
    }

    // เพิ่มคอลัมน์ price ในตาราง equipment ถ้ายังไม่มี
    $check_price_column = $conn->query("SHOW COLUMNS FROM equipment LIKE 'price'");
    if ($check_price_column->num_rows == 0) {
        $add_price_column = "ALTER TABLE equipment ADD COLUMN price DECIMAL(10,2) DEFAULT 0.00 AFTER type";
        if ($conn->query($add_price_column) === TRUE) {
            echo "เพิ่มคอลัมน์ price ในตาราง equipment สำเร็จ\n";
        } else {
            echo "Error adding price column: " . $conn->error . "\n";
        }
    }

    // เพิ่มคอลัมน์ credit ในตาราง users ถ้ายังไม่มี
    $check_credit_column = $conn->query("SHOW COLUMNS FROM users LIKE 'credit'");
    if ($check_credit_column->num_rows == 0) {
        $add_credit_column = "ALTER TABLE users ADD COLUMN credit DECIMAL(10,2) DEFAULT 0.00";
        if ($conn->query($add_credit_column) === TRUE) {
            echo "เพิ่มคอลัมน์ credit ในตาราง users สำเร็จ\n";
        } else {
            echo "Error adding credit column: " . $conn->error . "\n";
        }
    }

    // เพิ่มคอลัมน์ return_date ในตาราง cart ถ้ายังไม่มี
    $check_return_date_column = $conn->query("SHOW COLUMNS FROM cart LIKE 'return_date'");
    if ($check_return_date_column->num_rows == 0) {
        $add_return_date_column = "ALTER TABLE cart ADD COLUMN return_date DATE NULL AFTER borrow_amount";
        if ($conn->query($add_return_date_column) === TRUE) {
            echo "เพิ่มคอลัมน์ return_date ในตาราง cart สำเร็จ\n";
        } else {
            echo "Error adding return_date column: " . $conn->error . "\n";
        }
    }

    // สร้างตาราง credit_transactions ถ้ายังไม่มี
    $create_credit_table = "CREATE TABLE IF NOT EXISTS credit_transactions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        request_id INT NULL,
        amount DECIMAL(10,2) NOT NULL,
        description VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (request_id) REFERENCES borrow_requests(id) ON DELETE SET NULL
    )";

    if ($conn->query($create_credit_table) === TRUE) {
        echo "สร้างตาราง credit_transactions สำเร็จ\n";
    } else {
        echo "Error creating credit_transactions table: " . $conn->error . "\n";
    }

    $conn->close();

} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>