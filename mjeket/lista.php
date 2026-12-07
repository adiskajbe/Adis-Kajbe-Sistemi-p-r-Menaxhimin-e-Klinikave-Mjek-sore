<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$pageTitle = 'Mjekët';
$activePage = 'doctors';
$doctors = [];
$search = trim((string) ($_GET['kerko'] ?? ''));
$isAdmin = auth_user_has_role('admin');
$canOpenDoctorProfile = auth_user_has_role('admin', 'mjek');
$canViewFinance = auth_user_has_role('admin', 'recepsionist', 'mjek');
$specialtyFilter = trim((string) ($_GET['specializimi'] ?? ''));
$departmentFilter = filter_var((string) ($_GET['id_reparti'] ?? ''), FILTER_VALIDATE_INT);
$roomFilter = trim((string) ($_GET['nr_dhome'] ?? ''));
$periodFilter = trim((string) ($_GET['periudha'] ?? 'mujor'));
$periodLabels = ['ditore' => 'Sot', 'javore' => 'Këtë javë', 'mujor' => 'Këtë muaj', 'vjetore' => 'Këtë vit'];
if (!array_key_exists($periodFilter, $periodLabels)) { $periodFilter = 'mujor'; }
$flash = take_flash();
$isDoctor = auth_user_has_role('mjek');
$doctorId = (int) (current_auth_user()['doctor_id'] ?? 0);
$specialties = [];
$departments = [];
$rooms = [];
$periodRange = reporting_period_range($periodFilter);

