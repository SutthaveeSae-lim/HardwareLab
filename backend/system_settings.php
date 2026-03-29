<?php

function ensureSystemSettingsTable(mysqli $conn): void {
    $sql = "CREATE TABLE IF NOT EXISTS system_settings (\n"
        . "  setting_key VARCHAR(100) NOT NULL PRIMARY KEY,\n"
        . "  setting_value TEXT NULL,\n"
        . "  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP\n"
        . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

    $conn->query($sql);
}

function getSystemSetting(mysqli $conn, string $key, $default = null) {
    ensureSystemSettingsTable($conn);

    $stmt = $conn->prepare('SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1');
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {
        $stmt->close();
        return $row['setting_value'];
    }

    $stmt->close();
    return $default;
}

function setSystemSetting(mysqli $conn, string $key, $value): void {
    ensureSystemSettingsTable($conn);

    $valueStr = ($value === null) ? null : (string)$value;

    $stmt = $conn->prepare('INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    $stmt->bind_param('ss', $key, $valueStr);
    $stmt->execute();
    $stmt->close();
}

function normalizeFloat($value, float $default, float $min, float $max): float {
    if ($value === null || $value === '') return $default;
    if (!is_numeric($value)) return $default;

    $num = (float)$value;
    if ($num < $min) return $min;
    if ($num > $max) return $max;
    return $num;
}

function getDefaultInitialCredit(mysqli $conn, float $fallback = 2500.0): float {
    $raw = getSystemSetting($conn, 'default_initial_credit', null);
    if ($raw === null || $raw === '') return $fallback;
    if (!is_numeric($raw)) return $fallback;
    return (float)$raw;
}
