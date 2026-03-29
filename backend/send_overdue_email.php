<?php
session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

require_once 'config.php';
require_once 'admin_functions.php';

function envOrNull(string $key): ?string {
    $val = getenv($key);
    if ($val === false) return null;
    $val = trim((string)$val);
    return $val === '' ? null : $val;
}

function smtpConfig(): array {
    return [
        'host' => envOrNull('SMTP_HOST'),
        'port' => intval(envOrNull('SMTP_PORT') ?? '0'),
        'secure' => envOrNull('SMTP_SECURE') ?? 'tls',
        'user' => envOrNull('SMTP_USER'),
        'pass' => envOrNull('SMTP_PASS'),
        'from' => envOrNull('SMTP_FROM') ?? envOrNull('SMTP_USER'),
        'from_name' => envOrNull('SMTP_FROM_NAME') ?? 'ProjectNew',
    ];
}

function canUseSmtp(array $cfg): bool {
    return !empty($cfg['host']) && !empty($cfg['port']) && !empty($cfg['user']) && !empty($cfg['pass']) && !empty($cfg['from']);
}

function sendViaSmtp(string $toEmail, string $toName, string $subject, string $message): array {
    $autoload = __DIR__ . '/../vendor/autoload.php';
    if (!file_exists($autoload)) {
        return [
            'success' => false,
            'message' => 'ยังไม่ได้ติดตั้ง PHPMailer (vendor/autoload.php ไม่พบ) กรุณารัน `docker compose exec app composer install`'
        ];
    }

    require_once $autoload;

    $cfg = smtpConfig();
    if (!canUseSmtp($cfg)) {
        return [
            'success' => false,
            'message' => 'ยังไม่ได้ตั้งค่า SMTP สำหรับ Gmail (ต้องตั้งค่า SMTP_HOST/PORT/USER/PASS/FROM ในไฟล์ .env)'
        ];
    }

    try {
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->CharSet = 'UTF-8';
        $mail->isSMTP();
        $mail->Host = $cfg['host'];
        $mail->SMTPAuth = true;
        $mail->Username = $cfg['user'];
        $mail->Password = $cfg['pass'];
        $mail->Port = intval($cfg['port']);

        $secure = strtolower(trim((string)$cfg['secure']));
        if ($secure === 'ssl' || $secure === 'smtps') {
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        } else {
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        }

        $mail->setFrom($cfg['from'], (string)$cfg['from_name']);
        $mail->addAddress($toEmail, $toName);
        $mail->Subject = $subject;
        $mail->Body = $message;
        $mail->isHTML(false);

        $mail->send();
        return ['success' => true, 'message' => 'ส่งอีเมลแจ้งเตือนผู้ยืมเรียบร้อยแล้ว'];
    } catch (Throwable $e) {
        return [
            'success' => false,
            'message' => 'ส่งอีเมลไม่สำเร็จ (SMTP): ' . $e->getMessage()
        ];
    }
}

