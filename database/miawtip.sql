CREATE DATABASE IF NOT EXISTS miawtip
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE miawtip;

CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name VARCHAR(80) NOT NULL,
  username VARCHAR(30) NOT NULL,
  email VARCHAR(254) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  bio VARCHAR(500) NOT NULL DEFAULT '',
  notifications TINYINT(1) NOT NULL DEFAULT 1,
  bank VARCHAR(80) NOT NULL DEFAULT '',
  account_name VARCHAR(80) NOT NULL DEFAULT '',
  account_number VARCHAR(40) NOT NULL DEFAULT '',
  goal_amount BIGINT UNSIGNED NOT NULL DEFAULT 0,
  profile_theme ENUM('ocean', 'sunset', 'mint', 'lavender') NOT NULL DEFAULT 'ocean',
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY users_username_unique (username),
  UNIQUE KEY users_email_unique (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS support_goals (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(80) NOT NULL,
  amount BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY support_goals_user_id (user_id, id),
  CONSTRAINT support_goals_amount_min CHECK (amount >= 1000),
  CONSTRAINT support_goals_user_fk
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sessions (
  token_hash CHAR(64) NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (token_hash),
  KEY sessions_user_id (user_id),
  KEY sessions_expires_at (expires_at),
  CONSTRAINT sessions_user_fk
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS donations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  supporter VARCHAR(80) NOT NULL,
  amount BIGINT UNSIGNED NOT NULL,
  message VARCHAR(500) NOT NULL DEFAULT '',
  payment ENUM('GoPay', 'DANA', 'QRIS') NOT NULL,
  status ENUM('pending', 'confirmed') NOT NULL DEFAULT 'pending',
  payment_status ENUM('pending_payment', 'confirmed_demo', 'cancelled')
    NOT NULL DEFAULT 'pending_payment',
  message_public TINYINT(1) NOT NULL DEFAULT 1,
  payment_token_hash CHAR(64) NULL,
  goal_id BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY donations_payment_token_unique (payment_token_hash),
  KEY donations_user_status_created (user_id, payment_status, created_at),
  KEY donations_goal_status (goal_id, payment_status),
  CONSTRAINT donations_amount_min CHECK (amount >= 1000),
  CONSTRAINT donations_user_fk
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT donations_goal_fk
    FOREIGN KEY (goal_id) REFERENCES support_goals (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
