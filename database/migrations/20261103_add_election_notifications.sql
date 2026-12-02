USE `online_nomination_demo`;

ALTER TABLE elections
  ADD COLUMN notification_message VARCHAR(1000) NOT NULL DEFAULT '' AFTER election_year,
  ADD COLUMN nomination_deadline DATETIME DEFAULT NULL AFTER notification_message;
