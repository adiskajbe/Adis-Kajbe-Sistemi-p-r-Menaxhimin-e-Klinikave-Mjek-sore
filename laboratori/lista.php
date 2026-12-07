<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_roles('admin', 'mjek', 'recepsionist', 'pacient');

$pageTitle = 'Laboratori';
$activePage = 'laboratory';
$user = current_auth_user();
$role = (string) ($user['role'] ?? '');
$doctorId = (int) ($user['doctor_id'] ?? 0);
$patientId = (int) ($user['patient_id'] ?? 0);
$canRequest = in_array($role, ['admin', 'mjek', 'recepsionist'], true);
$canEditResults = in_array($role, ['admin', 'mjek'], true);
$statusLabels = ['ne_pritje' => 'Në pritje', 'ne_proces' => 'Në proces', 'perfunduar' => 'Përfunduar'];
$statusFilter = trim((string) ($_GET['statusi'] ?? ''));
if ($statusFilter !== '' && !array_key_exists($statusFilter, $statusLabels)) { $statusFilter = ''; }
$rows = [];
$patients = [];
$doctors = [];
$appointments = [];
$errors = [];
$values = ['id_pacienti' => '', 'id_mjeku' => '', 'id_termini' => '', 'emri_analizes' => '', 'data_kerkese' => date('Y-m-d')];
$flash = take_flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo instanceof PDO) {
    if (!valid_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Sesioni i formularit skadoi. Provoni përsëri.';
    } else {
        $action = trim((string) ($_POST['veprimi'] ?? ''));
        try {
            if ($action === 'shto' && $canRequest) {
                $patientRaw = filter_var((string) ($_POST['id_pacienti'] ?? ''), FILTER_VALIDATE_INT);
                $doctorRaw = filter_var((string) ($_POST['id_mjeku'] ?? ''), FILTER_VALIDATE_INT);
                $appointmentRaw = filter_var((string) ($_POST['id_termini'] ?? ''), FILTER_VALIDATE_INT);
                $name = trim((string) ($_POST['emri_analizes'] ?? ''));
                $requestDate = trim((string) ($_POST['data_kerkese'] ?? ''));
                $requestDateObject = DateTimeImmutable::createFromFormat('!Y-m-d', $requestDate);
                $chosenPatient = ($patientRaw !== false && $patientRaw > 0) ? $patientRaw : 0;
                $chosenDoctor = ($role === 'mjek') ? $doctorId : (($doctorRaw !== false && $doctorRaw > 0) ? $doctorRaw : 0);
                $chosenAppointment = ($appointmentRaw !== false && $appointmentRaw > 0) ? $appointmentRaw : null;
                if ($chosenPatient < 1 || !patient_exists($pdo, $chosenPatient)) { $errors[] = 'Zgjidhni pacientin.'; }
                if ($chosenDoctor < 1 || !doctor_exists($pdo, $chosenDoctor)) { $errors[] = 'Zgjidhni mjekun përgjegjës.'; }
                if ($name === '' || mb_strlen($name) > 150) { $errors[] = 'Emri i analizës është i detyrueshëm (deri në 150 karaktere).'; }
                if (!$requestDateObject || $requestDateObject->format('Y-m-d') !== $requestDate) { $errors[] = 'Data e kërkesës nuk është e vlefshme.'; }
                if ($role === 'mjek') {
                    $access = $pdo->prepare('SELECT COUNT(*) FROM termini WHERE id_pacienti = :patient_id AND id_mjeku = :doctor_id');
                    $access->execute(['patient_id' => $chosenPatient, 'doctor_id' => $doctorId]);
                    if ((int) $access->fetchColumn() < 1) { $errors[] = 'Mund të kërkoni analiza vetëm për pacientët tuaj.'; }
                }
                if ($chosenAppointment !== null) {
                    $appointmentCheck = $pdo->prepare('SELECT COUNT(*) FROM termini WHERE id_termini = :appointment_id AND id_pacienti = :patient_id AND id_mjeku = :doctor_id');
                    $appointmentCheck->execute(['appointment_id' => $chosenAppointment, 'patient_id' => $chosenPatient, 'doctor_id' => $chosenDoctor]);
                    if ((int) $appointmentCheck->fetchColumn() !== 1) { $errors[] = 'Termini i zgjedhur nuk përputhet me pacientin dhe mjekun.'; }
                }
                if (!$errors) {
                    $insert = $pdo->prepare(
                        "INSERT INTO analizat_laboratorike (id_pacienti, id_mjeku, id_termini, id_kerkuar_nga, emri_analizes, data_kerkese, statusi)
                         VALUES (:patient_id, :doctor_id, :appointment_id, :user_id, :name, :request_date, 'ne_pritje')"
                    );
                    $insert->execute([
                        'patient_id' => $chosenPatient, 'doctor_id' => $chosenDoctor, 'appointment_id' => $chosenAppointment,
                        'user_id' => (int) ($user['id'] ?? 0) ?: null, 'name' => $name, 'request_date' => $requestDate,
                    ]);
                    set_flash('success', 'Kërkesa për analizë u regjistrua.');
                    redirect_to('/laboratori/lista.php');
                }
                $values = ['id_pacienti' => (string) $chosenPatient, 'id_mjeku' => (string) $chosenDoctor, 'id_termini' => (string) ($chosenAppointment ?? ''), 'emri_analizes' => $name, 'data_kerkese' => $requestDate];
            } elseif ($action === 'perditeso' && $canEditResults) {
                $analysisId = filter_var((string) ($_POST['id_analiza'] ?? ''), FILTER_VALIDATE_INT);
                $newStatus = trim((string) ($_POST['statusi'] ?? ''));
                $result = trim((string) ($_POST['rezultati'] ?? ''));
                if ($analysisId === false || $analysisId < 1 || !array_key_exists($newStatus, $statusLabels)) { $errors[] = 'Zgjidhni analizën dhe statusin e vlefshëm.'; }
                if (mb_strlen($result) > 10000) { $errors[] = 'Rezultati duhet të jetë deri në 10 000 karaktere.'; }
                if ($newStatus === 'perfunduar' && $result === '') { $errors[] = 'Shkruani rezultatin para se ta shënoni analizën si të përfunduar.'; }
                if ($role === 'mjek' && $analysisId !== false) {
                    $access = $pdo->prepare('SELECT COUNT(*) FROM analizat_laboratorike WHERE id_analiza = :id AND id_mjeku = :doctor_id');
                    $access->execute(['id' => $analysisId, 'doctor_id' => $doctorId]);
                    if ((int) $access->fetchColumn() !== 1) { $errors[] = 'Nuk keni qasje për të ndryshuar këtë analizë.'; }
                }
                if (!$errors) {
                    $update = $pdo->prepare('UPDATE analizat_laboratorike SET statusi = :status, rezultati = :result WHERE id_analiza = :id');
                    $update->execute(['status' => $newStatus, 'result' => $result !== '' ? $result : null, 'id' => $analysisId]);
                    set_flash('success', 'Statusi dhe rezultati i analizës u ruajtën.');
                    redirect_to('/laboratori/lista.php');
                }
            } else {
                $errors[] = 'Nuk keni leje për këtë veprim.';
            }
        } catch (Throwable $exception) {
            error_log('Përditësimi i laboratorit dështoi: ' . $exception->getMessage());
            $errors[] = 'Ndryshimi nuk u ruajt. Kontrolloni pacientin, mjekun dhe termin.';
        }
    }
}

