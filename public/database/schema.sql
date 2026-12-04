DROP DATABASE IF EXISTS `online_nomination_demo`;
CREATE DATABASE `online_nomination_demo` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `online_nomination_demo`;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  mobile VARCHAR(20) NOT NULL,
  email VARCHAR(120) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE user_roles (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  role_name VARCHAR(50) NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  UNIQUE KEY unique_user_role (user_id, role_name)
) ENGINE=InnoDB;

CREATE TABLE parties (
  id INT AUTO_INCREMENT PRIMARY KEY,
  party_name VARCHAR(150) NOT NULL,
  short_name VARCHAR(50) NOT NULL,
  symbol_name VARCHAR(100) NOT NULL,
  symbol_image VARCHAR(255) DEFAULT '',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE party_admins (
  id INT AUTO_INCREMENT PRIMARY KEY,
  party_id INT NOT NULL,
  username VARCHAR(80) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(120) NOT NULL,
  email VARCHAR(120) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (party_id) REFERENCES parties(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE admin_users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(80) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(120) NOT NULL,
  email VARCHAR(120) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE districts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  district_name VARCHAR(120) NOT NULL,
  UNIQUE KEY district_name_uq (district_name)
) ENGINE=InnoDB;

CREATE TABLE mandals (
  id INT AUTO_INCREMENT PRIMARY KEY,
  district_id INT NOT NULL,
  mandal_name VARCHAR(120) NOT NULL,
  FOREIGN KEY (district_id) REFERENCES districts(id) ON DELETE CASCADE,
  UNIQUE KEY mandal_uq (district_id, mandal_name)
) ENGINE=InnoDB;

CREATE TABLE zptc_constituencies (
  id INT AUTO_INCREMENT PRIMARY KEY,
  mandal_id INT NOT NULL,
  name VARCHAR(120) NOT NULL,
  FOREIGN KEY (mandal_id) REFERENCES mandals(id) ON DELETE CASCADE,
  UNIQUE KEY zptc_uq (mandal_id, name)
) ENGINE=InnoDB;

CREATE TABLE mptc_constituencies (
  id INT AUTO_INCREMENT PRIMARY KEY,
  mandal_id INT NOT NULL,
  name VARCHAR(120) NOT NULL,
  FOREIGN KEY (mandal_id) REFERENCES mandals(id) ON DELETE CASCADE,
  UNIQUE KEY mptc_uq (mandal_id, name)
) ENGINE=InnoDB;

CREATE TABLE gram_panchayats (
  id INT AUTO_INCREMENT PRIMARY KEY,
  mandal_id INT NOT NULL,
  panchayat_name VARCHAR(120) NOT NULL,
  FOREIGN KEY (mandal_id) REFERENCES mandals(id) ON DELETE CASCADE,
  UNIQUE KEY gp_uq (mandal_id, panchayat_name)
) ENGINE=InnoDB;

CREATE TABLE wards (
  id INT AUTO_INCREMENT PRIMARY KEY,
  gram_panchayat_id INT NOT NULL,
  ward_no INT NOT NULL,
  ward_name VARCHAR(120) DEFAULT '',
  FOREIGN KEY (gram_panchayat_id) REFERENCES gram_panchayats(id) ON DELETE CASCADE,
  UNIQUE KEY ward_uq (gram_panchayat_id, ward_no)
) ENGINE=InnoDB;

CREATE TABLE elections (
  id INT AUTO_INCREMENT PRIMARY KEY,
  election_name VARCHAR(120) NOT NULL,
  election_year INT NOT NULL,
  nomination_deadline DATETIME DEFAULT NULL,
  withdrawal_deadline DATETIME DEFAULT NULL,
  status VARCHAR(30) DEFAULT 'ACTIVE',
  UNIQUE KEY election_uq (election_name, election_year)
) ENGINE=InnoDB;

CREATE TABLE positions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  code VARCHAR(30) NOT NULL,
  UNIQUE KEY pos_uq (code)
) ENGINE=InnoDB;

CREATE TABLE election_area_deadlines (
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

CREATE TABLE independent_symbols (
  id INT AUTO_INCREMENT PRIMARY KEY,
  symbol_name VARCHAR(80) NOT NULL,
  symbol_image VARCHAR(255) DEFAULT '',
  category VARCHAR(50) DEFAULT 'Independent',
  active TINYINT(1) DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE party_symbols (
  id INT AUTO_INCREMENT PRIMARY KEY,
  party_id INT NOT NULL,
  party_name VARCHAR(120) NOT NULL,
  symbol_name VARCHAR(80) NOT NULL,
  symbol_image VARCHAR(255) DEFAULT '',
  active TINYINT(1) DEFAULT 1,
  FOREIGN KEY (party_id) REFERENCES parties(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE dummy_aadhaar_records (
  id INT AUTO_INCREMENT PRIMARY KEY,
  aadhaar_ref VARCHAR(50) NOT NULL UNIQUE,
  candidate_name VARCHAR(120) NOT NULL,
  dob DATE DEFAULT NULL,
  gender VARCHAR(30) DEFAULT NULL,
  email VARCHAR(120) DEFAULT NULL,
  address VARCHAR(255) NOT NULL,
  village VARCHAR(120) NOT NULL,
  mandal VARCHAR(120) NOT NULL,
  district VARCHAR(120) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE panchayat_dues (
  id INT AUTO_INCREMENT PRIMARY KEY,
  aadhaar_ref VARCHAR(50) NOT NULL,
  candidate_name VARCHAR(120) NOT NULL,
  village VARCHAR(120) NOT NULL,
  pending_due_amount DECIMAL(10,2) DEFAULT 0.00,
  dues_status VARCHAR(40) NOT NULL,
  remarks VARCHAR(255) DEFAULT '',
  UNIQUE KEY aadhaar_dues_uq (aadhaar_ref)
) ENGINE=InnoDB;

CREATE TABLE police_records (
  id INT AUTO_INCREMENT PRIMARY KEY,
  aadhaar_ref VARCHAR(50) NOT NULL,
  candidate_name VARCHAR(120) NOT NULL,
  police_station VARCHAR(120) NOT NULL,
  complaint_reference VARCHAR(120) DEFAULT '',
  complaint_details VARCHAR(255) DEFAULT '',
  complaint_status VARCHAR(50) NOT NULL,
  record_date DATE DEFAULT NULL,
  UNIQUE KEY aadhaar_police_uq (aadhaar_ref)
) ENGINE=InnoDB;

CREATE TABLE nominations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  nomination_type VARCHAR(20) NOT NULL,
  election_id INT NOT NULL,
  district_id INT NOT NULL,
  mandal_id INT NOT NULL,
  position_id INT NOT NULL,
  constituency_id INT DEFAULT NULL,
  gram_panchayat_id INT DEFAULT NULL,
  ward_id INT DEFAULT NULL,
  party_id INT DEFAULT NULL,
  candidate_name VARCHAR(120) NOT NULL,
  dob DATE NOT NULL,
  gender VARCHAR(30) NOT NULL,
  mobile VARCHAR(20) NOT NULL,
  email VARCHAR(120) NOT NULL,
  aadhaar_ref VARCHAR(50) NOT NULL,
  address VARCHAR(255) NOT NULL,
  native_village VARCHAR(120) NOT NULL,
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
  INDEX idx_nominations_status (status)
) ENGINE=InnoDB;

CREATE TABLE verification_results (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nomination_id INT NOT NULL,
  native_status VARCHAR(50) NOT NULL,
  panchayat_status VARCHAR(50) NOT NULL,
  police_status VARCHAR(50) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (nomination_id) REFERENCES nominations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE nomination_status_history (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nomination_id INT NOT NULL,
  previous_status VARCHAR(50) NOT NULL,
  new_status VARCHAR(50) NOT NULL,
  updated_by VARCHAR(120) NOT NULL,
  reason VARCHAR(255) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (nomination_id) REFERENCES nominations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE assigned_symbols (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nomination_id INT NOT NULL,
  symbol_id INT NOT NULL,
  assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (nomination_id) REFERENCES nominations(id) ON DELETE CASCADE,
  FOREIGN KEY (symbol_id) REFERENCES independent_symbols(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE nomination_email_otps (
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
