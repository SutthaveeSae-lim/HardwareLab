# PSU SSO Integration Setup Guide

## ขั้นตอนการติดตั้งและตั้งค่า PSU SSO

### 1. Prerequisites

- PHP 7.4+ พร้อม curl extension
- MySQL/MariaDB
- HTTPS SSL Certificate (บังคับสำหรับ production)
- Client ID และ Client Secret จาก PSU IT Center

### 2. การติดตั้งไฟล์

ไฟล์ทั้งหมดได้ถูกสร้างแล้วในโครงสร้างต่อไปนี้:

```
backend/
├── sso_config.php              # การตั้งค่า PSU SSO
├── sso_login.php               # เริ่มต้น OAuth flow
├── sso_callback.php            # รับ callback จาก PSU
├── sso_user_sync.php           # จัดการข้อมูลผู้ใช้ SSO
├── update_database_for_sso.php # อัพเดต database schema
└── sql/
    └── update_users_for_sso.sql # SQL commands
```

### 3. การตั้งค่า Configuration

#### 3.1 แก้ไขไฟล์ `backend/sso_config.php`

```php
$sso_config = [
    // ใส่ข้อมูลจริงจาก PSU IT Center
    'client_id' => 'YOUR_ACTUAL_PSU_CLIENT_ID',
    'client_secret' => 'YOUR_ACTUAL_PSU_CLIENT_SECRET',
    
    // PSU SSO Endpoints (ตรวจสอบกับ PSU IT)
    'authorize_url' => 'https://sso.psu.ac.th/oauth/authorize',
    'token_url' => 'https://sso.psu.ac.th/oauth/token',
    'user_info_url' => 'https://sso.psu.ac.th/api/user',
    
    // ปรับ redirect_uri ตามโดเมนจริงของคุณ
    'redirect_uri' => 'https://yourdomain.com/ProjectNew/backend/sso_callback.php',
];
```

### 4. การอัพเดต Database

#### 4.1 รันผ่าน Web Interface

1. เข้าไปที่: `http://localhost/ProjectNew/backend/update_database_for_sso.php`
2. คลิกปุ่ม "รัน Database Update"
3. รอให้ระบบอัพเดต schema เสร็จ

#### 4.2 รันผ่าน Command Line (Optional)

```bash
mysql -u root -p student_db < backend/sql/update_users_for_sso.sql
```

### 5. การตั้งค่า PSU IT Center

คุณต้องขอลงทะเบียนแอปพลิเคชันกับ PSU IT Center:

#### 5.1 ข้อมูลที่ต้องให้ PSU IT

- **Application Name**: ระบบยืม-คืนอุปกรณ์ COE
- **Application Description**: ระบบจัดการการยืม-คืนอุปกรณ์สำหรับภาควิชาวิศวกรรมคอมพิวเตอร์
- **Redirect URI**: `https://yourdomain.com/ProjectNew/backend/sso_callback.php`
- **Scopes**: `openid profile email`

#### 5.2 ข้อมูลที่จะได้รับจาก PSU IT

- **Client ID**: ใช้ใส่ใน `sso_config.php`
- **Client Secret**: ใช้ใส่ใน `sso_config.php`
- **Authorization URL**: URL สำหรับ OAuth authorization
- **Token URL**: URL สำหรับแลกเปลี่ยน token
- **User Info URL**: URL สำหรับดึงข้อมูลผู้ใช้

### 6. การทดสอบระบบ

#### 6.1 ทดสอบการตั้งค่า

```javascript
// ใน browser console หรือผ่าน AJAX
fetch('/ProjectNew/backend/sso_login.php?action=test_config')
.then(response => response.json())
.then(data => console.log(data));
```

#### 6.2 ทดสอบ Login Flow

1. ไปที่หน้า login: `frontend/login.html`
2. คลิก "เข้าสู่ระบบด้วย PSU SSO"
3. ระบบจะ redirect ไปยัง PSU SSO
4. หลัง login สำเร็จจะกลับมาที่ระบบ

### 7. การจัดการผู้ใช้ SSO

#### 7.1 ดูรายชื่อผู้ใช้ SSO

```php
// GET /ProjectNew/backend/sso_user_sync.php?action=list
```

#### 7.2 ดูสถิติ

```php
// GET /ProjectNew/backend/sso_user_sync.php?action=stats
```

#### 7.3 ทำความสะอาดข้อมูล

```php
// POST /ProjectNew/backend/sso_user_sync.php
// data: { action: 'cleanup', type: 'all' }
```

### 8. Security Considerations

#### 8.1 HTTPS (บังคับ)

- ใช้ SSL Certificate สำหรับ production
- OAuth 2.0 ไม่ทำงานผ่าน HTTP

#### 8.2 Environment Variables (แนะนำ)

สร้างไฟล์ `.env`:

```
PSU_CLIENT_ID=your_client_id
PSU_CLIENT_SECRET=your_client_secret
PSU_REDIRECT_URI=https://yourdomain.com/ProjectNew/backend/sso_callback.php
```

#### 8.3 File Permissions

```bash
chmod 600 backend/sso_config.php
chmod 755 backend/logs/
```

### 9. Troubleshooting

#### 9.1 ปัญหาที่พบบ่อย

1. **"Invalid redirect_uri"**
   - ตรวจสอบ redirect_uri ใน config ให้ตรงกับที่ลงทะเบียนไว้

2. **"Invalid client_id"**
   - ตรวจสอบ client_id และ client_secret

3. **"CSRF Error"**
   - ปัญหา session หรือ cookies ถูกบล็อค

4. **"SSL Certificate Error"**
   - ตรวจสอบ SSL certificate

#### 9.2 การ Debug

```bash
# ดู logs
tail -f backend/logs/sso_*.log

# ตรวจสอบ database
mysql -u root -p student_db -e "SELECT * FROM users WHERE sso_id IS NOT NULL;"
```

### 10. การติดต่อ Support

- **PSU IT Center**: สำหรับปัญหาเกี่ยวกับ SSO credentials
- **System Admin**: สำหรับปัญหาเกี่ยวกับระบบภายใน

### 11. Files Summary

| File | Description |
|------|-------------|
| `sso_config.php` | การตั้งค่าและฟังก์ชัน OAuth |
| `sso_login.php` | เริ่มต้น SSO login flow |
| `sso_callback.php` | รับและประมวลผล callback |
| `sso_user_sync.php` | จัดการข้อมูลผู้ใช้ SSO |
| `update_database_for_sso.php` | อัพเดต database schema |
| `login.html` | หน้า login พร้อมปุ่ม PSU SSO |

สามารถเริ่มใช้งานได้ทันทีหลังจากกรอก Client Credentials และรัน database update!