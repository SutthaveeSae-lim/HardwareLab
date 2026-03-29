<?php
/**
 * Mock SSO Server สำหรับทดสอบ (Development Only)
 * จำลอง Authentik/PSU SSO สำหรับการพัฒนาและทดสอบ
 */

require_once __DIR__ . '/dev_tools_guard.php';

session_start();

// ข้อมูล mock users สำหรับทดสอบ
$mock_users = [
    'test.student' => [
        'sub' => 'mock_user_001',
        'preferred_username' => 'test.student',
        'email' => 'test.student@psu.ac.th',
        'given_name' => 'ทดสอบ',
        'family_name' => 'นักศึกษา',
        'name' => 'ทดสอบ นักศึกษา',
        'student_id' => '6210001234',
        'department' => 'วิศวกรรมคอมพิวเตอร์',
        'faculty' => 'วิศวกรรมศาสตร์',
        'user_type' => 'student'
    ],
    'test.teacher' => [
        'sub' => 'mock_user_002',
        'preferred_username' => 'test.teacher',
        'email' => 'test.teacher@psu.ac.th',
        'given_name' => 'ดร.ทดสอบ',
        'family_name' => 'อาจารย์',
        'name' => 'ดร.ทดสอบ อาจารย์',
        'employee_id' => '1234567890',
        'department' => 'วิศวกรรมคอมพิวเตอร์',
        'faculty' => 'วิศวกรรมศาสตร์',
        'user_type' => 'faculty'
    ],
    'test.staff' => [
        'sub' => 'mock_user_003',
        'preferred_username' => 'test.staff',
        'email' => 'test.staff@psu.ac.th',
        'given_name' => 'ทดสอบ',
        'family_name' => 'เจ้าหน้าที่',
        'name' => 'ทดสอบ เจ้าหน้าที่',
        'employee_id' => '0987654321',
        'department' => 'วิศวกรรมคอมพิวเตอร์',
        'faculty' => 'วิศวกรรมศาสตร์',
        'user_type' => 'staff'
    ]
];

$action = $_GET['action'] ?? $_POST['action'] ?? 'authorize';

