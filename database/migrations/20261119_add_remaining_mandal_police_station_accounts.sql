INSERT INTO police_stations
    (district_id, mandal_id, area, station_name, officer_name, username, password_hash, is_active)
SELECT d.id,
       m.id,
       '',
       CONCAT(m.mandal_name, ' Police Station'),
       'Station Officer',
       m.mandal_name,
       seed.password_hash,
       1
FROM (
    SELECT 'Balayapalli' AS mandal_name, '$2y$10$9DYUvIoqALM7pCrxHTCmcOTikMnFM33YFi7/ZIlWcO5r5BHoQTSTy' AS password_hash
    UNION ALL SELECT 'Buchinaidukandriga', '$2y$10$EytHLrl81YdFp8vyBTOq7ej785q31OS11njZpS8X9VML1ZVXotxMK'
    UNION ALL SELECT 'Chandragiri', '$2y$10$94sCuCiAPqQv5V2resT3reid.d9AYxVIO52/SgVGoOoljQwhoHBVq'
    UNION ALL SELECT 'Chinnagottigallu', '$2y$10$R8pn540g992S/.uAGZIzn.tjHdgNtEnHsPfkOx3FJhqHj9XxWQtCS'
    UNION ALL SELECT 'Chittamur', '$2y$10$rGMzbHbVWCx47ZmTOpuqU.Gw0XHwS8pNSw21pV4qScz2iha8.cE/2'
    UNION ALL SELECT 'Chitvel', '$2y$10$A624kXug5ZVNL8Ome5.xp.OC4XTERZ6r.Kj3du/Tlj.xoEYrQEDHq'
    UNION ALL SELECT 'Doravarisatram', '$2y$10$lgAccIcWXyzNlDoPzFp1/eY0IKSGBO/EqkOxxckhKFwv9vTJFMFim'
    UNION ALL SELECT 'K.V.B. Puram', '$2y$10$GcfDgrt3UR7PmHlJlqKY6.Iik3Nx2fo0wshuwUkjd/IDWHJse1pXG'
    UNION ALL SELECT 'Kodur', '$2y$10$uzg1YL1eE4XXu8puYmSbK.Ns05IT565PAlS5ZZDEtSmsnLdhXDs4C'
    UNION ALL SELECT 'Nagalapuram', '$2y$10$qJTy7dHFtDmIipqxhaha3uqsxAGyFLRMTmP2ZvD4kr8ofaSAumwFm'
    UNION ALL SELECT 'Naidupeta', '$2y$10$9jzHV2MXwc6Bv0qbD9byvuWhxZCbSIEOx5nbd/k87RRRG9EYg9eay'
    UNION ALL SELECT 'Narayanavanam', '$2y$10$Fm3StrR86vi3tMMtGWJQEew.evtXM0x5sMj1.0nv6tRDC4/l0ZLW2'
    UNION ALL SELECT 'Obulavaripalle', '$2y$10$NI0Nc06zk2sBbxbs2s0Ztu8ReKeF/4Wp.SqF4/IORIB.jadpdFqz6'
    UNION ALL SELECT 'Ozili', '$2y$10$/FymTd2DuJ8it/1x/4rPB.F/kiUksMKTJ0y3mMB8vzcy1t2mOoKZ2'
    UNION ALL SELECT 'Pellakur', '$2y$10$tp68.cDKwNeQZXssN5UbqOvTicMYWCgd0MkY65DsP109dHLNcvn5O'
    UNION ALL SELECT 'Penagalur', '$2y$10$s4LBXxYYyqUr9HfTVd0GxuOpZQ2Y.lU8eF9Z8YhK.rDClTQLVqgWK'
    UNION ALL SELECT 'Pichatur', '$2y$10$Ck8bH255z9JAushAu.6ufOQ9NYFYOmOHZ.2eCXyUIm.IBWhamDgyC'
    UNION ALL SELECT 'Pullampeta', '$2y$10$hV8dfgtXRnXnWroijFjCpuhbUP4pmF57aw0ZHwQ/Zxik4QkBbGOHm'
    UNION ALL SELECT 'Puttur', '$2y$10$8D5GM2k5h8c6XbxkUVKKAelICzFy2JUtLgpXOYBYS7rA7rL3uQJMS'
    UNION ALL SELECT 'Ramachandrapuram', '$2y$10$sOHdwDCzFntrZdvJf1puT.v0blbsVttnzglIOq2yt2pq6tFXSvfsu'
    UNION ALL SELECT 'Renigunta', '$2y$10$2wDpQXX10YNrORAPry.VGOLK/Ma9NBNIwnrqxQPUv/0iIGyQmue7C'
    UNION ALL SELECT 'Satyavedu', '$2y$10$SxFFlLNAbeQ81oAMUlwKgeMp6rrvYW5h3cCvNGQ6CZQ7Hi6KJN9Yq'
    UNION ALL SELECT 'Srikalahasti', '$2y$10$OrjHbVVEtrHZuOKhffdDf.Kbl8JwwP1vmNvlBgFASiZwpyXMJ5gi.'
    UNION ALL SELECT 'Sullurpeta', '$2y$10$2n90BMhLI8Jgf3mRn.hqQeNTzC9diob331ihGf29KUdFaIu5ZhwoK'
    UNION ALL SELECT 'Tada', '$2y$10$kBto//sOopCOz4qr4x13xuGvzY1L6b2pyzUVzK4lLetyCs1BlQN5S'
    UNION ALL SELECT 'Thottambedu', '$2y$10$ZtRohwH9lRMWbJYUKSFCVuHbSmJV5Cihnm7D9Xg7Kqax2lINnfH2y'
    UNION ALL SELECT 'Vadamalapeta', '$2y$10$N62UPMl4OuI6ILXwSD2LrujD33f.v41qiTYuPLe28BKCsc.TKftpy'
    UNION ALL SELECT 'Vakadu', '$2y$10$LXLIcP.TX9b5vk6b09xUuu7ut4zkf.UzlV1IWenbpdW7GTBteMRde'
    UNION ALL SELECT 'Varadaiahpalem', '$2y$10$YqVXGWU8.QaVlqfmjQ6AB.FZRljjy2ItWQnRRNCwXJSqo2G7G.lxC'
    UNION ALL SELECT 'Venkatagiri', '$2y$10$K3AQz6V0x/dv5HgP31f0duc9rNS4e9.VXjm0KWKJ.8w/4hTtfTlAC'
    UNION ALL SELECT 'Yerpedu', '$2y$10$WFNEpyuOsyFWICee6t1xx.I1cXW6LLDKpY7zOLghrlOZ3JtYcCmkK'
    UNION ALL SELECT 'Yerravaripalem', '$2y$10$3CA2/LkAA9Ufje96DA/yUuDPkFPDiRSXSr1rMlDkNqubpaJS96B02'
) AS seed
JOIN mandals m ON m.mandal_name = seed.mandal_name
JOIN districts d ON d.id = m.district_id AND d.district_name = 'Tirupati'
WHERE NOT EXISTS (
    SELECT 1
    FROM police_stations ps
    WHERE ps.mandal_id = m.id OR ps.username = m.mandal_name
);
