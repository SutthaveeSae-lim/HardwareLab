<?php
require_once __DIR__ . '/dev_tools_guard.php';
session_start();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ทดสอบ API สำหรับ ATR</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 20px; }
        .container { max-width: 1200px; margin: 0 auto; }
        .status { padding: 10px; margin: 10px 0; border-radius: 5px; }
        .success { background: #d4edda; border: 1px solid #c3e6cb; color: #155724; }
        .error { background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; }
        .info { background: #d1ecf1; border: 1px solid #bee5eb; color: #0c5460; }
        .warning { background: #fff3cd; border: 1px solid #ffeaa7; color: #856404; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; }
        .btn { padding: 10px 20px; background: #007bff; color: white; border: none; border-radius: 5px; cursor: pointer; margin: 5px; }
        .btn:hover { background: #0056b3; }
        pre { background: #f8f9fa; padding: 15px; border-radius: 5px; overflow-x: auto; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔍 ทดสอบ API สำหรับ ATR.html</h1>
        
        <div class="status info">
            <strong>ข้อมูล Session ปัจจุบัน:</strong><br>
            Session ID: <?php echo session_id(); ?><br>
            User ID: <?php echo $_SESSION['user_id'] ?? 'ไม่มี'; ?><br>
            Username: <?php echo $_SESSION['username'] ?? 'ไม่มี'; ?><br>
        </div>

        <div class="btn-group">
            <button class="btn" onclick="testAPI()">🧪 ทดสอบ API get_all_requests.php</button>
            <button class="btn" onclick="testAdminAPI()">👨‍💼 ทดสอบ API admin_management.php</button>
            <button class="btn" onclick="checkDatabase()">🗄️ ตรวจสอบฐานข้อมูล</button>
        </div>

        <div id="results"></div>

        <script>
            async function testAPI() {
                const resultsDiv = document.getElementById('results');
                resultsDiv.innerHTML = '<div class="status info">กำลังทดสอบ API...</div>';
                
                try {
                    console.log('กำลังเรียก ../backend/get_all_requests.php');
                    const response = await fetch('../backend/get_all_requests.php');
                    
                    console.log('Response status:', response.status);
                    console.log('Response ok:', response.ok);
                    
                    const responseText = await response.text();
                    console.log('Raw response:', responseText);
                    
                    let html = `<h2>📊 ผลลัพธ์การทดสอบ API</h2>`;
                    html += `<p><strong>HTTP Status:</strong> ${response.status} ${response.statusText}</p>`;
                    
                    if (response.ok) {
                        try {
                            const data = JSON.parse(responseText);
                            
                            if (data.success) {
                                html += `<div class="status success">✅ API ทำงานสำเร็จ!</div>`;
                                html += `<p><strong>จำนวนคำขอทั้งหมด:</strong> ${data.total}</p>`;
                                
                                if (data.stats) {
                                    html += `<h3>📈 สถิติ:</h3>`;
                                    html += `<table>
                                        <tr><th>สถานะ</th><th>จำนวน</th></tr>
                                        <tr><td>รอการอนุมัติ (pending)</td><td>${data.stats.pending || 0}</td></tr>
                                        <tr><td>อนุมัติแล้ว (approved)</td><td>${data.stats.approved || 0}</td></tr>
                                        <tr><td>ปฏิเสธแล้ว (rejected)</td><td>${data.stats.rejected || 0}</td></tr>
                                        <tr><td>คืนแล้ว (returned)</td><td>${data.stats.returned || 0}</td></tr>
                                        <tr><td>ยกเลิกแล้ว (cancelled)</td><td>${data.stats.cancelled || 0}</td></tr>
                                    </table>`;
                                }
                                
                                if (data.requests && data.requests.length > 0) {
                                    html += `<h3>📋 คำขอล่าสุด 5 รายการ:</h3>`;
                                    html += `<table>
                                        <tr><th>ID</th><th>ผู้ใช้</th><th>อุปกรณ์</th><th>สถานะ</th><th>วันที่</th></tr>`;
                                    
                                    data.requests.slice(0, 5).forEach(request => {
                                        const equipmentList = request.items ? 
                                            request.items.map(item => `${item.name} (${item.quantity})`).join(', ') : 
                                            'ไม่ระบุ';
                                        
                                        html += `<tr>
                                            <td>${request.id}</td>
                                            <td>${request.user_name}</td>
                                            <td>${equipmentList}</td>
                                            <td>${request.status}</td>
                                            <td>${new Date(request.created_at).toLocaleString('th-TH')}</td>
                                        </tr>`;
                                    });
                                    html += `</table>`;
                                } else {
                                    html += `<div class="status warning">⚠️ ไม่มีคำขอยืมในระบบ</div>`;
                                }
                                
                            } else {
                                html += `<div class="status error">❌ API คืนค่า error: ${data.error}</div>`;
                            }
                            
                        } catch (parseError) {
                            html += `<div class="status error">❌ JSON Parse Error: ${parseError.message}</div>`;
                            html += `<h3>Raw Response:</h3><pre>${responseText}</pre>`;
                        }
                        
                    } else {
                        html += `<div class="status error">❌ HTTP Error: ${response.status}</div>`;
                        html += `<h3>Response:</h3><pre>${responseText}</pre>`;
                    }
                    
                    resultsDiv.innerHTML = html;
                    
                } catch (error) {
                    resultsDiv.innerHTML = `<div class="status error">❌ Network Error: ${error.message}</div>`;
                }
            }

            async function testAdminAPI() {
                const resultsDiv = document.getElementById('results');
                resultsDiv.innerHTML = '<div class="status info">กำลังทดสอบ Admin API...</div>';
                
                try {
                    const response = await fetch('../backend/admin_management.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: 'action=get_all_users'
                    });
                    
                    const responseText = await response.text();
                    let html = `<h2>👨‍💼 ผลลัพธ์การทดสอบ Admin API</h2>`;
                    html += `<p><strong>HTTP Status:</strong> ${response.status}</p>`;
                    
                    if (response.ok) {
                        try {
                            const data = JSON.parse(responseText);
                            
                            if (data.success) {
                                html += `<div class="status success">✅ Admin API ทำงานสำเร็จ!</div>`;
                                html += `<p><strong>จำนวนผู้ใช้:</strong> ${data.users.length}</p>`;
                                
                                html += `<h3>👥 รายชื่อผู้ใช้:</h3>`;
                                html += `<table>
                                    <tr><th>ID</th><th>Username</th><th>ชื่อ-นามสกุล</th><th>Role</th></tr>`;
                                
                                data.users.forEach(user => {
                                    const fullName = `${user.first_name || ''} ${user.last_name || ''}`.trim() || '-';
                                    const roleStyle = user.role === 'admin' ? 'background: #ffebee; font-weight: bold;' : '';
                                    
                                    html += `<tr style="${roleStyle}">
                                        <td>${user.id}</td>
                                        <td>${user.username}</td>
                                        <td>${fullName}</td>
                                        <td>${user.role || 'student'}</td>
                                    </tr>`;
                                });
                                html += `</table>`;
                                
                            } else {
                                html += `<div class="status error">❌ Admin API Error: ${data.message}</div>`;
                            }
                            
                        } catch (parseError) {
                            html += `<div class="status error">❌ JSON Parse Error: ${parseError.message}</div>`;
                            html += `<pre>${responseText}</pre>`;
                        }
                        
                    } else {
                        html += `<div class="status error">❌ HTTP Error: ${response.status}</div>`;
                        html += `<pre>${responseText}</pre>`;
                    }
                    
                    resultsDiv.innerHTML = html;
                    
                } catch (error) {
                    resultsDiv.innerHTML = `<div class="status error">❌ Network Error: ${error.message}</div>`;
                }
            }

            async function checkDatabase() {
                window.open('../backend/check_requests.php', '_blank');
            }
        </script>

        <div style="margin-top: 30px; padding: 20px; background: #f8f9fa; border-radius: 5px;">
            <h3>📝 คำแนะนำ:</h3>
            <ol>
                <li><strong>หากไม่ได้ล็อกอิน:</strong> ไปที่ <a href="../frontend/login.html">หน้า Login</a> และล็อกอินด้วย admin/admin123</li>
                <li><strong>หากไม่มีข้อมูล:</strong> รัน <a href="../backend/add_sample_data.php">สร้างข้อมูลทดสอบ</a></li>
                <li><strong>หากต้องการดูข้อมูลในฐานข้อมูล:</strong> คลิกปุ่ม "ตรวจสอบฐานข้อมูล"</li>
                <li><strong>หากทุกอย่างเรียบร้อย:</strong> ไปที่ <a href="../frontend/ATR.html">หน้า ATR</a></li>
            </ol>
        </div>

    </div>
</body>
</html>
