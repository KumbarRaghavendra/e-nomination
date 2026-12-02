START TRANSACTION;

INSERT INTO districts (district_name)
VALUES ('Kurnool')
ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id);
SET @kurnool_district_id = LAST_INSERT_ID();

INSERT INTO mandals (district_id, mandal_name)
VALUES (@kurnool_district_id, 'Holagunda')
ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id);
SET @holagunda_mandal_id = LAST_INSERT_ID();

INSERT INTO mptc_constituencies (mandal_id, name) VALUES
(@holagunda_mandal_id, 'Gajjehalli'),
(@holagunda_mandal_id, 'Vandavagali'),
(@holagunda_mandal_id, 'Ingaladahal'),
(@holagunda_mandal_id, 'Hebbatam'),
(@holagunda_mandal_id, 'Marlamadiki'),
(@holagunda_mandal_id, 'Holagunda-1'),
(@holagunda_mandal_id, 'Holagunda-2'),
(@holagunda_mandal_id, 'Holagunda-3'),
(@holagunda_mandal_id, 'Holagunda-4'),
(@holagunda_mandal_id, 'Chinnahyta'),
(@holagunda_mandal_id, 'Yellarthy'),
(@holagunda_mandal_id, 'Lingadahalli'),
(@holagunda_mandal_id, 'Neraniki'),
(@holagunda_mandal_id, 'Suluvoy')
ON DUPLICATE KEY UPDATE name = VALUES(name);

COMMIT;
