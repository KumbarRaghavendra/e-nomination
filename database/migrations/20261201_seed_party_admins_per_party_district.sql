-- Create one demo administrator account for every active party/district combination.
INSERT INTO party_admins (
  party_id,
  district_id,
  username,
  password_hash,
  full_name,
  email,
  is_active
)
SELECT
  p.id,
  d.id,
  LOWER(CONCAT(
    REPLACE(p.short_name, ' ', '_'),
    '_',
    REPLACE(d.district_name, ' ', '_')
  )),
  '$2y$10$MJ9kTVRNfbA9ZYjNhbfkqePHLU6D9WmBEKcXtpzO203le7tSWyJkm',
  CONCAT(p.party_name, ' - ', d.district_name, ' Admin'),
  LOWER(CONCAT(
    REPLACE(p.short_name, ' ', '_'),
    '_',
    REPLACE(d.district_name, ' ', '_'),
    '@example.com'
  )),
  1
FROM parties p
CROSS JOIN districts d
WHERE p.is_active = 1
  AND NOT EXISTS (
    SELECT 1
    FROM party_admins pa
    WHERE pa.party_id = p.id
      AND pa.district_id = d.id
  );
