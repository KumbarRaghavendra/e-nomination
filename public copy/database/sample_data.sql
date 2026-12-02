USE `online_nomination_demo`;

INSERT INTO districts (district_name) VALUES ('District A');
SET @district_id = LAST_INSERT_ID();

INSERT INTO mandals (district_id, mandal_name) VALUES
(@district_id, 'Mandal 1'),
(@district_id, 'Mandal 2');
SET @mandal1 = 1;
SET @mandal2 = 2;

INSERT INTO zptc_constituencies (mandal_id, name) VALUES
(@mandal1, 'ZPTC Constituency 1'),
(@mandal2, 'ZPTC Constituency 2');

INSERT INTO mptc_constituencies (mandal_id, name) VALUES
(@mandal1, 'MPTC Constituency 1'), (@mandal1, 'MPTC Constituency 2'), (@mandal1, 'MPTC Constituency 3'),
(@mandal2, 'MPTC Constituency 1'), (@mandal2, 'MPTC Constituency 2'), (@mandal2, 'MPTC Constituency 3');

INSERT INTO gram_panchayats (mandal_id, panchayat_name) VALUES
(@mandal1, 'Village A'),
(@mandal1, 'Village B'),
(@mandal2, 'Village C'),
(@mandal2, 'Village D');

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

INSERT INTO party_admins (party_id, username, password_hash, full_name, email, is_active) VALUES
(1, 'tdpadmin', '$2y$10$MJ9kTVRNfbA9ZYjNhbfkqePHLU6D9WmBEKcXtpzO203le7tSWyJkm', 'TDP Party Admin', 'tdpadmin@example.com', 1),
(2, 'ysrcpadmin', '$2y$10$MJ9kTVRNfbA9ZYjNhbfkqePHLU6D9WmBEKcXtpzO203le7tSWyJkm', 'YSRCP Party Admin', 'ysrcpadmin@example.com', 1),
(3, 'brsadmin', '$2y$10$MJ9kTVRNfbA9ZYjNhbfkqePHLU6D9WmBEKcXtpzO203le7tSWyJkm', 'BRS Party Admin', 'brsadmin@example.com', 1);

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

INSERT INTO users (name, mobile, email, password_hash) VALUES
('Ramesh Kumar', '9700000001', 'user01@example.com', '$2y$10$g76vyR4m3uJNWOxqOvy5POQYQKNjFpGldKMnQWSmsMHCfSIMRVfoa'),
('Sajida Begum', '9700000002', 'user02@example.com', '$2y$10$g76vyR4m3uJNWOxqOvy5POQYQKNjFpGldKMnQWSmsMHCfSIMRVfoa'),
('Kiran Reddy', '9700000003', 'user03@example.com', '$2y$10$g76vyR4m3uJNWOxqOvy5POQYQKNjFpGldKMnQWSmsMHCfSIMRVfoa'),
('Anusha Devi', '9700000004', 'user04@example.com', '$2y$10$g76vyR4m3uJNWOxqOvy5POQYQKNjFpGldKMnQWSmsMHCfSIMRVfoa'),
('Karthik Rao', '9700000005', 'user05@example.com', '$2y$10$g76vyR4m3uJNWOxqOvy5POQYQKNjFpGldKMnQWSmsMHCfSIMRVfoa'),
('Meghana Rao', '9700000006', 'user06@example.com', '$2y$10$g76vyR4m3uJNWOxqOvy5POQYQKNjFpGldKMnQWSmsMHCfSIMRVfoa'),
('Prakash Nair', '9700000007', 'user07@example.com', '$2y$10$g76vyR4m3uJNWOxqOvy5POQYQKNjFpGldKMnQWSmsMHCfSIMRVfoa'),
('Nandini Yadav', '9700000008', 'user08@example.com', '$2y$10$g76vyR4m3uJNWOxqOvy5POQYQKNjFpGldKMnQWSmsMHCfSIMRVfoa'),
('Sunil Reddy', '9700000009', 'user09@example.com', '$2y$10$g76vyR4m3uJNWOxqOvy5POQYQKNjFpGldKMnQWSmsMHCfSIMRVfoa'),
('Pavani Kumari', '9700000010', 'user10@example.com', '$2y$10$g76vyR4m3uJNWOxqOvy5POQYQKNjFpGldKMnQWSmsMHCfSIMRVfoa');

INSERT INTO user_roles (user_id, role_name) VALUES
(1, 'candidate'), (2, 'candidate'), (3, 'candidate'), (4, 'candidate'), (5, 'candidate'),
(6, 'candidate'), (7, 'candidate'), (8, 'candidate'), (9, 'candidate'), (10, 'candidate');

