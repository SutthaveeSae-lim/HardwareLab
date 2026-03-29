<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        exit;
    }

    if (!isset($_FILES['image'])) {
        echo json_encode(['success' => false, 'message' => 'No image uploaded']);
        exit;
    }

    $file = $_FILES['image'];

    if (!empty($file['error'])) {
        echo json_encode(['success' => false, 'message' => 'Upload error: ' . $file['error']]);
        exit;
    }

    $maxBytes = 2 * 1024 * 1024; // 2MB
    if ($file['size'] > $maxBytes) {
        echo json_encode(['success' => false, 'message' => 'ไฟล์ใหญ่เกินไป (สูงสุด 2MB)']);
        exit;
    }

    $tmpPath = $file['tmp_name'];
    $originalName = $file['name'] ?? '';

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpPath);

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp'
    ];

    if (!isset($allowed[$mime])) {
        echo json_encode(['success' => false, 'message' => 'ชนิดไฟล์ไม่รองรับ (รองรับ jpg/png/gif/webp)']);
        exit;
    }

    $uploadsDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads';
    if (!is_dir($uploadsDir)) {
        if (!mkdir($uploadsDir, 0755, true)) {
            echo json_encode(['success' => false, 'message' => 'Cannot create uploads directory']);
            exit;
        }
    }

    $ext = $allowed[$mime];
    $safeBase = preg_replace('/[^a-zA-Z0-9._-]+/', '_', pathinfo($originalName, PATHINFO_FILENAME));
    if ($safeBase === '' || $safeBase === null) {
        $safeBase = 'image';
    }

    $unique = uniqid('news_', true);
    $filename = $unique . '_' . $safeBase . '.' . $ext;
    $dest = $uploadsDir . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($tmpPath, $dest)) {
        echo json_encode(['success' => false, 'message' => 'ย้ายไฟล์ไม่สำเร็จ']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'filename' => $filename
    ]);
} catch (Throwable $e) {
    error_log('upload_news_image.php error: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'เกิดข้อผิดพลาดในการอัปโหลดรูปภาพ'
    ]);
}
