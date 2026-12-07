<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_roles('pacient');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$user = current_auth_user();
$patientId = (int) ($user['patient_id'] ?? 0);
if (!$pdo instanceof PDO || $patientId < 1) {
    http_response_code(403);
    echo json_encode(['error' => 'Llogaria nuk është lidhur me profilin e pacientit.'], JSON_UNESCAPED_UNICODE);
    exit;
}

function clinic_chat_normalize(string $value): string
{
    $value = mb_strtolower($value, 'UTF-8');
    $value = strtr($value, ['ë' => 'e', 'ç' => 'c']);
    $value = preg_replace('/[^\p{L}\p{N}\s€.,!?-]/u', ' ', $value) ?? $value;
    return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
}

function clinic_chat_has(string $text, string $pattern): bool
{
    return preg_match($pattern, $text) === 1;
}

function clinic_chat_handoff(string $message): array
{
    return ['text' => $message . ' Ia kalova recepsionit; përgjigjen do ta merrni në këtë bisedë.', 'handoff' => true];
}

function clinic_chat_answer(PDO $pdo, int $patientId, string $question): array
{
    $text = clinic_chat_normalize($question);
    $medicalQuestion = clinic_chat_has($text, '/\b(diagnoz\w*|simptom\w*|dhimb\w*|ila[c]?\w*|medikament\w*|semund\w*|kurim\w*|doz\w*|temperatur\w*|gjakderdh\w*|efekt\w*|reaksion\w*|nuk marr fryme|rezultat\w*.*(kupt|interpreto|normal|mire|keq)|analiz\w*.*(kupt|interpreto|normal|mire|keq))\b/u');
    if (!$medicalQuestion
        && clinic_chat_has($text, '/\b(analiz\w*|rezultat\w*)\b/u')
        && clinic_chat_has($text, '/\b(normal\w*|mire\w*|keq\w*|interpreto\w*|kupt\w*|vler\w*|treg\w*|duhet|rekomando\w*|nevoje)\b/u')) {
        $medicalQuestion = true;
    }
    if ($medicalQuestion) {
        if (clinic_chat_has($text, '/\b(urgjenc\w*|urgjent\w*|gjakderdh\w*|nuk marr fryme|veshtiresi ne frymemarrje)\b/u')) {
            return clinic_chat_handoff('Kjo mund të kërkojë ndihmë urgjente. Kontaktoni menjëherë shërbimet lokale të emergjencës ose shkoni në urgjencë. Asistenti nuk jep diagnoza apo këshilla mjekësore.');
        }
        return clinic_chat_handoff('Asistenti nuk jep diagnoza, interpretime analizash ose këshilla për barna. Për këtë pyetje duhet t’ju përgjigjet mjeku.');
    }

    if (clinic_chat_has($text, '/^(pershendet\w*|miredita|miremengjes|mirembrema|tung\w*|faleminderit|qka mund te besh|cfare mund te besh|per cfare mund te pyes)$/u')) {
        return ['text' => 'Përshëndetje! Mund të ndihmoj me mjekët, shërbimet dhe çmimet e publikuara, oraret, terminet, faturat dhe statusin e analizave. Pyetjet mjekësore ose informacioni që nuk gjendet në portal ia kaloj recepsionit.', 'handoff' => false];
    }

    if (clinic_chat_has($text, '/\b(qka|cfare)\b.*\b(klin\w*|qendra)\b|\b(me trego|me thuaj|me fol)\b.*\b(klin\w*|qendra)\b/u')) {
        $doctors = $pdo->query('SELECT emri, mbiemri, specializimi FROM mjeku ORDER BY emri, mbiemri LIMIT 6')->fetchAll();
        $services = $pdo->query('SELECT emri, cmimi FROM sherbimet_klinike WHERE aktiv = 1 ORDER BY kategoria, emri LIMIT 6')->fetchAll();
        $clinicHoursStmt = $pdo->query("SELECT vlera FROM konfigurime_klinike WHERE celesi = 'orari_klinikes' LIMIT 1");
        $clinicHours = trim((string) ($clinicHoursStmt->fetchColumn() ?: ''));
        $lines = ['Portali ka informacione për mjekët, shërbimet, terminet, faturat dhe analizat laboratorike.'];
        if ($clinicHours !== '') { $lines[] = 'Orari i klinikës: ' . $clinicHours; }
        if ($doctors) {
            $lines[] = 'Mjekë: ' . implode('; ', array_map(static fn(array $doctor): string => 'Dr. ' . $doctor['emri'] . ' ' . $doctor['mbiemri'] . ' (' . $doctor['specializimi'] . ')', $doctors)) . (count($doctors) === 6 ? '; dhe të tjerë' : '');
        }
        if ($services) {
            $lines[] = 'Disa shërbime: ' . implode('; ', array_map(static fn(array $service): string => $service['emri'] . ' (' . format_money($service['cmimi']) . ')', $services)) . (count($services) === 6 ? '; dhe të tjera' : '');
        }
        $lines[] = 'Mund të pyesni për një mjek, shërbim, çmim, orar, termin, faturë ose analizë të caktuar.';
        return ['text' => implode("\n", $lines), 'handoff' => false];
    }

    if (clinic_chat_has($text, '/\b(anulo|anuloj|anuloni|shtyj|shtyje|ndrysho|ndryshoj|nderr|leviz).*(termin|vizit)|\b(termin|vizit).*(anulo|shtyj|ndrysho|nderr|leviz)|nuk mund te vij\b/u')) {
        return clinic_chat_handoff('Për anulim ose ndryshim të terminit, recepsioni duhet të kontrollojë oraret dhe ta përditësojë rezervimin.');
    }

    $doctorQuestion = clinic_chat_has($text, '/\b(mjek\w*|doktor\w*|specialist\w*|specializ\w*|repart\w*|dhom\w*|staf\w*|personel\w*|ekip\w*|kardiolog\w*|pediatr\w*|gjinekolog\w*|dermatolog\w*|stomatolog\w*)\b/u');
    if ($doctorQuestion) {
        $doctors = $pdo->query(
            'SELECT m.emri, m.mbiemri, m.specializimi, m.nr_dhome, m.orari_punes, m.telefoni, m.email, m.tarifa_bazike, r.emri AS reparti_emri
             FROM mjeku m LEFT JOIN reparti r ON r.id_mjeku = m.id_mjeku ORDER BY m.emri, m.mbiemri LIMIT 30'
        )->fetchAll();
        $needle = $text;
        $matchingDoctors = [];
        foreach ($doctors as $doctor) {
            $name = clinic_chat_normalize($doctor['emri'] . ' ' . $doctor['mbiemri']);
            $surname = clinic_chat_normalize($doctor['mbiemri']);
            $specialty = clinic_chat_normalize($doctor['specializimi']);
            $matches = strpos($needle, $name) !== false
                || (mb_strlen($surname, 'UTF-8') >= 4 && preg_match('/\b' . preg_quote($surname, '/') . '\b/u', $needle) === 1);
            foreach (preg_split('/\s+/u', $needle) ?: [] as $word) {
                if (mb_strlen($word, 'UTF-8') >= 5 && strpos($specialty, $word) !== false) { $matches = true; }
            }
            if ($matches) { $matchingDoctors[] = $doctor; }
        }
        $specificSpecialtyRequest = clinic_chat_has($text, '/\b(kardiolog\w*|pediatr\w*|gjinekolog\w*|dermatolog\w*|stomatolog\w*|neurolog\w*|oftalmolog\w*|ortoped\w*)\b/u');
        if ($specificSpecialtyRequest && !$matchingDoctors) {
            return clinic_chat_handoff('Nuk gjeta një mjek me këtë specializim në listën e publikuar.');
        }
        if ($matchingDoctors) { $doctors = $matchingDoctors; }
        if (!$doctors) { return clinic_chat_handoff('Nuk gjeta të dhëna për mjekët në portal.'); }

        $askedContact = clinic_chat_has($text, '/\b(kontakt\w*|telefon\w*|email\w*)\b/u');
        $askedRoom = clinic_chat_has($text, '/\b(dhom\w*|repart\w*)\b/u');
        $askedSchedule = clinic_chat_has($text, '/\b(orar\w*|kur punon|kur eshte ne pune|kur mund ta gjej)\b/u');
        $askedPrice = clinic_chat_has($text, '/\b(cmim\w*|kushton|kushtoj\w*|tarif\w*|sa paguaj)\b/u');
        $lines = [$matchingDoctors ? 'Të dhënat e mjekut që kërkuat:' : 'Mjekët dhe specializimet në klinikë:'];
        foreach (array_slice($doctors, 0, 10) as $doctor) {
            $line = 'Dr. ' . $doctor['emri'] . ' ' . $doctor['mbiemri'] . ' · ' . $doctor['specializimi'];
            if (!empty($doctor['reparti_emri'])) { $line .= ' · Reparti: ' . $doctor['reparti_emri']; }
            if ($askedRoom && !empty($doctor['nr_dhome'])) { $line .= ' · Dhoma ' . $doctor['nr_dhome']; }
            if ($askedSchedule) { $line .= ' · Orari: ' . ($doctor['orari_punes'] ?: 'nuk është publikuar'); }
            if ($askedContact && !empty($doctor['telefoni'])) { $line .= ' · Tel. ' . $doctor['telefoni']; }
            if ($askedContact && !empty($doctor['email'])) { $line .= ' · ' . $doctor['email']; }
            if ($askedPrice) { $line .= ' · Tarifa bazë: ' . format_money($doctor['tarifa_bazike']); }
            $lines[] = $line;
        }
        if (count($doctors) > 10) { $lines[] = 'Për listën e plotë, hapni “Mjekët e Klinikës”.'; }
        if ($askedPrice) { $lines[] = 'Tarifa është bazë; çmimi përfundimtar mund të varet nga shërbimi i zgjedhur.'; }
        if ($askedSchedule && clinic_chat_has($text, '/\b(kur punon|kur eshte ne pune|kur mund ta gjej)\b/u')) {
            $lines[] = 'Për termin dhe oraret e lira, zgjidhni “Rezervo termin”.';
        }
        return ['text' => implode("\n", $lines), 'handoff' => false];
    }

    if (clinic_chat_has($text, '/\b(rezerv\w*|caktoj|cakto|termin te ri|dua termin|dua vizite)\b/u')) {
        return ['text' => 'Për rezervim, zgjidhni “Rezervo termin” në portal, pastaj përzgjidhni mjekun dhe një orar të lirë. Nëse nuk shihni kohë të përshtatshme, ia kaloj recepsionit.', 'handoff' => false];
    }

    $labQuestion = clinic_chat_has($text, '/\b(laborator\w*|analiz\w*|rezultat\w*|gati analiz\w*)\b/u');
    $personalLabQuestion = $labQuestion && clinic_chat_has($text, '/\b(ime|mia|e mia|status|rezultat|gati|kur|kam bere|kam bere|bera|dal\w*)\b/u');
    if ($personalLabQuestion) {
        $stmt = $pdo->prepare(
            'SELECT a.emri_analizes, a.data_kerkese, a.statusi
             FROM analizat_laboratorike a WHERE a.id_pacienti = :patient_id
             ORDER BY a.data_kerkese DESC, a.id_analiza DESC LIMIT 8'
        );
        $stmt->execute(['patient_id' => $patientId]);
        $analyses = $stmt->fetchAll();
        if (!$analyses) { return ['text' => 'Nuk gjeta analiza të regjistruara në llogarinë tuaj. Për kontroll të mëtejshëm, hapni “Rezultatet laboratorike” ose kontaktoni recepsionin.', 'handoff' => false]; }
        $statusLabels = ['ne_pritje' => 'Në pritje', 'ne_proces' => 'Në proces', 'perfunduar' => 'Përfunduar'];
        $lines = ['Statusi i analizave tuaja:'];
        foreach ($analyses as $analysis) {
            $lines[] = format_date_sq($analysis['data_kerkese'], 'd.m.Y') . ' · ' . $analysis['emri_analizes'] . ' · ' . ($statusLabels[$analysis['statusi']] ?? $analysis['statusi']);
        }
        $lines[] = 'Për rezultatin, hapni “Rezultatet laboratorike”. Asistenti nuk interpreton rezultate mjekësore.';
        return ['text' => implode("\n", $lines), 'handoff' => false];
    }

    if (clinic_chat_has($text, '/\b(si paguaj|ku paguaj|menyre pagese|me karte|karte bankare|cash|parapag\w*|si paguhet)\b/u')) {
        return clinic_chat_handoff('Mënyrat e pagesës nuk janë publikuar në portal. Recepsioni mund t’ju konfirmojë si të paguani faturën.');
    }

    if (clinic_chat_has($text, '/\b(fatur\w*|pages\w*|paguar|borxh\w*|mbetje\w*|sa kam paguar|sa me ka mbetur)\b/u')) {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) AS numri, COALESCE(SUM(shuma_totale), 0) AS faturuar,
                    COALESCE(SUM(shuma_paguar), 0) AS paguar,
                    COALESCE(SUM(GREATEST(shuma_totale - shuma_paguar, 0)), 0) AS mbetur
             FROM fatura WHERE id_pacienti = :patient_id AND statusi <> 'anuluar'"
        );
        $stmt->execute(['patient_id' => $patientId]);
        $totals = $stmt->fetch();
        return ['text' => 'Përmbledhja e faturave tuaja: ' . (int) $totals['numri'] . ' fatura, ' . format_money($totals['faturuar']) . ' gjithsej, ' . format_money($totals['paguar']) . ' paguar dhe ' . format_money($totals['mbetur']) . ' mbetur. Për detaje hapni “Faturat e mia”.', 'handoff' => false];
    }

    $serviceQuestion = $labQuestion || clinic_chat_has($text, '/\b(sherbim\w*|procedur\w*|ekzamin\w*|diagnostik\w*|konsult\w*|kontroll\w*|cmim\w*|kushton|kushtoj\w*|sa paguaj|ekg|eko|mri|rezonanc\w*|ultraz\w*)\b/u');
    if ($serviceQuestion) {
        $services = $pdo->query('SELECT emri, kategoria, cmimi, kohezgjatja_min FROM sherbimet_klinike WHERE aktiv = 1 ORDER BY kategoria, emri LIMIT 20')->fetchAll();
        if (!$services) { return clinic_chat_handoff('Katalogu i shërbimeve nuk ka të dhëna të publikuara.'); }
        $lines = ['Shërbimet aktive dhe çmimet e publikuara:'];
        foreach (array_slice($services, 0, 12) as $service) {
            $lines[] = $service['emri'] . ' · ' . $service['kategoria'] . ' · ' . format_money($service['cmimi']) . ' · rreth ' . (int) $service['kohezgjatja_min'] . ' min';
        }
        if (count($services) > 12) { $lines[] = 'Për listën e plotë, hapni “Katalogu i Shërbimeve”.'; }
        $lines[] = 'Nëse nuk e gjeni shërbimin ose dëshironi çmim përfundimtar, recepsioni mund ta konfirmojë.';
        return ['text' => implode("\n", $lines), 'handoff' => false];
    }

    if (clinic_chat_has($text, '/\b(termin\w*|status\w*|vizit\w*|takim\w*)\b/u')) {
        $stmt = $pdo->prepare(
            'SELECT t.data_ora, t.statusi, t.lloji_vizites, m.emri, m.mbiemri
             FROM termini t INNER JOIN mjeku m ON m.id_mjeku = t.id_mjeku
             WHERE t.id_pacienti = :patient_id AND t.data_ora >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
             ORDER BY t.data_ora ASC LIMIT 8'
        );
        $stmt->execute(['patient_id' => $patientId]);
        $appointments = $stmt->fetchAll();
        if (!$appointments) { return ['text' => 'Nuk gjeta termine të afërta ose të 30 ditëve të fundit në llogarinë tuaj. Për rezervim, zgjidhni “Rezervo termin” nga paneli i pacientit.', 'handoff' => false]; }
        $lines = ['Terminet tuaja dhe statusi:'];
        foreach ($appointments as $appointment) {
            $lines[] = format_date_sq($appointment['data_ora'], 'd.m.Y H:i') . ' · ' . appointment_status_label($appointment['statusi']) . ' · Dr. ' . $appointment['emri'] . ' ' . $appointment['mbiemri'] . ' · ' . $appointment['lloji_vizites'];
        }
        return ['text' => implode("\n", $lines), 'handoff' => false];
    }

    if (clinic_chat_has($text, '/\b(orar\w*|hapur|mbyllur|punon|e shtun|e diel|orari i klinikes)\b/u')) {
        $clinicHoursStmt = $pdo->query("SELECT vlera FROM konfigurime_klinike WHERE celesi = 'orari_klinikes' LIMIT 1");
        $clinicHours = trim((string) ($clinicHoursStmt->fetchColumn() ?: ''));
        if ($clinicHours !== '') { return ['text' => 'Orari i klinikës: ' . $clinicHours, 'handoff' => false]; }
        $scheduleStmt = $pdo->query("SELECT emri, mbiemri, specializimi, orari_punes FROM mjeku WHERE orari_punes IS NOT NULL AND orari_punes <> '' ORDER BY emri, mbiemri LIMIT 12");
        $schedules = $scheduleStmt->fetchAll();
        if (!$schedules) { return clinic_chat_handoff('Orari i përgjithshëm i klinikës nuk është publikuar në portal.'); }
        $lines = ['Orari i përgjithshëm i klinikës nuk është publikuar. Oraret e mjekëve në portal:'];
        foreach ($schedules as $schedule) { $lines[] = 'Dr. ' . $schedule['emri'] . ' ' . $schedule['mbiemri'] . ' · ' . $schedule['specializimi'] . ' · ' . $schedule['orari_punes']; }
        $lines[] = 'Recepsioni mund t’ju konfirmojë orarin e përgjithshëm të klinikës.';
        return ['text' => implode("\n", $lines), 'handoff' => true];
    }

    if (clinic_chat_has($text, '/\b(ku jeni|ku ndodhet|adres\w*|lokacion\w*|parking|sigur\w*|menyre pagese|si mund te paguaj|karte bankare|kontak\w*|telefon\w*|email\w*|urgjenc\w*)\b/u')) {
        return clinic_chat_handoff('Kjo e dhënë nuk është publikuar në portal, ndaj recepsioni duhet ta konfirmojë.');
    }

    if (clinic_chat_has($text, '/\b(klin\w*|mjek\w*|doktor\w*|sherbim\w*|procedur\w*|ekg|eko|mri|rezonanc\w*|ultraz\w*|termin\w*|vizit\w*|rezerv\w*|orar\w*|fatur\w*|pages\w*|analiz\w*|laborator\w*|rezultat\w*|repart\w*|dhom\w*|kontakt\w*|telefon\w*|email\w*|adres\w*|lokacion\w*|kartel\w*|histor\w*|pacient\w*|sigur\w*|parking|urgjenc\w*|cmim\w*|kushton)\b/u')) {
        return clinic_chat_handoff('Nuk gjeta përgjigje të konfirmuar në portal për këtë pyetje të klinikës.');
    }

    return ['text' => 'Mund t’ju ndihmoj vetëm me pyetje për klinikën. Për tema të tjera nuk jap përgjigje. Mund të pyesni për mjekët, shërbimet, oraret, terminet, faturat ose analizat.', 'handoff' => false];
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->prepare('SELECT id_biseda, statusi FROM biseda WHERE id_pacienti = :patient_id ORDER BY id_biseda DESC LIMIT 1');
        $stmt->execute(['patient_id' => $patientId]);
        $conversation = $stmt->fetch();
        $messages = [];
        if ($conversation) {
            $messageStmt = $pdo->prepare('SELECT roli_derguesit, mesazhi, krijuar_me FROM biseda_mesazhe WHERE id_biseda = :id ORDER BY id_mesazhi DESC LIMIT 80');
            $messageStmt->execute(['id' => $conversation['id_biseda']]);
            $messages = array_reverse($messageStmt->fetchAll());
        }
        echo json_encode(['conversation' => $conversation ?: null, 'messages' => $messages], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Metoda nuk mbështetet.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!valid_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(419);
        echo json_encode(['error' => 'Sesioni skadoi. Rifreskoni faqen.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $question = trim((string) ($_POST['question'] ?? ''));
    if ($question === '' || mb_strlen($question, 'UTF-8') > 1000) {
        http_response_code(422);
        echo json_encode(['error' => 'Shkruani një mesazh deri në 1000 karaktere.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $pdo->beginTransaction();
    $find = $pdo->prepare("SELECT id_biseda FROM biseda WHERE id_pacienti = :patient_id AND statusi = 'hapur' ORDER BY id_biseda DESC LIMIT 1 FOR UPDATE");
    $find->execute(['patient_id' => $patientId]);
    $conversationId = $find->fetchColumn();
    if (!$conversationId) {
        $create = $pdo->prepare("INSERT INTO biseda (id_pacienti, statusi, kerkon_recepcionista) VALUES (:patient_id, 'hapur', 0)");
        $create->execute(['patient_id' => $patientId]);
        $conversationId = (int) $pdo->lastInsertId();
    }
    $messageInsert = $pdo->prepare('INSERT INTO biseda_mesazhe (id_biseda, id_perdorues, roli_derguesit, mesazhi) VALUES (:conversation_id, :user_id, \'pacient\', :message)');
    $messageInsert->execute(['conversation_id' => $conversationId, 'user_id' => (int) ($user['id'] ?? 0) ?: null, 'message' => $question]);

    $answer = clinic_chat_answer($pdo, $patientId, $question);
    $botInsert = $pdo->prepare('INSERT INTO biseda_mesazhe (id_biseda, id_perdorues, roli_derguesit, mesazhi) VALUES (:conversation_id, NULL, \'bot\', :message)');
    $botInsert->execute(['conversation_id' => $conversationId, 'message' => $answer['text']]);
    $update = $pdo->prepare('UPDATE biseda SET kerkon_recepcionista = GREATEST(kerkon_recepcionista, :handoff), perditesuar_me = NOW() WHERE id_biseda = :id');
    $update->execute(['handoff' => $answer['handoff'] ? 1 : 0, 'id' => $conversationId]);
    $pdo->commit();

    echo json_encode([
        'conversation' => ['id_biseda' => (int) $conversationId, 'statusi' => 'hapur'],
        'messages' => [
            ['roli_derguesit' => 'pacient', 'mesazhi' => $question],
            ['roli_derguesit' => 'bot', 'mesazhi' => $answer['text']],
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('Chatbot-i i pacientit dështoi: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Mesazhi nuk u ruajt. Provoni përsëri.'], JSON_UNESCAPED_UNICODE);
}
