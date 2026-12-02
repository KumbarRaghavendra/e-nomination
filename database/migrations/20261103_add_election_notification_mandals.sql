USE `online_nomination_demo`;

CREATE TABLE IF NOT EXISTS election_mandals (
  election_id INT NOT NULL,
  mandal_id INT NOT NULL,
  PRIMARY KEY (election_id, mandal_id),
  FOREIGN KEY (election_id) REFERENCES elections(id) ON DELETE CASCADE,
  FOREIGN KEY (mandal_id) REFERENCES mandals(id) ON DELETE RESTRICT,
  INDEX idx_election_mandals_mandal (mandal_id)
) ENGINE=InnoDB;
