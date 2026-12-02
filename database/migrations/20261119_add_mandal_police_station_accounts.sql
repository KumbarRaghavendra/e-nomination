SET @has_area_column = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'police_stations'
      AND COLUMN_NAME = 'area'
);
SET @add_area_column = IF(
    @has_area_column = 0,
    'ALTER TABLE `police_stations` ADD COLUMN `area` VARCHAR(150) NOT NULL DEFAULT '''' AFTER `mandal_id`',
    'SELECT 1'
);
PREPARE add_area_column FROM @add_area_column;
EXECUTE add_area_column;
DEALLOCATE PREPARE add_area_column;

SET @has_area_index = (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'police_stations'
      AND INDEX_NAME = 'idx_police_stations_area_active'
);
SET @drop_area_index = IF(
    @has_area_index = 0,
    'SELECT 1',
    'ALTER TABLE `police_stations` DROP INDEX `idx_police_stations_area_active`'
);
PREPARE drop_area_index FROM @drop_area_index;
EXECUTE drop_area_index;
DEALLOCATE PREPARE drop_area_index;

ALTER TABLE police_stations
  ADD INDEX idx_police_stations_area_active (area, is_active);

INSERT INTO police_stations
    (district_id, mandal_id, area, station_name, officer_name, username, password_hash, is_active)
SELECT d.id,
       m.id,
       '',
       CONCAT(m.mandal_name, ' Police Station'),
       'Station Officer',
       m.mandal_name,
       CASE m.mandal_name
           WHEN 'Tirupati Rural' THEN '$2y$10$icLsG4Z8sQVF7mTWJQ1TO.TH/XC2F5f/BlgY0.4jYC75FfhnjfojS'
           WHEN 'Pakala' THEN '$2y$10$vkJhhDn6NO/3sg5IBUAz6e0CilTQIEjHykdkXywbPXbat6KRzYw8q'
           WHEN 'Dakkili' THEN '$2y$10$fr6Iu4iVWFRX6gXbiDT2COho7C03M6uNaDR.7vLh/dXVQP4rtbdnu'
       END,
       1
FROM mandals m
JOIN districts d ON d.id = m.district_id
WHERE d.district_name = 'Tirupati'
  AND m.mandal_name IN ('Tirupati Rural', 'Pakala', 'Dakkili')
  AND NOT EXISTS (
      SELECT 1 FROM police_stations ps WHERE ps.username = m.mandal_name
  );
