<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_roles('admin');

$pageTitle = 'Repartet e klinikës';
$activePage = 'departments';
$departments = [];
$doctors = [];
$errors = [];
$values = ['emri' => '', 'id_mjeku' => ''];
$flash = take_flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo instanceof PDO) {
    if (!valid_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Sesioni i formularit skadoi. Provoni përsëri.';
    } else {
        $action = trim((string) ($_POST['veprimi'] ?? ''));
        try {
            if ($action === 'shto') {
                $values['emri'] = trim((string) ($_POST['emri'] ?? ''));
                $values['id_mjeku'] = trim((string) ($_POST['id_mjeku'] ?? ''));
                $doctorId = filter_var($values['id_mjeku'], FILTER_VALIDATE_INT);
                if ($values['emri'] === '' || mb_strlen($values['emri']) > 120) {
                    $errors[] = 'Emri i repartit është i detyrueshëm (deri në 120 karaktere).';
                }
                if ($doctorId === false || $doctorId < 1) {
                    $errors[] = 'Zgjidhni mjekun përgjegjës.';
                }
                if (!$errors) {
                    $check = $pdo->prepare('SELECT COUNT(*) FROM reparti WHERE id_mjeku = :doctor_id');
                    $check->execute(['doctor_id' => $doctorId]);
                    if ((int) $check->fetchColumn() > 0) {
                        $errors[] = 'Ky mjek është caktuar tashmë në një repart tjetër.';
                    } else {
                        $insert = $pdo->prepare('INSERT INTO reparti (emri, id_mjeku) VALUES (:name, :doctor_id)');
                        $insert->execute(['name' => $values['emri'], 'doctor_id' => $doctorId]);
                        set_flash('success', 'Reparti u shtua me mjekun përgjegjës.');
                        redirect_to('/repartet/lista.php');
                    }
                }
            } elseif ($action === 'cakto') {
                $departmentId = filter_var((string) ($_POST['id_reparti'] ?? ''), FILTER_VALIDATE_INT);
                $doctorId = filter_var((string) ($_POST['id_mjeku'] ?? ''), FILTER_VALIDATE_INT);
                if ($departmentId === false || $departmentId < 1 || $doctorId === false || $doctorId < 1) {
                    $errors[] = 'Zgjidhni repartin dhe mjekun.';
                } else {
                    $check = $pdo->prepare('SELECT COUNT(*) FROM reparti WHERE id_mjeku = :doctor_id AND id_reparti <> :department_id');
                    $check->execute(['doctor_id' => $doctorId, 'department_id' => $departmentId]);
                    if ((int) $check->fetchColumn() > 0) {
                        $errors[] = 'Ky mjek është caktuar tashmë në një repart tjetër.';
                    } else {
                        $update = $pdo->prepare('UPDATE reparti SET id_mjeku = :doctor_id WHERE id_reparti = :department_id');
                        $update->execute(['doctor_id' => $doctorId, 'department_id' => $departmentId]);
                        set_flash('success', 'Mjeku përgjegjës u përditësua.');
                        redirect_to('/repartet/lista.php');
                    }
                }
            } elseif ($action === 'fshi') {
                $departmentId = filter_var((string) ($_POST['id_reparti'] ?? ''), FILTER_VALIDATE_INT);
                if ($departmentId === false || $departmentId < 1) {
                    $errors[] = 'Reparti i zgjedhur nuk është i vlefshëm.';
                } else {
                    $delete = $pdo->prepare('DELETE FROM reparti WHERE id_reparti = :department_id');
                    $delete->execute(['department_id' => $departmentId]);
                    set_flash('success', 'Reparti u fshi dhe mjeku u lirua për caktim tjetër.');
                    redirect_to('/repartet/lista.php');
                }
            } else {
                $errors[] = 'Veprimi i kërkuar nuk është i vlefshëm.';
            }
        } catch (Throwable $exception) {
            error_log('Përditësimi i reparteve dështoi: ' . $exception->getMessage());
            $errors[] = 'Ndryshimi nuk u ruajt. Kontrolloni nëse emri i repartit ose mjeku është përdorur tashmë.';
        }
    }
}

if ($pdo instanceof PDO) {
    try {
        $doctors = $pdo->query('SELECT id_mjeku, emri, mbiemri, specializimi FROM mjeku ORDER BY emri, mbiemri')->fetchAll();
        $departments = $pdo->query(
            'SELECT r.id_reparti, r.emri, r.id_mjeku, m.emri AS mjek_emri, m.mbiemri AS mjek_mbiemri, m.specializimi
             FROM reparti r INNER JOIN mjeku m ON m.id_mjeku = r.id_mjeku ORDER BY r.emri'
        )->fetchAll();
    } catch (Throwable $exception) {
        error_log('Leximi i reparteve dështoi: ' . $exception->getMessage());
        $databaseError = 'Nuk u arrit leximi i reparteve. Ekzekutoni migrimin 006.';
        $pdo = null;
    }
}

