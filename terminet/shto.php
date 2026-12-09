<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$pageTitle = 'Cakto termin';
$activePage = 'appointments';
$heading = 'Cakto termin';
$submitLabel = 'Ruaj terminin';
$action = APP_BASE_URL . '/terminet/shto.php';
$id = null;
$errors = [];
$patients = [];
$doctors = [];
$services = [];
$showForm = true;
$authUser = current_auth_user();
$isPatient = auth_user_has_role('pacient');
$patientId = (int) ($authUser['patient_id'] ?? 0);
$values = [
    'id_pacienti' => $isPatient ? $patientId : 0,
    'id_mjeku' => 0,
    'data_ora' => '',
    'kohezgjatja_min' => 30,
    'lloji_vizites' => 'Kontrollë e përgjithshme',
    'arsyeja' => '',
    'statusi' => 'planifikuar',
    'shenime' => '',
];
if ($isPatient) {
    $heading = 'Rezervo termin';
    $submitLabel = 'Rezervo termin';
}

if ($pdo instanceof PDO) {
    try {
        if ($isPatient && $patientId > 0) {
            $patientQuery = $pdo->prepare('SELECT id_pacienti, emri, mbiemri FROM pacienti WHERE id_pacienti = :patient_id');
            $patientQuery->execute(['patient_id' => $patientId]);
            $patients = $patientQuery->fetchAll();
        } elseif (!$isPatient) {
            $patients = $pdo->query('SELECT id_pacienti, emri, mbiemri FROM pacienti ORDER BY emri, mbiemri')->fetchAll();
        }
        $doctors = $pdo->query('SELECT id_mjeku, emri, mbiemri, specializimi FROM mjeku ORDER BY emri, mbiemri')->fetchAll();
        $services = $pdo->query('SELECT emri, kohezgjatja_min FROM sherbimet_klinike WHERE aktiv = 1 ORDER BY emri')->fetchAll();
    } catch (Throwable $exception) {
        error_log('Leximi i zgjedhjeve për termin dështoi: ' . $exception->getMessage());
        $databaseError = 'Nuk u arrit leximi i pacientëve dhe mjekëve.';
        $pdo = null;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!valid_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Forma ka skaduar. Rifreskojeni faqen dhe provoni përsëri.';
    }
    $appointmentInput = $_POST;
    if ($isPatient) {
        $appointmentInput['id_pacienti'] = $patientId;
        $appointmentInput['statusi'] = 'planifikuar';
        $appointmentInput['shenime'] = '';
        if ($patientId < 1) {
            $errors[] = 'Llogaria juaj nuk është lidhur me një profil pacienti. Kontaktoni administratorin.';
        }
    }
    [$values, $fieldErrors] = valid_appointment_fields($appointmentInput);
    if (auth_user_has_role('recepsionist') || $isPatient) {
        $values['shenime'] = '';
    }
    $errors = array_merge($errors, $fieldErrors);
    if (!$pdo instanceof PDO) {
        $errors[] = 'Databaza nuk është e disponueshme.';
    }
    if ($pdo instanceof PDO && !$errors) {
        if (!patient_exists($pdo, $values['id_pacienti'])) {
            $errors[] = 'Pacienti i zgjedhur nuk ekziston.';
        }
        if (!doctor_exists($pdo, $values['id_mjeku'])) {
            $errors[] = 'Mjeku i zgjedhur nuk ekziston.';
        }
        $databaseDate = appointment_datetime_for_database($values['data_ora']);
        if (!$errors && in_array($values['statusi'], ['planifikuar', 'konfirmuar', 'ne_pritje'], true)
            && appointment_time_conflicts($pdo, $values['id_mjeku'], $databaseDate, $values['kohezgjatja_min'])) {
            $errors[] = 'Mjeku ka një termin tjetër aktiv në këtë datë dhe orë.';
        }
    }
    if ($pdo instanceof PDO && !$errors) {
        try {
            $statement = $pdo->prepare(
                'INSERT INTO termini (id_pacienti, id_mjeku, data_ora, kohezgjatja_min, lloji_vizites, arsyeja, statusi, shenime)
                 VALUES (:patient, :doctor, :date_time, :duration, :visit_type, :reason, :status, :notes)'
            );
            $statement->execute([
                'patient' => $values['id_pacienti'],
                'doctor' => $values['id_mjeku'],
                'date_time' => appointment_datetime_for_database($values['data_ora']),
                'duration' => $values['kohezgjatja_min'],
                'visit_type' => $values['lloji_vizites'],
                'reason' => $values['arsyeja'] !== '' ? $values['arsyeja'] : null,
                'status' => $values['statusi'],
                'notes' => $values['shenime'] !== '' ? $values['shenime'] : null,
            ]);
            set_flash('success', $isPatient ? 'Termini u rezervua me sukses.' : 'Termini u regjistrua me sukses.');
            redirect_to('/terminet/lista.php');
        } catch (Throwable $exception) {
            error_log('Regjistrimi i terminit dështoi: ' . $exception->getMessage());
            $errors[] = 'Termini nuk u regjistrua. Kontrolloni të dhënat dhe provoni përsëri.';
        }
    }
}

include __DIR__ . '/_forma.php';
