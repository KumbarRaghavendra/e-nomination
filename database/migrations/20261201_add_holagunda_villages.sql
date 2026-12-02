ALTER TABLE villages
  MODIFY ward_no INT DEFAULT NULL;

INSERT INTO districts (district_name)
VALUES ('Kurnool')
ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id);
SET @kurnool_district_id = LAST_INSERT_ID();

INSERT INTO mandals (district_id, mandal_name)
VALUES (@kurnool_district_id, 'Holagunda')
ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id);
SET @holagunda_mandal_id = LAST_INSERT_ID();

INSERT INTO villages (mandal_id, village_name, ward_no)
SELECT @holagunda_mandal_id, village_names.village_name, NULL
FROM (
  SELECT 'Chinnahyta' AS village_name
  UNION ALL SELECT 'Gajjehalli'
  UNION ALL SELECT 'Hebbatam'
  UNION ALL SELECT 'Holagunda'
  UNION ALL SELECT 'Honnur'
  UNION ALL SELECT 'Ingaladahal'
  UNION ALL SELECT 'Kogilathota'
  UNION ALL SELECT 'Lingadahalli'
  UNION ALL SELECT 'Maddi Lingadahalli'
  UNION ALL SELECT 'Marlamadiki'
  UNION ALL SELECT 'N. Thanda'
  UNION ALL SELECT 'Neraniki'
  UNION ALL SELECT 'Pedda Gonehal'
  UNION ALL SELECT 'Sammathagiri'
  UNION ALL SELECT 'Suluvoy'
  UNION ALL SELECT 'Vandavagali'
  UNION ALL SELECT 'Yellarthy'
) AS village_names
WHERE NOT EXISTS (
  SELECT 1
  FROM villages v
  WHERE v.mandal_id = @holagunda_mandal_id
    AND v.village_name = village_names.village_name
);
