-- ============================================================
-- Smart Community Savings & Micro-Loan Management System
-- Schema v1.0
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ------------------------------------------------------------
-- 1. USERS
-- ------------------------------------------------------------
DROP TABLE IF EXISTS users;
CREATE TABLE users (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    full_name       VARCHAR(100)        NOT NULL,
    email           VARCHAR(150)        NOT NULL UNIQUE,
    phone           VARCHAR(20)         DEFAULT NULL,
    cnic            VARCHAR(20)         DEFAULT NULL,
    password_hash   VARCHAR(255)        NOT NULL,
    role            ENUM('super_admin','category_admin','member')
                                        NOT NULL DEFAULT 'member',
    status          ENUM('pending','active','rejected','suspended')
                                        NOT NULL DEFAULT 'pending',
    otp_code        VARCHAR(10)         DEFAULT NULL,
    otp_expires_at  DATETIME            DEFAULT NULL,
    email_verified  TINYINT(1)          NOT NULL DEFAULT 0,
    created_at      DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP
                                        ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_role (role),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 2. PROJECTS (= Categories)
-- ------------------------------------------------------------
DROP TABLE IF EXISTS projects;
CREATE TABLE projects (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    title             VARCHAR(150)      NOT NULL,
    description       TEXT              DEFAULT NULL,
    target_amount     DECIMAL(12,2)     NOT NULL DEFAULT 0.00,
    status            ENUM('open','ongoing','completed','cancelled')
                                        NOT NULL DEFAULT 'open',
    category_admin_id INT               DEFAULT NULL,
    created_by        INT               NOT NULL,
    created_at        DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP
                                        ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (category_admin_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by)        REFERENCES users(id),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3. CONTRIBUTIONS
--    project_id NULL  =  General / Central Fund
-- ------------------------------------------------------------
DROP TABLE IF EXISTS contributions;
CREATE TABLE contributions (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    member_id       INT             NOT NULL,
    project_id      INT             DEFAULT NULL,
    amount          DECIMAL(12,2)   NOT NULL,
    method          ENUM('easypaisa','bank','cash','other')
                                    NOT NULL DEFAULT 'easypaisa',
    reference_no    VARCHAR(100)    DEFAULT NULL,
    proof_image     VARCHAR(255)    NOT NULL,
    note            TEXT            DEFAULT NULL,
    status          ENUM('pending','verified','rejected')
                                    NOT NULL DEFAULT 'pending',
    verified_by     INT             DEFAULT NULL,
    verified_at     DATETIME        DEFAULT NULL,
    rejection_note  TEXT            DEFAULT NULL,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (member_id)   REFERENCES users(id),
    FOREIGN KEY (project_id)  REFERENCES projects(id) ON DELETE SET NULL,
    FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_status (status),
    INDEX idx_project (project_id),
    INDEX idx_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 4. ALLOCATIONS
-- ------------------------------------------------------------
DROP TABLE IF EXISTS allocations;
CREATE TABLE allocations (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    project_id     INT             NOT NULL,
    amount         DECIMAL(12,2)   NOT NULL,
    note           TEXT            DEFAULT NULL,
    allocated_by   INT             NOT NULL,
    created_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id)   REFERENCES projects(id) ON DELETE CASCADE,
    FOREIGN KEY (allocated_by) REFERENCES users(id),
    INDEX idx_project (project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 5. EXPENSES
-- ------------------------------------------------------------
DROP TABLE IF EXISTS expenses;
CREATE TABLE expenses (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    project_id      INT             NOT NULL,
    submitted_by    INT             NOT NULL,
    title           VARCHAR(150)    NOT NULL,
    expense_type    ENUM('material','labour','transport','other')
                                    NOT NULL DEFAULT 'other',
    amount          DECIMAL(12,2)   NOT NULL,
    description     TEXT            DEFAULT NULL,
    proof_image     VARCHAR(255)    NOT NULL,
    status          ENUM('pending','verified','rejected')
                                    NOT NULL DEFAULT 'pending',
    verified_by     INT             DEFAULT NULL,
    verified_at     DATETIME        DEFAULT NULL,
    rejection_note  TEXT            DEFAULT NULL,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id)   REFERENCES projects(id) ON DELETE CASCADE,
    FOREIGN KEY (submitted_by) REFERENCES users(id),
    FOREIGN KEY (verified_by)  REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_status (status),
    INDEX idx_project (project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 6. LOANS
-- ------------------------------------------------------------
DROP TABLE IF EXISTS loans;
CREATE TABLE loans (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    member_id        INT             NOT NULL,
    amount           DECIMAL(12,2)   NOT NULL,
    interest_percent DECIMAL(5,2)    NOT NULL DEFAULT 0.00,
    total_payable    DECIMAL(12,2)   NOT NULL,
    reason           TEXT            NOT NULL,
    status           ENUM('pending','guarantor_pending','under_review',
                          'approved','rejected','disbursed',
                          'repaying','completed','defaulted')
                                     NOT NULL DEFAULT 'pending',
    approved_by      INT             DEFAULT NULL,
    approved_at      DATETIME        DEFAULT NULL,
    disbursed_at     DATETIME        DEFAULT NULL,
    rejection_note   TEXT            DEFAULT NULL,
    created_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP
                                     ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (member_id)   REFERENCES users(id),
    FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_status (status),
    INDEX idx_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 7. LOAN GUARANTORS
-- ------------------------------------------------------------
DROP TABLE IF EXISTS loan_guarantors;
CREATE TABLE loan_guarantors (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    loan_id      INT             NOT NULL,
    guarantor_id INT             NOT NULL,
    status       ENUM('pending','accepted','rejected')
                                 NOT NULL DEFAULT 'pending',
    responded_at DATETIME        DEFAULT NULL,
    created_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (loan_id)      REFERENCES loans(id) ON DELETE CASCADE,
    FOREIGN KEY (guarantor_id) REFERENCES users(id),
    UNIQUE KEY uq_loan_guarantor (loan_id, guarantor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 8. LOAN REPAYMENTS
-- ------------------------------------------------------------
DROP TABLE IF EXISTS loan_repayments;
CREATE TABLE loan_repayments (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    loan_id        INT             NOT NULL,
    amount         DECIMAL(12,2)   NOT NULL,
    method         ENUM('easypaisa','bank','cash','other')
                                   NOT NULL DEFAULT 'easypaisa',
    reference_no   VARCHAR(100)    DEFAULT NULL,
    proof_image    VARCHAR(255)    NOT NULL,
    status         ENUM('pending','verified','rejected')
                                   NOT NULL DEFAULT 'pending',
    verified_by    INT             DEFAULT NULL,
    verified_at    DATETIME        DEFAULT NULL,
    rejection_note TEXT            DEFAULT NULL,
    created_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (loan_id)     REFERENCES loans(id) ON DELETE CASCADE,
    FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 9. POLLS
-- ------------------------------------------------------------
DROP TABLE IF EXISTS polls;
CREATE TABLE polls (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    question     VARCHAR(255)    NOT NULL,
    description  TEXT            DEFAULT NULL,
    created_by   INT             NOT NULL,
    is_active    TINYINT(1)      NOT NULL DEFAULT 1,
    closes_at    DATETIME        DEFAULT NULL,
    created_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS poll_options;
CREATE TABLE poll_options (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    poll_id     INT             NOT NULL,
    option_text VARCHAR(255)    NOT NULL,
    FOREIGN KEY (poll_id) REFERENCES polls(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS poll_votes;
CREATE TABLE poll_votes (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    poll_id    INT             NOT NULL,
    option_id  INT             NOT NULL,
    member_id  INT             NOT NULL,
    created_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (poll_id)   REFERENCES polls(id) ON DELETE CASCADE,
    FOREIGN KEY (option_id) REFERENCES poll_options(id) ON DELETE CASCADE,
    FOREIGN KEY (member_id) REFERENCES users(id),
    UNIQUE KEY uq_member_poll (member_id, poll_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 10. ANNOUNCEMENTS
-- ------------------------------------------------------------
DROP TABLE IF EXISTS announcements;
CREATE TABLE announcements (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    title       VARCHAR(200)    NOT NULL,
    body        TEXT            NOT NULL,
    created_by  INT             NOT NULL,
    created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 11. PROJECT SURPLUS TRANSFERS
-- ------------------------------------------------------------
DROP TABLE IF EXISTS project_surplus;
CREATE TABLE project_surplus (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    project_id  INT             NOT NULL,
    amount      DECIMAL(12,2)   NOT NULL,
    note        TEXT            DEFAULT NULL,
    recorded_by INT             NOT NULL,
    created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id)  REFERENCES projects(id) ON DELETE CASCADE,
    FOREIGN KEY (recorded_by) REFERENCES users(id),
    INDEX idx_project (project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 12. AUDIT LOG
-- ------------------------------------------------------------
DROP TABLE IF EXISTS audit_log;
CREATE TABLE audit_log (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT             DEFAULT NULL,
    action      VARCHAR(100)    NOT NULL,
    entity_type VARCHAR(50)     DEFAULT NULL,
    entity_id   INT             DEFAULT NULL,
    meta        TEXT            DEFAULT NULL,
    created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_entity (entity_type, entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;