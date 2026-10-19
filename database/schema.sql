-- ============================================================
-- Smart Community Savings & Micro-Loan Management System
-- Schema v1.1
-- Safe for fresh installs: this file never drops existing tables or data.
-- ============================================================

SET NAMES utf8mb4;
-- Do not disable foreign-key checks during a normal schema import.


-- ------------------------------------------------------------
-- 1. USERS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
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
    password_reset_token VARCHAR(64)    DEFAULT NULL,
    password_reset_expires_at DATETIME  DEFAULT NULL,
    email_verified  TINYINT(1)          NOT NULL DEFAULT 0,
    created_at      DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP
                                        ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_role (role),
    INDEX idx_status (status),
    UNIQUE KEY uq_password_reset_token (password_reset_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 2. PROJECTS (= Categories)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS projects (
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
CREATE TABLE IF NOT EXISTS contributions (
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
    FOREIGN KEY (project_id)  REFERENCES projects(id) ON DELETE RESTRICT,
    FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_status (status),
    INDEX idx_project (project_id),
    INDEX idx_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 4. ALLOCATIONS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS allocations (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    project_id     INT             NOT NULL,
    amount         DECIMAL(12,2)   NOT NULL,
    note           TEXT            DEFAULT NULL,
    allocated_by   INT             NOT NULL,
    created_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id)   REFERENCES projects(id) ON DELETE RESTRICT,
    FOREIGN KEY (allocated_by) REFERENCES users(id),
    INDEX idx_project (project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 5. EXPENSES
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS expenses (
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
    FOREIGN KEY (project_id)   REFERENCES projects(id) ON DELETE RESTRICT,
    FOREIGN KEY (submitted_by) REFERENCES users(id),
    FOREIGN KEY (verified_by)  REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_status (status),
    INDEX idx_project (project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 6. LOANS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS loans (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    member_id        INT             NOT NULL,
    amount           DECIMAL(12,2)   NOT NULL,
    interest_percent DECIMAL(5,2)    NOT NULL DEFAULT 0.00,
    total_payable    DECIMAL(12,2)   NOT NULL,
    reason           TEXT            NOT NULL,
    document_path    VARCHAR(255)    DEFAULT NULL,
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
CREATE TABLE IF NOT EXISTS loan_guarantors (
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
CREATE TABLE IF NOT EXISTS loan_repayments (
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
CREATE TABLE IF NOT EXISTS polls (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    question     VARCHAR(255)    NOT NULL,
    description  TEXT            DEFAULT NULL,
    created_by   INT             NOT NULL,
    is_active    TINYINT(1)      NOT NULL DEFAULT 1,
    closes_at    DATETIME        DEFAULT NULL,
    created_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS poll_options (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    poll_id     INT             NOT NULL,
    option_text VARCHAR(255)    NOT NULL,
    FOREIGN KEY (poll_id) REFERENCES polls(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS poll_votes (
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
CREATE TABLE IF NOT EXISTS announcements (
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
CREATE TABLE IF NOT EXISTS project_surplus (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    project_id  INT             NOT NULL,
    amount      DECIMAL(12,2)   NOT NULL,
    note        TEXT            DEFAULT NULL,
    recorded_by INT             NOT NULL,
    created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id)  REFERENCES projects(id) ON DELETE RESTRICT,
    FOREIGN KEY (recorded_by) REFERENCES users(id),
    INDEX idx_project (project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 12. NOTIFICATIONS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS notifications (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT          NOT NULL,
    title      VARCHAR(200) NOT NULL,
    body       TEXT         DEFAULT NULL,
    link       VARCHAR(500) DEFAULT NULL,
    is_read    TINYINT(1)   NOT NULL DEFAULT 0,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_read_created (user_id, is_read, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 13. COMPLAINTS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS complaints (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    member_id   INT          NOT NULL,
    subject     VARCHAR(200) NOT NULL,
    message     TEXT         NOT NULL,
    category    VARCHAR(80)  DEFAULT NULL,
    related_id  INT          DEFAULT NULL,
    status      ENUM('open','answered','closed') NOT NULL DEFAULT 'open',
    replied_by  INT          DEFAULT NULL,
    admin_reply TEXT         DEFAULT NULL,
    replied_at  DATETIME     DEFAULT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (member_id) REFERENCES users(id),
    FOREIGN KEY (replied_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_complaints_member (member_id),
    INDEX idx_complaints_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 14. PROJECT MEDIA
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS project_media (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    project_id  INT          NOT NULL,
    uploaded_by INT          NOT NULL,
    title       VARCHAR(200) NOT NULL,
    description TEXT         DEFAULT NULL,
    file_path   VARCHAR(255) NOT NULL,
    file_type   ENUM('image','video') NOT NULL DEFAULT 'image',
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    FOREIGN KEY (uploaded_by) REFERENCES users(id),
    INDEX idx_media_project (project_id),
    INDEX idx_media_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 15. AUDIT LOG
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS audit_log (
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