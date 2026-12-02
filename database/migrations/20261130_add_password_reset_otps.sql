ALTER TABLE police_stations
  ADD COLUMN email VARCHAR(120) NULL AFTER officer_name,
  ADD UNIQUE KEY police_station_email_uq (email);

CREATE TABLE IF NOT EXISTS password_reset_otps (
  id INT AUTO_INCREMENT PRIMARY KEY,
  account_type VARCHAR(20) NOT NULL,
  account_id INT NOT NULL,
  otp_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  resend_after DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY password_reset_account_uq (account_type, account_id),
  INDEX password_reset_expiry_idx (expires_at)
) ENGINE=InnoDB;
