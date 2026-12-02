-- Remove seeded District A data and make Tirupati district ID 1.
START TRANSACTION;

SET @sample_district_id = (
    SELECT id FROM districts WHERE district_name = 'District A' LIMIT 1
);

DELETE FROM nominations
WHERE district_id = @sample_district_id
   OR mandal_id IN (
       SELECT id FROM mandals WHERE district_id = @sample_district_id
   );

DELETE FROM mandals
WHERE district_id = @sample_district_id;

DELETE FROM districts
WHERE id = @sample_district_id;

SET @tirupati_district_id = (
    SELECT id FROM districts WHERE district_name = 'Tirupati' LIMIT 1
);

SET FOREIGN_KEY_CHECKS = 0;
UPDATE districts
SET id = 1
WHERE id = @tirupati_district_id AND @tirupati_district_id <> 1;

UPDATE mandals
SET district_id = 1
WHERE district_id = @tirupati_district_id;

UPDATE nominations
SET district_id = 1
WHERE district_id = @tirupati_district_id;

UPDATE police_stations
SET district_id = 1
WHERE district_id = @tirupati_district_id;
SET FOREIGN_KEY_CHECKS = 1;

COMMIT;

ALTER TABLE districts AUTO_INCREMENT = 2;
