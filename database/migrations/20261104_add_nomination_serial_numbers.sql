USE `online_nomination_demo`;

ALTER TABLE nominations
  ADD COLUMN serial_number INT UNSIGNED DEFAULT NULL AFTER caste_category,
  ADD UNIQUE KEY nomination_serial_uq (election_id, native_village, serial_number);
