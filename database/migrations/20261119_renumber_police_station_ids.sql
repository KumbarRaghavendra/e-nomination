START TRANSACTION;

UPDATE police_stations
SET id = id + 1000;

UPDATE police_stations
SET id = id - 1010;

COMMIT;

ALTER TABLE police_stations AUTO_INCREMENT = 36;