if ($pdo instanceof PDO) {
    try {
        $specialties = $pdo->query('SELECT DISTINCT specializimi FROM mjeku ORDER BY specializimi')->fetchAll(PDO::FETCH_COLUMN);
        $departments = $pdo->query('SELECT id_reparti, emri FROM reparti ORDER BY emri')->fetchAll();
        $rooms = $pdo->query('SELECT nr_dhome FROM dhoma_klinike ORDER BY nr_dhome')->fetchAll(PDO::FETCH_COLUMN);
        $where = [];
        $params = [];
        if ($search !== '') {
            $pattern = '%' . $search . '%';
            $where[] = '(m.emri LIKE :name OR m.mbiemri LIKE :surname OR m.specializimi LIKE :specialty)';
            $params['name'] = $pattern;
            $params['surname'] = $pattern;
            $params['specialty'] = $pattern;
        }
        if ($specialtyFilter !== '' && in_array($specialtyFilter, $specialties, true)) {
            $where[] = 'm.specializimi = :specialty_filter';
            $params['specialty_filter'] = $specialtyFilter;
        }
        if ($departmentFilter !== false && $departmentFilter > 0) {
            $where[] = 'r.id_reparti = :department_filter';
            $params['department_filter'] = $departmentFilter;
        }
        if ($roomFilter !== '' && in_array($roomFilter, $rooms, true)) {
            $where[] = 'm.nr_dhome = :room_filter';
            $params['room_filter'] = $roomFilter;
        }
        if ($isDoctor) {
            $where[] = 'm.id_mjeku = :doctor_id';
            $params['doctor_id'] = $doctorId;
        }
        $sql = 'SELECT m.id_mjeku, m.emri, m.mbiemri, m.specializimi, m.telefoni, m.email, m.nr_dhome, m.orari_punes, m.tarifa_bazike,
                       r.emri AS reparti_emri,
                       (SELECT COUNT(*) FROM termini t WHERE t.id_mjeku = m.id_mjeku AND t.data_ora >= NOW() AND t.statusi IN (\'planifikuar\', \'konfirmuar\')) AS termine_aktive';
        if ($canViewFinance) {
            $sql .= ', (SELECT COUNT(DISTINCT tp.id_pacienti) FROM termini tp WHERE tp.id_mjeku = m.id_mjeku AND tp.statusi = \'perfunduar\' AND tp.data_ora >= :patients_from AND tp.data_ora < :patients_to) AS paciente_trajtuar,
                       (SELECT COUNT(*) FROM termini tv WHERE tv.id_mjeku = m.id_mjeku AND tv.statusi = \'perfunduar\' AND tv.data_ora >= :visits_from AND tv.data_ora < :visits_to) AS termine_perfunduara,
                       (SELECT COALESCE(SUM(fb.shuma_totale), 0) FROM fatura fb INNER JOIN termini tb ON tb.id_termini = fb.id_termini WHERE tb.id_mjeku = m.id_mjeku AND fb.statusi <> \'anuluar\' AND fb.data_fatures >= :billed_from AND fb.data_fatures < :billed_to) AS shuma_faturuar,
                       (SELECT COALESCE(SUM(pg.shuma), 0) FROM pagesa pg INNER JOIN fatura fp ON fp.id_fatura = pg.id_fatura INNER JOIN termini tp2 ON tp2.id_termini = fp.id_termini WHERE tp2.id_mjeku = m.id_mjeku AND fp.statusi <> \'anuluar\' AND pg.data_pageses >= :paid_from AND pg.data_pageses < :paid_to) AS shuma_paguar,
                       (SELECT COALESCE(SUM(GREATEST(fr.shuma_totale - fr.shuma_paguar, 0)), 0) FROM fatura fr INNER JOIN termini tr ON tr.id_termini = fr.id_termini WHERE tr.id_mjeku = m.id_mjeku AND fr.statusi IN (\'papaguar\', \'pjeserisht\') AND fr.data_fatures >= :remaining_from AND fr.data_fatures < :remaining_to) AS shuma_mbetur';
            $params += [
                'patients_from' => $periodRange['nga'], 'patients_to' => $periodRange['deri'],
                'visits_from' => $periodRange['nga'], 'visits_to' => $periodRange['deri'],
                'billed_from' => $periodRange['nga'], 'billed_to' => $periodRange['deri'],
                'paid_from' => $periodRange['nga'], 'paid_to' => $periodRange['deri'],
                'remaining_from' => $periodRange['nga'], 'remaining_to' => $periodRange['deri'],
            ];
        }
        $sql .= ' FROM mjeku m LEFT JOIN reparti r ON r.id_mjeku = m.id_mjeku';
        if ($where) { $sql .= ' WHERE ' . implode(' AND ', $where); }
        $sql .= ' ORDER BY m.id_mjeku DESC';
        $statement = $pdo->prepare($sql);
        $statement->execute($params);
        $doctors = $statement->fetchAll();
    } catch (Throwable $exception) {
        error_log('Lista e mjekëve nuk u lexua: ' . $exception->getMessage());
        $databaseError = 'Nuk u arrit leximi i mjekëve. Kontrolloni që migrimet 006 dhe 007 janë aplikuar.';
        $pdo = null;
    }
}

include __DIR__ . '/../includes/header.php';
?>
<section class="page-head">
    <div><p class="eyebrow">EKIPI MJEKËSOR</p><h1><?= $isDoctor ? 'Profili im' : 'Mjekët' ?></h1><p><?= $isDoctor ? 'Profili, reparti, orari dhe financat tuaja për terminet e zgjedhura.' : 'Filtroni sipas emrit, specializimit, repartit, dhomës dhe periudhës.' ?></p></div>
    <?php if (auth_user_has_role('admin')): ?><div class="page-head-actions"><a class="button button-primary" href="<?= h(APP_BASE_URL) ?>/mjeket/shto.php"><span aria-hidden="true">+</span> Regjistro mjek</a></div><?php endif; ?>
</section>
<?php if ($flash): ?><div class="notice <?= $flash['type'] === 'success' ? 'notice-success' : 'notice-warning' ?>" role="status"><?= h($flash['message']) ?></div><?php endif; ?>
<?php if (!$pdo instanceof PDO): ?>
    <?php include __DIR__ . '/../includes/database_notice.php'; ?>
<?php else: ?>
<section class="content-card">
    <form class="appointment-filters doctor-filters" action="<?= h(APP_BASE_URL) ?>/mjeket/lista.php" method="get">
        <div class="filter-field filter-search"><label for="kerko">Emri ose mbiemri</label><input id="kerko" name="kerko" type="search" value="<?= h($search) ?>" placeholder="Kërko mjekun"></div>
        <div class="filter-field"><label for="filter-specializimi">Specializimi</label><select id="filter-specializimi" name="specializimi"><option value="">Të gjitha</option><?php foreach ($specialties as $specialty): ?><option value="<?= h($specialty) ?>" <?= $specialtyFilter === $specialty ? 'selected' : '' ?>><?= h($specialty) ?></option><?php endforeach; ?></select></div>
        <div class="filter-field"><label for="filter-reparti">Reparti</label><select id="filter-reparti" name="id_reparti"><option value="">Të gjitha</option><?php foreach ($departments as $department): ?><option value="<?= h($department['id_reparti']) ?>" <?= (string) $departmentFilter === (string) $department['id_reparti'] ? 'selected' : '' ?>><?= h($department['emri']) ?></option><?php endforeach; ?></select></div>
        <div class="filter-field"><label for="filter-dhoma">Dhoma</label><select id="filter-dhoma" name="nr_dhome"><option value="">Të gjitha</option><?php foreach ($rooms as $roomNumber): ?><option value="<?= h($roomNumber) ?>" <?= $roomFilter === $roomNumber ? 'selected' : '' ?>><?= h($roomNumber) ?></option><?php endforeach; ?></select></div>
        <?php if ($canViewFinance): ?><div class="filter-field"><label for="filter-periudha">Periudha e raportit</label><select id="filter-periudha" name="periudha"><?php foreach ($periodLabels as $period => $label): ?><option value="<?= h($period) ?>" <?= $periodFilter === $period ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select></div><?php endif; ?>
        <div class="filter-actions"><button class="button button-secondary" type="submit">Filtro</button><a class="filter-clear" href="<?= h(APP_BASE_URL) ?>/mjeket/lista.php">Pastro</a></div>
    </form>
    <div class="table-wrap"><table>
        <thead><tr><th>Mjeku</th><th>Specializimi / Reparti / Dhoma</th><th>Orari</th><th>Tarifa</th><th>Kontakti</th><?php if ($canViewFinance): ?><th>Pacientë të trajtuar</th><th>Termine të përfunduara</th><th>Faturuar</th><th>Paguar</th><th>Mbetja</th><?php endif; ?><th class="actions-heading">Veprimet</th></tr></thead>
        <tbody>
        <?php if ($doctors): foreach ($doctors as $doctor): ?>
            <tr>
                    <td><?php if ($canOpenDoctorProfile): ?><a class="text-link" href="<?= h(APP_BASE_URL) ?>/mjeket/profili.php?id=<?= h($doctor['id_mjeku']) ?>"><strong><?= h($doctor['emri'] . ' ' . $doctor['mbiemri']) ?></strong></a><?php else: ?><strong><?= h($doctor['emri'] . ' ' . $doctor['mbiemri']) ?></strong><?php endif; ?><small class="muted tabular-nums"><?= h($doctor['termine_aktive']) ?> termine aktive</small></td>
                <td><strong><?= h($doctor['specializimi']) ?></strong><small class="muted"><?= h($doctor['reparti_emri'] ?: 'Repart pa caktuar') ?> · <?= h($doctor['nr_dhome'] ? 'Dhoma ' . $doctor['nr_dhome'] : 'Dhoma pa caktuar') ?></small></td>
                <td><?= h($doctor['orari_punes'] ?: '08:00 - 16:00') ?></td>
                <td class="tabular-nums"><strong><?= h(format_money($doctor['tarifa_bazike'] ?? 30)) ?></strong></td>
                <td><?= h($doctor['telefoni']) ?><small class="muted"><?= h($doctor['email'] ?: '—') ?></small></td>
                <?php if ($canViewFinance): ?>
                    <td class="tabular-nums"><?= h($doctor['paciente_trajtuar']) ?></td>
                    <td class="tabular-nums"><?= h($doctor['termine_perfunduara']) ?></td>
                    <td class="tabular-nums"><?= h(format_money($doctor['shuma_faturuar'])) ?></td>
                    <td class="tabular-nums"><?= h(format_money($doctor['shuma_paguar'])) ?></td>
                    <td class="tabular-nums"><?= h(format_money($doctor['shuma_mbetur'])) ?></td>
                <?php endif; ?>
                <td class="actions-cell">
                    <?php if ($isAdmin): ?><a class="text-link" href="<?= h(APP_BASE_URL) ?>/mjeket/ndrysho.php?id=<?= h($doctor['id_mjeku']) ?>">Ndrysho</a>
                    <form class="inline-form" action="<?= h(APP_BASE_URL) ?>/mjeket/fshi.php" method="post" data-confirm="A dëshironi ta fshini këtë mjek?">
                        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="id" value="<?= h($doctor['id_mjeku']) ?>">
                        <button class="link-button danger-link" type="submit">Fshi</button>
                    </form><?php else: ?>Vetëm lexim<?php endif; ?>
                </td>
            </tr>
        <?php endforeach; else: ?><tr><td class="empty-state" colspan="<?= $canViewFinance ? 11 : 6 ?>">Nuk u gjet mjek me filtrat e zgjedhur.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <p class="table-caption">Gjithsej <?= h(count($doctors)) ?> <?= count($doctors) === 1 ? 'mjek' : 'mjekë' ?><?php if ($canViewFinance): ?> · Raporti <?= h($periodLabels[$periodFilter]) ?> (<?= h(format_date_sq($periodRange['nga'])) ?> – <?= h(format_date_sq((new DateTimeImmutable($periodRange['deri']))->modify('-1 day')->format('Y-m-d'))) ?>). Financat llogariten nga faturat e lidhura me terminet.<?php endif; ?></p>
</section>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
