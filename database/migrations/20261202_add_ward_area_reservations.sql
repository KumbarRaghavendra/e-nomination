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