if ($pdo instanceof PDO) {
    try {
        if ($role === 'mjek') {
            $stmt = $pdo->prepare('SELECT DISTINCT p.id_pacienti, p.emri, p.mbiemri FROM termini t INNER JOIN pacienti p ON p.id_pacienti = t.id_pacienti WHERE t.id_mjeku = :doctor_id ORDER BY p.emri, p.mbiemri');
            $stmt->execute(['doctor_id' => $doctorId]);
            $patients = $stmt->fetchAll();
            $stmt = $pdo->prepare('SELECT id_mjeku, emri, mbiemri FROM mjeku WHERE id_mjeku = :doctor_id');
            $stmt->execute(['doctor_id' => $doctorId]);
            $doctors = $stmt->fetchAll();
            $stmt = $pdo->prepare('SELECT t.id_termini, t.id_pacienti, p.emri AS pacient_emri, p.mbiemri AS pacient_mbiemri, t.data_ora FROM termini t INNER JOIN pacienti p ON p.id_pacienti = t.id_pacienti WHERE t.id_mjeku = :doctor_id ORDER BY t.data_ora DESC LIMIT 200');
            $stmt->execute(['doctor_id' => $doctorId]);
            $appointments = $stmt->fetchAll();
        } elseif ($canRequest) {
            $patients = $pdo->query('SELECT id_pacienti, emri, mbiemri FROM pacienti ORDER BY emri, mbiemri')->fetchAll();
            $doctors = $pdo->query('SELECT id_mjeku, emri, mbiemri FROM mjeku ORDER BY emri, mbiemri')->fetchAll();
            $appointments = $pdo->query('SELECT t.id_termini, t.id_pacienti, p.emri AS pacient_emri, p.mbiemri AS pacient_mbiemri, t.data_ora FROM termini t INNER JOIN pacienti p ON p.id_pacienti = t.id_pacienti ORDER BY t.data_ora DESC LIMIT 200')->fetchAll();
        }
        $where = [];
        $params = [];
        if ($role === 'pacient') { $where[] = 'a.id_pacienti = :patient_id'; $params['patient_id'] = $patientId; }
        if ($role === 'mjek') { $where[] = 'a.id_mjeku = :doctor_id'; $params['doctor_id'] = $doctorId; }
        if ($statusFilter !== '') { $where[] = 'a.statusi = :status'; $params['status'] = $statusFilter; }
        $sql = 'SELECT a.*, p.emri AS pacient_emri, p.mbiemri AS pacient_mbiemri, m.emri AS mjek_emri, m.mbiemri AS mjek_mbiemri, t.data_ora AS termin_data
                FROM analizat_laboratorike a INNER JOIN pacienti p ON p.id_pacienti = a.id_pacienti
                INNER JOIN mjeku m ON m.id_mjeku = a.id_mjeku LEFT JOIN termini t ON t.id_termini = a.id_termini'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY a.data_kerkese DESC, a.id_analiza DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
    } catch (Throwable $exception) {
        error_log('Leximi i analizave laboratorike dështoi: ' . $exception->getMessage());
        $databaseError = 'Nuk u arrit leximi i laboratorit. Ekzekutoni migrimin 007.';
        $pdo = null;
    }
}

