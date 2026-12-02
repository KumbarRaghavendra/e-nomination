SET @taluk_foreign_key = (
    SELECT CONSTRAINT_NAME
    FROM information_schema.KEY_COLUMN_USAGE
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'mandals'
      AND COLUMN_NAME = 'taluk_id'
      AND REFERENCED_TABLE_NAME = 'taluks'
    LIMIT 1
);
SET @drop_taluk_foreign_key = IF(
    @taluk_foreign_key IS NULL,
    'SELECT 1',
    CONCAT('ALTER TABLE `mandals` DROP FOREIGN KEY `', REPLACE(@taluk_foreign_key, '`', '``'), '`')
);
PREPARE drop_taluk_foreign_key FROM @drop_taluk_foreign_key;
EXECUTE drop_taluk_foreign_key;
DEALLOCATE PREPARE drop_taluk_foreign_key;

SET @has_taluk_column = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'mandals'
      AND COLUMN_NAME = 'taluk_id'
);
SET @drop_taluk_column = IF(
    @has_taluk_column = 0,
    'SELECT 1',
    'ALTER TABLE `mandals` DROP COLUMN `taluk_id`'
);
PREPARE drop_taluk_column FROM @drop_taluk_column;
EXECUTE drop_taluk_column;
DEALLOCATE PREPARE drop_taluk_column;

DROP TABLE IF EXISTS taluks;
