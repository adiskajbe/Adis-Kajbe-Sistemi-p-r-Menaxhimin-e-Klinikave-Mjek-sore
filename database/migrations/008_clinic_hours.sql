-- Migrimi 008: konfigurimi i orarit të përgjithshëm të klinikës.
-- Ekzekutohet pas migrimit 007; vlera fillon bosh që të mos shpiket orar.

CREATE TABLE IF NOT EXISTS konfigurime_klinike (
    celesi VARCHAR(60) NOT NULL,
    vlera TEXT NOT NULL,
    perditesuar_me TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (celesi)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO konfigurime_klinike (celesi, vlera) VALUES ('orari_klinikes', '');
