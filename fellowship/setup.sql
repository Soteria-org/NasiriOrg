-- ================================================================
-- MANIFEST FELLOWSHIP — DATABASE SETUP v6
-- Run in phpMyAdmin > SQL tab > Go
-- Use alter_v6.sql instead if you already have data from v4/v5
-- ================================================================

CREATE DATABASE IF NOT EXISTS fellowship_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE fellowship_db;

-- Members
CREATE TABLE IF NOT EXISTS members (
    MemberID             INT AUTO_INCREMENT PRIMARY KEY,
    qr_token             VARCHAR(64)  DEFAULT NULL UNIQUE,
    FullName             VARCHAR(100) NOT NULL,
    Contact              VARCHAR(20)  NOT NULL,
    Campus               VARCHAR(100) DEFAULT '',
    Residence            VARCHAR(100) DEFAULT '',
    Course               VARCHAR(100) DEFAULT '',
    AcademicYear         VARCHAR(20)  DEFAULT '',
    Status               VARCHAR(20)  NOT NULL DEFAULT 'Regular',
    Consent              TINYINT(1)   NOT NULL DEFAULT 0,
    AcademicDataVerified TINYINT(1)   NOT NULL DEFAULT 0,
    CurrentYearNum       TINYINT      DEFAULT NULL,
    CurrentSemesterNum   TINYINT      DEFAULT NULL,
    ProgramLengthYears   TINYINT      DEFAULT NULL,
    RegisteredOn         TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_contact (Contact)
);

-- Campuses — the controlled dropdown list (+ "Other" free text on forms)
CREATE TABLE IF NOT EXISTS campuses (
    CampusID   INT AUTO_INCREMENT PRIMARY KEY,
    CampusName VARCHAR(100) NOT NULL UNIQUE,
    IsActive   TINYINT(1)   NOT NULL DEFAULT 1,
    SortOrder  INT          NOT NULL DEFAULT 0,
    AddedOn    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
);

INSERT IGNORE INTO campuses (CampusName, SortOrder) VALUES
    ('MUBS', 1), ('MUK', 2), ('Kyambogo', 3), ('Butabika', 4),
    ('ISBAT', 5), ('KIU', 6), ('Victoria University', 7),
    ('MATABACUS', 8), ('SLAU', 9), ('IUEA', 10), ('Cavendish', 11),
    ('Nakawa Vocational', 12), ('City Campus', 13),
    ('Clarke International', 14), ('Metropolitan', 15), ('YMCA', 16),
    ('Ernest Cook', 17), ('UICT', 18), ('Aga Khan', 19);

-- Terms — labelled points in time an admin can snapshot member counts
-- against, for the fellowship-wide trajectory report.
CREATE TABLE IF NOT EXISTS terms (
    TermID    INT AUTO_INCREMENT PRIMARY KEY,
    TermLabel VARCHAR(50) NOT NULL UNIQUE,
    CreatedAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS term_snapshots (
    SnapshotID     INT AUTO_INCREMENT PRIMARY KEY,
    TermID         INT NOT NULL,
    Campus         VARCHAR(100) NOT NULL DEFAULT 'Unspecified',
    CurrentYearNum TINYINT DEFAULT NULL,
    MemberCount    INT NOT NULL DEFAULT 0,
    SnapshotAt     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (TermID) REFERENCES terms(TermID) ON DELETE CASCADE
);

-- Sessions — every Monday the fellowship officially met
CREATE TABLE IF NOT EXISTS sessions (
    SessionID   INT AUTO_INCREMENT PRIMARY KEY,
    SessionDate DATE        NOT NULL UNIQUE,
    Title       VARCHAR(100) DEFAULT '',
    OpenedAt    TIMESTAMP   DEFAULT CURRENT_TIMESTAMP,
    ClosedAt    TIMESTAMP   NULL DEFAULT NULL,
    IsOpen      TINYINT(1)  NOT NULL DEFAULT 1,
    OnlineToken VARCHAR(64) DEFAULT NULL UNIQUE
);

-- Attendance — one row per member per session
CREATE TABLE IF NOT EXISTS attendance (
    AttendanceID    INT AUTO_INCREMENT PRIMARY KEY,
    MemberID        INT         NOT NULL,
    SessionDate     DATE        NOT NULL,
    AttendanceMode  VARCHAR(10) NOT NULL DEFAULT 'in-person',
    CheckInTime     TIMESTAMP   DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (MemberID) REFERENCES members(MemberID) ON DELETE CASCADE,
    UNIQUE KEY unique_checkin (MemberID, SessionDate)
);

-- Souls won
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

-- Settings (admin password, etc.)
CREATE TABLE IF NOT EXISTS settings (
    SettingID    INT AUTO_INCREMENT PRIMARY KEY,
    SettingKey   VARCHAR(50)  NOT NULL UNIQUE,
    SettingValue TEXT         NOT NULL,
    UpdatedOn    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

SELECT 'Setup complete! All tables created.' AS Result;
