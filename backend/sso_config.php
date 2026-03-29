<?php
/**
 * PSU SSO Configuration
 * การตั้งค่าสำหรับการเชื่อมต่อกับ PSU SSO (Authentik)
 */

    // PSU SSO Configuration
$sso_config = [
    // Client Credentials (จาก PSU IT Center)
    'client_id' => 'JciA24JxY3HrUuQvCi5saIlsHhT7NQC8cYIgE7Ga',
    'client_secret' => 'PVs4hIiP2MOTs7OnCjgeoIihiSV5uMZGsdLJd9fGUD3TK5m07fZIRI4UdXQzMcosTfDiJI7S3RE4WbPLYMOd1TiPvGaKH11Y2gx4xvEBhy7HvlQxSkOc0BRG5Flhq0dM',
    
    // PSU SSO Endpoints (จาก PSU IT Center)
    'authorize_url' => 'https://psusso.psu.ac.th:8443/application/o/authorize/',
    'token_url' => 'https://psusso.psu.ac.th:8443/application/o/token/',
    'user_info_url' => 'https://psusso.psu.ac.th:8443/application/o/userinfo/',
    
    // Application Settings (ตั้งค่าตาม environment)
    'redirect_uri' => 'http://localhost/ProjectNew/backend/sso_callback.php', // Development
    'production_redirect_uri' => 'https://your-domain.com/ProjectNew/backend/sso_callback.php', // Production
    'scope' => 'openid profile email',
    
    // Security Settings
    'state_length' => 32,
    'nonce_length' => 32,
    'nextauth_secret' => 'dcefkpowelkrkmpeofkvmperfk',
    
    // Session Settings
    'session_lifetime' => 3600, // 1 hour
    'remember_me_lifetime' => 604800, // 7 days
];

// Environment-specific settings
if (isset($_SERVER['HTTP_HOST'])) {
    $host = $_SERVER['HTTP_HOST'];
    
    // Production settings
    if (strpos($host, 'your-domain.com') !== false) {
        $sso_config['redirect_uri'] = 'https://your-domain.com/ProjectNew/backend/sso_callback.php';
    }
    // Development settings  
    elseif ($host === 'localhost' || strpos($host, '127.0.0.1') !== false) {
        $sso_config['redirect_uri'] = 'http://localhost/ProjectNew/backend/sso_callback.php';
    }
    // PSU domain settings
    elseif (strpos($host, 'psu.ac.th') !== false) {
        $sso_config['redirect_uri'] = 'https://' . $host . '/ProjectNew/backend/sso_callback.php';
    }
}

/**
 * ฟังก์ชันสำหรับสร้าง random state/nonce
 */
function generate_random_string($length = 32) {
    return bin2hex(random_bytes($length / 2));
}

/**
 * ฟังก์ชันสำหรับสร้าง authorization URL
 */
function get_psu_authorization_url() {
    global $sso_config;
    
    $state = generate_random_string($sso_config['state_length']);
    $nonce = generate_random_string($sso_config['nonce_length']);
    
    // เก็บ state และ nonce ใน session เพื่อตรวจสอบภายหลัง
    $_SESSION['oauth_state'] = $state;
    $_SESSION['oauth_nonce'] = $nonce;
    
    $params = [
        'response_type' => 'code',
        'client_id' => $sso_config['client_id'],
        'redirect_uri' => $sso_config['redirect_uri'],
        'scope' => $sso_config['scope'],
        'state' => $state,
        'nonce' => $nonce
    ];
    
    return $sso_config['authorize_url'] . '?' . http_build_query($params);
}

/**
 * ฟังก์ชันสำหรับแลกเปลี่ยน authorization code เป็น access token
 */
function exchange_code_for_token($code) {
    global $sso_config;
    
    $data = [
        'grant_type' => 'authorization_code',
        'client_id' => $sso_config['client_id'],
        'client_secret' => $sso_config['client_secret'],
        'redirect_uri' => $sso_config['redirect_uri'],
        'code' => $code
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $sso_config['token_url']);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/x-www-form-urlencoded',
        'Accept: application/json'
    ]);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);
    
    if ($curl_error) {
        throw new Exception('CURL Error: ' . $curl_error);
    }
    
    if ($http_code !== 200) {
        throw new Exception('HTTP Error: ' . $http_code . ' - ' . $response);
    }
    
    $token_data = json_decode($response, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception('JSON Parse Error: ' . json_last_error_msg());
    }
    
    if (isset($token_data['error'])) {
        throw new Exception('OAuth Error: ' . $token_data['error_description'] ?? $token_data['error']);
    }
    
    return $token_data;
}

/**
 * ฟังก์ชันสำหรับดึงข้อมูลผู้ใช้จาก PSU SSO
 */
function get_user_info($access_token) {
    global $sso_config;
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $sso_config['user_info_url']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $access_token,
        'Accept: application/json'
    ]);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);
    
    if ($curl_error) {
        throw new Exception('CURL Error: ' . $curl_error);
    }
    
    if ($http_code !== 200) {
        throw new Exception('HTTP Error: ' . $http_code . ' - ' . $response);
    }
    
    $user_data = json_decode($response, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception('JSON Parse Error: ' . json_last_error_msg());
    }
    
    return $user_data;
}

/**
 * ฟังก์ชันสำหรับตรวจสอบและทำความสะอาด user data จาก PSU
 */
function sanitize_psu_user_data($user_data) {
    return [
        'sso_id' => $user_data['sub'] ?? $user_data['id'] ?? null,
        'username' => $user_data['preferred_username'] ?? $user_data['username'] ?? null,
        'email' => $user_data['email'] ?? null,
        'first_name' => $user_data['given_name'] ?? $user_data['first_name'] ?? '',
        'last_name' => $user_data['family_name'] ?? $user_data['last_name'] ?? '',
        'full_name' => $user_data['name'] ?? '',
        'student_id' => $user_data['student_id'] ?? $user_data['employee_id'] ?? null,
        'department' => $user_data['department'] ?? null,
        'faculty' => $user_data['faculty'] ?? null,
        'user_type' => $user_data['user_type'] ?? 'student'
    ];
}