INSERT INTO dummy_aadhaar_records (aadhaar_ref, candidate_name, address, village, mandal, district) VALUES
('AAD-1001', 'Ramesh Kumar', 'Main Road, Village A', 'Village A', 'Mandal 1', 'District A'),
('AAD-1002', 'Sajida Begum', 'School Street, Village B', 'Village B', 'Mandal 1', 'District A'),
('AAD-1003', 'Kiran Reddy', 'Temple Road, Village C', 'Village C', 'Mandal 2', 'District A'),
('AAD-1004', 'Anusha Devi', 'Market Road, Village D', 'Village D', 'Mandal 2', 'District A'),
('AAD-1005', 'Karthik Rao', 'Ram Nagar, Village A', 'Village A', 'Mandal 1', 'District A'),
('AAD-1006', 'Meghana Rao', 'Madhan Street, Village B', 'Village B', 'Mandal 1', 'District A'),
('AAD-1007', 'Prakash Nair', 'Pillai Colony, Village C', 'Village C', 'Mandal 2', 'District A'),
('AAD-1008', 'Nandini Yadav', 'Old Town, Village A', 'Village A', 'Mandal 1', 'District A'),
('AAD-1009', 'Sunil Reddy', 'Reddy Lane, Village D', 'Village D', 'Mandal 2', 'District A'),
('AAD-1010', 'Pavani Kumari', 'Green Park, Village B', 'Village B', 'Mandal 1', 'District A');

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

INSERT INTO police_records (aadhaar_ref, candidate_name, police_station, complaint_reference, complaint_details, complaint_status, record_date) VALUES
('AAD-1001', 'Ramesh Kumar', 'Vijayawada Station', 'POL-001', 'No complaint', 'Resolved', '2024-01-10'),
('AAD-1002', 'Sajida Begum', 'Rajahmundry Station', 'POL-002', 'Pending criminal inquiry', 'Under Review', '2024-02-15'),
('AAD-1003', 'Kiran Reddy', 'Nellore Station', 'POL-003', 'No complaint', 'Resolved', '2024-03-05'),
('AAD-1004', 'Anusha Devi', 'Kurnool Station', 'POL-004', 'No complaint', 'Resolved', '2024-05-15'),
('AAD-1005', 'Karthik Rao', 'Guntur Station', 'POL-005', 'No complaint', 'Resolved', '2024-04-20'),
('AAD-1006', 'Meghana Rao', 'Kadapa Station', 'POL-006', 'No complaint', 'Resolved', '2024-05-10'),
('AAD-1007', 'Prakash Nair', 'Kakinada Station', 'POL-007', 'No complaint', 'Resolved', '2024-06-01'),
('AAD-1008', 'Nandini Yadav', 'Anantapur Station', 'POL-008', 'No complaint', 'Resolved', '2024-01-21'),
('AAD-1009', 'Sunil Reddy', 'Visakhapatnam Station', 'POL-009', 'Complaints under review', 'Under Review', '2024-06-15'),
('AAD-1010', 'Pavani Kumari', 'Warangal Station', 'POL-010', 'No complaint', 'Resolved', '2024-02-20');