$assignedDoctorIds = array_map(static fn(array $department): int => (int) $department['id_mjeku'], $departments);
include __DIR__ . '/../includes/header.php';
?>
<section class="page-head">
    <div><p class="eyebrow">ORGANIZIMI I KLINIKËS</p><h1>Repartet</h1><p>Çdo repart ka një mjek përgjegjës. Një mjek caktohet vetëm në një repart.</p></div>
    <div class="page-head-actions"><a class="button button-secondary" href="<?= h(APP_BASE_URL) ?>/mjeket/lista.php">Lista e mjekëve</a></div>
</section>

<?php if ($flash): ?><div class="notice notice-success" role="status"><?= h($flash['message']) ?></div><?php endif; ?>
<?php if ($errors): ?><div class="notice notice-warning" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if (!$pdo instanceof PDO): ?>
    <?php include __DIR__ . '/../includes/database_notice.php'; ?>
<?php else: ?>
    <section class="content-card">
        <div class="card-heading"><div><p class="eyebrow">SHTIM I RI</p><h2>Shto repart dhe mjek përgjegjës</h2></div></div>
        <?php if (!$doctors): ?><p class="muted">Regjistroni së paku një mjek para se të krijoni repart.</p><?php else: ?>
        <form class="form-grid" action="<?= h(APP_BASE_URL) ?>/repartet/lista.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="veprimi" value="shto">
            <div class="form-field"><label for="emri">Emri i repartit *</label><input id="emri" name="emri" maxlength="120" required value="<?= h($values['emri']) ?>" placeholder="p.sh. Kardiologjia"></div>
            <div class="form-field"><label for="id_mjeku">Mjeku përgjegjës *</label><select id="id_mjeku" name="id_mjeku" required><option value="">Zgjidhni mjekun</option><?php foreach ($doctors as $doctor): ?><?php if (!in_array((int) $doctor['id_mjeku'], $assignedDoctorIds, true)): ?><option value="<?= h($doctor['id_mjeku']) ?>" <?= (string) $doctor['id_mjeku'] === $values['id_mjeku'] ? 'selected' : '' ?>><?= h($doctor['emri'] . ' ' . $doctor['mbiemri'] . ' · ' . $doctor['specializimi']) ?></option><?php endif; ?><?php endforeach; ?></select></div>
            <div class="form-actions form-field-full"><button class="button button-primary" type="submit">Shto repart</button></div>
        </form>
        <?php endif; ?>
    </section>

    <section class="content-card mt-section">
        <div class="table-wrap"><table>
            <thead><tr><th>Reparti</th><th>Mjeku përgjegjës</th><th class="actions-heading">Veprimet</th></tr></thead>
            <tbody>
            <?php foreach ($departments as $department): ?>
                <tr>
                    <td><strong><?= h($department['emri']) ?></strong></td>
                    <td>
                        <form class="admin-role-form" action="<?= h(APP_BASE_URL) ?>/repartet/lista.php" method="post">
                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="veprimi" value="cakto"><input type="hidden" name="id_reparti" value="<?= h($department['id_reparti']) ?>">
                            <select name="id_mjeku" aria-label="Mjeku përgjegjës për <?= h($department['emri']) ?>" required>
                                <?php foreach ($doctors as $doctor): ?>
                                    <?php if ((int) $doctor['id_mjeku'] === (int) $department['id_mjeku'] || !in_array((int) $doctor['id_mjeku'], $assignedDoctorIds, true)): ?>
                                        <option value="<?= h($doctor['id_mjeku']) ?>" <?= (int) $doctor['id_mjeku'] === (int) $department['id_mjeku'] ? 'selected' : '' ?>><?= h($doctor['emri'] . ' ' . $doctor['mbiemri'] . ' · ' . $doctor['specializimi']) ?></option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                            <button class="button button-secondary button-sm" type="submit">Ruaj mjekun</button>
                        </form>
                    </td>
                    <td class="actions-cell"><form class="inline-form" action="<?= h(APP_BASE_URL) ?>/repartet/lista.php" method="post" data-confirm="A dëshironi ta fshini këtë repart?"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="veprimi" value="fshi"><input type="hidden" name="id_reparti" value="<?= h($department['id_reparti']) ?>"><button class="link-button" type="submit">Fshi</button></form></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$departments): ?><tr><td class="empty-state" colspan="3">Nuk ka reparte. Shtoni repartin e parë bashkë me mjekun përgjegjës.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </section>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
