// ตัวอย่างการตั้งค่าสำหรับ PSU SSO จริง
// แทนที่ข้อมูลใน backend/sso_config.php

$sso_config = [
    // ข้อมูลจริงจาก PSU IT Center
    'client_id' => 'PSU_CLIENT_ID_จริง',
    'client_secret' => 'PSU_CLIENT_SECRET_จริง',
    
    // PSU SSO Endpoints จริง
    'authorize_url' => 'https://sso.psu.ac.th/oauth/authorize',
    'token_url' => 'https://sso.psu.ac.th/oauth/token',
    'user_info_url' => 'https://sso.psu.ac.th/api/user',
    
    // Redirect URI (ต้องตรงกับที่ลงทะเบียนไว้)
    'redirect_uri' => 'https://yourdomain.com/ProjectNew/backend/sso_callback.php',
    'scope' => 'openid profile email',
    
    // Security Settings
    'state_length' => 32,
    'nonce_length' => 32,
    
    // Session Settings
    'session_lifetime' => 3600,
    'remember_me_lifetime' => 604800,
];