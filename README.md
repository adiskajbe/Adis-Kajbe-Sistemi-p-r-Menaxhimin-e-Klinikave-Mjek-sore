# Klinika — Sistem i Menaxhimit të Klinikave Mjekësore

Aplikacion ueb i ndërtuar tërësisht me **PHP, MySQL, HTML, CSS dhe JavaScript** (pa framework-e të jashtme), i zgjeruar me module të plota klinike dhe administrative:

## Modulet kryesore
1. **Paneli i Analitikave (`index.php`)**: Filtra ditorë, javorë, mujorë dhe vjetorë; termine, vizita, faturim, arkëtime dhe borxhe; të ardhurat sipas mjekut/repartit; dhomat dhe faturat në pritje.
2. **Kartela Mjekësore EHR (`kartela/`)**: Regjistrimi i diagnozave (me kod ICD-10), shenjave vitale (presioni i gjakut, pulsi, temperatura, pesha), anamnezës, recetave dhe printimi i raportit klinik.
3. **Terminet & Kalendari Javor (`terminet/`)**: Pamje tabelare dhe kalendar 7-ditor, kontroll konflikti të orarit, check-in nga recepsioni (`Planifikuar` → `Konfirmuar` → `Në pritje` → `Përfunduar`).
4. **Faturimi & Financat (`faturimi/`)**: Katalogu i shërbimeve (`sherbimet_klinike`), krijimi i faturave me zëra dinamikë, pagesa të plota ose të pjesshme (`cash`, `kartë`, `transfertë`, `sigurim`) dhe faturë e printueshme.
5. **Dosja e Pacientit & Ekipi Mjekësor (`pacientet/`, `mjeket/`)**: Të dhëna demografike, grupi i gjakut, alergjitë, kontakti emergjent, orari i mjekut dhe tarifa bazike.
6. **Repartet dhe dhomat (`repartet/`, `dhomat/`)**: Një mjek përgjegjës për repart, dhoma me numra fiksë, lloje, caktim pacienti dhe status të zënies.
7. **Radha dhe laboratori (`terminet/pritja.php`, `laboratori/`)**: Regjistrimi i ardhjes, statusi i pritjes dhe analiza me rezultate të kufizuara sipas rolit.
8. **Mini-chatbot dhe recepsioni (`api/chatbot.php`, `bisedat/`)**: Përgjigje për termine/fatura/orarin, historik i ruajtur dhe dërgim bisedash të paqarta te recepsioni.
9. **Rolet dhe Siguria (`includes/bootstrap.php`, `admin/`)**:
   - `admin`: qasje e plotë në të gjitha modulet, analitika, përdoruesit dhe regjistrin e kyçjeve.
   - `mjek`: orari personal, kartelat EHR dhe dosjet klinike të pacientëve të vet, rezultatet laboratorike të autorizuara dhe raportet e faturave të lidhura me terminet e tij.
   - `recepsionist`: pacientët, terminet, radha, dhomat, faturimi dhe bisedat (pa qasje në shënimet EHR ose rezultatet laboratorike).
   - `pacient`: portali personal (rezervim/anulim terminesh, histori EHR vetëm-lexim, rezultatet laboratorike të veta, historiku i pagesave dhe mini-chatbot).

## Struktura e dosjeve
- `config/` — Konfigurimi i aplikacionit dhe lidhja PDO me MySQL
- `includes/` — Sesionet, siguria CSRF, kontrolli RBAC, ndihmësit dhe paraqitja
- `database/` — Skema e plotë (`klinika_db.sql`), të dhënat demo (`seed_demo.sql`) dhe migrimet `001`–`008`
- `admin/` — Menaxhimi i llogarive, roleve, regjistrit të hyrjeve dhe orarit zyrtar të klinikës
- `panels/` — Panelet e dedikuara për Mjekun, Recepsionistin dhe Pacientin
- `pacientet/`, `mjeket/`, `terminet/`, `kartela/`, `faturimi/`, `dhomat/`, `repartet/`, `laboratori/`, `bisedat/`, `njoftimet/`, `api/` — Modulet funksionale
- `assets/css/`, `assets/js/`, `assets/img/` — Stilet, skriptet dhe imazhet të ndara rreptësisht (zero CSS/JS inline)

## Udhëzime instalimi (XAMPP / Apache + MySQL)
1. Vendoseni dosjen e projektit `klinika2` brenda `htdocs/` të XAMPP (ose përdorni rrënjën e serverit Apache).
2. Hapni **phpMyAdmin** (`http://localhost/phpmyadmin`).
3. Për instalim të ri: importoni `database/klinika_db.sql` dhe më pas `database/seed_demo.sql`.
4. Për databazë ekzistuese: sigurohuni që migrimet `001`–`006` janë aplikuar, pastaj ekzekutoni `database/migrations/007_clinic_operations.sql` dhe `database/migrations/008_clinic_hours.sql`.
5. Përditësoni kredencialet e MySQL te `config/database.php` nëse keni fjalëkalim për `root`.
6. Hapni aplikacionin në shfletues: `http://localhost/klinika2/setup.php` për të krijuar llogarinë e parë Admin.
7. Pas kyçjes, hapni **Konfigurimi i klinikës** dhe vendosni orarin zyrtar që t’ua kthejë chatbot-i pacientëve.

## Dërgimi i kodeve të rivendosjes me email

Faqja **Keni harruar fjalëkalimin?** dërgon një kod verifikimi 6-shifror përmes SMTP-së së konfiguruar. Kopjoni `.env.example` si `.env` dhe plotësoni hostin, portin, emrin e përdoruesit dhe fjalëkalimin SMTP. `.env` nuk publikohet nga Apache dhe nuk duhet të ngarkohet në Git.

Për Gmail përdorni `smtp.gmail.com`, portin `587`, sigurinë `tls` dhe një fjalëkalim aplikacioni. Kodi skadon pas 10 minutash, përdoret vetëm një herë dhe kufizohet pas disa provave të pasakta. Pas verifikimit, përdoruesi kalon te forma e vendosjes së fjalëkalimit të ri.
