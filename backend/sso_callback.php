<?php
/**
 * PSU SSO Callback Handler
 * รับและประมวลผล callback จาก PSU SSO หลังจาก user authorize
 */

session_start();
require_once 'config.php';
require_once 'system_settings.php';
require_once 'sso_config.php';

// ตั้งค่า error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Log function (ใช้ร่วมกับ sso_login.php)
function log_sso_callback($message, $data = []) {
    $log_entry = [
        'timestamp' => date('Y-m-d H:i:s'),
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
        'message' => $message,
        'data' => $data
    ];
    
    $log_file = __DIR__ . '/logs/sso_' . date('Y-m-d') . '.log';
    $log_dir = dirname($log_file);
    
    if (!is_dir($log_dir)) {
        mkdir($log_dir, 0755, true);
    }
    
    file_put_contents($log_file, json_encode($log_entry) . "\n", FILE_APPEND | LOCK_EX);
}

// Function to create or update user from SSO data
function create_or_update_sso_user($user_data) {
    global $conn;
    
    $sanitized_data = sanitize_psu_user_data($user_data);
    
    // ตรวจสอบข้อมูลที่จำเป็น
    if (empty($sanitized_data['sso_id'])) {
        throw new Exception('ไม่พบ SSO ID จากข้อมูลผู้ใช้');
    }
    
    // ตรวจสอบว่ามี user นี้อยู่แล้วหรือไม่
    $stmt = $conn->prepare('SELECT id, username, role FROM users WHERE sso_id = ? LIMIT 1');
    $sso_id = $sanitized_data['sso_id'];
    $stmt->bind_param('s', $sso_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        // อัพเดต user ที่มีอยู่แล้ว
        $existing_user = $result->fetch_assoc();
        
        $update_stmt = $conn->prepare('
            UPDATE users SET 
                email = ?, first_name = ?, last_name = ?, student_id = ?, 
                last_sso_login = NOW()
            WHERE sso_id = ?
        ');
        
        // กำหนดตัวแปรสำหรับ bind_param
        $email = $sanitized_data['email'];
        $first_name = $sanitized_data['first_name'];
        $last_name = $sanitized_data['last_name'];
        $student_id = $sanitized_data['student_id'];
        $sso_id_update = $sanitized_data['sso_id'];
        
        $update_stmt->bind_param('sssss',
            $email,
            $first_name,
            $last_name,
            $student_id,
            $sso_id_update
        );
        
        if (!$update_stmt->execute()) {
            throw new Exception('ไม่สามารถอัพเดตข้อมูลผู้ใช้ได้: ' . $conn->error);
        }
        
        log_sso_callback('Updated existing SSO user', [
            'user_id' => $existing_user['id'],
            'sso_id' => $sanitized_data['sso_id']
        ]);
        
        return $existing_user;
        
    } else {
        // สร้าง user ใหม่
        $username = $sanitized_data['username'] ?: $sanitized_data['student_id'] ?: $sanitized_data['email'];
        
        // ตรวจสอบว่า username ซ้ำหรือไม่
        $check_stmt = $conn->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        $check_stmt->bind_param('s', $username);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            // ถ้า username ซ้ำให้เพิ่ม suffix
            $counter = 1;
            $original_username = $username;
            do {
                $username = $original_username . '_' . $counter;
                $check_stmt = $conn->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
                $check_stmt->bind_param('s', $username);
                $check_stmt->execute();
                $check_result = $check_stmt->get_result();
                $counter++;
            } while ($check_result->num_rows > 0 && $counter < 100);
        }
        
        $insert_stmt = $conn->prepare('
            INSERT INTO users (
                username, email, first_name, last_name, student_id, 
                sso_id, sso_provider, role, credit, last_sso_login, sso_created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
        ');
        
        $role = 'student'; // default role
        $sso_provider = 'psu';
        
        // กำหนดตัวแปรสำหรับ bind_param
        $email_insert = $sanitized_data['email'];
        $first_name_insert = $sanitized_data['first_name'];
        $last_name_insert = $sanitized_data['last_name'];
        $student_id_insert = $sanitized_data['student_id'];
        $sso_id_insert = $sanitized_data['sso_id'];

        $default_credit = getDefaultInitialCredit($conn, 2500.0);
        
        $insert_stmt->bind_param('ssssssssd',
            $username,
            $email_insert,
            $first_name_insert,
            $last_name_insert,
            $student_id_insert,
            $sso_id_insert,
            $sso_provider,
            $role,
            $default_credit
        );
        
        if (!$insert_stmt->execute()) {
            throw new Exception('ไม่สามารถสร้างผู้ใช้ใหม่ได้: ' . $conn->error);
        }
        
        $new_user_id = $conn->insert_id;
        
        log_sso_callback('Created new SSO user', [
            'user_id' => $new_user_id,
            'username' => $username,
            'sso_id' => $sanitized_data['sso_id']
        ]);
        
        return [
            'id' => $new_user_id,
            'username' => $username,
            'role' => $role
        ];
    }
}

// Function to save SSO tokens (optional)
function save_sso_tokens($user_id, $token_data) {
    global $conn;
    
    try {
        // ตรวจสอบว่าตาราง sso_tokens มีอยู่หรือไม่
        $table_check = $conn->query("SHOW TABLES LIKE 'sso_tokens'");
        if ($table_check->num_rows === 0) {
            // ถ้าไม่มีตารางให้ log และข้าม
            log_sso_callback('SSO tokens not saved - table missing', [
                'user_id' => $user_id,
                'note' => 'sso_tokens table not found - please run database update'
            ]);
            return false;
        }
        
        // ลบ tokens เก่า
        $delete_stmt = $conn->prepare('DELETE FROM sso_tokens WHERE user_id = ?');
        $delete_stmt->bind_param('i', $user_id);
        $delete_stmt->execute();
        
        // เพิ่ม tokens ใหม่
        $expires_at = null;
        if (isset($token_data['expires_in'])) {
            $expires_at = date('Y-m-d H:i:s', time() + $token_data['expires_in']);
        }
        
        $insert_stmt = $conn->prepare('
            INSERT INTO sso_tokens (
                user_id, access_token, refresh_token, token_type, expires_at, scope
            ) VALUES (?, ?, ?, ?, ?, ?)
        ');
        
        // กำหนดตัวแปรสำหรับ bind_param
        $access_token = $token_data['access_token'] ?? null;
        $refresh_token = $token_data['refresh_token'] ?? null;
        $token_type = $token_data['token_type'] ?? 'Bearer';
        $scope = $token_data['scope'] ?? null;
        
        $insert_stmt->bind_param('isssss',
            $user_id,
            $access_token,
            $refresh_token,
            $token_type,
            $expires_at,
            $scope
        );
        
        return $insert_stmt->execute();
        
    } catch (Exception $e) {
        // ถ้าเกิด error ให้ log และข้าม
        log_sso_callback('SSO tokens save failed', [
            'error' => $e->getMessage(),
            'user_id' => $user_id
        ]);
        return false;
    }
}

// Log login attempt
function log_login_attempt($user_id, $sso_id, $success, $error_message = null) {
    global $conn;
    
    try {
        // ตรวจสอบว่าตาราง sso_login_logs มีอยู่หรือไม่
        $table_check = $conn->query("SHOW TABLES LIKE 'sso_login_logs'");
        if ($table_check->num_rows === 0) {
            // ถ้าไม่มีตารางให้ log ไปยัง file แทน
            log_sso_callback('Login attempt (table missing)', [
                'user_id' => $user_id,
                'sso_id' => $sso_id,
                'success' => $success,
                'error_message' => $error_message,
                'note' => 'sso_login_logs table not found - please run database update'
            ]);
            return false;
        }
        
        $stmt = $conn->prepare('
            INSERT INTO sso_login_logs (
                user_id, sso_id, login_method, ip_address, user_agent, success, error_message
            ) VALUES (?, ?, ?, ?, ?, ?, ?)
        ');
        
        $login_method = 'sso';
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
        
        $stmt->bind_param('issssss',
            $user_id,
            $sso_id,
            $login_method,
            $ip_address,
            $user_agent,
            $success,
            $error_message
        );
        
        return $stmt->execute();
        
    } catch (Exception $e) {
        // ถ้าเกิด error ให้ log ไปยัง file
        log_sso_callback('Login attempt logging failed', [
            'error' => $e->getMessage(),
            'user_id' => $user_id,
            'sso_id' => $sso_id,
            'success' => $success
        ]);
        return false;
    }
}

try {
    log_sso_callback('PSU SSO callback received', $_GET);
    
    // ตรวจสอบ state parameter เพื่อป้องกัน CSRF
    $received_state = $_GET['state'] ?? '';
    $expected_state = $_SESSION['oauth_state'] ?? '';
    
    if (empty($received_state) || $received_state !== $expected_state) {
        throw new Exception('Invalid state parameter - possible CSRF attack');
    }
    
    // ตรวจสอบว่ามี error จาก PSU SSO หรือไม่
    if (isset($_GET['error'])) {
        $error_description = $_GET['error_description'] ?? $_GET['error'];
        throw new Exception('PSU SSO Error: ' . $error_description);
    }
    
    // ตรวจสอบ authorization code
    $auth_code = $_GET['code'] ?? '';
    if (empty($auth_code)) {
        throw new Exception('ไม่พบ authorization code');
    }
    
    log_sso_callback('Exchanging authorization code for token');
    
    // แลกเปลี่ยน authorization code เป็น access token
    $token_data = exchange_code_for_token($auth_code);
    
    if (!isset($token_data['access_token'])) {
        throw new Exception('ไม่สามารถรับ access token ได้');
    }
    
    log_sso_callback('Successfully received access token');
    
    // ใช้ access token ดึงข้อมูลผู้ใช้
    $user_info = get_user_info($token_data['access_token']);
    
    log_sso_callback('Retrieved user info from PSU SSO', [
        'sso_id' => $user_info['sub'] ?? $user_info['id'] ?? 'unknown'
    ]);
    
    // สร้างหรืออัพเดต user ในฐานข้อมูล
    $user = create_or_update_sso_user($user_info);
    
    // บันทึก SSO tokens (optional)
    save_sso_tokens($user['id'], $token_data);
    
    // ตั้งค่า session สำหรับผู้ใช้
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['login_method'] = 'sso';
    $_SESSION['sso_login_time'] = time();
    
    // ลบ OAuth state และ nonce
    unset($_SESSION['oauth_state']);
    unset($_SESSION['oauth_nonce']);
    unset($_SESSION['sso_login_started']);
    
    // บันทึก login attempt
    log_login_attempt($user['id'], $user_info['sub'] ?? $user_info['id'] ?? null, true);
    
    log_sso_callback('SSO login completed successfully', [
        'user_id' => $user['id'],
        'username' => $user['username']
    ]);
    
    // เพิ่ม success message
    $_SESSION['login_success_message'] = 'เข้าสู่ระบบด้วย PSU SSO สำเร็จ ยินดีต้อนรับ ' . $user['username'];
    
    // สร้างหน้า redirect พร้อม JavaScript เพื่อตั้งค่า localStorage
    $redirect_url = $_SESSION['original_request_uri'] ?? '/ProjectNew/frontend/index.html';
    unset($_SESSION['original_request_uri']);
    
    // สร้างหน้า HTML ชั่วคราวสำหรับตั้งค่า localStorage และ redirect
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>เข้าสู่ระบบสำเร็จ</title>
        <style>
            body { font-family: 'Kanit', sans-serif; background: #f8f9fa; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; }
            .loading { text-align: center; padding: 40px; background: white; border-radius: 10px; box-shadow: 0 4px 20px rgba(0,0,0,0.1); }
            .spinner { border: 4px solid #f3f3f3; border-top: 4px solid #667eea; border-radius: 50%; width: 50px; height: 50px; animation: spin 1s linear infinite; margin: 0 auto 20px; }
            @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
            h2 { color: #2c3e50; margin: 0 0 10px; }
            p { color: #666; margin: 0; }
        </style>
    </head>
    <body>
        <div class="loading">
            <div class="spinner"></div>
            <h2>เข้าสู่ระบบสำเร็จ!</h2>
            <p>กำลังนำคุณไปยังหน้าหลัก...</p>
        </div>
        
        <script>
            // ตั้งค่าข้อมูลผู้ใช้ใน localStorage
            localStorage.setItem('user_id', '<?php echo $user['id']; ?>');
            localStorage.setItem('username', '<?php echo htmlspecialchars($user['username']); ?>');
            localStorage.setItem('login_method', 'sso');
            localStorage.setItem('login_time', new Date().toISOString());
            
            // แสดงข้อความสำเร็จ
            console.log('✅ SSO Login สำเร็จ!');
            console.log('User ID:', '<?php echo $user['id']; ?>');
            console.log('Username:', '<?php echo htmlspecialchars($user['username']); ?>');
            
            // Redirect หลังจาก 2 วินาที
            setTimeout(function() {
                window.location.href = '<?php echo $redirect_url; ?>';
            }, 2000);
        </script>
    </body>
    </html>
    <?php
    exit();
    
} catch (Exception $e) {
    log_sso_callback('SSO callback error', [
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString()
    ]);
    
    // บันทึก failed login attempt
    $sso_id = null;
    if (isset($user_info)) {
        $sso_id = $user_info['sub'] ?? $user_info['id'] ?? null;
    }
    log_login_attempt(null, $sso_id, false, $e->getMessage());
    
    // Clear OAuth session data
    unset($_SESSION['oauth_state']);
    unset($_SESSION['oauth_nonce']);
    unset($_SESSION['sso_login_started']);
    unset($_SESSION['original_request_uri']);
    
    // Redirect กลับไปหน้า login พร้อม error message
    $error_message = urlencode('เกิดข้อผิดพลาดในการเข้าสู่ระบบด้วย PSU SSO: ' . $e->getMessage());
    header('Location: /ProjectNew/frontend/login.html?error=' . $error_message);
    exit();
}
?>