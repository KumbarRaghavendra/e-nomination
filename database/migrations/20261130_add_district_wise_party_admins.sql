ALTER TABLE party_admins
  ADD COLUMN district_id INT NULL AFTER party_id,
  ADD INDEX idx_party_admins_district (district_id);

UPDATE party_admins pa
SET pa.district_id = (
  SELECT id FROM districts ORDER BY id ASC LIMIT 1
)
WHERE pa.district_id IS NULL;

DELETE duplicate FROM party_admins duplicate
JOIN party_admins retained
  ON retained.party_id = duplicate.party_id
 AND retained.district_id = duplicate.district_id
 AND retained.id < duplicate.id;

ALTER TABLE party_admins
  MODIFY district_id INT NOT NULL,
  ADD CONSTRAINT fk_party_admin_district FOREIGN KEY (district_id) REFERENCES districts(id) ON DELETE RESTRICT,
  ADD UNIQUE KEY party_admin_district_uq (party_id, district_id);
