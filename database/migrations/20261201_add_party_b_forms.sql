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
