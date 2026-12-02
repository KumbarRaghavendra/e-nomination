USE `online_nomination_demo`;

INSERT INTO districts (district_name) VALUES ('District A');
SET @district_id = LAST_INSERT_ID();
INSERT INTO districts (district_name) VALUES ('Kurnool')
ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id);
SET @kurnool_district_id = LAST_INSERT_ID();

INSERT INTO mandals (district_id, mandal_name) VALUES
(@district_id, 'Mandal 1'),
(@district_id, 'Mandal 2');
SET @mandal1 = 1;
SET @mandal2 = 2;

INSERT INTO mandals (district_id, mandal_name)
VALUES (@kurnool_district_id, 'Holagunda')
ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id);
SET @holagunda_mandal_id = LAST_INSERT_ID();
INSERT INTO zptc_constituencies (mandal_id, name)
VALUES (@holagunda_mandal_id, 'Holagunda')
ON DUPLICATE KEY UPDATE name = VALUES(name);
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
INSERT INTO gram_panchayats (mandal_id, panchayat_name)
VALUES (@holagunda_mandal_id, 'Holagunda')
ON DUPLICATE KEY UPDATE panchayat_name = VALUES(panchayat_name);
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

-- Tirupati ZPTC/MPTC constituencies are loaded by the replacement migration.

INSERT INTO gram_panchayats (mandal_id, panchayat_name) VALUES
(@mandal1, 'Village A'),
(@mandal1, 'Village B'),
(@mandal2, 'Village C'),
(@mandal2, 'Village D');

INSERT INTO mandals (district_id, mandal_name)
SELECT d.id, 'Mandal 3'
FROM districts d
WHERE d.district_name = 'District A'
  AND NOT EXISTS (
    SELECT 1 FROM mandals m WHERE m.district_id = d.id AND m.mandal_name = 'Mandal 3'
  );
INSERT INTO mandals (district_id, mandal_name)
SELECT d.id, 'Mandal 4'
FROM districts d
WHERE d.district_name = 'District A'
  AND NOT EXISTS (
    SELECT 1 FROM mandals m WHERE m.district_id = d.id AND m.mandal_name = 'Mandal 4'
  );
SET @mandal3 = (SELECT id FROM mandals WHERE district_id = @district_id AND mandal_name = 'Mandal 3');
SET @mandal4 = (SELECT id FROM mandals WHERE district_id = @district_id AND mandal_name = 'Mandal 4');

INSERT INTO gram_panchayats (mandal_id, panchayat_name)
SELECT @mandal3, 'Village 1'
WHERE NOT EXISTS (SELECT 1 FROM gram_panchayats WHERE mandal_id = @mandal3 AND panchayat_name = 'Village 1');
INSERT INTO gram_panchayats (mandal_id, panchayat_name)
SELECT @mandal3, 'Village 2'
WHERE NOT EXISTS (SELECT 1 FROM gram_panchayats WHERE mandal_id = @mandal3 AND panchayat_name = 'Village 2');
INSERT INTO gram_panchayats (mandal_id, panchayat_name)
SELECT @mandal4, 'Village 1'
WHERE NOT EXISTS (SELECT 1 FROM gram_panchayats WHERE mandal_id = @mandal4 AND panchayat_name = 'Village 1');
INSERT INTO gram_panchayats (mandal_id, panchayat_name)
SELECT @mandal4, 'Village 2'
WHERE NOT EXISTS (SELECT 1 FROM gram_panchayats WHERE mandal_id = @mandal4 AND panchayat_name = 'Village 2');

INSERT INTO wards (gram_panchayat_id, ward_no, ward_name) VALUES
(1, 1, 'Ward 1'), (1, 2, 'Ward 2'), (1, 3, 'Ward 3'), (1, 4, 'Ward 4'), (1, 5, 'Ward 5'),
(2, 1, 'Ward 1'), (2, 2, 'Ward 2'), (2, 3, 'Ward 3'), (2, 4, 'Ward 4'), (2, 5, 'Ward 5'), (2, 6, 'Ward 6'),
(3, 1, 'Ward 1'), (3, 2, 'Ward 2'), (3, 3, 'Ward 3'), (3, 4, 'Ward 4'),
(4, 1, 'Ward 1'), (4, 2, 'Ward 2'), (4, 3, 'Ward 3'), (4, 4, 'Ward 4'), (4, 5, 'Ward 5');

