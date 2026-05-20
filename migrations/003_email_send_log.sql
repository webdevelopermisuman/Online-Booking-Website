-- Email delivery log. One row per send attempt; message_id correlates
-- pending → sent/failed rows for the same logical email. Dedup by message_id
-- (latest row wins) when rendering the admin dashboard.
CREATE TABLE IF NOT EXISTS email_send_log (
  id              CHAR(36) PRIMARY KEY,
  message_id      VARCHAR(128) NOT NULL,
  template_name   VARCHAR(64)  NOT NULL,
  recipient_email VARCHAR(255) NOT NULL,
  booking_id      CHAR(36),
  status          ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
  error_message   TEXT,
  subject         VARCHAR(255),
  created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_msg     (message_id),
  INDEX idx_created (created_at),
  INDEX idx_booking (booking_id),
  INDEX idx_status  (status)
) ENGINE=InnoDB;
