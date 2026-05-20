-- Calendar preview validation audit log. One row per rejected booking
-- submission where the client-submitted preview start/end did not match the
-- server-computed UTC bounds (or the preview was malformed). Used by admins
-- to investigate timezone-related issues — e.g. browsers with skewed clocks,
-- stale forms, tampered hidden fields, or business_tz misconfiguration.
CREATE TABLE IF NOT EXISTS preview_audit_log (
  id                  CHAR(36) PRIMARY KEY,
  booking_id          CHAR(36),                    -- usually NULL: insert blocked
  source              VARCHAR(32) NOT NULL,        -- 'book.php' | 'serverfn'
  contact_email       VARCHAR(255),
  preferred_date      DATE,
  preferred_time      VARCHAR(32),
  preview_tz          VARCHAR(64),
  preview_start_iso   VARCHAR(40),
  preview_end_iso     VARCHAR(40),
  expected_tz         VARCHAR(64),
  expected_start_iso  VARCHAR(40),
  expected_end_iso    VARCHAR(40),
  error_message       TEXT,
  ip_address          VARCHAR(64),
  user_agent          VARCHAR(255),
  created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_created (created_at),
  INDEX idx_email   (contact_email),
  INDEX idx_booking (booking_id)
) ENGINE=InnoDB;
