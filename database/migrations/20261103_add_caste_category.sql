USE `online_nomination_demo`;

ALTER TABLE users
  ADD COLUMN caste_category VARCHAR(20) DEFAULT NULL AFTER email;

ALTER TABLE nominations
  ADD COLUMN caste_category VARCHAR(20) DEFAULT NULL AFTER native_village;
