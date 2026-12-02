CREATE TABLE IF NOT EXISTS villages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  mandal_id INT NOT NULL,
  village_name VARCHAR(120) NOT NULL,
  ward_no INT NOT NULL,
  FOREIGN KEY (mandal_id) REFERENCES mandals(id) ON DELETE CASCADE,
  UNIQUE KEY village_ward_uq (mandal_id, village_name, ward_no)
) ENGINE=InnoDB;

INSERT INTO villages (mandal_id, village_name, ward_no)
SELECT m.id, 'Cherlopalle', ward_numbers.ward_no
FROM mandals m
JOIN districts d ON d.id = m.district_id
CROSS JOIN (
  SELECT 1 AS ward_no UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
  UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8
  UNION ALL SELECT 9 UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12
  UNION ALL SELECT 13 UNION ALL SELECT 14 UNION ALL SELECT 15 UNION ALL SELECT 16
  UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19 UNION ALL SELECT 20
) AS ward_numbers
WHERE d.district_name = 'Tirupati'
  AND m.mandal_name = 'Tirupati Rural'
  AND NOT EXISTS (
    SELECT 1
    FROM villages v
    WHERE v.mandal_id = m.id
      AND v.village_name = 'Cherlopalle'
      AND v.ward_no = ward_numbers.ward_no
  );
