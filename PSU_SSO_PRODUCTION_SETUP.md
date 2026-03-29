# 🏛️ การเปลี่ยนจาก Mock SSO ไป PSU SSO จริง

## 📋 สิ่งที่ต้องเตรียม

### 1. ติดต่อ PSU IT Center
- **แผนก**: IT Service Center, มหาวิทยาลัยสงขลานครินทร์
- **วัตถุประสงค์**: ขอลงทะเบียนแอปพลิเคชันสำหรับ PSU SSO
- **ข้อมูลที่ต้องให้**: 
  - ชื่อแอปพลิเคชัน: "ระบบยืม-คืนอุปกรณ์ คณะวิศวกรรมศาสตร์"
  - หน่วยงาน: ภาควิชาวิศวกรรมคอมพิวเตอร์
  - Redirect URI: `https://yourdomain.com/ProjectNew/backend/sso_callback.php`
  - Scopes: `openid profile email`

### 2. ข้อมูลที่จะได้รับ
```
Client ID: xxxxxxxxxxxxxxx
Client Secret: yyyyyyyyyyyy
Authorization URL: https://sso.psu.ac.th/oauth/authorize
Token URL: https://sso.psu.ac.th/oauth/token
User Info URL: https://sso.psu.ac.th/api/user
```

## 🔧 ขั้นตอนการเปลี่ยนแปลง

### 1. อัพเดต Configuration

แก้ไขไฟล์ `backend/sso_config.php`:

```php
$sso_config = [
    // ข้อมูลจริงจาก PSU IT Center
    'client_id' => 'PSU_CLIENT_ID_จริง',
    'client_secret' => 'PSU_CLIENT_SECRET_จริง',
    
    // PSU SSO Endpoints จริง (ตรวจสอบกับ PSU IT)
    'authorize_url' => 'https://sso.psu.ac.th/oauth/authorize',
    'token_url' => 'https://sso.psu.ac.th/oauth/token',
    'user_info_url' => 'https://sso.psu.ac.th/api/user',
    
    // Redirect URI (ต้องตรงกับที่ลงทะเบียนไว้)
    'redirect_uri' => 'https://yourdomain.com/ProjectNew/backend/sso_callback.php',
    'scope' => 'openid profile email',
];
```

### 2. อัพเดต Domain และ SSL

**Production Domain:**
```
Domain: https://coe-equipment.psu.ac.th
SSL Certificate: ต้องมี (บังคับสำหรับ OAuth)
```

**Redirect URI ใน PSU:**
```
https://coe-equipment.psu.ac.th/backend/sso_callback.php
```

### 3. ลบ Mock Server

```bash
# ลบไฟล์ที่ไม่ต้องใช้
rm backend/mock_sso_server.php
rm frontend/sso_test.html
```

## 🧪 ทดสอบ PSU SSO

### 1. ทดสอบ Configuration

```javascript
// ทดสอบผ่าน browser console
fetch('/backend/sso_login.php?action=test_config')
.then(r => r.json())
.then(console.log);
```

### 2. ทดสอบ Login Flow

1. ไปที่: `https://yourdomain.com/frontend/login.html`
2. คลิก "เข้าสู่ระบบด้วย PSU SSO"
3. จะ redirect ไป PSU SSO Portal
4. Login ด้วยบัญชี PSU
5. กลับมาที่ระบบพร้อม login สำเร็จ

## 🔍 การ Debug

### 1. ตรวจสอบ Logs

```bash
tail -f backend/logs/sso_*.log
```

### 2. ปัญหาที่พบบ่อย

**"Invalid redirect_uri"**
- ตรวจสอบ redirect_uri ให้ตรงกับที่ลงทะเบียนไว้
- ต้องใช้ HTTPS ใน production

**"Invalid client_id"**
- ตรวจสอบ client_id และ client_secret
- ตรวจสอบว่า application ใน PSU เปิดใช้งานแล้ว

**"SSL Certificate Error"**
- ต้องมี SSL Certificate ที่ถูกต้อง
- OAuth 2.0 ไม่ทำงานกับ HTTP ใน production

### 3. ข้อมูลผู้ใช้ที่ได้จาก PSU

```json
{
  "sub": "psu_user_id",
  "preferred_username": "firstname.lastname",
  "email": "user@psu.ac.th",
  "given_name": "ชื่อ",
  "family_name": "นามสกุล",
  "name": "ชื่อ นามสกุล",
  "student_id": "6210001234",
  "employee_id": "1234567890",
  "department": "วิศวกรรมคอมพิวเตอร์",
  "faculty": "วิศวกรรมศาสตร์",
  "user_type": "student" // หรือ "staff", "faculty"
}
```

## 📞 ติดต่อสำหรับความช่วยเหลือ

- **PSU IT Center**: สำหรับปัญหา SSO credentials
- **PSU SSO Documentation**: ขอเอกสาร API จาก IT Center
- **Network Team**: สำหรับปัญหา SSL และ domain

## 🎯 สถานะปัจจุบัน

✅ **ระบบพร้อม** - แค่ใส่ข้อมูล PSU จริง
✅ **Database Updated** - รองรับ SSO users
✅ **Code Complete** - ครบทุกฟีเจอร์
⏳ **รอ PSU Credentials** - ติดต่อ PSU IT Center

**หลังจากได้ข้อมูลจาก PSU แล้ว ระบบจะใช้งานได้ทันที!** 🚀