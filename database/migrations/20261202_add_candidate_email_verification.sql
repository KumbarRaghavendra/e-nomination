ALTER TABLE users
  ADD COLUMN IF NOT EXISTS email_verified_at DATETIME DEFAULT NULL AFTER password_hash;

UPDATE users
SET email_verified_at = COALESCE(email_verified_at, created_at);

CREATE TABLE IF NOT EXISTS email_verification_otps (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(120) NOT NULL,
  otp_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  resend_after DATETIME NOT NULL,
  daily_send_date DATE NOT NULL,
  daily_send_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY email_verification_email_uq (email),
  INDEX email_verification_expiry_idx (expires_at)
) ENGINE=InnoDB;