INSERT INTO elections (election_name, election_year, status) VALUES
('District Local Body Election 2026', 2026, 'ACTIVE');

INSERT INTO positions (name, code) VALUES
('ZPTC Member', 'ZPTC'),
('MPTC Member', 'MPTC'),
('Gram Panchayat Sarpanch', 'GRAM_SARPANCH'),
('Gram Panchayat Ward Member', 'WARD_MEMBER');

INSERT INTO parties (party_name, short_name, symbol_name, symbol_image, is_active) VALUES
('Telugu Desam Party', 'TDP', 'Cycle', '', 1),
('YSR Congress Party', 'YSRCP', 'Ceiling Fan', '', 1),
('Bharat Rashtra Samithi', 'BRS', 'Two Leaves', '', 1);

INSERT INTO party_admins (party_id, district_id, username, password_hash, full_name, email, is_active) VALUES
(1, 1, 'tdpadmin', '$2y$10$DvP5EAwWlcxG9eVUl/s8QOXeP/2cxsq5kF5P7IOmR6nY1ObJwbQCW', 'TDP Party Admin', 'tdpadmin@example.com', 1),
(2, 1, 'ysrcpadmin', '$2y$10$MJ9kTVRNfbA9ZYjNhbfkqePHLU6D9WmBEKcXtpzO203le7tSWyJkm', 'YSRCP Party Admin', 'ysrcpadmin@example.com', 1),
(3, 1, 'brsadmin', '$2y$10$MJ9kTVRNfbA9ZYjNhbfkqePHLU6D9WmBEKcXtpzO203le7tSWyJkm', 'BRS Party Admin', 'brsadmin@example.com', 1),
(1, 2, 'tdp_kurnool', '$2y$10$MJ9kTVRNfbA9ZYjNhbfkqePHLU6D9WmBEKcXtpzO203le7tSWyJkm', 'TDP - Kurnool Admin', 'tdp_kurnool@example.com', 1),
(2, 2, 'ysrcp_kurnool', '$2y$10$MJ9kTVRNfbA9ZYjNhbfkqePHLU6D9WmBEKcXtpzO203le7tSWyJkm', 'YSRCP - Kurnool Admin', 'ysrcp_kurnool@example.com', 1),
(3, 2, 'brs_kurnool', '$2y$10$MJ9kTVRNfbA9ZYjNhbfkqePHLU6D9WmBEKcXtpzO203le7tSWyJkm', 'BRS - Kurnool Admin', 'brs_kurnool@example.com', 1);

INSERT INTO admin_users (username, password_hash, full_name, email, is_active) VALUES
('admin', '$2y$10$AVSilryfcCHjNvE/wfEebu0Tdz0obx.ubeigIJZdOQx2LGAB44Un.', 'Election Admin', 'admin@example.com', 1);

INSERT INTO independent_symbols (symbol_name, symbol_image, category, active) VALUES
('Lotus', '', 'Independent', 1),
('Nandi', '', 'Independent', 1),
('Sun', '', 'Independent', 1),
('Star', '', 'Independent', 1);

INSERT INTO party_symbols (party_id, party_name, symbol_name, symbol_image, active) VALUES
(1, 'Telugu Desam Party', 'Cycle', '', 1),
(2, 'YSR Congress Party', 'Ceiling Fan', '', 1),
(3, 'Bharat Rashtra Samithi', 'Two Leaves', '', 1);

