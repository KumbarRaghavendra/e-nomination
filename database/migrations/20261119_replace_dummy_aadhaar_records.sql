START TRANSACTION;

DELETE FROM dummy_aadhaar_records;

INSERT INTO dummy_aadhaar_records
    (aadhaar_ref, candidate_name, address, village, mandal, district, area)
VALUES
    ('AAD-101', 'kalyan', 'railway colony', 'Cherlopalle', 'Tirupati Rural', 'tirupati', ''),
    ('AAD-102', 'ashok', 'mangalam', 'Cherlopalle', 'Tirupati Rural', 'tirupati', ''),
    ('AAD-103', 'raghu', 'varadharajanagar', 'Damalcheruvu', 'pakala', 'tirupati', ''),
    ('AAD-104', 'balaji', 'KT road', 'Damalcheruvu', 'pakala', 'tirupati', ''),
    ('AAD-105', 'uday', 'bhavani nagar', 'Althurupadu', 'dakkili', 'tirupati', '');

COMMIT;