INSERT INTO nominations (user_id, nomination_type, election_id, district_id, mandal_id, position_id, constituency_id, gram_panchayat_id, ward_id, party_id, candidate_name, dob, gender, mobile, email, aadhaar_ref, address, native_village, status, verification_summary, reason) VALUES
(1, 'independent', 1, 1, 1, 1, 1, NULL, NULL, NULL, 'Ramesh Kumar', '1992-09-10', 'Male', '9700000001', 'user01@example.com', 'AAD-1001', 'Main Road, Village A', 'Village A', 'PUBLISHED', 'Native: MATCHED; Panchayat: NO PENDING DUES; Police: NO RECORD FOUND', 'Approved and published'),
(2, 'party', 1, 1, 1, 1, 1, NULL, NULL, 1, 'Sajida Begum', '1995-04-18', 'Female', '9700000002', 'user02@example.com', 'AAD-1002', 'School Street, Village B', 'Village B', 'WAITING_FOR_PARTY_SELECTION', 'Native: MATCHED; Panchayat: PENDING DUES; Police: VERIFICATION UNAVAILABLE', 'Verification requires review'),
(3, 'independent', 1, 1, 2, 3, NULL, 3, NULL, NULL, 'Kiran Reddy', '1988-06-22', 'Male', '9700000003', 'user03@example.com', 'AAD-1003', 'Temple Road, Village C', 'Village C', 'APPROVED', 'Native: MATCHED; Panchayat: NO PENDING DUES; Police: NO RECORD FOUND', 'Approved'),
(4, 'party', 1, 1, 1, 2, 2, NULL, NULL, 2, 'Anusha Devi', '1997-02-14', 'Female', '9700000004', 'user04@example.com', 'AAD-1004', 'Market Road, Village D', 'Village D', 'PARTY_SELECTED', 'Native: MATCHED; Panchayat: NO PENDING DUES; Police: NO RECORD FOUND', 'Selected by party admin'),
(5, 'independent', 1, 1, 1, 2, 2, NULL, NULL, NULL, 'Karthik Rao', '1994-01-08', 'Male', '9700000005', 'user05@example.com', 'AAD-1005', 'Ram Nagar, Village A', 'Village A', 'SYMBOL_PENDING', 'Native: MATCHED; Panchayat: NO PENDING DUES; Police: NO RECORD FOUND', 'Ready for symbol approval'),
(6, 'party', 1, 1, 1, 2, 1, NULL, NULL, 1, 'Meghana Rao', '1999-07-12', 'Female', '9700000006', 'user06@example.com', 'AAD-1006', 'Madhan Street, Village B', 'Village B', 'WAITING_FOR_PARTY_SELECTION', 'Native: MATCHED; Panchayat: NO PENDING DUES; Police: NO RECORD FOUND', 'Awaiting ticket selection'),
(7, 'independent', 1, 1, 2, 4, NULL, NULL, 1, NULL, 'Prakash Nair', '1990-12-25', 'Male', '9700000007', 'user07@example.com', 'AAD-1007', 'Pillai Colony, Village C', 'Village C', 'REJECTED', 'Native: MATCHED; Panchayat: NO PENDING DUES; Police: NO RECORD FOUND', 'Incomplete documents'),
(8, 'party', 1, 1, 1, 3, NULL, 1, NULL, 3, 'Nandini Yadav', '1996-10-04', 'Female', '9700000008', 'user08@example.com', 'AAD-1008', 'Old Town, Village A', 'Village A', 'PARTY_SELECTED', 'Native: MATCHED; Panchayat: NO PENDING DUES; Police: NO RECORD FOUND', 'Selected by party admin'),
(9, 'independent', 1, 1, 2, 4, NULL, NULL, 3, NULL, 'Sunil Reddy', '1986-08-17', 'Male', '9700000009', 'user09@example.com', 'AAD-1009', 'Reddy Lane, Village D', 'Village D', 'UNDER_REVIEW', 'Native: MISMATCHED; Panchayat: PENDING DUES; Police: VERIFICATION UNAVAILABLE', 'Resident mismatch and review required'),
(10, 'independent', 1, 1, 1, 4, NULL, NULL, 7, NULL, 'Pavani Kumari', '1993-09-19', 'Female', '9700000010', 'user10@example.com', 'AAD-1010', 'Green Park, Village B', 'Village B', 'VERIFICATION_FAILED', 'Native: MATCHED; Panchayat: NO PENDING DUES; Police: RECORD FOUND', 'Police record requires review');

INSERT INTO verification_results (nomination_id, native_status, panchayat_status, police_status) VALUES
(1, 'MATCHED', 'NO PENDING DUES', 'NO RECORD FOUND'),
(2, 'MATCHED', 'PENDING DUES', 'VERIFICATION UNAVAILABLE'),
(3, 'MATCHED', 'NO PENDING DUES', 'NO RECORD FOUND'),
(4, 'MATCHED', 'NO PENDING DUES', 'NO RECORD FOUND'),
(5, 'MATCHED', 'NO PENDING DUES', 'NO RECORD FOUND'),
(6, 'MATCHED', 'NO PENDING DUES', 'NO RECORD FOUND'),
(7, 'MATCHED', 'NO PENDING DUES', 'NO RECORD FOUND'),
(8, 'MATCHED', 'NO PENDING DUES', 'NO RECORD FOUND'),
(9, 'MISMATCHED', 'PENDING DUES', 'VERIFICATION UNAVAILABLE'),
(10, 'MATCHED', 'NO PENDING DUES', 'RECORD FOUND');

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
(10, 'SUBMITTED', 'VERIFICATION_FAILED', 'system', 'Police record requires review');

INSERT INTO assigned_symbols (nomination_id, symbol_id) VALUES
(1, 1),
(3, 2),
(5, 3);
