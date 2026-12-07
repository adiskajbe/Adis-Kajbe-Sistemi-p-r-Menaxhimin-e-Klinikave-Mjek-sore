<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_roles('admin', 'mjek');

$user = current_auth_user();
$isAdmin = auth_user_has_role('admin');
$doctorId = $isAdmin
    ? (int) (filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0)
    : (int) ($user['doctor_id'] ?? 0);
$periodFilter = trim((string) ($_GET['periudha'] ?? 'mujor'));
$periodLabels = ['ditore' => 'Sot', 'javore' => 'Këtë javë', 'mujor' => 'Këtë muaj', 'vjetore' => 'Këtë vit'];
if (!array_key_exists($periodFilter, $periodLabels)) { $periodFilter = 'mujor'; }
$periodRange = reporting_period_range($periodFilter);
$doctor = null;
$error = '';

if ($doctorId < 1) {
    http_response_code(400);
    $error = 'Zgjidhni një mjek të vlefshëm.';
} elseif ($pdo instanceof PDO) {
    try {
        $stmt = $pdo->prepare(
            'SELECT m.id_mjeku, m.emri, m.mbiemri, m.specializimi, m.telefoni, m.email, m.nr_dhome, m.orari_punes, m.tarifa_bazike,
                    r.emri AS reparti_emri,
                    (SELECT COUNT(DISTINCT t1.id_pacienti) FROM termini t1 WHERE t1.id_mjeku = m.id_mjeku AND t1.statusi = \'perfunduar\' AND t1.data_ora >= :patients_from AND t1.data_ora < :patients_to) AS paciente_trajtuar,
                    (SELECT COUNT(*) FROM termini t2 WHERE t2.id_mjeku = m.id_mjeku AND t2.statusi = \'perfunduar\' AND t2.data_ora >= :visits_from AND t2.data_ora < :visits_to) AS termine_perfunduara,
                    (SELECT COALESCE(SUM(f1.shuma_totale), 0) FROM fatura f1 INNER JOIN termini t3 ON t3.id_termini = f1.id_termini WHERE t3.id_mjeku = m.id_mjeku AND f1.statusi <> \'anuluar\' AND f1.data_fatures >= :billed_from AND f1.data_fatures < :billed_to) AS shuma_faturuar,
                    (SELECT COALESCE(SUM(pg.shuma), 0) FROM pagesa pg INNER JOIN fatura f2 ON f2.id_fatura = pg.id_fatura INNER JOIN termini t4 ON t4.id_termini = f2.id_termini WHERE t4.id_mjeku = m.id_mjeku AND f2.statusi <> \'anuluar\' AND pg.data_pageses >= :paid_from AND pg.data_pageses < :paid_to) AS shuma_paguar,
                    (SELECT COALESCE(SUM(GREATEST(f3.shuma_totale - f3.shuma_paguar, 0)), 0) FROM fatura f3 INNER JOIN termini t5 ON t5.id_termini = f3.id_termini WHERE t5.id_mjeku = m.id_mjeku AND f3.statusi IN (\'papaguar\', \'pjeserisht\') AND f3.data_fatures >= :remaining_from AND f3.data_fatures < :remaining_to) AS shuma_mbetur
             FROM mjeku m LEFT JOIN reparti r ON r.id_mjeku = m.id_mjeku WHERE m.id_mjeku = :doctor_id LIMIT 1'
        );
        $stmt->execute([
            'patients_from' => $periodRange['nga'], 'patients_to' => $periodRange['deri'],
            'visits_from' => $periodRange['nga'], 'visits_to' => $periodRange['deri'],
            'billed_from' => $periodRange['nga'], 'billed_to' => $periodRange['deri'],
            'paid_from' => $periodRange['nga'], 'paid_to' => $periodRange['deri'],
            'remaining_from' => $periodRange['nga'], 'remaining_to' => $periodRange['deri'],
            'doctor_id' => $doctorId,
        ]);
        $doctor = $stmt->fetch();
        if (!$doctor) {
            http_response_code(404);
            $error = 'Profili i mjekut nuk u gjet.';
        }
    } catch (Throwable $exception) {
        error_log('Profili i mjekut nuk u lexua: ' . $exception->getMessage());
        $error = 'Nuk u arrit leximi i profilit të mjekut.';
    }
}

$pageTitle = $doctor ? ($doctor['emri'] . ' ' . $doctor['mbiemri']) : 'Profili i mjekut';
$activePage = 'doctors';
include __DIR__ . '/../includes/header.php';
?>
<section class="page-head">
    <div><p class="eyebrow">PROFILI I MJEKUT</p><h1><?= h($doctor ? ($doctor['emri'] . ' ' . $doctor['mbiemri']) : 'Profili i mjekut') ?></h1><p><?= h($doctor ? ($doctor['specializimi'] . ' · ' . ($doctor['reparti_emri'] ?: 'Pa repart të caktuar')) : 'Informacionet dhe statistikat e mjekut.') ?></p></div>
    <?php if ($doctor && $isAdmin): ?><div class="page-head-actions"><a class="button button-secondary" href="<?= h(APP_BASE_URL) ?>/mjeket/ndrysho.php?id=<?= h($doctor['id_mjeku']) ?>">Ndrysho profilin</a><a class="button button-secondary" href="<?= h(APP_BASE_URL) ?>/mjeket/lista.php">Lista e mjekëve</a></div><?php endif; ?>
</section>

<?php if (!$pdo instanceof PDO): ?>
    <?php include __DIR__ . '/../includes/database_notice.php'; ?>
<?php elseif ($error !== ''): ?>
    <div class="notice notice-warning" role="alert"><?= h($error) ?></div>
<?php elseif ($doctor): ?>
    <form class="search-form doctor-profile-period" method="get" action="<?= h(APP_BASE_URL) ?>/mjeket/profili.php">
        <?php if ($isAdmin): ?><input type="hidden" name="id" value="<?= h($doctor['id_mjeku']) ?>"><?php endif; ?>
        <label for="periudha">Periudha financiare</label>
        <select id="periudha" name="periudha"><?php foreach ($periodLabels as $period => $label): ?><option value="<?= h($period) ?>" <?= $periodFilter === $period ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select>
        <button class="button button-secondary" type="submit">Shfaq</button>
    </form>

    <section class="profile-summary-grid mt-section">
        <article class="content-card"><div class="card-heading"><div><p class="eyebrow">TË DHËNAT PROFESIONALE</p><h2>Informacionet</h2></div></div><dl class="detail-list">
            <div><dt>Specializimi</dt><dd><?= h($doctor['specializimi']) ?></dd></div>
            <div><dt>Reparti përgjegjës</dt><dd><?= h($doctor['reparti_emri'] ?: 'Pa repart të caktuar') ?></dd></div>
            <div><dt>Dhoma</dt><dd><?= h($doctor['nr_dhome'] ?: 'Pa dhomë të caktuar') ?></dd></div>
            <div><dt>Orari</dt><dd><?= h($doctor['orari_punes'] ?: '08:00 - 16:00') ?></dd></div>
            <div><dt>Telefoni / Email</dt><dd><?= h($doctor['telefoni'] ?: '—') ?> · <?= h($doctor['email'] ?: '—') ?></dd></div>
            <div><dt>Tarifa bazike</dt><dd><?= h(format_money($doctor['tarifa_bazike'])) ?></dd></div>
        </dl></article>
        <article class="content-card"><div class="card-heading"><div><p class="eyebrow">PERFORMANCA · <?= h($periodLabels[$periodFilter]) ?></p><h2>Terminet dhe pacientët</h2></div></div><dl class="detail-list">
            <div><dt>Pacientë të trajtuar</dt><dd class="tabular-nums"><strong><?= h($doctor['paciente_trajtuar']) ?></strong></dd></div>
            <div><dt>Vizita të përfunduara</dt><dd class="tabular-nums"><strong><?= h($doctor['termine_perfunduara']) ?></strong></dd></div>
        </dl></article>
    </section>

    <section class="kpi-grid mt-section" aria-label="Përmbledhja financiare e mjekut">
        <article class="kpi-card"><span class="kpi-label">Vlera e faturuar</span><strong class="kpi-value tabular-nums"><?= h(format_money($doctor['shuma_faturuar'])) ?></strong><span class="kpi-meta">Faturat e lidhura me terminet e mjekut</span></article>
        <article class="kpi-card"><span class="kpi-label">Paguar</span><strong class="kpi-value tabular-nums"><?= h(format_money($doctor['shuma_paguar'])) ?></strong><span class="kpi-meta">Pagesa të pranuara në periudhë</span></article>
        <article class="kpi-card"><span class="kpi-label">Mbetur</span><strong class="kpi-value tabular-nums"><?= h(format_money($doctor['shuma_mbetur'])) ?></strong><span class="kpi-meta">Balanci i papaguar</span></article>
    </section>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