try {
    // อนุญาตเฉพาะ admin
    if (!isset($_SESSION['user_id']) || !isAdmin($conn, $_SESSION['user_id'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'คุณไม่มีสิทธิ์ส่งอีเมลแจ้งเตือน']);
        exit;
    }

    // รับข้อมูล JSON
    $input = json_decode(file_get_contents('php://input'), true);
    $request_id = intval($input['request_id'] ?? 0);

    if ($request_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'รหัสคำขอไม่ถูกต้อง']);
        exit;
    }

    // ดึงข้อมูลคำขอและผู้ใช้
    $sql = "SELECT br.id, br.status, br.borrow_date, br.return_date, br.created_at,
                   u.email, u.first_name, u.last_name, u.username
            FROM borrow_requests br
            JOIN users u ON br.user_id = u.id
            WHERE br.id = ?
            LIMIT 1";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception('ไม่สามารถเตรียมคำสั่งฐานข้อมูลได้: ' . $conn->error);
    }

    $stmt->bind_param('i', $request_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'ไม่พบคำขอยืมนี้']);
        exit;
    }

    $row = $result->fetch_assoc();

    if (!in_array($row['status'], ['borrowing', 'overdue'], true)) {
        echo json_encode(['success' => false, 'message' => 'สามารถส่งอีเมลเตือนได้เฉพาะคำขอที่อยู่ในสถานะกำลังยืมอยู่/เกินกำหนดเท่านั้น']);
        exit;
    }

    if (empty($row['return_date'])) {
        echo json_encode(['success' => false, 'message' => 'คำขอนี้ยังไม่ได้กำหนดวันที่ต้องคืน']);
        exit;
    }

    if (empty($row['email'])) {
        echo json_encode(['success' => false, 'message' => 'ไม่พบอีเมลของผู้ยืม ไม่สามารถส่งอีเมลแจ้งเตือนได้']);
        exit;
    }

    // ตรวจสอบว่าถึงกำหนดคืนหรือเกินกำหนดแล้วหรือยัง
    $today = new DateTime('today');
    $dueDate = new DateTime($row['return_date']);

    if ($dueDate >= $today) {
        echo json_encode(['success' => false, 'message' => 'คำขอนี้ยังไม่เกินกำหนดคืน ไม่จำเป็นต้องส่งอีเมลเตือน']);
        exit;
    }

    $email = $row['email'];
    $fullName = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
    if ($fullName === '') {
        $fullName = $row['username'] ?? '';
    }

    $borrowDateStr = !empty($row['borrow_date'])
        ? date('d/m/Y', strtotime($row['borrow_date']))
        : '-';
    $returnDateStr = date('d/m/Y', strtotime($row['return_date']));

    $subject = 'แจ้งเตือนกำหนดคืนอุปกรณ์ห้องปฏิบัติการ';

    $message = "เรียนคุณ {$fullName}\n\n" .
        "ระบบตรวจพบว่าคำขอยืมอุปกรณ์ของคุณ (รหัสคำขอ #{$row['id']}) \n" .
        "มีกำหนดคืนในวันที่ {$returnDateStr} และขณะนี้เกินกำหนดคืนแล้ว\n\n" .
        "วันที่เริ่มยืม: {$borrowDateStr}\n" .
        "วันที่ต้องคืน: {$returnDateStr}\n\n" .
        "กรุณาติดต่อห้องปฏิบัติการหรือเจ้าหน้าที่ที่เกี่ยวข้องเพื่อดำเนินการคืนอุปกรณ์โดยเร็วที่สุด \n" .
        "หากคุณได้ทำการคืนอุปกรณ์แล้ว โปรดตรวจสอบสถานะในระบบอีกครั้งหรือแจ้งเจ้าหน้าที่\n\n" .
        "ขอแสดงความนับถือ\n" .
        "ระบบจัดการอุปกรณ์ห้องปฏิบัติการ";

    // Prefer SMTP (Gmail) when configured. Fallback to PHP mail() when not.
    $smtpCfg = smtpConfig();
    if (canUseSmtp($smtpCfg)) {
        $res = sendViaSmtp($email, $fullName, $subject, $message);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    $from = envOrNull('SMTP_FROM') ?? 'noreply@example.com';
    $headers = "MIME-Version: 1.0" . "\r\n" .
               "Content-type: text/plain; charset=UTF-8" . "\r\n" .
               'From: ' . $from . "\r\n";

    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $mailResult = @mail($email, $encodedSubject, $message, $headers);

    if (!$mailResult) {
        echo json_encode([
            'success' => false,
            'message' => 'ยังไม่ได้ตั้งค่า Gmail SMTP และเซิร์ฟเวอร์ไม่รองรับ mail() กรุณาตั้งค่า .env และติดตั้ง PHPMailer'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode([
        'success' => true,
        'message' => 'ส่งอีเมลแจ้งเตือนผู้ยืมเรียบร้อยแล้ว (ผ่าน mail())'
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()
    ]);
}

$conn->close();
?>
