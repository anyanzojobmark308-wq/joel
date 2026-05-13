-- ============================================================
--  FraudGuard – Enhanced Deposit System
--  Run in phpMyAdmin → fraudguard_db → SQL tab
-- ============================================================

USE fraudguard_db;

-- Add fraud question fields to deposit_requests
ALTER TABLE deposit_requests
  ADD COLUMN IF NOT EXISTS deposit_count     INT          DEFAULT 1          AFTER status,
  ADD COLUMN IF NOT EXISTS requires_review   TINYINT(1)   DEFAULT 0          AFTER deposit_count,
  ADD COLUMN IF NOT EXISTS fraud_answers     TEXT         DEFAULT NULL        AFTER requires_review,
  ADD COLUMN IF NOT EXISTS fraud_risk_score  DECIMAL(5,2) DEFAULT 0.00       AFTER fraud_answers,
  ADD COLUMN IF NOT EXISTS auto_approved     TINYINT(1)   DEFAULT 0          AFTER fraud_risk_score,
  ADD COLUMN IF NOT EXISTS reviewer_note     TEXT         DEFAULT NULL        AFTER auto_approved;

-- Track deposit frequency per user per day
CREATE TABLE IF NOT EXISTS deposit_daily_count (
    count_id    INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT          NOT NULL,
    dep_date    DATE         NOT NULL,
    total_count INT          DEFAULT 0,
    total_amount DECIMAL(15,2) DEFAULT 0.00,
    created_at  DATETIME     DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_user_date (user_id, dep_date),
    FOREIGN KEY (user_id) REFERENCES users(user_id)
);

-- Fraud question templates
CREATE TABLE IF NOT EXISTS fraud_questions (
    q_id        INT AUTO_INCREMENT PRIMARY KEY,
    question    VARCHAR(500) NOT NULL,
    category    VARCHAR(50)  NOT NULL,  -- 'source','purpose','identity','frequency'
    is_active   TINYINT(1)   DEFAULT 1,
    risk_weight DECIMAL(3,1) DEFAULT 1.0,
    created_at  DATETIME     DEFAULT CURRENT_TIMESTAMP
);

-- Insert default fraud intervention questions
INSERT IGNORE INTO fraud_questions (q_id, question, category, risk_weight) VALUES
(1, 'Where did the money you are depositing come from?', 'source', 2.0),
(2, 'What is the purpose of this deposit?', 'purpose', 1.5),
(3, 'Is this money from your personal income or savings?', 'identity', 2.0),
(4, 'Did someone ask or instruct you to make this deposit?', 'identity', 3.0),
(5, 'Are you making this deposit on behalf of someone else?', 'identity', 2.5),
(6, 'Have you recently received money from an unknown or unexpected source?', 'source', 3.0),
(7, 'Is this your normal deposit amount compared to previous deposits?', 'frequency', 1.5),
(8, 'Can you confirm this is your own money and no one is forcing you to deposit?', 'identity', 2.5);

SELECT 'Enhanced deposit tables ready!' AS Result;