INSERT INTO users (name, mobile, email, password_hash, email_verified_at) VALUES
('Ramesh Kumar', '9700000001', 'user01@example.com', '$2y$10$g76vyR4m3uJNWOxqOvy5POQYQKNjFpGldKMnQWSmsMHCfSIMRVfoa', NOW()),
('Sajida Begum', '9700000002', 'user02@example.com', '$2y$10$g76vyR4m3uJNWOxqOvy5POQYQKNjFpGldKMnQWSmsMHCfSIMRVfoa', NOW()),
('Kiran Reddy', '9700000003', 'user03@example.com', '$2y$10$g76vyR4m3uJNWOxqOvy5POQYQKNjFpGldKMnQWSmsMHCfSIMRVfoa', NOW()),
('Anusha Devi', '9700000004', 'user04@example.com', '$2y$10$g76vyR4m3uJNWOxqOvy5POQYQKNjFpGldKMnQWSmsMHCfSIMRVfoa', NOW()),
('Karthik Rao', '9700000005', 'user05@example.com', '$2y$10$g76vyR4m3uJNWOxqOvy5POQYQKNjFpGldKMnQWSmsMHCfSIMRVfoa', NOW()),
('Meghana Rao', '9700000006', 'user06@example.com', '$2y$10$g76vyR4m3uJNWOxqOvy5POQYQKNjFpGldKMnQWSmsMHCfSIMRVfoa', NOW()),
('Prakash Nair', '9700000007', 'user07@example.com', '$2y$10$g76vyR4m3uJNWOxqOvy5POQYQKNjFpGldKMnQWSmsMHCfSIMRVfoa', NOW()),
('Nandini Yadav', '9700000008', 'user08@example.com', '$2y$10$g76vyR4m3uJNWOxqOvy5POQYQKNjFpGldKMnQWSmsMHCfSIMRVfoa', NOW()),
('Sunil Reddy', '9700000009', 'user09@example.com', '$2y$10$g76vyR4m3uJNWOxqOvy5POQYQKNjFpGldKMnQWSmsMHCfSIMRVfoa', NOW()),
('Pavani Kumari', '9700000010', 'user10@example.com', '$2y$10$g76vyR4m3uJNWOxqOvy5POQYQKNjFpGldKMnQWSmsMHCfSIMRVfoa', NOW());

INSERT INTO user_roles (user_id, role_name) VALUES
(1, 'candidate'), (2, 'candidate'), (3, 'candidate'), (4, 'candidate'), (5, 'candidate'),
(6, 'candidate'), (7, 'candidate'), (8, 'candidate'), (9, 'candidate'), (10, 'candidate');

INSERT INTO dummy_aadhaar_records (aadhaar_ref, candidate_name, address, village, mandal, district, area) VALUES
('AAD-1001', 'Ramesh Kumar', 'Main Road, Village A', 'Village A', 'Mandal 1', 'District A', 'Area A'),
('AAD-1002', 'Sajida Begum', 'School Street, Village B', 'Village B', 'Mandal 1', 'District A', 'Area B'),
('AAD-1003', 'Kiran Reddy', 'Temple Road, Village C', 'Village C', 'Mandal 2', 'District A', 'Area C'),
('AAD-1004', 'Anusha Devi', 'Market Road, Village D', 'Village D', 'Mandal 2', 'District A', 'Area D'),
('AAD-1005', 'Karthik Rao', 'Ram Nagar, Village A', 'Village A', 'Mandal 1', 'District A', 'Area A'),
('AAD-1006', 'Meghana Rao', 'Madhan Street, Village B', 'Village B', 'Mandal 1', 'District A', 'Area B'),
('AAD-1007', 'Prakash Nair', 'Pillai Colony, Village C', 'Village C', 'Mandal 2', 'District A', 'Area C'),
('AAD-1008', 'Nandini Yadav', 'Old Town, Village A', 'Village A', 'Mandal 1', 'District A', 'Area A'),
('AAD-1009', 'Sunil Reddy', 'Reddy Lane, Village D', 'Village D', 'Mandal 2', 'District A', 'Area D'),
('AAD-1010', 'Pavani Kumari', 'Green Park, Village B', 'Village B', 'Mandal 1', 'District A', 'Area B');

INSERT INTO panchayat_dues (aadhaar_ref, candidate_name, village, pending_due_amount, dues_status, remarks) VALUES
('AAD-1001', 'Ramesh Kumar', 'Village A', 0.00, 'Cleared', 'No dues found'),
('AAD-1002', 'Sajida Begum', 'Village B', 2800.00, 'Pending', 'Pending donor dues'),
('AAD-1003', 'Kiran Reddy', 'Village C', 0.00, 'Cleared', 'No dues found'),
('AAD-1004', 'Anusha Devi', 'Village D', 0.00, 'Cleared', 'No dues found'),
('AAD-1005', 'Karthik Rao', 'Village A', 0.00, 'Cleared', 'No dues found'),
('AAD-1006', 'Meghana Rao', 'Village B', 0.00, 'Cleared', 'No dues found'),
('AAD-1007', 'Prakash Nair', 'Village C', 0.00, 'Cleared', 'No dues found'),
('AAD-1008', 'Nandini Yadav', 'Village A', 0.00, 'Cleared', 'No dues found'),
('AAD-1009', 'Sunil Reddy', 'Village D', 5000.00, 'Pending', 'Pending water dues'),
('AAD-1010', 'Pavani Kumari', 'Village B', 0.00, 'Cleared', 'No dues found');

