USE `online_nomination_demo`;

ALTER TABLE elections
  ADD COLUMN position_id INT DEFAULT NULL AFTER election_year,
  ADD INDEX elections_position_id_idx (position_id),
  ADD CONSTRAINT elections_position_fk
    FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE RESTRICT;
