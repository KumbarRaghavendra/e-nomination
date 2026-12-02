INSERT INTO districts (district_name)
VALUES ('Kurnool')
ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id);
SET @kurnool_district_id = LAST_INSERT_ID();

INSERT INTO mandals (district_id, mandal_name)
VALUES (@kurnool_district_id, 'Holagunda')
ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id);
SET @holagunda_mandal_id = LAST_INSERT_ID();

INSERT INTO gram_panchayats (mandal_id, panchayat_name)
VALUES (@holagunda_mandal_id, 'Holagunda')
ON DUPLICATE KEY UPDATE panchayat_name = VALUES(panchayat_name);
