-- Garden Spot schema (MySQL 8+)
CREATE DATABASE IF NOT EXISTS garden_spot CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE garden_spot;

CREATE TABLE users (
  id            CHAR(36) PRIMARY KEY,
  email         VARCHAR(255) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE profiles (
  id          CHAR(36) PRIMARY KEY,
  full_name   VARCHAR(255),
  phone       VARCHAR(64),
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_profiles_user FOREIGN KEY (id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE user_roles (
  id         CHAR(36) PRIMARY KEY,
  user_id    CHAR(36) NOT NULL,
  role       ENUM('admin','user') NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_user_role (user_id, role),
  CONSTRAINT fk_roles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE bookings (
  id               CHAR(36) PRIMARY KEY,
  user_id          CHAR(36),
  services         JSON NOT NULL,
  additional_notes TEXT,
  preferred_date   DATE NOT NULL,
  preferred_time   VARCHAR(32) NOT NULL,
  contact_name     VARCHAR(255) NOT NULL,
  contact_email    VARCHAR(255) NOT NULL,
  contact_phone    VARCHAR(64)  NOT NULL,
  address          TEXT NOT NULL,
  status           ENUM('pending','confirmed','rescheduled','completed','cancelled') NOT NULL DEFAULT 'pending',
  admin_notes      TEXT,
  created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_bookings_user (user_id),
  INDEX idx_bookings_slot (preferred_date, preferred_time),
  CONSTRAINT fk_bookings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE booking_status_events (
  id          CHAR(36) PRIMARY KEY,
  booking_id  CHAR(36) NOT NULL,
  user_id     CHAR(36) NOT NULL,
  from_status VARCHAR(32),
  to_status   VARCHAR(32) NOT NULL,
  note        TEXT,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_events_booking (booking_id),
  CONSTRAINT fk_events_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE booking_change_requests (
  id              CHAR(36) PRIMARY KEY,
  booking_id      CHAR(36) NOT NULL,
  user_id         CHAR(36) NOT NULL,
  proposed_date   DATE,
  proposed_time   VARCHAR(32),
  proposed_notes  TEXT,
  reason          TEXT,
  review_status   ENUM('pending','accepted','declined') NOT NULL DEFAULT 'pending',
  created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_cr_booking (booking_id),
  CONSTRAINT fk_cr_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Auto-log status events on booking insert / status update
DELIMITER //

CREATE TRIGGER bookings_after_insert AFTER INSERT ON bookings
FOR EACH ROW BEGIN
  INSERT INTO booking_status_events (id, booking_id, user_id, from_status, to_status)
  VALUES (UUID(), NEW.id, COALESCE(NEW.user_id, '00000000-0000-0000-0000-000000000000'), NULL, NEW.status);
END//

CREATE TRIGGER bookings_after_update AFTER UPDATE ON bookings
FOR EACH ROW BEGIN
  IF NEW.status <> OLD.status THEN
    INSERT INTO booking_status_events (id, booking_id, user_id, from_status, to_status)
    VALUES (UUID(), NEW.id, COALESCE(NEW.user_id, '00000000-0000-0000-0000-000000000000'), OLD.status, NEW.status);
  END IF;
END//

DELIMITER ;

-- ---------------------------------------------------------------
-- Password reset tokens (added in migrations/002)
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS password_reset_tokens (
  id          CHAR(36) PRIMARY KEY,
  user_id     CHAR(36) NOT NULL,
  token_hash  CHAR(64) NOT NULL UNIQUE,
  expires_at  DATETIME NOT NULL,
  used_at     DATETIME NULL,
  created_ip  VARCHAR(45),
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_prt_user (user_id),
  INDEX idx_prt_expires (expires_at),
  CONSTRAINT fk_prt_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
