CREATE DATABASE IF NOT EXISTS tmj_rps
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE tmj_rps;

CREATE TABLE IF NOT EXISTS users (
  id VARCHAR(40) PRIMARY KEY,
  nama VARCHAR(180) NOT NULL,
  username VARCHAR(80) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin', 'dosen', 'koops') NOT NULL,
  profile_photo VARCHAR(255) NULL,
  signature_photo VARCHAR(255) NULL,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rps (
  id VARCHAR(40) PRIMARY KEY,
  kode_dokumen VARCHAR(80) NOT NULL,
  status ENUM('draft', 'submitted', 'approved', 'revisi') NOT NULL DEFAULT 'draft',
  identitas_json LONGTEXT NOT NULL,
  otorisasi_json LONGTEXT NOT NULL,
  konten_json LONGTEXT NOT NULL,
  review_json LONGTEXT NOT NULL,
  created_by VARCHAR(40) NULL,
  lock_user_id VARCHAR(40) NULL,
  lock_at BIGINT NULL,
  created_at DATE NOT NULL,
  updated_at DATE NOT NULL,
  INDEX idx_rps_status (status),
  CONSTRAINT fk_rps_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_rps_lock_user FOREIGN KEY (lock_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rps_assignments (
  rps_id VARCHAR(40) NOT NULL,
  user_id VARCHAR(40) NOT NULL,
  PRIMARY KEY (rps_id, user_id),
  CONSTRAINT fk_assignment_rps FOREIGN KEY (rps_id) REFERENCES rps(id) ON DELETE CASCADE,
  CONSTRAINT fk_assignment_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id VARCHAR(40) NOT NULL,
  message VARCHAR(500) NOT NULL,
  link VARCHAR(255) NOT NULL DEFAULT '',
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_notifications_user (user_id, is_read, created_at),
  CONSTRAINT fk_notification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rps_history (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  rps_id VARCHAR(40) NOT NULL,
  user_id VARCHAR(40) NULL,
  actor_name VARCHAR(180) NOT NULL,
  action VARCHAR(180) NOT NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_rps_history_latest (rps_id, created_at, id),
  CONSTRAINT fk_rps_history_rps FOREIGN KEY (rps_id) REFERENCES rps(id) ON DELETE CASCADE,
  CONSTRAINT fk_rps_history_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
