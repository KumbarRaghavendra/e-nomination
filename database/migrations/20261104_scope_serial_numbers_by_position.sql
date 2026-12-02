USE `online_nomination_demo`;

ALTER TABLE nominations
  ADD UNIQUE KEY nomination_serial_position_uq (election_id, position_id, native_village, serial_number);

ALTER TABLE nominations
  DROP INDEX nomination_serial_uq;
