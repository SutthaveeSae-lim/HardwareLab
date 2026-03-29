# ระบบ Admin Role สำหรับระบบยืม-คืนอุปกรณ์

## การติดตั้งและการใช้งาน

### 1. การสร้าง Admin Role และกำหนด Admin คนแรก

ระบบได้ถูกอัปเดตให้รองรับ Admin Role โดยมีคุณสมบัติดังนี้:

#### ไฟล์ที่เพิ่มใหม่:
- `backend/create_admin.php` - สคริปต์สำหรับสร้าง admin role และกำหนด admin คนแรก
- `backend/admin_functions.php` - ฟังก์ชันสำหรับจัดการ admin
- `backend/admin_management.php` - API สำหรับจัดการ admin
- `backend/logout.php` - สำหรับออกจากระบบ
- `backend/setup_kq108.php` - สำหรับตรวจสอบและสร้างผู้ใช้ kq108
- `backend/test_admin_system.php` - สำหรับทดสอบระบบ admin
- `frontend/admin.html` - หน้า Admin Panel

#### ไฟล์ที่แก้ไข:
- `backend/login.php` - เพิ่มการส่ง role มาด้วยเมื่อ login
- `frontend/index.html` - เพิ่มลิงก์ Admin Panel (แสดงเฉพาะ admin)

### 2. ข้อมูล Admin คนแรก

**ผู้ใช้ที่ได้รับสิทธิ์ admin:**
- Username: `KQ108`
- Student ID: `6210110325`
- ชื่อ: วัชรินทร์ หลักเมือง
- Role: admin

### 3. การเข้าถึง Admin Panel

1. เข้าสู่ระบบด้วย username `KQ108`
2. หน้าหลักจะแสดงลิงก์ "🔧 Admin Panel" (เฉพาะ admin เท่านั้น)
3. คลิกเพื่อเข้าสู่หน้า Admin Panel
4. หรือเข้าถึงโดยตรงที่: `http://localhost/ProjectNew/frontend/admin.html`

### 4. ฟีเจอร์ Admin Panel

#### 4.1 Dashboard หลัก
- แสดงสถิติผู้ใช้ทั้งหมด
- แสดงจำนวน admin และ student
- แสดงรายการ admin ปัจจุบัน

#### 4.2 การค้นหาผู้ใช้
- ค้นหาด้วยชื่อผู้ใช้, รหัสนักศึกษา, ชื่อ, หรือนามสกุล
- แสดงผลการค้นหาในรูปแบบตาราง
- แสดง role ปัจจุบันของแต่ละผู้ใช้

#### 4.3 การจัดการสิทธิ์
- **เลื่อนเป็น Admin**: เปลี่ยน role จาก student เป็น admin
- **ลดสิทธิ์**: เปลี่ยน role จาก admin เป็น student
- ป้องกันการลดสิทธิ์ตัวเอง
- มีการยืนยันก่อนการเปลี่ยนแปลง

### 5. ระบบรักษาความปลอดภัย

#### 5.1 การตรวจสอบสิทธิ์
- ตรวจสอบ session ก่อนเข้าถึง API
- ตรวจสอบ role ก่อนอนุญาตให้เข้าถึงฟีเจอร์ admin
- หน้า Admin Panel จะ redirect ผู้ใช้ที่ไม่ใช่ admin

#### 5.2 การป้องกันการใช้งานผิด
- ไม่สามารถลดสิทธิ์ตัวเองได้
- การยืนยันก่อนการเปลี่ยนแปลงสิทธิ์
- ข้อความแสดงผลลัพธ์ที่ชัดเจน

### 6. API Endpoints

#### 6.1 GET User Role
```
POST /backend/admin_management.php
action=get_user_role
```

#### 6.2 Get All Admins
```
POST /backend/admin_management.php
action=get_admins
```

#### 6.3 Search Users
```
POST /backend/admin_management.php
action=search_users
search=[search_term]
```

#### 6.4 Promote to Admin
```
POST /backend/admin_management.php
action=promote_admin
user_id=[user_id]
```

#### 6.5 Demote from Admin
```
POST /backend/admin_management.php
action=demote_admin
user_id=[user_id]
```

### 7. ฐานข้อมูล

#### 7.1 โครงสร้างตาราง users (อัปเดต)
```sql
ALTER TABLE users MODIFY COLUMN role ENUM('student', 'admin') DEFAULT 'student';
```

#### 7.2 ข้อมูล Admin คนแรก
```sql
UPDATE users SET role = 'admin' WHERE student_id = 'kq108' OR username = 'kq108';
```

### 8. การใช้งานสำหรับ Admin

#### 8.1 เพิ่ม Admin ใหม่
1. ค้นหาผู้ใช้ที่ต้องการเลื่อนเป็น admin
2. คลิกปุ่ม "เลื่อนเป็น Admin"
3. ยืนยันการเปลี่ยนแปลง

#### 8.2 ลดสิทธิ์ Admin
1. ค้นหา admin ที่ต้องการลดสิทธิ์
2. คลิกปุ่ม "ลดสิทธิ์"
3. ยืนยันการเปลี่ยนแปลง

#### 8.3 ดูรายการ Admin ทั้งหมด
- รายการ admin จะแสดงในส่วน "ผู้ดูแลระบบปัจจุบัน"
- แสดงข้อมูลชื่อ, username, รหัสนักศึกษา, และอีเมล

### 9. การทดสอบระบบ

สามารถรันการทดสอบได้ด้วยคำสั่ง:
```bash
php backend/test_admin_system.php
```

การทดสอบจะตรวจสอบ:
- โครงสร้างฐานข้อมูล
- รายการผู้ใช้และ role
- สถิติระบบ
- ฟังก์ชัน admin ต่างๆ

### 10. หมายเหตุสำคัญ

- Admin คนแรก (KQ108) ไม่สามารถลดสิทธิ์ตัวเองได้
- ระบบจะป้องกันการมี admin 0 คน
- การเปลี่ยน role จะมีผลทันทีและไม่สามารถ undo ได้
- ผู้ใช้ที่เป็น admin จะเห็นลิงก์ "Admin Panel" ในเมนูหลัก
