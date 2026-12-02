START TRANSACTION;

DELETE FROM zptc_constituencies;

INSERT INTO zptc_constituencies (id, mandal_id, name) VALUES
(1, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Balayapalli'), 'Balayapalli'),
(2, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Buchinaidukandriga'), 'Buchinaidukandriga'),
(3, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Chandragiri'), 'Chandragiri'),
(4, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Chinnagottigallu'), 'Chinnagottigallu'),
(5, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Chittamur'), 'Chittamur'),
(6, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Chitvel'), 'Chitvel'),
(7, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Dakkili'), 'Dakkili'),
(8, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Doravarisatram'), 'Doravarisatram'),
(9, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'K.V.B. Puram'), 'K.V.B. Puram'),
(10, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Kodur'), 'Kodur'),
(11, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Nagalapuram'), 'Nagalapuram'),
(12, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Naidupeta'), 'Naidupeta'),
(13, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Narayanavanam'), 'Narayanavanam'),
(14, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Obulavaripalle'), 'Obulavaripalle'),
(15, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Ozili'), 'Ozili'),
(16, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Pakala'), 'Pakala'),
(17, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Pellakur'), 'Pellakur'),
(18, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Penagalur'), 'Penagalur'),
(19, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Pichatur'), 'Pichatur'),
(20, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Pullampeta'), 'Pullampeta'),
(21, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Puttur'), 'Puttur'),
(22, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Ramachandrapuram'), 'Ramachandrapuram'),
(23, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Renigunta'), 'Renigunta'),
(24, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Satyavedu'), 'Satyavedu'),
(25, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Srikalahasti'), 'Srikalahasti'),
(26, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Sullurpeta'), 'Sullurpeta'),
(27, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Tada'), 'Tada'),
(28, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Thottambedu'), 'Thottambedu'),
(29, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Tirupati Rural'), 'Tirupati Rural'),
(30, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Vadamalapeta'), 'Vadamalapeta'),
(31, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Vakadu'), 'Vakadu'),
(32, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Varadaiahpalem'), 'Varadaiahpalem'),
(33, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Venkatagiri'), 'Venkatagiri'),
(34, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Yerpedu'), 'Yerpedu'),
(35, (SELECT id FROM mandals WHERE district_id = (SELECT id FROM districts WHERE district_name = 'Tirupati') AND mandal_name = 'Yerravaripalem'), 'Yerravaripalem');

COMMIT;
