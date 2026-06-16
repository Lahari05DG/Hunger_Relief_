-- ============================================================
-- Hunger Relief Food Donation Platform — Database Schema
-- ============================================================

CREATE DATABASE IF NOT EXISTS hunger_relief;
USE hunger_relief;

-- -----------------------------------------------------------
-- Users table
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(100)    NOT NULL,
    email           VARCHAR(150)    UNIQUE NOT NULL,
    phone           VARCHAR(20),
    password_hash   VARCHAR(255)    NOT NULL,
    role            ENUM('donor', 'volunteer', 'admin') NOT NULL DEFAULT 'donor',
    address         TEXT,
    avatar_color    VARCHAR(7)      DEFAULT '#10B981',
    is_active       BOOLEAN         DEFAULT TRUE,
    total_donations INT             DEFAULT 0,
    total_deliveries INT            DEFAULT 0,
    created_at      TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- Donations table with full lifecycle
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS donations (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    donor_id        INT             NOT NULL,
    volunteer_id    INT             DEFAULT NULL,
    food_type       VARCHAR(100)    NOT NULL,
    quantity        VARCHAR(50)     NOT NULL,
    description     TEXT,
    pickup_address  TEXT            NOT NULL,
    pickup_date     DATE,
    pickup_time     TIME,
    expiry_date     DATE,
    status          ENUM('pending', 'accepted', 'picked_up', 'delivered', 'cancelled') DEFAULT 'pending',
    created_at      TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (donor_id)     REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (volunteer_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- Activity log
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS activity_log (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT             NOT NULL,
    action      VARCHAR(100)    NOT NULL,
    details     TEXT,
    created_at  TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- Indexes for performance
-- -----------------------------------------------------------
CREATE INDEX idx_donations_status    ON donations(status);
CREATE INDEX idx_donations_donor     ON donations(donor_id);
CREATE INDEX idx_donations_volunteer ON donations(volunteer_id);
CREATE INDEX idx_users_role          ON users(role);
CREATE INDEX idx_activity_user       ON activity_log(user_id);

-- -----------------------------------------------------------
-- Seed admin user  (password: admin123)
-- Hash generated via: password_hash('admin123', PASSWORD_BCRYPT)
-- -----------------------------------------------------------
INSERT INTO users (name, email, password_hash, role) VALUES
('Admin', 'admin@hungerrelief.org',
 '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
 'admin');
