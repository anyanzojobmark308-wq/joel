-- ============================================================
--  FraudGuard – Real-Time Notification System Tables
--  Run this in phpMyAdmin → fraudguard_db → SQL tab
-- ============================================================

USE fraudguard_db;

-- ─── Real-time instant notifications ─────────────────────
-- Replaces the basic notifications table with richer fields
ALTER TABLE notifications
  ADD COLUMN IF NOT EXISTS is_instant   TINYINT(1)   DEFAULT 0       AFTER is_read,
  ADD COLUMN IF NOT EXISTS action_url   VARCHAR(255) DEFAULT NULL     AFTER is_instant,
  ADD COLUMN IF NOT EXISTS icon         VARCHAR(10)  DEFAULT '🔔'     AFTER action_url,
  ADD COLUMN IF NOT EXISTS category     VARCHAR(50)  DEFAULT 'general' AFTER icon;

-- ─── Activity feed (real-time log for admin) ──────────────
CREATE TABLE IF NOT EXISTS activity_feed (
    feed_id       INT AUTO_INCREMENT PRIMARY KEY,
    user_id       INT,
    actor_name    VARCHAR(150),
    event_type    VARCHAR(50)  NOT NULL,
    title         VARCHAR(200) NOT NULL,
    description   TEXT,
    icon          VARCHAR(10)  DEFAULT '📋',
    color         VARCHAR(20)  DEFAULT 'blue',
    ref_id        INT,
    ref_type      VARCHAR(50),
    is_read       TINYINT(1)   DEFAULT 0,
    created_at    DATETIME     DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL
);

-- ─── Auto-response rules ──────────────────────────────────
CREATE TABLE IF NOT EXISTS auto_response_log (
    log_id        INT AUTO_INCREMENT PRIMARY KEY,
    trigger_type  VARCHAR(50)  NOT NULL,
    ref_id        INT,
    message       TEXT,
    sent_to       INT,
    created_at    DATETIME     DEFAULT CURRENT_TIMESTAMP
);

-- ─── Seed some activity feed data ─────────────────────────
INSERT IGNORE INTO activity_feed (actor_name, event_type, title, description, icon, color)
VALUES
  ('System', 'system_start', 'FraudGuard Activated', 'Real-time monitoring is now active', '🛡️', 'blue'),
  ('System', 'rule_check',   'Fraud Rules Loaded',   '4 detection rules active and monitoring', '⚙️', 'green');

SELECT 'Real-time tables ready!' AS Result;
