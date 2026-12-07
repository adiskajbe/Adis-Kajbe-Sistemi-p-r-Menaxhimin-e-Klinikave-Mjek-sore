<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_roles('admin', 'recepsionist');

$pageTitle = 'Dhomat e klinikës';
$activePage = 'rooms';
$isAdmin = auth_user_has_role('admin');
$rooms = [];
$patients = [];
$appointments = [];
$departments = [];
$doctors = [];
$errors = [];
$roomTypes = ['Kabinet', 'Sallë kontrolli', 'Laborator', 'Urgjencë', 'Pediatri', 'Stomatologji', 'Tjetër'];
$roomStatuses = ['e_lire' => 'E lirë', 'e_zene' => 'E zënë', 'ne_pastrimi' => 'Në pastrim'];
$flash = take_flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo instanceof PDO) {
    if (!valid_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Sesioni i formularit skadoi. Provoni përsëri.';
    } else {
        $action = trim((string) ($_POST['veprimi'] ?? ''));
        try {
            if ($action === 'metadata' && $isAdmin) {
                $roomId = filter_var((string) ($_POST['id_dhome'] ?? ''), FILTER_VALIDATE_INT);
                $departmentId = filter_var((string) ($_POST['id_reparti'] ?? ''), FILTER_VALIDATE_INT);
                $doctorId = filter_var((string) ($_POST['id_mjeku'] ?? ''), FILTER_VALIDATE_INT);
                $roomType = trim((string) ($_POST['lloji'] ?? ''));
                if ($roomId === false || $roomId < 1 || $departmentId === false || $doctorId === false || !in_array($roomType, $roomTypes, true)) {
                    $errors[] = 'Zgjidhni repartin, mjekun dhe llojin e dhomës.';
                } elseif ($departmentId > 0 && $doctorId > 0) {
                    $check = $pdo->prepare('SELECT COUNT(*) FROM reparti WHERE id_reparti = :department_id AND id_mjeku = :doctor_id');
                    $check->execute(['department_id' => $departmentId, 'doctor_id' => $doctorId]);
                    if ((int) $check->fetchColumn() !== 1) { $errors[] = 'Mjeku duhet të jetë mjeku përgjegjës i repartit të zgjedhur.'; }
                }
                if (!$errors) {
                    $update = $pdo->prepare('UPDATE dhoma_klinike SET id_reparti = :department_id, id_mjeku = :doctor_id, lloji = :room_type WHERE id_dhome = :room_id');
                    $update->execute([
                        'department_id' => $departmentId > 0 ? $departmentId : null,
                        'doctor_id' => $doctorId > 0 ? $doctorId : null,
                        'room_type' => $roomType,
                        'room_id' => $roomId,
                    ]);
                    set_flash('success', 'Të dhënat e dhomës u ruajtën.');
                    redirect_to('/dhomat/lista.php');
                }
            } elseif ($action === 'status') {
                $roomId = filter_var((string) ($_POST['id_dhome'] ?? ''), FILTER_VALIDATE_INT);
                $newStatus = trim((string) ($_POST['statusi'] ?? ''));
                $patientId = filter_var((string) ($_POST['id_pacienti'] ?? ''), FILTER_VALIDATE_INT);
                $appointmentId = filter_var((string) ($_POST['id_termini'] ?? ''), FILTER_VALIDATE_INT);
                if ($roomId === false || $roomId < 1 || !array_key_exists($newStatus, $roomStatuses)) {
                    $errors[] = 'Zgjidhni dhomën dhe statusin e vlefshëm.';
                } else {
                    $pdo->beginTransaction();
                    $lock = $pdo->prepare('SELECT statusi, id_pacienti FROM dhoma_klinike WHERE id_dhome = :room_id FOR UPDATE');
                    $lock->execute(['room_id' => $roomId]);
                    $currentRoom = $lock->fetch();
                    if (!$currentRoom) {
                        $pdo->rollBack();
                        $errors[] = 'Dhoma nuk u gjet.';
                    } elseif ($newStatus === 'e_zene') {
                        if ($patientId === false || $patientId < 1 || !patient_exists($pdo, $patientId)) {
                            $pdo->rollBack();
                            $errors[] = 'Zgjidhni pacientin që po vendoset në dhomë.';
                        } elseif ($currentRoom['statusi'] === 'e_zene' && (int) $currentRoom['id_pacienti'] !== $patientId) {
                            $pdo->rollBack();
                            $errors[] = 'Dhoma është e zënë. Lirojeni para se t’ia caktoni një pacienti tjetër.';
                        } else {
                            $appointmentId = ($appointmentId !== false && $appointmentId > 0) ? $appointmentId : null;
                            if ($appointmentId !== null) {
                                $appointmentCheck = $pdo->prepare("SELECT COUNT(*) FROM termini WHERE id_termini = :appointment_id AND id_pacienti = :patient_id AND statusi <> 'anuluar'");
                                $appointmentCheck->execute(['appointment_id' => $appointmentId, 'patient_id' => $patientId]);
                                if ((int) $appointmentCheck->fetchColumn() !== 1) {
                                    $pdo->rollBack();
                                    $errors[] = 'Termini i zgjedhur nuk i përket pacientit.';
                                    $appointmentId = null;
                                }
                            }
                            if (!$errors) {
                                $update = $pdo->prepare('UPDATE dhoma_klinike SET statusi = :status, id_pacienti = :patient_id, id_termini = :appointment_id WHERE id_dhome = :room_id');
                                $update->execute(['status' => $newStatus, 'patient_id' => $patientId, 'appointment_id' => $appointmentId, 'room_id' => $roomId]);
                                $pdo->commit();
                                set_flash('success', 'Pacienti u caktua në dhomë.');
                                redirect_to('/dhomat/lista.php');
                            }
                        }
                    } else {
                        $update = $pdo->prepare('UPDATE dhoma_klinike SET statusi = :status, id_pacienti = NULL, id_termini = NULL WHERE id_dhome = :room_id');
                        $update->execute(['status' => $newStatus, 'room_id' => $roomId]);
                        $pdo->commit();
                        set_flash('success', 'Statusi i dhomës u përditësua.');
                        redirect_to('/dhomat/lista.php');
                    }
                }
            } else {
                $errors[] = 'Nuk keni leje për këtë veprim.';
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            error_log('Menaxhimi i dhomave dështoi: ' . $exception->getMessage());
            $errors[] = 'Ndryshimi nuk u ruajt. Kontrolloni pacientin, terminin dhe numrin e dhomës.';
        }
    }
}

if ($pdo instanceof PDO) {
    try {
        $rooms = $pdo->query(
            'SELECT d.*, r.emri AS reparti_emri, m.emri AS mjek_emri, m.mbiemri AS mjek_mbiemri,
                    p.emri AS pacient_emri, p.mbiemri AS pacient_mbiemri
             FROM dhoma_klinike d
             LEFT JOIN reparti r ON r.id_reparti = d.id_reparti
             LEFT JOIN mjeku m ON m.id_mjeku = d.id_mjeku
             LEFT JOIN pacienti p ON p.id_pacienti = d.id_pacienti
             ORDER BY d.nr_dhome'
        )->fetchAll();
        $patients = $pdo->query('SELECT id_pacienti, emri, mbiemri FROM pacienti ORDER BY emri, mbiemri')->fetchAll();
        $appointments = $pdo->query("SELECT t.id_termini, t.id_pacienti, t.data_ora, p.emri, p.mbiemri FROM termini t INNER JOIN pacienti p ON p.id_pacienti = t.id_pacienti WHERE t.statusi <> 'anuluar' ORDER BY t.data_ora DESC LIMIT 200")->fetchAll();
        $departments = $pdo->query('SELECT id_reparti, emri, id_mjeku FROM reparti ORDER BY emri')->fetchAll();
        $doctors = $pdo->query('SELECT id_mjeku, emri, mbiemri FROM mjeku ORDER BY emri, mbiemri')->fetchAll();
    } catch (Throwable $exception) {
        error_log('Leximi i dhomave dështoi: ' . $exception->getMessage());
        $databaseError = 'Nuk u arrit leximi i dhomave. Ekzekutoni migrimin 007.';
        $pdo = null;
    }
}

include __DIR__ . '/../includes/header.php';
?>
<section class="page-head"><div><p class="eyebrow">INFRASTRUKTURA E KLINIKËS</p><h1>Dhomat</h1><p>Numrat 101–110 dhe 201–210 janë unikë. Dhoma e zënë nuk mund t’i caktohet pacientit tjetër.</p></div></section>
<?php if ($flash): ?><div class="notice notice-success" role="status"><?= h($flash['message']) ?></div><?php endif; ?>
<?php if ($errors): ?><div class="notice notice-warning" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if (!$pdo instanceof PDO): ?><?php include __DIR__ . '/../includes/database_notice.php'; ?><?php else: ?>
<section class="content-card"><div class="table-wrap"><table>
    <thead><tr><th>Dhoma</th><th>Reparti / Mjeku</th><th>Pacienti</th><th>Statusi</th><th>Menaxhimi</th></tr></thead>
    <tbody><?php foreach ($rooms as $room): ?>
        <tr>
            <td><strong>Dhoma <?= h($room['nr_dhome']) ?></strong><small class="muted"><?= h($room['lloji']) ?></small></td>
            <td>
                <?php if ($isAdmin): ?>
                    <form class="room-metadata-form" action="<?= h(APP_BASE_URL) ?>/dhomat/lista.php" method="post">
                        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="veprimi" value="metadata"><input type="hidden" name="id_dhome" value="<?= h($room['id_dhome']) ?>">
                        <select name="id_reparti" aria-label="Reparti për dhomën <?= h($room['nr_dhome']) ?>"><option value="0">Pa repart</option><?php foreach ($departments as $department): ?><option value="<?= h($department['id_reparti']) ?>" <?= (int) $room['id_reparti'] === (int) $department['id_reparti'] ? 'selected' : '' ?>><?= h($department['emri']) ?></option><?php endforeach; ?></select>
                        <select name="id_mjeku" aria-label="Mjeku përgjegjës për dhomën <?= h($room['nr_dhome']) ?>"><option value="0">Pa mjek</option><?php foreach ($doctors as $doctor): ?><option value="<?= h($doctor['id_mjeku']) ?>" <?= (int) $room['id_mjeku'] === (int) $doctor['id_mjeku'] ? 'selected' : '' ?>><?= h($doctor['emri'] . ' ' . $doctor['mbiemri']) ?></option><?php endforeach; ?></select>
                        <select name="lloji" aria-label="Lloji i dhomës <?= h($room['nr_dhome']) ?>"><?php foreach ($roomTypes as $type): ?><option value="<?= h($type) ?>" <?= $room['lloji'] === $type ? 'selected' : '' ?>><?= h($type) ?></option><?php endforeach; ?></select>
                        <button class="button button-secondary button-sm" type="submit">Ruaj</button>
                    </form>
                <?php else: ?><?= h(($room['reparti_emri'] ?: 'Pa repart') . ' · ' . ($room['mjek_emri'] ? $room['mjek_emri'] . ' ' . $room['mjek_mbiemri'] : 'Pa mjek')) ?><?php endif; ?>
            </td>
            <td><?= h($room['pacient_emri'] ? $room['pacient_emri'] . ' ' . $room['pacient_mbiemri'] : '—') ?></td>
            <td><span class="status-pill room-status-<?= h($room['statusi']) ?>"><?= h($roomStatuses[$room['statusi']] ?? $room['statusi']) ?></span></td>
            <td>
                <form class="room-occupancy-form" action="<?= h(APP_BASE_URL) ?>/dhomat/lista.php" method="post">
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="veprimi" value="status"><input type="hidden" name="id_dhome" value="<?= h($room['id_dhome']) ?>">
                    <select name="statusi" aria-label="Statusi i dhomës <?= h($room['nr_dhome']) ?>" required><?php foreach ($roomStatuses as $status => $label): ?><option value="<?= h($status) ?>" <?= $room['statusi'] === $status ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select>
                    <select name="id_pacienti" aria-label="Pacienti për dhomën <?= h($room['nr_dhome']) ?>"><option value="">Zgjidhni pacientin</option><?php foreach ($patients as $patient): ?><option value="<?= h($patient['id_pacienti']) ?>" <?= (int) $room['id_pacienti'] === (int) $patient['id_pacienti'] ? 'selected' : '' ?>><?= h($patient['emri'] . ' ' . $patient['mbiemri']) ?></option><?php endforeach; ?></select>
                    <select name="id_termini" aria-label="Termini për dhomën <?= h($room['nr_dhome']) ?>"><option value="">Pa termin</option><?php foreach ($appointments as $appointment): ?><option value="<?= h($appointment['id_termini']) ?>" <?= (int) $room['id_termini'] === (int) $appointment['id_termini'] ? 'selected' : '' ?>><?= h(format_date_sq($appointment['data_ora'], 'd.m H:i') . ' · ' . $appointment['emri'] . ' ' . $appointment['mbiemri']) ?></option><?php endforeach; ?></select>
                    <button class="button button-secondary button-sm" type="submit">Përditëso</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$rooms): ?><tr><td class="empty-state" colspan="5">Nuk ka dhoma të regjistruara. Kontrolloni migrimin 007.</td></tr><?php endif; ?></tbody>
</table></div></section>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
