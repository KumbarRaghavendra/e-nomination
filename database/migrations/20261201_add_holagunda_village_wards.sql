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
ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id);

INSERT INTO villages (mandal_id, village_name, ward_no)
SELECT @holagunda_mandal_id, 'Holagunda', ward_numbers.ward_no
FROM (
  SELECT 1 AS ward_no UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
  UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8
  UNION ALL SELECT 9 UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12
  UNION ALL SELECT 13 UNION ALL SELECT 14 UNION ALL SELECT 15 UNION ALL SELECT 16
) AS ward_numbers
WHERE NOT EXISTS (
  SELECT 1
  FROM villages v
  WHERE v.mandal_id = @holagunda_mandal_id
    AND v.village_name = 'Holagunda'
    AND v.ward_no = ward_numbers.ward_no
);
