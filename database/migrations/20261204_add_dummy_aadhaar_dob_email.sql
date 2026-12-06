USE `online_nomination_demo`;

ALTER TABLE dummy_aadhaar_records
  ADD COLUMN dob DATE DEFAULT NULL AFTER candidate_name,
  ADD COLUMN gender VARCHAR(30) DEFAULT NULL AFTER dob,
  ADD COLUMN email VARCHAR(120) DEFAULT NULL AFTER gender;
