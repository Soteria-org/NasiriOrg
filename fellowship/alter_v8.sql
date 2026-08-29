-- ================================================================
-- MANIFEST FELLOWSHIP — ALTER SCRIPT v8
-- Run this if you already have data from v4-v7b.
-- Safe to run multiple times — uses IF NOT EXISTS / IF EXISTS.
--
-- Adds:
--   1. campuses table, seeded with the fellowship's known campus list
--   2. AcademicDataVerified + structured year/semester/program-length
--      columns on members (the data-correction update — see
--      MANIFEST_FELLOWSHIP_SYSTEM.md Section 9.1/9.2)
--   3. terms + term_snapshots tables, feeding the fellowship-wide
--      trajectory report (terms.php / report_trajectory.php)
-- ================================================================

USE fellowship_db;

-- 1. Campuses ------------------------------------------------------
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

-- 2. AcademicDataVerified + structured academic fields on members --
-- Existing members default to FALSE (unverified) and get the
-- one-time post-checkin prompt (see verify_academic_submit.php).
-- New registrations set this TRUE immediately in register.php since
-- the data is captured firsthand on the form.
ALTER TABLE members ADD COLUMN IF NOT EXISTS
    AcademicDataVerified TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE members ADD COLUMN IF NOT EXISTS
    CurrentYearNum TINYINT DEFAULT NULL;
ALTER TABLE members ADD COLUMN IF NOT EXISTS
    CurrentSemesterNum TINYINT DEFAULT NULL;
ALTER TABLE members ADD COLUMN IF NOT EXISTS
    ProgramLengthYears TINYINT DEFAULT NULL;

-- Any member registered before this migration ships is unverified,
-- full stop — this line is a safety net in case the column default
-- above didn't apply cleanly on an older MySQL/MariaDB version.
UPDATE members SET AcademicDataVerified = 0 WHERE AcademicDataVerified IS NULL;

-- 3. Terms + per-term snapshots (trajectory reporting) -------------
-- Deliberately lightweight: no auto-promotion/rollover logic here
-- (that is the larger, separate Section 9.1 build). A "term" here is
-- just a labelled point in time an admin can (re-)capture a snapshot
-- against, so growth/decline across terms is visible on a chart
-- instead of requiring a fresh export every time.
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

SELECT 'Migration complete! All v8 changes applied safely.' AS Result;