INSERT INTO nominations (user_id, nomination_type, election_id, district_id, mandal_id, position_id, constituency_id, gram_panchayat_id, ward_id, party_id, candidate_name, dob, gender, mobile, email, aadhaar_ref, address, native_village, status, verification_summary, reason) VALUES
(1, 'independent', 1, 1, 1, 1, 1, NULL, NULL, NULL, 'Ramesh Kumar', '1992-09-10', 'Male', '9700000001', 'user01@example.com', 'AAD-1001', 'Main Road, Village A', 'Village A', 'PUBLISHED', 'Native: MATCHED; Panchayat: NO PENDING DUES; Police: PENDING MANUAL REVIEW', 'Approved and published'),
(2, 'party', 1, 1, 1, 1, 1, NULL, NULL, 1, 'Sajida Begum', '1995-04-18', 'Female', '9700000002', 'user02@example.com', 'AAD-1002', 'School Street, Village B', 'Village B', 'WAITING_FOR_PARTY_SELECTION', 'Native: MATCHED; Panchayat: PENDING DUES; Police: PENDING MANUAL REVIEW', 'Verification requires review'),
(3, 'independent', 1, 1, 2, 3, NULL, 3, NULL, NULL, 'Kiran Reddy', '1988-06-22', 'Male', '9700000003', 'user03@example.com', 'AAD-1003', 'Temple Road, Village C', 'Village C', 'APPROVED', 'Native: MATCHED; Panchayat: NO PENDING DUES; Police: PENDING MANUAL REVIEW', 'Approved'),
(4, 'party', 1, 1, 1, 2, 2, NULL, NULL, 2, 'Anusha Devi', '1997-02-14', 'Female', '9700000004', 'user04@example.com', 'AAD-1004', 'Market Road, Village D', 'Village D', 'PARTY_SELECTED', 'Native: MATCHED; Panchayat: NO PENDING DUES; Police: PENDING MANUAL REVIEW', 'Selected by party admin'),
(5, 'independent', 1, 1, 1, 2, 2, NULL, NULL, NULL, 'Karthik Rao', '1994-01-08', 'Male', '9700000005', 'user05@example.com', 'AAD-1005', 'Ram Nagar, Village A', 'Village A', 'SYMBOL_PENDING', 'Native: MATCHED; Panchayat: NO PENDING DUES; Police: PENDING MANUAL REVIEW', 'Ready for symbol approval'),
(6, 'party', 1, 1, 1, 2, 1, NULL, NULL, 1, 'Meghana Rao', '1999-07-12', 'Female', '9700000006', 'user06@example.com', 'AAD-1006', 'Madhan Street, Village B', 'Village B', 'WAITING_FOR_PARTY_SELECTION', 'Native: MATCHED; Panchayat: NO PENDING DUES; Police: PENDING MANUAL REVIEW', 'Awaiting ticket selection'),
(7, 'independent', 1, 1, 2, 4, NULL, NULL, 1, NULL, 'Prakash Nair', '1990-12-25', 'Male', '9700000007', 'user07@example.com', 'AAD-1007', 'Pillai Colony, Village C', 'Village C', 'REJECTED', 'Native: MATCHED; Panchayat: NO PENDING DUES; Police: PENDING MANUAL REVIEW', 'Incomplete documents'),
(8, 'party', 1, 1, 1, 3, NULL, 1, NULL, 3, 'Nandini Yadav', '1996-10-04', 'Female', '9700000008', 'user08@example.com', 'AAD-1008', 'Old Town, Village A', 'Village A', 'PARTY_SELECTED', 'Native: MATCHED; Panchayat: NO PENDING DUES; Police: PENDING MANUAL REVIEW', 'Selected by party admin'),
(9, 'independent', 1, 1, 2, 4, NULL, NULL, 3, NULL, 'Sunil Reddy', '1986-08-17', 'Male', '9700000009', 'user09@example.com', 'AAD-1009', 'Reddy Lane, Village D', 'Village D', 'UNDER_REVIEW', 'Native: MISMATCHED; Panchayat: PENDING DUES; Police: PENDING MANUAL REVIEW', 'Resident mismatch and review required'),
(10, 'independent', 1, 1, 1, 4, NULL, NULL, 7, NULL, 'Pavani Kumari', '1993-09-19', 'Female', '9700000010', 'user10@example.com', 'AAD-1010', 'Green Park, Village B', 'Village B', 'POLICE_REVIEW', 'Native: MATCHED; Panchayat: NO PENDING DUES; Police: PENDING MANUAL REVIEW', 'Awaiting police station review');

