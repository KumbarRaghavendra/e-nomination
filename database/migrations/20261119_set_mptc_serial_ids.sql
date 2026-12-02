START TRANSACTION;

SET @mptc_serial_id = 0;
UPDATE mptc_constituencies
SET id = 1000 + (@mptc_serial_id := @mptc_serial_id + 1)
ORDER BY id;

UPDATE mptc_constituencies
SET id = id - 1000;

COMMIT;

ALTER TABLE mptc_constituencies AUTO_INCREMENT = 445;
