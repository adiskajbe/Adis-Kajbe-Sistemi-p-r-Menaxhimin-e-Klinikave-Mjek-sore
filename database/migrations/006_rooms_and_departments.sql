-- Migrimi 006: Standardizon numrat e dhomave dhe shton repartet me mjek të caktuar.
-- Ekzekutohet pas migrimit 005.

UPDATE mjeku
SET nr_dhome = TRIM(SUBSTRING_INDEX(nr_dhome, ' ', -1))
WHERE nr_dhome LIKE 'Kabineti %' OR nr_dhome LIKE 'Dhoma %';

SET @doctor_id_type = (
  SELECT COLUMN_TYPE FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mjeku' AND COLUMN_NAME = 'id_mjeku' LIMIT 1
);
SET @sql_reparti = CONCAT(
  'CREATE TABLE IF NOT EXISTS reparti (',
  'id_reparti INT UNSIGNED NOT NULL AUTO_INCREMENT,',
  'emri VARCHAR(120) NOT NULL,',
  'id_mjeku ', @doctor_id_type, ' NOT NULL,',
  'krijuar_me TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,',
  'PRIMARY KEY (id_reparti),',
  'UNIQUE KEY uq_reparti_emri (emri),',
  'UNIQUE KEY uq_reparti_mjeku (id_mjeku),',
  'CONSTRAINT fk_reparti_mjeku FOREIGN KEY (id_mjeku) REFERENCES mjeku (id_mjeku) ON UPDATE CASCADE ON DELETE RESTRICT',
  ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);
PREPARE stmt_reparti FROM @sql_reparti; EXECUTE stmt_reparti; DEALLOCATE PREPARE stmt_reparti;
