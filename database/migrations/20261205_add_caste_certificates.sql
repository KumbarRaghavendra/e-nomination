USE `online_nomination_demo`;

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
