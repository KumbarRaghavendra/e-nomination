CREATE TABLE IF NOT EXISTS police_stations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  district_id INT NOT NULL,
  mandal_id INT NOT NULL,
  station_name VARCHAR(150) NOT NULL,
  officer_name VARCHAR(120) NOT NULL,
  username VARCHAR(80) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (district_id) REFERENCES districts(id) ON DELETE RESTRICT,
  FOREIGN KEY (mandal_id) REFERENCES mandals(id) ON DELETE RESTRICT,
  UNIQUE KEY police_station_mandal_uq (mandal_id),
  INDEX idx_police_stations_active (is_active)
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
