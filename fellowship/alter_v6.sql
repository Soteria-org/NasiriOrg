-- ================================================================
-- MANIFEST FELLOWSHIP — ALTER SCRIPT v6
-- Run this if you already have data from v4 or v5.
-- Safe to run multiple times — uses IF NOT EXISTS / IF EXISTS.
-- ================================================================

USE fellowship_db;

-- 1. Add QR token to members if missing
ALTER TABLE members ADD COLUMN IF NOT EXISTS
    qr_token VARCHAR(64) DEFAULT NULL;

-- Add unique index if not already there
SET @exists := (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = 'fellowship_db'
    AND table_name = 'members' AND index_name = 'unique_qr_token'
);
SET @sql := IF(@exists = 0,
    'ALTER TABLE members ADD UNIQUE KEY unique_qr_token (qr_token)',
    'SELECT "qr index already exists"');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. Generate QR tokens for all members that don't have one yet
UPDATE members
SET qr_token = MD5(CONCAT(MemberID, '-', RegisteredOn, '-', RAND()))
WHERE qr_token IS NULL OR qr_token = '';

-- 3. Sessions table
CREATE TABLE IF NOT EXISTS sessions (
    SessionID   INT AUTO_INCREMENT PRIMARY KEY,
    SessionDate DATE         NOT NULL UNIQUE,
    Title       VARCHAR(100) DEFAULT '',
    OpenedAt    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    ClosedAt    TIMESTAMP    NULL DEFAULT NULL,
    IsOpen      TINYINT(1)   NOT NULL DEFAULT 1,
    OnlineToken VARCHAR(64)  DEFAULT NULL UNIQUE
);

-- 4. Back-fill sessions from existing attendance dates
INSERT IGNORE INTO sessions (SessionDate, Title, IsOpen)
SELECT DISTINCT SessionDate, 'Imported Session', 0
FROM attendance;

-- 5. Add AttendanceMode column to attendance if missing
ALTER TABLE attendance ADD COLUMN IF NOT EXISTS
    AttendanceMode VARCHAR(10) NOT NULL DEFAULT 'in-person'
    AFTER SessionDate;

-- 6. Souls won table
CREATE TABLE IF NOT EXISTS souls_won (
    SoulID       INT AUTO_INCREMENT PRIMARY KEY,
    FullName     VARCHAR(100) NOT NULL,
    Contact      VARCHAR(20)  DEFAULT '',
    Campus       VARCHAR(100) DEFAULT '',
    SessionDate  DATE         NOT NULL,
    LeadBy       VARCHAR(100) DEFAULT '',
    Notes        TEXT,
    RegisteredOn TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
);

-- 7. Settings table
CREATE TABLE IF NOT EXISTS settings (
    SettingID    INT AUTO_INCREMENT PRIMARY KEY,
    SettingKey   VARCHAR(50)  NOT NULL UNIQUE,
    SettingValue TEXT         NOT NULL,
    UpdatedOn    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

SELECT 'Migration complete! All v6 changes applied safely.' AS Result;
