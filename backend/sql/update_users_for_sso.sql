-- SQL Script สำหรับอัพเดต database schema เพื่อรองรับ PSU SSO
-- ไฟล์: backend/sql/update_users_for_sso.sql

-- เพิ่มคอลัมน์ใหม่ในตาราง users สำหรับ SSO integration
ALTER TABLE users ADD COLUMN IF NOT EXISTS sso_id VARCHAR(255) UNIQUE COMMENT 'PSU SSO User ID';
ALTER TABLE users ADD COLUMN IF NOT EXISTS sso_provider VARCHAR(50) DEFAULT 'psu' COMMENT 'SSO Provider (psu, google, etc.)';
ALTER TABLE users ADD COLUMN IF NOT EXISTS email VARCHAR(255) COMMENT 'Email from SSO';
ALTER TABLE users ADD COLUMN IF NOT EXISTS student_id VARCHAR(20) COMMENT 'Student/Employee ID from PSU';
ALTER TABLE users ADD COLUMN IF NOT EXISTS first_name VARCHAR(100) COMMENT 'First name from SSO';
ALTER TABLE users ADD COLUMN IF NOT EXISTS last_name VARCHAR(100) COMMENT 'Last name from SSO';
ALTER TABLE users ADD COLUMN IF NOT EXISTS department VARCHAR(100) COMMENT 'Department from PSU';
ALTER TABLE users ADD COLUMN IF NOT EXISTS faculty VARCHAR(100) COMMENT 'Faculty from PSU';
ALTER TABLE users ADD COLUMN IF NOT EXISTS user_type VARCHAR(20) DEFAULT 'student' COMMENT 'User type (student, staff, faculty)';
ALTER TABLE users ADD COLUMN IF NOT EXISTS last_sso_login TIMESTAMP NULL COMMENT 'Last SSO login timestamp';
ALTER TABLE users ADD COLUMN IF NOT EXISTS sso_created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'When SSO account was created';

-- ทำให้ password field เป็น nullable เพราะ SSO users ไม่ต้องใช้ password
ALTER TABLE users MODIFY COLUMN password VARCHAR(255) NULL COMMENT 'Password (NULL for SSO users)';

-- เพิ่ม index สำหรับ performance
CREATE INDEX IF NOT EXISTS idx_users_sso_id ON users(sso_id);
CREATE INDEX IF NOT EXISTS idx_users_sso_provider ON users(sso_provider);
CREATE INDEX IF NOT EXISTS idx_users_email ON users(email);
CREATE INDEX IF NOT EXISTS idx_users_student_id ON users(student_id);

-- สร้างตาราง sso_tokens สำหรับเก็บ OAuth tokens (optional)
CREATE TABLE IF NOT EXISTS sso_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    access_token TEXT,
    refresh_token TEXT,
    token_type VARCHAR(20) DEFAULT 'Bearer',
    expires_at TIMESTAMP NULL,
    scope TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_sso_tokens_user_id (user_id),
    INDEX idx_sso_tokens_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- สร้างตาราง sso_login_logs สำหรับ audit trail
CREATE TABLE IF NOT EXISTS sso_login_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    sso_id VARCHAR(255),
    login_method VARCHAR(20) DEFAULT 'sso',
    ip_address VARCHAR(45),
    user_agent TEXT,
    success BOOLEAN DEFAULT TRUE,
    error_message TEXT NULL,
    login_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    INDEX idx_sso_logs_user_id (user_id),
    INDEX idx_sso_logs_sso_id (sso_id),
    INDEX idx_sso_logs_login_time (login_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Update existing data (optional)
-- ถ้ามี users ที่มีอยู่แล้วและต้องการให้รองรับทั้ง local login และ SSO
UPDATE users SET 
    sso_provider = NULL,
    user_type = 'local'
WHERE sso_id IS NULL AND password IS NOT NULL;

-- เพิ่ม constraints
ALTER TABLE users ADD CONSTRAINT chk_users_auth_method 
    CHECK (
        (password IS NOT NULL AND sso_id IS NULL) OR 
        (password IS NULL AND sso_id IS NOT NULL) OR
        (password IS NOT NULL AND sso_id IS NOT NULL)
    );

-- View สำหรับ active SSO users
CREATE OR REPLACE VIEW active_sso_users AS
SELECT 
    u.id,
    u.username,
    u.email,
    u.first_name,
    u.last_name,
    CONCAT(u.first_name, ' ', u.last_name) as full_name,
    u.student_id,
    u.department,
    u.faculty,
    u.user_type,
    u.role,
    u.sso_provider,
    u.last_sso_login,
    u.sso_created_at
FROM users u 
WHERE u.sso_id IS NOT NULL 
AND u.sso_provider IS NOT NULL;

-- View สำหรับ user statistics
CREATE OR REPLACE VIEW user_auth_stats AS
SELECT 
    COUNT(*) as total_users,
    SUM(CASE WHEN sso_id IS NOT NULL THEN 1 ELSE 0 END) as sso_users,
    SUM(CASE WHEN password IS NOT NULL AND sso_id IS NULL THEN 1 ELSE 0 END) as local_users,
    SUM(CASE WHEN password IS NOT NULL AND sso_id IS NOT NULL THEN 1 ELSE 0 END) as hybrid_users
FROM users;