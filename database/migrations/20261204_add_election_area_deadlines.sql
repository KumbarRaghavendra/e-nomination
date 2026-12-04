USE `online_nomination_demo`;

ALTER TABLE elections
  ADD COLUMN withdrawal_deadline DATETIME DEFAULT NULL AFTER nomination_deadline;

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
