USE `online_nomination_demo`;

CREATE TABLE IF NOT EXISTS taluks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  district_id INT NOT NULL,
  taluk_name VARCHAR(120) NOT NULL,
  FOREIGN KEY (district_id) REFERENCES districts(id) ON DELETE CASCADE,
  UNIQUE KEY taluk_uq (district_id, taluk_name)
) ENGINE=InnoDB;

ALTER TABLE mandals
  ADD COLUMN taluk_id INT DEFAULT NULL AFTER district_id,
  ADD CONSTRAINT mandals_taluk_fk
    FOREIGN KEY (taluk_id) REFERENCES taluks(id) ON DELETE SET NULL;

INSERT INTO taluks (district_id, taluk_name)
SELECT d.id, 'Taluq 1'
FROM districts d
WHERE d.district_name = 'District A'
  AND NOT EXISTS (
    SELECT 1 FROM taluks t WHERE t.district_id = d.id AND t.taluk_name = 'Taluq 1'
  );

INSERT INTO taluks (district_id, taluk_name)
SELECT d.id, 'Taluq 2'
FROM districts d
WHERE d.district_name = 'District A'
  AND NOT EXISTS (
    SELECT 1 FROM taluks t WHERE t.district_id = d.id AND t.taluk_name = 'Taluq 2'
  );

UPDATE mandals m
JOIN districts d ON d.id = m.district_id
JOIN taluks t ON t.district_id = d.id AND t.taluk_name = 'Taluq 1'
SET m.taluk_id = t.id
WHERE d.district_name = 'District A'
  AND m.mandal_name IN ('Mandal 1', 'Mandal 2');

UPDATE mandals m
JOIN districts d ON d.id = m.district_id
JOIN taluks t ON t.district_id = d.id AND t.taluk_name = 'Taluq 2'
SET m.taluk_id = t.id
WHERE d.district_name = 'District A'
  AND m.mandal_name IN ('Mandal 3', 'Mandal 4');
