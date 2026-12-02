ALTER TABLE dummy_aadhaar_records
  ADD COLUMN area VARCHAR(150) NOT NULL DEFAULT '' AFTER district;

ALTER TABLE police_stations
  ADD COLUMN area VARCHAR(150) NOT NULL DEFAULT '' AFTER mandal_id;

ALTER TABLE police_stations
  ADD INDEX idx_police_stations_mandal (mandal_id);

ALTER TABLE police_stations
  DROP INDEX police_station_mandal_uq;

ALTER TABLE police_stations
  ADD INDEX idx_police_stations_area_active (area, is_active);
