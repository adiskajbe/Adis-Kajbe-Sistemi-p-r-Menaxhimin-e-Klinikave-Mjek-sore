-- Te dhena sintetike per katalogun publik te projektit demonstrues.
-- Email-et example.com dhe numrat e telefonit jane shembull, jo kontakte reale.
-- Cmimet jane orientuese dhe duhen zevendesuar me cmimet e klinikes para perdorimit real.

START TRANSACTION;

INSERT INTO mjeku (emri, mbiemri, specializimi, telefoni, email, nr_dhome, orari_punes, tarifa_bazike)
SELECT 'Mira', 'Demonstrim', 'Mjekësi familjare', '000000001', 'mira.demonstrim@example.com', NULL, 'Hën–Pre · 08:00 - 16:00', 25.00
WHERE NOT EXISTS (SELECT 1 FROM mjeku WHERE email = 'mira.demonstrim@example.com');

INSERT INTO mjeku (emri, mbiemri, specializimi, telefoni, email, nr_dhome, orari_punes, tarifa_bazike)
SELECT 'Lira', 'Demonstrim', 'Pediatri', '000000002', 'lira.pediatri@example.com', NULL, 'Hën–Pre · 08:00 - 15:00', 30.00
WHERE NOT EXISTS (SELECT 1 FROM mjeku WHERE email = 'lira.pediatri@example.com');

INSERT INTO mjeku (emri, mbiemri, specializimi, telefoni, email, nr_dhome, orari_punes, tarifa_bazike)
SELECT 'Arben', 'Demonstrim', 'Dermatologji', '000000003', 'arben.dermatologji@example.com', NULL, 'Hën–Pre · 09:00 - 16:00', 35.00
WHERE NOT EXISTS (SELECT 1 FROM mjeku WHERE email = 'arben.dermatologji@example.com');

INSERT INTO mjeku (emri, mbiemri, specializimi, telefoni, email, nr_dhome, orari_punes, tarifa_bazike)
SELECT 'Besa', 'Demonstrim', 'Gjinekologji', '000000004', 'besa.gjinekologji@example.com', NULL, 'Hën–Pre · 08:30 - 15:30', 35.00
WHERE NOT EXISTS (SELECT 1 FROM mjeku WHERE email = 'besa.gjinekologji@example.com');

INSERT INTO mjeku (emri, mbiemri, specializimi, telefoni, email, nr_dhome, orari_punes, tarifa_bazike)
SELECT 'Ilir', 'Demonstrim', 'Laborator', '000000005', 'ilir.laborator@example.com', NULL, 'Hën–Pre · 07:00 - 13:00', 20.00
WHERE NOT EXISTS (SELECT 1 FROM mjeku WHERE email = 'ilir.laborator@example.com');

INSERT INTO reparti (emri, id_mjeku)
SELECT 'Mjekësi familjare', m.id_mjeku FROM mjeku m
WHERE m.email = 'mira.demonstrim@example.com'
  AND NOT EXISTS (SELECT 1 FROM reparti r WHERE r.emri = 'Mjekësi familjare')
  AND NOT EXISTS (SELECT 1 FROM reparti r WHERE r.id_mjeku = m.id_mjeku);

INSERT INTO reparti (emri, id_mjeku)
SELECT 'Pediatri', m.id_mjeku FROM mjeku m
WHERE m.email = 'lira.pediatri@example.com'
  AND NOT EXISTS (SELECT 1 FROM reparti r WHERE r.emri = 'Pediatri')
  AND NOT EXISTS (SELECT 1 FROM reparti r WHERE r.id_mjeku = m.id_mjeku);

INSERT INTO reparti (emri, id_mjeku)
SELECT 'Dermatologji', m.id_mjeku FROM mjeku m
WHERE m.email = 'arben.dermatologji@example.com'
  AND NOT EXISTS (SELECT 1 FROM reparti r WHERE r.emri = 'Dermatologji')
  AND NOT EXISTS (SELECT 1 FROM reparti r WHERE r.id_mjeku = m.id_mjeku);

INSERT INTO reparti (emri, id_mjeku)
SELECT 'Gjinekologji', m.id_mjeku FROM mjeku m
WHERE m.email = 'besa.gjinekologji@example.com'
  AND NOT EXISTS (SELECT 1 FROM reparti r WHERE r.emri = 'Gjinekologji')
  AND NOT EXISTS (SELECT 1 FROM reparti r WHERE r.id_mjeku = m.id_mjeku);

INSERT INTO reparti (emri, id_mjeku)
SELECT 'Laborator', m.id_mjeku FROM mjeku m
WHERE m.email = 'ilir.laborator@example.com'
  AND NOT EXISTS (SELECT 1 FROM reparti r WHERE r.emri = 'Laborator')
  AND NOT EXISTS (SELECT 1 FROM reparti r WHERE r.id_mjeku = m.id_mjeku);

UPDATE sherbimet_klinike
SET kategoria = 'Kardiologji'
WHERE emri = 'kardiologji' AND kategoria = 'Laborator';

INSERT INTO sherbimet_klinike (emri, kategoria, cmimi, kohezgjatja_min, aktiv)
SELECT 'Konsultë e mjekësisë familjare', 'Mjekësi familjare', 25.00, 30, 1
WHERE NOT EXISTS (SELECT 1 FROM sherbimet_klinike WHERE emri = 'Konsultë e mjekësisë familjare');

INSERT INTO sherbimet_klinike (emri, kategoria, cmimi, kohezgjatja_min, aktiv)
SELECT 'Kontroll ORL', 'ORL', 30.00, 30, 1
WHERE NOT EXISTS (SELECT 1 FROM sherbimet_klinike WHERE emri = 'Kontroll ORL');

INSERT INTO sherbimet_klinike (emri, kategoria, cmimi, kohezgjatja_min, aktiv)
SELECT 'Kontroll pediatrik', 'Pediatri', 30.00, 30, 1
WHERE NOT EXISTS (SELECT 1 FROM sherbimet_klinike WHERE emri = 'Kontroll pediatrik');

INSERT INTO sherbimet_klinike (emri, kategoria, cmimi, kohezgjatja_min, aktiv)
SELECT 'Kontroll dermatologjik', 'Dermatologji', 35.00, 30, 1
WHERE NOT EXISTS (SELECT 1 FROM sherbimet_klinike WHERE emri = 'Kontroll dermatologjik');

INSERT INTO sherbimet_klinike (emri, kategoria, cmimi, kohezgjatja_min, aktiv)
SELECT 'Kontroll gjinekologjik', 'Gjinekologji', 35.00, 30, 1
WHERE NOT EXISTS (SELECT 1 FROM sherbimet_klinike WHERE emri = 'Kontroll gjinekologjik');

INSERT INTO sherbimet_klinike (emri, kategoria, cmimi, kohezgjatja_min, aktiv)
SELECT 'Analizë bazike laboratorike', 'Laborator', 20.00, 15, 1
WHERE NOT EXISTS (SELECT 1 FROM sherbimet_klinike WHERE emri = 'Analizë bazike laboratorike');

INSERT INTO sherbimet_klinike (emri, kategoria, cmimi, kohezgjatja_min, aktiv)
SELECT 'Eko abdominale', 'Diagnostikë', 35.00, 30, 1
WHERE NOT EXISTS (SELECT 1 FROM sherbimet_klinike WHERE emri = 'Eko abdominale');

COMMIT;
