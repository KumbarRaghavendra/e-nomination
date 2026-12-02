-- Replace numbered Pakala MPTC seats with their official locality names.
UPDATE mptc_constituencies m
JOIN mandals ma ON ma.id = m.mandal_id
JOIN districts d ON d.id = ma.district_id
SET m.name = CASE m.name
  WHEN 'MPTC 1' THEN 'Padiputlabailu'
  WHEN 'MPTC 2' THEN 'Vallivedu'
  WHEN 'MPTC 3' THEN 'Maddinayanipalle'
  WHEN 'MPTC 4' THEN 'Mogarala'
  WHEN 'MPTC 5' THEN 'Damalacheruvu-1'
  WHEN 'MPTC 6' THEN 'Damalacheruvu-2'
  WHEN 'MPTC 7' THEN 'Damalacheruvu-3'
  WHEN 'MPTC 8' THEN 'Upparapalle'
  WHEN 'MPTC 9' THEN 'Peddaramapuram'
  WHEN 'MPTC 10' THEN 'Gadanki'
  WHEN 'MPTC 11' THEN 'Irramgaripalle'
  WHEN 'MPTC 12' THEN 'Pakala-1'
  WHEN 'MPTC 13' THEN 'Pakala-2'
  WHEN 'MPTC 14' THEN 'Pakala-3'
  WHEN 'MPTC 15' THEN 'Samireddipalle'
  WHEN 'MPTC 16' THEN 'K. Oddepalle'
  ELSE m.name
END
WHERE d.district_name = 'Tirupati'
  AND ma.mandal_name = 'Pakala';
