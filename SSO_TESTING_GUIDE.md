# SSO ระบบทดสอบ - คู่มือการใช้งาน

## 🎯 สถานะปัจจุบัน: Mock SSO สำหรับทดสอบ

ตอนนี้ระบบใช้ **Mock SSO Server** สำหรับการทดสอบเนื่องจากยังไม่มี Authentik server

## 🚀 วิธีทดสอบ SSO

### 1. อัพเดต Database
```
เข้าไปที่: http://localhost/ProjectNew/backend/update_database_for_sso.php
คลิก: "รัน Database Update"
```

### 2. ทดสอบ SSO Login
1. เข้าไปที่: `http://localhost/ProjectNew/frontend/login.html`
2. คลิกปุ่ม "เข้าสู่ระบบด้วย SSO"
3. เลือกผู้ใช้ทดสอบจากรายการ:
   - **ทดสอบ นักศึกษา** (test.student) - นักศึกษาปริญญาตรี
   - **ดร.ทดสอบ อาจารย์** (test.teacher) - อาจารย์
   - **ทดสอบ เจ้าหน้าที่** (test.staff) - เจ้าหน้าที่

### 3. ตรวจสอบผลลัพธ์
หลังจาก login สำเร็จ ระบบจะ:
- สร้างผู้ใช้ใหม่ในฐานข้อมูลอัตโนมัติ
- เก็บข้อมูลจาก SSO (ชื่อ, email, รหัสนักศึกษา, ภาควิชา)
- เข้าสู่ระบบและไปยังหน้าหลัก

## 📊 ผู้ใช้ทดสอบที่มีให้

| Username | ชื่อ-สกุล | ประเภท | รหัส | Email |
|----------|-----------|---------|------|-------|
| test.student | ทดสอบ นักศึกษา | Student | 6210001234 | test.student@psu.ac.th |
| test.teacher | ดร.ทดสอบ อาจารย์ | Faculty | 1234567890 | test.teacher@psu.ac.th |
| test.staff | ทดสอบ เจ้าหน้าที่ | Staff | 0987654321 | test.staff@psu.ac.th |

## 🔧 จัดการผู้ใช้ SSO (Admin)

### ดูรายชื่อผู้ใช้ SSO
```
GET: http://localhost/ProjectNew/backend/sso_user_sync.php?action=list
```

### ดูสถิติ
```
GET: http://localhost/ProjectNew/backend/sso_user_sync.php?action=stats
```

### ทำความสะอาดข้อมูล
```
POST: http://localhost/ProjectNew/backend/sso_user_sync.php
Body: { "action": "cleanup", "type": "all" }
```

## 🎭 Mock Server Endpoints

ระบบ Mock SSO ที่สร้างขึ้นมี endpoints:

- **Authorization**: `/backend/mock_sso_server.php?action=authorize`
- **Token**: `/backend/mock_sso_server.php?action=token` 
- **User Info**: `/backend/mock_sso_server.php?action=userinfo`

## 🔄 การเปลี่ยนไปใช้ Authentik จริง

เมื่อมี Authentik server แล้ว:

### 1. อัพเดต `backend/sso_config.php`:
```php
// เปลี่ยนจาก Mock endpoints
'authorize_url' => 'https://your-authentik-domain/application/o/authorize/',
'token_url' => 'https://your-authentik-domain/application/o/token/',
'user_info_url' => 'https://your-authentik-domain/application/o/userinfo/',

// อัพเดต redirect URI
'redirect_uri' => 'https://your-domain.com/ProjectNew/backend/sso_callback.php',
```

### 2. ตั้งค่าใน Authentik:
- **Client Type**: Confidential
- **Grant Type**: Authorization Code
- **Redirect URIs**: ตามที่กำหนดใน config
- **Scopes**: `openid profile email`

### 3. ลบ Mock Server:
- ลบไฟล์ `backend/mock_sso_server.php`
- อัพเดต client credentials ใหม่

## 🐛 Troubleshooting

### ปัญหาที่อาจเจอ:

1. **Database Error**: รัน database update ก่อน
2. **Session Error**: Clear browser cookies
3. **Permission Error**: ตรวจสอบ file permissions

### Debug Logs:
```bash
# ดู SSO logs
cat backend/logs/sso_*.log

# ตรวจสอบ database
SELECT * FROM users WHERE sso_id IS NOT NULL;
```

## 🔒 Security Notes

- Mock server ใช้สำหรับ development เท่านั้น
- ห้ามใช้ใน production
- Client credentials ที่ให้มาใช้ได้กับ Mock server เท่านั้น

ระบบพร้อมทดสอบแล้ว! 🎉