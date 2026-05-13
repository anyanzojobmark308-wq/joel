-- ============================================================
--  FraudGuard – Password Reset & Security Tables
--  Run this in phpMyAdmin SQL tab on fraudguard_db
-- ============================================================

USE fraudguard_db;

-- Password reset tokens table
CREATE TABLE IF NOT EXISTS password_reset_tokens (
    token_id      INT AUTO_INCREMENT PRIMARY KEY,
    user_id       INT          NOT NULL,
    email         VARCHAR(150) NOT NULL,
    token         VARCHAR(10)  NOT NULL,   -- 6-digit code
    token_hash    VARCHAR(255) NOT NULL,   -- hashed version stored
    expires_at    DATETIME     NOT NULL,   -- valid for 15 minutes
    is_used       TINYINT(1)   DEFAULT 0,
    created_at    DATETIME     DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

-- Index for fast lookup
CREATE INDEX IF NOT EXISTS idx_reset_email ON password_reset_tokens(email);
CREATE INDEX IF NOT EXISTS idx_reset_token ON password_reset_tokens(token_hash);

SELECT 'password_reset_tokens table created successfully!' AS Result;