include __DIR__ . '/../includes/header.php';
?>
<section class="page-head"><div><p class="eyebrow">SHËRBIMET DIAGNOSTIKE</p><h1>Laboratori</h1><p>Regjistroni kërkesat dhe ndiqni statusin e rezultateve laboratorike.</p></div></section>
<?php if ($flash): ?><div class="notice notice-success" role="status"><?= h($flash['message']) ?></div><?php endif; ?>
<?php if ($errors): ?><div class="notice notice-warning" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if (!$pdo instanceof PDO): ?><?php include __DIR__ . '/../includes/database_notice.php'; ?><?php else: ?>
    <?php if ($canRequest): ?>
    <section class="content-card">
        <div class="card-heading"><div><p class="eyebrow">KËRKESË E RE</p><h2>Regjistro analizë</h2></div></div>
        <form class="form-grid" method="post" action="<?= h(APP_BASE_URL) ?>/laboratori/lista.php">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="veprimi" value="shto">
            <div class="form-field"><label for="id_pacienti">Pacienti *</label><select id="id_pacienti" name="id_pacienti" required <?= $role === 'mjek' ? 'data-lab-patient' : '' ?>><option value="">Zgjidhni pacientin</option><?php foreach ($patients as $patient): ?><option value="<?= h($patient['id_pacienti']) ?>" <?= (string) $values['id_pacienti'] === (string) $patient['id_pacienti'] ? 'selected' : '' ?>><?= h($patient['emri'] . ' ' . $patient['mbiemri']) ?></option><?php endforeach; ?></select></div>
            <div class="form-field"><label for="id_mjeku">Mjeku përgjegjës *</label><select id="id_mjeku" name="id_mjeku" required <?= $role === 'mjek' ? 'disabled' : '' ?>><?php if ($role === 'mjek'): ?><?php foreach ($doctors as $doctor): ?><option value="<?= h($doctor['id_mjeku']) ?>" selected><?= h($doctor['emri'] . ' ' . $doctor['mbiemri']) ?></option><?php endforeach; ?><?php else: ?><option value="">Zgjidhni mjekun</option><?php foreach ($doctors as $doctor): ?><option value="<?= h($doctor['id_mjeku']) ?>" <?= (string) $values['id_mjeku'] === (string) $doctor['id_mjeku'] ? 'selected' : '' ?>><?= h($doctor['emri'] . ' ' . $doctor['mbiemri']) ?></option><?php endforeach; ?><?php endif; ?></select><?php if ($role === 'mjek' && $doctorId > 0): ?><input type="hidden" name="id_mjeku" value="<?= h($doctorId) ?>"><?php endif; ?></div>
            <div class="form-field"><label for="id_termini">Termini përkatës</label><select id="id_termini" name="id_termini"><option value="">Pa termin të lidhur</option><?php foreach ($appointments as $appointment): ?><option value="<?= h($appointment['id_termini']) ?>" data-patient-id="<?= h($appointment['id_pacienti']) ?>" <?= (string) $values['id_termini'] === (string) $appointment['id_termini'] ? 'selected' : '' ?>><?= h(format_date_sq($appointment['data_ora'], 'd.m.Y H:i') . ' · ' . $appointment['pacient_emri'] . ' ' . $appointment['pacient_mbiemri']) ?></option><?php endforeach; ?></select></div>
            <div class="form-field"><label for="emri_analizes">Emri i analizës *</label><input id="emri_analizes" name="emri_analizes" maxlength="150" required value="<?= h($values['emri_analizes']) ?>" placeholder="p.sh. Hemogramë"></div>
            <div class="form-field"><label for="data_kerkese">Data e kërkesës *</label><input id="data_kerkese" name="data_kerkese" type="date" required value="<?= h($values['data_kerkese']) ?>"></div>
            <div class="form-actions form-field-full"><button class="button button-primary" type="submit">Regjistro kërkesën</button></div>
        </form>
    </section>
    <?php endif; ?>

    <section class="content-card mt-section">
        <form class="search-form" action="<?= h(APP_BASE_URL) ?>/laboratori/lista.php" method="get"><label for="statusi">Statusi</label><select id="statusi" name="statusi"><option value="">Të gjitha</option><?php foreach ($statusLabels as $status => $label): ?><option value="<?= h($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select><button class="button button-secondary" type="submit">Filtro</button></form>
        <div class="table-wrap"><table><thead><tr><th>Data</th><th>Pacienti</th><th>Mjeku</th><th>Analiza</th><th>Statusi</th><th>Rezultati</th><?php if ($canEditResults): ?><th>Veprimi</th><?php endif; ?></tr></thead>
        <tbody><?php foreach ($rows as $analysis): ?>
            <tr>
                <td class="tabular-nums"><?= h(format_date_sq($analysis['data_kerkese'])) ?></td>
                <td><?= h($analysis['pacient_emri'] . ' ' . $analysis['pacient_mbiemri']) ?></td>
                <td><?= h($analysis['mjek_emri'] . ' ' . $analysis['mjek_mbiemri']) ?></td>
                <td><strong><?= h($analysis['emri_analizes']) ?></strong><?php if ($analysis['termin_data']): ?><small class="muted">Termin: <?= h(format_date_sq($analysis['termin_data'], 'd.m.Y H:i')) ?></small><?php endif; ?></td>
                <td><span class="status-pill lab-status-<?= h($analysis['statusi']) ?>"><?= h($statusLabels[$analysis['statusi']]) ?></span></td>
                <td><?php if ($analysis['statusi'] === 'perfunduar' && ($role !== 'recepsionist')): ?><div class="lab-result"><?= nl2br(h($analysis['rezultati'] ?? '')) ?></div><?php elseif ($analysis['statusi'] === 'perfunduar'): ?>Rezultati i qasshëm vetëm për përdorues klinikë<?php else: ?><span class="muted">Rezultati nuk është gati</span><?php endif; ?></td>
                <?php if ($canEditResults): ?><td><form class="lab-update-form" method="post" action="<?= h(APP_BASE_URL) ?>/laboratori/lista.php"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="veprimi" value="perditeso"><input type="hidden" name="id_analiza" value="<?= h($analysis['id_analiza']) ?>"><select name="statusi" aria-label="Statusi për analizën <?= h($analysis['emri_analizes']) ?>"><?php foreach ($statusLabels as $status => $label): ?><option value="<?= h($status) ?>" <?= $analysis['statusi'] === $status ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select><textarea name="rezultati" rows="2" maxlength="10000" placeholder="Shkruani rezultatin"><?= h($analysis['rezultati'] ?? '') ?></textarea><button class="button button-secondary button-sm" type="submit">Ruaj</button></form></td><?php endif; ?>
            </tr>
        <?php endforeach; ?><?php if (!$rows): ?><tr><td class="empty-state" colspan="<?= $canEditResults ? 7 : 6 ?>">Nuk ka analiza sipas filtrit të zgjedhur.</td></tr><?php endif; ?></tbody></table></div>
    </section>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
