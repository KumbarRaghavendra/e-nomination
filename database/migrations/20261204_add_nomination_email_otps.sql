USE `online_nomination_demo`;

CREATE TABLE IF NOT EXISTS nomination_email_otps (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  aadhaar_ref VARCHAR(50) NOT NULL,
  email VARCHAR(120) NOT NULL,
  otp_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  resend_after DATETIME NOT NULL,
  daily_send_date DATE NOT NULL,
  daily_send_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
  attempt_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
  verified_at DATETIME DEFAULT NULL,
  used_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  UNIQUE KEY nomination_email_otp_user_aadhaar_uq (user_id, aadhaar_ref),
  INDEX nomination_email_otp_expiry_idx (expires_at)
) ENGINE=InnoDB;