switch ($action) {
    case 'authorize':
        // จำลอง OAuth authorization endpoint
        $client_id = $_GET['client_id'] ?? '';
        $redirect_uri = $_GET['redirect_uri'] ?? '';
        $state = $_GET['state'] ?? '';
        $scope = $_GET['scope'] ?? '';
        
        if (empty($client_id) || empty($redirect_uri)) {
            die('Missing required parameters');
        }
        
        // เก็บข้อมูลใน session สำหรับ callback
        $_SESSION['oauth_client_id'] = $client_id;
        $_SESSION['oauth_redirect_uri'] = $redirect_uri;
        $_SESSION['oauth_state'] = $state;
        $_SESSION['oauth_scope'] = $scope;
        
        // แสดงหน้า login mock
        ?>
        <!DOCTYPE html>
        <html lang="th">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Mock SSO Login - Development Mode</title>
            <style>
                body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 0; padding: 40px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); min-height: 100vh; }
                .container { max-width: 500px; margin: 0 auto; background: white; padding: 40px; border-radius: 15px; box-shadow: 0 10px 30px rgba(0,0,0,0.2); }
                .header { text-align: center; margin-bottom: 30px; }
                .header h1 { color: #2c3e50; margin: 0; }
                .header p { color: #666; margin: 10px 0; }
                .dev-notice { background: #fff3cd; border: 1px solid #ffeaa7; color: #856404; padding: 15px; border-radius: 8px; margin-bottom: 30px; text-align: center; font-weight: 500; }
                .user-select { margin: 20px 0; }
                .user-card { background: #f8f9fa; border: 2px solid #e9ecef; border-radius: 10px; padding: 20px; margin: 10px 0; cursor: pointer; transition: all 0.3s; }
                .user-card:hover { border-color: #667eea; background: #f0f4ff; }
                .user-card.selected { border-color: #667eea; background: #e8f2ff; }
                .user-name { font-weight: 600; color: #2c3e50; margin-bottom: 5px; }
                .user-details { color: #666; font-size: 0.9em; }
                .btn { width: 100%; padding: 15px; background: #667eea; color: white; border: none; border-radius: 8px; font-size: 1.1rem; font-weight: 600; cursor: pointer; margin-top: 20px; }
                .btn:hover { background: #5a67d8; }
                .btn:disabled { background: #ccc; cursor: not-allowed; }
                .info { background: #e3f2fd; padding: 15px; border-radius: 8px; margin-top: 20px; font-size: 0.9em; color: #1976d2; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="header">
                    <h1>🔧 Mock SSO Login</h1>
                    <p>Development Mode - เลือกผู้ใช้สำหรับทดสอบ</p>
                </div>
                
                <div class="dev-notice">
                    ⚠️ นี่คือระบบจำลองสำหรับการพัฒนาเท่านั้น<br>
                    ใช้สำหรับทดสอบ SSO integration ก่อนเชื่อมต่อกับ Authentik จริง
                </div>
                
                <form method="POST" action="?action=login">
                    <div class="user-select">
                        <h3>เลือกผู้ใช้ทดสอบ:</h3>
                        <?php foreach ($mock_users as $username => $user): ?>
                        <div class="user-card" onclick="selectUser('<?php echo $username; ?>')">
                            <div class="user-name"><?php echo htmlspecialchars($user['name']); ?></div>
                            <div class="user-details">
                                Username: <?php echo $username; ?><br>
                                Email: <?php echo htmlspecialchars($user['email']); ?><br>
                                Type: <?php echo ucfirst($user['user_type']); ?>
                                <?php if (isset($user['student_id'])): ?>
                                | Student ID: <?php echo $user['student_id']; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <input type="hidden" name="selected_user" id="selected_user" required>
                    <button type="submit" class="btn" id="loginBtn" disabled>
                        เข้าสู่ระบบด้วยผู้ใช้ที่เลือก
                    </button>
                </form>
                
                <div class="info">
                    <strong>App:</strong> <?php echo htmlspecialchars($client_id); ?><br>
                    <strong>Redirect:</strong> <?php echo htmlspecialchars($redirect_uri); ?><br>
                    <strong>Scopes:</strong> <?php echo htmlspecialchars($scope); ?>
                </div>
            </div>
            
            <script>
                function selectUser(username) {
                    // Remove previous selections
                    document.querySelectorAll('.user-card').forEach(card => {
                        card.classList.remove('selected');
                    });
                    
                    // Select current card
                    event.currentTarget.classList.add('selected');
                    
                    // Set hidden input
                    document.getElementById('selected_user').value = username;
                    
                    // Enable button
                    document.getElementById('loginBtn').disabled = false;
                }
            </script>
        </body>
        </html>
        <?php
        break;
        
    case 'login':
        // จำลองการ login และส่ง authorization code
        $selected_user = $_POST['selected_user'] ?? '';
        
        if (!isset($mock_users[$selected_user])) {
            die('Invalid user');
        }
        
        // สร้าง authorization code (mock)
        $auth_code = 'mock_auth_' . bin2hex(random_bytes(16));
        
        // เก็บข้อมูลผู้ใช้สำหรับ token exchange
        $_SESSION['mock_auth_code'] = $auth_code;
        $_SESSION['mock_user_data'] = $mock_users[$selected_user];
        
        // Redirect กลับไปยัง callback
        $redirect_uri = $_SESSION['oauth_redirect_uri'];
        $state = $_SESSION['oauth_state'];
        
        $callback_url = $redirect_uri . '?code=' . urlencode($auth_code) . '&state=' . urlencode($state);
        
        header('Location: ' . $callback_url);
        exit();
        
    case 'token':
        // จำลอง token endpoint
        header('Content-Type: application/json');
        
        $grant_type = $_POST['grant_type'] ?? '';
        $code = $_POST['code'] ?? '';
        $client_id = $_POST['client_id'] ?? '';
        $client_secret = $_POST['client_secret'] ?? '';
        
        if ($grant_type !== 'authorization_code' || empty($code)) {
            http_response_code(400);
            echo json_encode(['error' => 'invalid_request']);
            exit();
        }
        
        // ตรวจสอบ authorization code
        if (!isset($_SESSION['mock_auth_code']) || $_SESSION['mock_auth_code'] !== $code) {
            http_response_code(400);
            echo json_encode(['error' => 'invalid_grant']);
            exit();
        }
        
        // สร้าง access token (mock)
        $access_token = 'mock_token_' . bin2hex(random_bytes(32));
        
        // เก็บ access token สำหรับ userinfo endpoint
        $_SESSION['mock_access_token'] = $access_token;
        
        echo json_encode([
            'access_token' => $access_token,
            'token_type' => 'Bearer',
            'expires_in' => 3600,
            'scope' => 'openid profile email'
        ]);
        break;
        
    case 'userinfo':
        // จำลอง userinfo endpoint
        header('Content-Type: application/json');
        
        $auth_header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        $access_token = '';
        
        if (preg_match('/Bearer\s+(.*)$/i', $auth_header, $matches)) {
            $access_token = $matches[1];
        }
        
        // ตรวจสอบ access token
        if (!isset($_SESSION['mock_access_token']) || $_SESSION['mock_access_token'] !== $access_token) {
            http_response_code(401);
            echo json_encode(['error' => 'invalid_token']);
            exit();
        }
        
        // ส่งข้อมูลผู้ใช้
        if (isset($_SESSION['mock_user_data'])) {
            echo json_encode($_SESSION['mock_user_data']);
        } else {
            http_response_code(404);
            echo json_encode(['error' => 'user_not_found']);
        }
        break;
        
    default:
        http_response_code(404);
        echo 'Unknown action';
}
?>