UPDATE nominations n JOIN positions p ON p.id = n.position_id SET n.constituency_id = NULL WHERE p.code IN ('ZPTC', 'MPTC');

INSERT INTO verification_results (nomination_id, native_status, panchayat_status, police_status) VALUES
(1, 'MATCHED', 'NO PENDING DUES', 'PENDING MANUAL REVIEW'),
(2, 'MATCHED', 'PENDING DUES', 'PENDING MANUAL REVIEW'),
(3, 'MATCHED', 'NO PENDING DUES', 'PENDING MANUAL REVIEW'),
(4, 'MATCHED', 'NO PENDING DUES', 'PENDING MANUAL REVIEW'),
(5, 'MATCHED', 'NO PENDING DUES', 'PENDING MANUAL REVIEW'),
(6, 'MATCHED', 'NO PENDING DUES', 'PENDING MANUAL REVIEW'),
(7, 'MATCHED', 'NO PENDING DUES', 'PENDING MANUAL REVIEW'),
(8, 'MATCHED', 'NO PENDING DUES', 'PENDING MANUAL REVIEW'),
(9, 'MISMATCHED', 'PENDING DUES', 'PENDING MANUAL REVIEW'),
(10, 'MATCHED', 'NO PENDING DUES', 'PENDING MANUAL REVIEW');

INSERT INTO nomination_status_history (nomination_id, previous_status, new_status, updated_by, reason) VALUES
(1, 'DRAFT', 'SUBMITTED', 'Ramesh Kumar', 'Nomination submitted.'),
(1, 'SUBMITTED', 'PUBLISHED', 'admin', 'Approved and published'),
(2, 'DRAFT', 'SUBMITTED', 'Sajida Begum', 'Nomination submitted.'),
(2, 'SUBMITTED', 'WAITING_FOR_PARTY_SELECTION', 'system', 'All checks passed and forwarded to party.'),
(3, 'DRAFT', 'SUBMITTED', 'Kiran Reddy', 'Nomination submitted.'),
(3, 'SUBMITTED', 'APPROVED', 'admin', 'Approved by election admin.'),
(4, 'DRAFT', 'SUBMITTED', 'Anusha Devi', 'Nomination submitted.'),
(4, 'SUBMITTED', 'PARTY_SELECTED', 'tdpadmin', 'Selected by party administrator.'),
(5, 'DRAFT', 'SUBMITTED', 'Karthik Rao', 'Nomination submitted.'),
(5, 'SUBMITTED', 'SYMBOL_PENDING', 'system', 'Independent symbol pending.'),
(6, 'DRAFT', 'SUBMITTED', 'Meghana Rao', 'Nomination submitted.'),
(6, 'SUBMITTED', 'WAITING_FOR_PARTY_SELECTION', 'system', 'Awaiting party review.'),
(7, 'DRAFT', 'SUBMITTED', 'Prakash Nair', 'Nomination submitted.'),
(7, 'SUBMITTED', 'REJECTED', 'admin', 'Incomplete documents'),
(8, 'DRAFT', 'SUBMITTED', 'Nandini Yadav', 'Nomination submitted.'),
(8, 'SUBMITTED', 'PARTY_SELECTED', 'brsadmin', 'Selected by party administrator.'),
(9, 'DRAFT', 'SUBMITTED', 'Sunil Reddy', 'Nomination submitted.'),
(9, 'SUBMITTED', 'UNDER_REVIEW', 'system', 'Resident mismatch and review required.'),
(10, 'DRAFT', 'SUBMITTED', 'Pavani Kumari', 'Nomination submitted.'),
(10, 'SUBMITTED', 'POLICE_REVIEW', 'system', 'Awaiting police station review');

INSERT INTO assigned_symbols (nomination_id, symbol_id) VALUES
(1, 1),
(3, 2),
(5, 3);
