CREATE DATABASE IF NOT EXISTS `online_nomination_demo` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `online_nomination_demo`;

-- Current reference rows are maintained separately in sample_data.sql.

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  mobile VARCHAR(20) NOT NULL,
  email VARCHAR(120) NOT NULL UNIQUE,
  caste_category VARCHAR(20) DEFAULT NULL,
  password_hash VARCHAR(255) NOT NULL,
  email_verified_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS user_roles (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  role_name VARCHAR(50) NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  UNIQUE KEY unique_user_role (user_id, role_name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS parties (
  id INT AUTO_INCREMENT PRIMARY KEY,
  party_name VARCHAR(150) NOT NULL,
  short_name VARCHAR(50) NOT NULL,
  symbol_name VARCHAR(100) NOT NULL,
  symbol_image VARCHAR(255) DEFAULT '',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS admin_users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(80) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(120) NOT NULL,
  email VARCHAR(120) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS districts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  district_name VARCHAR(120) NOT NULL,
  UNIQUE KEY district_name_uq (district_name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS party_admins (
  id INT AUTO_INCREMENT PRIMARY KEY,
  party_id INT NOT NULL,
  district_id INT NOT NULL,
  username VARCHAR(80) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(120) NOT NULL,
  email VARCHAR(120) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (party_id) REFERENCES parties(id) ON DELETE CASCADE,
  FOREIGN KEY (district_id) REFERENCES districts(id) ON DELETE RESTRICT,
  UNIQUE KEY party_admin_district_uq (party_id, district_id),
  INDEX idx_party_admins_district (district_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS mandals (
  id INT AUTO_INCREMENT PRIMARY KEY,
  district_id INT NOT NULL,
  mandal_name VARCHAR(120) NOT NULL,
  FOREIGN KEY (district_id) REFERENCES districts(id) ON DELETE CASCADE,
  UNIQUE KEY mandal_uq (district_id, mandal_name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS police_stations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  district_id INT NOT NULL,
  mandal_id INT NOT NULL,
  area VARCHAR(150) NOT NULL DEFAULT '',
  station_name VARCHAR(150) NOT NULL,
  officer_name VARCHAR(120) NOT NULL,
  email VARCHAR(120) DEFAULT NULL,
  username VARCHAR(80) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (district_id) REFERENCES districts(id) ON DELETE RESTRICT,
  FOREIGN KEY (mandal_id) REFERENCES mandals(id) ON DELETE RESTRICT,
  INDEX idx_police_stations_active (is_active),
  UNIQUE KEY police_station_mandal_uq (mandal_id),
  UNIQUE KEY police_station_email_uq (email),
  INDEX idx_police_stations_area_active (area, is_active)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS zptc_constituencies (
  id INT AUTO_INCREMENT PRIMARY KEY,
  mandal_id INT NOT NULL,
  name VARCHAR(120) NOT NULL,
  FOREIGN KEY (mandal_id) REFERENCES mandals(id) ON DELETE CASCADE,
  UNIQUE KEY zptc_uq (mandal_id, name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS mptc_constituencies (
  id INT AUTO_INCREMENT PRIMARY KEY,
  mandal_id INT NOT NULL,
  name VARCHAR(120) NOT NULL,
  FOREIGN KEY (mandal_id) REFERENCES mandals(id) ON DELETE CASCADE,
  UNIQUE KEY mptc_uq (mandal_id, name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS gram_panchayats (
  id INT AUTO_INCREMENT PRIMARY KEY,
  mandal_id INT NOT NULL,
  panchayat_name VARCHAR(120) NOT NULL,
  FOREIGN KEY (mandal_id) REFERENCES mandals(id) ON DELETE CASCADE,
  UNIQUE KEY gp_uq (mandal_id, panchayat_name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS wards (
  id INT AUTO_INCREMENT PRIMARY KEY,
  gram_panchayat_id INT NOT NULL,
  ward_no INT NOT NULL,
  ward_name VARCHAR(120) DEFAULT '',
  FOREIGN KEY (gram_panchayat_id) REFERENCES gram_panchayats(id) ON DELETE CASCADE,
  UNIQUE KEY ward_uq (gram_panchayat_id, ward_no)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS villages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  mandal_id INT NOT NULL,
  village_name VARCHAR(120) NOT NULL,
  ward_no INT DEFAULT NULL,
  FOREIGN KEY (mandal_id) REFERENCES mandals(id) ON DELETE CASCADE,
  UNIQUE KEY village_ward_uq (mandal_id, village_name, ward_no)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS elections (
  id INT AUTO_INCREMENT PRIMARY KEY,
  election_name VARCHAR(120) NOT NULL,
  election_year INT NOT NULL,
  position_id INT DEFAULT NULL,
  target_district_id INT DEFAULT NULL,
  target_mandal_id INT DEFAULT NULL,
  target_village_name VARCHAR(120) DEFAULT NULL,
  notification_message VARCHAR(1000) NOT NULL DEFAULT '',
  nomination_deadline DATETIME DEFAULT NULL,
  withdrawal_deadline DATETIME DEFAULT NULL,
  status VARCHAR(30) DEFAULT 'ACTIVE',
  FOREIGN KEY (target_district_id) REFERENCES districts(id) ON DELETE RESTRICT,
  FOREIGN KEY (target_mandal_id) REFERENCES mandals(id) ON DELETE RESTRICT,
  INDEX election_name_year_idx (election_name, election_year)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS election_mandals (
  election_id INT NOT NULL,
  mandal_id INT NOT NULL,
  PRIMARY KEY (election_id, mandal_id),
  FOREIGN KEY (election_id) REFERENCES elections(id) ON DELETE CASCADE,
  FOREIGN KEY (mandal_id) REFERENCES mandals(id) ON DELETE RESTRICT,
  INDEX idx_election_mandals_mandal (mandal_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS positions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  code VARCHAR(30) NOT NULL,
  UNIQUE KEY pos_uq (code)
) ENGINE=InnoDB;

ALTER TABLE elections
  ADD INDEX elections_position_id_idx (position_id),
  ADD CONSTRAINT elections_position_fk
    FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE RESTRICT;

CREATE TABLE IF NOT EXISTS election_area_deadlines (
  election_id INT NOT NULL,
  position_id INT NOT NULL,
  area_id INT NOT NULL,
  nomination_deadline DATETIME DEFAULT NULL,
  withdrawal_deadline DATETIME DEFAULT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (election_id, position_id, area_id),
  FOREIGN KEY (election_id) REFERENCES elections(id) ON DELETE CASCADE,
  FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE RESTRICT,
  INDEX idx_election_area_nomination_deadline (election_id, nomination_deadline),
  INDEX idx_election_area_withdrawal_deadline (election_id, withdrawal_deadline)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS election_reservations (
  election_id INT NOT NULL,
  position_id INT NOT NULL,
  reservation_category VARCHAR(20) NOT NULL,
  PRIMARY KEY (election_id, position_id),
  FOREIGN KEY (election_id) REFERENCES elections(id) ON DELETE CASCADE,
  FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS election_area_reservations (
  election_id INT NOT NULL,
  position_id INT NOT NULL,
  area_type VARCHAR(30) NOT NULL,
  area_id INT NOT NULL,
  reservation_category VARCHAR(20) NOT NULL,
  PRIMARY KEY (election_id, position_id, area_type, area_id),
  FOREIGN KEY (election_id) REFERENCES elections(id) ON DELETE CASCADE,
  FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS independent_symbols (
  id INT AUTO_INCREMENT PRIMARY KEY,
  symbol_name VARCHAR(80) NOT NULL,
  symbol_image VARCHAR(255) DEFAULT '',
  category VARCHAR(50) DEFAULT 'Independent',
  active TINYINT(1) DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS party_symbols (
  id INT AUTO_INCREMENT PRIMARY KEY,
  party_id INT NOT NULL,
  party_name VARCHAR(120) NOT NULL,
  symbol_name VARCHAR(80) NOT NULL,
  symbol_image VARCHAR(255) DEFAULT '',
  active TINYINT(1) DEFAULT 1,
  FOREIGN KEY (party_id) REFERENCES parties(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS dummy_aadhaar_records (
  id INT AUTO_INCREMENT PRIMARY KEY,
  aadhaar_ref VARCHAR(50) NOT NULL UNIQUE,
  candidate_name VARCHAR(120) NOT NULL,
  dob DATE DEFAULT NULL,
  gender VARCHAR(30) DEFAULT NULL,
  email VARCHAR(120) DEFAULT NULL,
  address VARCHAR(255) NOT NULL,
  village VARCHAR(120) NOT NULL,
  mandal VARCHAR(120) NOT NULL,
  district VARCHAR(120) NOT NULL,
  area VARCHAR(150) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS caste_certificates (
  id INT AUTO_INCREMENT PRIMARY KEY,
  aadhaar_number CHAR(12) NOT NULL,
  caste_certificate_number VARCHAR(80) NOT NULL,
  individual_name VARCHAR(120) NOT NULL,
  caste_category VARCHAR(20) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY caste_certificates_aadhaar_uq (aadhaar_number),
  UNIQUE KEY caste_certificates_number_uq (caste_certificate_number),
  INDEX idx_caste_certificates_category (caste_category)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS panchayat_dues (
  id INT AUTO_INCREMENT PRIMARY KEY,
  aadhaar_ref VARCHAR(50) NOT NULL,
  candidate_name VARCHAR(120) NOT NULL,
  village VARCHAR(120) NOT NULL,
  pending_due_amount DECIMAL(10,2) DEFAULT 0.00,
  dues_status VARCHAR(40) NOT NULL,
  remarks VARCHAR(255) DEFAULT '',
  UNIQUE KEY aadhaar_dues_uq (aadhaar_ref)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS nominations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  nomination_type VARCHAR(20) DEFAULT NULL,
  election_id INT DEFAULT NULL,
  district_id INT DEFAULT NULL,
  mandal_id INT DEFAULT NULL,
  position_id INT DEFAULT NULL,
  constituency_id INT DEFAULT NULL,
  gram_panchayat_id INT DEFAULT NULL,
  ward_id INT DEFAULT NULL,
  party_id INT DEFAULT NULL,
  candidate_name VARCHAR(120) DEFAULT NULL,
  dob DATE DEFAULT NULL,
  gender VARCHAR(30) DEFAULT NULL,
  mobile VARCHAR(20) DEFAULT NULL,
  email VARCHAR(120) DEFAULT NULL,
  aadhaar_ref VARCHAR(50) DEFAULT NULL,
  address VARCHAR(255) DEFAULT NULL,
  native_village VARCHAR(120) DEFAULT NULL,
  caste_category VARCHAR(20) DEFAULT NULL,
  serial_number INT UNSIGNED DEFAULT NULL,
  status VARCHAR(50) NOT NULL DEFAULT 'SUBMITTED',
  verification_summary VARCHAR(255) DEFAULT '',
  reason VARCHAR(255) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (election_id) REFERENCES elections(id) ON DELETE RESTRICT,
  FOREIGN KEY (district_id) REFERENCES districts(id) ON DELETE RESTRICT,
  FOREIGN KEY (mandal_id) REFERENCES mandals(id) ON DELETE RESTRICT,
  FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE RESTRICT,
  FOREIGN KEY (party_id) REFERENCES parties(id) ON DELETE SET NULL,
  INDEX idx_nominations_user (user_id),
  INDEX idx_nominations_status (status),
  UNIQUE KEY nomination_serial_position_uq (election_id, position_id, constituency_id, native_village, serial_number)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS party_b_forms (
 id INT AUTO_INCREMENT PRIMARY KEY,
 request_id INT NOT NULL,
 party_admin_id INT NOT NULL,
 party_id INT NOT NULL,
 district_id INT NOT NULL,
 b_form_number VARCHAR(80) NOT NULL,
 issued_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 candidate_confirmed_at TIMESTAMP NULL DEFAULT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY (request_id) REFERENCES nominations(id) ON DELETE CASCADE,
 FOREIGN KEY (party_admin_id) REFERENCES party_admins(id) ON DELETE RESTRICT,
 FOREIGN KEY (party_id) REFERENCES parties(id) ON DELETE RESTRICT,
 FOREIGN KEY (district_id) REFERENCES districts(id) ON DELETE RESTRICT,
 UNIQUE KEY party_b_form_request_uq (request_id),
 UNIQUE KEY party_b_form_number_uq (b_form_number),
 INDEX idx_party_b_forms_party_district (party_id, district_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS police_reviews (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nomination_id INT NOT NULL,
  police_station_id INT NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'PENDING',
  review_notes VARCHAR(1000) DEFAULT NULL,
  reviewed_by VARCHAR(120) DEFAULT NULL,
  requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  reviewed_at TIMESTAMP NULL DEFAULT NULL,
  FOREIGN KEY (nomination_id) REFERENCES nominations(id) ON DELETE CASCADE,
  FOREIGN KEY (police_station_id) REFERENCES police_stations(id) ON DELETE RESTRICT,
  UNIQUE KEY police_review_nomination_uq (nomination_id),
  INDEX idx_police_reviews_station_status (police_station_id, status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS nomination_documents (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nomination_id INT NOT NULL,
  document_type VARCHAR(40) NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_name VARCHAR(100) NOT NULL,
  mime_type VARCHAR(100) NOT NULL,
  file_size INT UNSIGNED NOT NULL,
  uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (nomination_id) REFERENCES nominations(id) ON DELETE CASCADE,
  UNIQUE KEY nomination_document_uq (nomination_id, document_type)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS verification_results (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nomination_id INT NOT NULL,
  native_status VARCHAR(50) NOT NULL,
  panchayat_status VARCHAR(50) NOT NULL,
  police_status VARCHAR(50) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (nomination_id) REFERENCES nominations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS nomination_status_history (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nomination_id INT NOT NULL,
  previous_status VARCHAR(50) NOT NULL,
  new_status VARCHAR(50) NOT NULL,
  updated_by VARCHAR(120) NOT NULL,
  reason VARCHAR(255) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (nomination_id) REFERENCES nominations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS assigned_symbols (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nomination_id INT NOT NULL,
  symbol_id INT NOT NULL,
  assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (nomination_id) REFERENCES nominations(id) ON DELETE CASCADE,
  FOREIGN KEY (symbol_id) REFERENCES independent_symbols(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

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
