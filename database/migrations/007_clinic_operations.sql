-- Migrimi 007: pagesat historike, dhomat, radha, chatbot-i dhe laboratori.
-- Ekzekutohet pas migrimeve 001–006; ruan faturat dhe të dhënat ekzistuese.

SET @patient_id_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pacienti' AND COLUMN_NAME = 'id_pacienti' LIMIT 1);
SET @doctor_id_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mjeku' AND COLUMN_NAME = 'id_mjeku' LIMIT 1);
SET @appointment_id_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'termini' AND COLUMN_NAME = 'id_termini' LIMIT 1);
SET @invoice_id_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fatura' AND COLUMN_NAME = 'id_fatura' LIMIT 1);
SET @user_id_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'perdorues' AND COLUMN_NAME = 'id_perdorues' LIMIT 1);

SET @sql_pagesa = CONCAT(
  'CREATE TABLE IF NOT EXISTS pagesa (',
  'id_pagesa INT UNSIGNED NOT NULL AUTO_INCREMENT,',
  'id_fatura ', @invoice_id_type, ' NOT NULL,',
  'id_perdorues ', @user_id_type, ' NULL,',
  'shuma DECIMAL(10,2) NOT NULL,',
  "metoda_pageses ENUM('cash','karte','transferte','sigurim') NOT NULL DEFAULT 'cash',",
  'data_pageses DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,',
  'pershkrimi VARCHAR(190) NULL,',
  'PRIMARY KEY (id_pagesa),',
  'KEY idx_pagesa_fatura_data (id_fatura, data_pageses),',
  'CONSTRAINT fk_pagesa_fatura FOREIGN KEY (id_fatura) REFERENCES fatura (id_fatura) ON UPDATE CASCADE ON DELETE CASCADE,',
  'CONSTRAINT fk_pagesa_user FOREIGN KEY (id_perdorues) REFERENCES perdorues (id_perdorues) ON UPDATE CASCADE ON DELETE SET NULL',
  ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);
PREPARE stmt_pagesa FROM @sql_pagesa; EXECUTE stmt_pagesa; DEALLOCATE PREPARE stmt_pagesa;

-- Importo një rresht historik për çdo faturë që kishte pagesë para këtij migrimi.
INSERT INTO pagesa (id_fatura, id_perdorues, shuma, metoda_pageses, data_pageses, pershkrimi)
SELECT f.id_fatura, f.id_perdorues, f.shuma_paguar, COALESCE(f.metoda_pageses, 'cash'), f.perditesuar_me, 'Import nga pagesa ekzistuese'
FROM fatura f
WHERE f.shuma_paguar > 0 AND f.statusi <> 'anuluar'
  AND NOT EXISTS (
    SELECT 1 FROM pagesa p
    WHERE p.id_fatura = f.id_fatura AND p.pershkrimi = 'Import nga pagesa ekzistuese'
  );

SET @sql_dhoma = CONCAT(
  'CREATE TABLE IF NOT EXISTS dhoma_klinike (',
  'id_dhome INT UNSIGNED NOT NULL AUTO_INCREMENT,',
  'nr_dhome VARCHAR(10) NOT NULL,',
  'id_reparti INT UNSIGNED NULL,',
  'id_mjeku ', @doctor_id_type, ' NULL,',
  'id_pacienti ', @patient_id_type, ' NULL,',
  'id_termini ', @appointment_id_type, ' NULL,',
  'lloji VARCHAR(60) NOT NULL DEFAULT ''Kabinet'',',
  "statusi ENUM('e_lire','e_zene','ne_pastrimi') NOT NULL DEFAULT 'e_lire',",
  'krijuar_me TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,',
  'perditesuar_me TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,',
  'PRIMARY KEY (id_dhome),',
  'UNIQUE KEY uq_dhoma_nr (nr_dhome),',
  'UNIQUE KEY uq_dhoma_pacient (id_pacienti),',
  'UNIQUE KEY uq_dhoma_termin (id_termini),',
  'KEY idx_dhoma_status_repart (statusi, id_reparti),',
  'CONSTRAINT fk_dhoma_repart FOREIGN KEY (id_reparti) REFERENCES reparti (id_reparti) ON UPDATE CASCADE ON DELETE SET NULL,',
  'CONSTRAINT fk_dhoma_doctor FOREIGN KEY (id_mjeku) REFERENCES mjeku (id_mjeku) ON UPDATE CASCADE ON DELETE SET NULL,',
  'CONSTRAINT fk_dhoma_patient FOREIGN KEY (id_pacienti) REFERENCES pacienti (id_pacienti) ON UPDATE CASCADE ON DELETE RESTRICT,',
  'CONSTRAINT fk_dhoma_appointment FOREIGN KEY (id_termini) REFERENCES termini (id_termini) ON UPDATE CASCADE ON DELETE SET NULL',
  ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);
