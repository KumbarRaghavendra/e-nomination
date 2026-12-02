SET @has_mandal_unique = (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'police_stations'
      AND INDEX_NAME = 'police_station_mandal_uq'
      AND NON_UNIQUE = 0
);
SET @has_mandal_index = (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'police_stations'
      AND INDEX_NAME = 'idx_police_stations_mandal'
);
SET @mandal_index_change = IF(
    @has_mandal_unique > 0,
    IF(@has_mandal_index > 0,
        'ALTER TABLE `police_stations` DROP INDEX `idx_police_stations_mandal`',
        'SET @mandal_index_noop = 1'),
    IF(@has_mandal_index > 0,
        'ALTER TABLE `police_stations` DROP INDEX `idx_police_stations_mandal`, ADD UNIQUE KEY `police_station_mandal_uq` (`mandal_id`)',
        'ALTER TABLE `police_stations` ADD UNIQUE KEY `police_station_mandal_uq` (`mandal_id`)')
);
PREPARE update_mandal_index FROM @mandal_index_change;
EXECUTE update_mandal_index;
DEALLOCATE PREPARE update_mandal_index;
