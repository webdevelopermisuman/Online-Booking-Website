-- Password reset tokens (hash-stored, single-use, time-limited)
USE garden_spot;

CREATE TABLE IF NOT EXISTS password_reset_tokens (
  id          CHAR(36) PRIMARY KEY,
  user_id     CHAR(36) NOT NULL,
  token_hash  CHAR(64) NOT NULL UNIQUE,   -- sha256 hex of the raw token
  expires_at  DATETIME NOT NULL,
  used_at     DATETIME NULL,
  created_ip  VARCHAR(45),
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_prt_user (user_id),
  INDEX idx_prt_expires (expires_at),
  CONSTRAINT fk_prt_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
