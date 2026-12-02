ALTER TABLE elections
  DROP INDEX election_uq,
  ADD COLUMN target_district_id INT DEFAULT NULL AFTER election_year,
  ADD COLUMN target_mandal_id INT DEFAULT NULL AFTER target_district_id,
  ADD COLUMN target_village_name VARCHAR(120) DEFAULT NULL AFTER target_mandal_id,
  ADD CONSTRAINT elections_target_district_fk
    FOREIGN KEY (target_district_id) REFERENCES districts(id) ON DELETE RESTRICT,
  ADD CONSTRAINT elections_target_mandal_fk
    FOREIGN KEY (target_mandal_id) REFERENCES mandals(id) ON DELETE RESTRICT,
  ADD INDEX election_name_year_idx (election_name, election_year);

CREATE TABLE election_reservations (
  election_id INT NOT NULL,
  position_id INT NOT NULL,
  reservation_category VARCHAR(20) NOT NULL,
  PRIMARY KEY (election_id, position_id),
  FOREIGN KEY (election_id) REFERENCES elections(id) ON DELETE CASCADE,
  FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