PREPARE stmt_dhoma FROM @sql_dhoma; EXECUTE stmt_dhoma; DEALLOCATE PREPARE stmt_dhoma;

INSERT IGNORE INTO dhoma_klinike (nr_dhome, lloji, statusi)
SELECT dhomat.nr_dhome, 'Kabinet', 'e_lire'
FROM (
  SELECT '101' AS nr_dhome UNION ALL SELECT '102' UNION ALL SELECT '103' UNION ALL SELECT '104' UNION ALL SELECT '105'
  UNION ALL SELECT '106' UNION ALL SELECT '107' UNION ALL SELECT '108' UNION ALL SELECT '109' UNION ALL SELECT '110'
  UNION ALL SELECT '201' UNION ALL SELECT '202' UNION ALL SELECT '203' UNION ALL SELECT '204' UNION ALL SELECT '205'
  UNION ALL SELECT '206' UNION ALL SELECT '207' UNION ALL SELECT '208' UNION ALL SELECT '209' UNION ALL SELECT '210'
) AS dhomat;

-- Lidh dhomat ekzistuese me mjekët kur numri përdoret vetëm nga një mjek.
UPDATE dhoma_klinike d
INNER JOIN (
  SELECT nr_dhome, MIN(id_mjeku) AS id_mjeku
  FROM mjeku WHERE nr_dhome IS NOT NULL AND nr_dhome <> ''
  GROUP BY nr_dhome HAVING COUNT(*) = 1
) m ON BINARY m.nr_dhome = BINARY d.nr_dhome
LEFT JOIN reparti r ON r.id_mjeku = m.id_mjeku
SET d.id_mjeku = m.id_mjeku, d.id_reparti = r.id_reparti;

SET @sql_queue = CONCAT(
  'CREATE TABLE IF NOT EXISTS pritja_pacientit (',
  'id_radha INT UNSIGNED NOT NULL AUTO_INCREMENT,',
  'id_termini ', @appointment_id_type, ' NOT NULL,',
  "statusi ENUM('ne_pritje','ne_kontroll','perfunduar','anuluar') NOT NULL DEFAULT 'ne_pritje',",
  'ardhur_me DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,',
  'filluar_kontrolli DATETIME NULL,',
  'perfunduar_me DATETIME NULL,',
  'perditesuar_me TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,',
  'PRIMARY KEY (id_radha),',
  'UNIQUE KEY uq_radha_termini (id_termini),',
  'KEY idx_radha_status_ardhur (statusi, ardhur_me),',
  'CONSTRAINT fk_radha_termini FOREIGN KEY (id_termini) REFERENCES termini (id_termini) ON UPDATE CASCADE ON DELETE CASCADE',
  ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);
PREPARE stmt_queue FROM @sql_queue; EXECUTE stmt_queue; DEALLOCATE PREPARE stmt_queue;

SET @sql_chat = CONCAT(
  'CREATE TABLE IF NOT EXISTS biseda (',
  'id_biseda INT UNSIGNED NOT NULL AUTO_INCREMENT,',
  'id_pacienti ', @patient_id_type, ' NOT NULL,',
  "statusi ENUM('hapur','mbyllur') NOT NULL DEFAULT 'hapur',",
  'kerkon_recepcionista TINYINT(1) NOT NULL DEFAULT 0,',
  'krijuar_me TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,',
  'perditesuar_me TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,',
  'mbyllur_me DATETIME NULL,',
  'PRIMARY KEY (id_biseda),',
  'KEY idx_biseda_status (statusi, kerkon_recepcionista, perditesuar_me),',
  'KEY idx_biseda_pacient (id_pacienti, perditesuar_me),',
  'CONSTRAINT fk_biseda_patient FOREIGN KEY (id_pacienti) REFERENCES pacienti (id_pacienti) ON UPDATE CASCADE ON DELETE CASCADE',
  ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);
PREPARE stmt_chat FROM @sql_chat; EXECUTE stmt_chat; DEALLOCATE PREPARE stmt_chat;

SET @sql_chat_message = CONCAT(
  'CREATE TABLE IF NOT EXISTS biseda_mesazhe (',
  'id_mesazhi BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,',
  'id_biseda INT UNSIGNED NOT NULL,',
  'id_perdorues ', @user_id_type, ' NULL,',
  "roli_derguesit ENUM('pacient','recepsionist','bot') NOT NULL,",
  'mesazhi TEXT NOT NULL,',
  'krijuar_me TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,',
  'PRIMARY KEY (id_mesazhi),',
  'KEY idx_mesazhe_biseda (id_biseda, krijuar_me),',
  'CONSTRAINT fk_mesazhe_biseda FOREIGN KEY (id_biseda) REFERENCES biseda (id_biseda) ON UPDATE CASCADE ON DELETE CASCADE,',
  'CONSTRAINT fk_mesazhe_user FOREIGN KEY (id_perdorues) REFERENCES perdorues (id_perdorues) ON UPDATE CASCADE ON DELETE SET NULL',
  ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);
PREPARE stmt_chat_message FROM @sql_chat_message; EXECUTE stmt_chat_message; DEALLOCATE PREPARE stmt_chat_message;

SET @sql_lab = CONCAT(
  'CREATE TABLE IF NOT EXISTS analizat_laboratorike (',
  'id_analiza INT UNSIGNED NOT NULL AUTO_INCREMENT,',
  'id_pacienti ', @patient_id_type, ' NOT NULL,',
  'id_mjeku ', @doctor_id_type, ' NOT NULL,',
  'id_termini ', @appointment_id_type, ' NULL,',
  'id_kerkuar_nga ', @user_id_type, ' NULL,',
  'emri_analizes VARCHAR(150) NOT NULL,',
  'data_kerkese DATE NOT NULL,',
  "statusi ENUM('ne_pritje','ne_proces','perfunduar') NOT NULL DEFAULT 'ne_pritje',",
  'rezultati TEXT NULL,',
  'krijuar_me TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,',
  'perditesuar_me TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,',
  'PRIMARY KEY (id_analiza),',
  'KEY idx_lab_pacient_data (id_pacienti, data_kerkese),',
  'KEY idx_lab_mjek_status (id_mjeku, statusi),',
  'CONSTRAINT fk_lab_patient FOREIGN KEY (id_pacienti) REFERENCES pacienti (id_pacienti) ON UPDATE CASCADE ON DELETE CASCADE,',
  'CONSTRAINT fk_lab_doctor FOREIGN KEY (id_mjeku) REFERENCES mjeku (id_mjeku) ON UPDATE CASCADE ON DELETE RESTRICT,',
  'CONSTRAINT fk_lab_appointment FOREIGN KEY (id_termini) REFERENCES termini (id_termini) ON UPDATE CASCADE ON DELETE SET NULL,',
  'CONSTRAINT fk_lab_user FOREIGN KEY (id_kerkuar_nga) REFERENCES perdorues (id_perdorues) ON UPDATE CASCADE ON DELETE SET NULL',
  ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);
PREPARE stmt_lab FROM @sql_lab; EXECUTE stmt_lab; DEALLOCATE PREPARE stmt_lab;
