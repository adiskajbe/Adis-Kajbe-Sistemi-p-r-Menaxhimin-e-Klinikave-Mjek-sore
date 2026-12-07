<?php
require_once __DIR__ . '/includes/bootstrap.php';
$currentUser = current_auth_user();
if ($currentUser && $currentUser['role'] === 'mjek') {
    redirect_to('/panels/doctor.php');
}
if ($currentUser && $currentUser['role'] === 'recepsionist') {
    redirect_to('/panels/receptionist.php');
}
if ($currentUser && $currentUser['role'] === 'pacient') {
    redirect_to('/panels/patient.php');
}

$pageTitle = 'Analitika & Paneli';
$activePage = 'home';
$flash = take_flash();
$periodFilter = trim((string) ($_GET['periudha'] ?? 'mujor'));
$periodLabels = ['ditore' => 'Sot', 'javore' => 'Këtë javë', 'mujor' => 'Këtë muaj', 'vjetore' => 'Këtë vit'];
if (!array_key_exists($periodFilter, $periodLabels)) { $periodFilter = 'mujor'; }
$periodRange = reporting_period_range($periodFilter);
$counts = [
    'pacienti' => 0,
    'mjeku' => 0,
    'termini_sot' => 0,
    'termini_ardhshem' => 0,
    'te_ardhura_muaj' => 0.0,
    'fatura_papaguara' => 0,
    'kartela_muaj' => 0,
    'terminet_periudhe' => 0,
    'vizita_perfunduara' => 0,
    'vlera_faturuar' => 0.0,
    'pagesa_pranuar' => 0.0,
    'borxhi' => 0.0,
    'dhoma_lira' => 0,
    'dhoma_zena' => 0,
];
$todayAppointments = [];
$unpaidInvoices = [];
$doctorRevenueRows = [];
$departmentRevenueRows = [];
$statusCounts = [
    'planifikuar' => 0,
    'konfirmuar' => 0,
    'ne_pritje' => 0,
    'perfunduar' => 0,
    'anuluar' => 0,
];
$weekdayLabels = [1 => 'Hën', 2 => 'Mar', 3 => 'Mër', 4 => 'Enj', 5 => 'Pre', 6 => 'Sht', 7 => 'Die'];
$today = new DateTimeImmutable('today');
$weekDays = [];

for ($offset = 0; $offset < 7; $offset++) {
    $date = $today->modify('+' . $offset . ' days');
    $weekDays[] = [
        'date' => $date->format('Y-m-d'),
        'label' => $weekdayLabels[(int) $date->format('N')],
        'number' => $date->format('d.m'),
        'count' => 0,
        'is_today' => $offset === 0,
    ];
}

if ($pdo instanceof PDO) {
    try {
        $counts['pacienti'] = (int) $pdo->query('SELECT COUNT(*) FROM pacienti')->fetchColumn();
        $counts['mjeku'] = (int) $pdo->query('SELECT COUNT(*) FROM mjeku')->fetchColumn();
        $counts['termini_sot'] = (int) $pdo->query(
            "SELECT COUNT(*) FROM termini
             WHERE statusi <> 'anuluar'
               AND data_ora >= CURDATE()
               AND data_ora < DATE_ADD(CURDATE(), INTERVAL 1 DAY)"
        )->fetchColumn();
        $counts['termini_ardhshem'] = (int) $pdo->query(
            "SELECT COUNT(*) FROM termini
             WHERE statusi IN ('planifikuar', 'konfirmuar', 'ne_pritje') AND data_ora >= NOW()"
        )->fetchColumn();

        $rangeParams = ['from' => $periodRange['nga'], 'to' => $periodRange['deri']];
        $periodCount = $pdo->prepare("SELECT COUNT(*) FROM termini WHERE statusi <> 'anuluar' AND data_ora >= :from AND data_ora < :to");
        $periodCount->execute($rangeParams);
        $counts['terminet_periudhe'] = (int) $periodCount->fetchColumn();
        $completedCount = $pdo->prepare("SELECT COUNT(*) FROM termini WHERE statusi = 'perfunduar' AND data_ora >= :from AND data_ora < :to");
        $completedCount->execute($rangeParams);
        $counts['vizita_perfunduara'] = (int) $completedCount->fetchColumn();

        $finance = $pdo->prepare(
            "SELECT COALESCE(SUM(shuma_totale), 0) AS billed,
                    COALESCE(SUM(GREATEST(shuma_totale - shuma_paguar, 0)), 0) AS debt
             FROM fatura WHERE statusi <> 'anuluar' AND data_fatures >= :from AND data_fatures < :to"
        );
        $finance->execute($rangeParams);
        $financeRow = $finance->fetch();
        $counts['vlera_faturuar'] = (float) $financeRow['billed'];
        $counts['borxhi'] = (float) $financeRow['debt'];
        $paidFinance = $pdo->prepare(
            "SELECT COALESCE(SUM(pg.shuma), 0) FROM pagesa pg
             INNER JOIN fatura f ON f.id_fatura = pg.id_fatura
             WHERE f.statusi <> 'anuluar' AND pg.data_pageses >= :from AND pg.data_pageses < :to"
        );
        $paidFinance->execute($rangeParams);
        $counts['pagesa_pranuar'] = (float) $paidFinance->fetchColumn();
        $counts['te_ardhura_muaj'] = $counts['pagesa_pranuar'];

        $roomStats = $pdo->query("SELECT statusi, COUNT(*) AS total FROM dhoma_klinike GROUP BY statusi")->fetchAll(PDO::FETCH_KEY_PAIR);
        $counts['dhoma_lira'] = (int) ($roomStats['e_lire'] ?? 0);
        $counts['dhoma_zena'] = (int) ($roomStats['e_zene'] ?? 0);

        $unpaidCount = $pdo->prepare(
            "SELECT COUNT(*) FROM fatura WHERE statusi IN ('papaguar', 'pjeserisht') AND data_fatures >= :from AND data_fatures < :to"
        );
        $unpaidCount->execute($rangeParams);
        $counts['fatura_papaguara'] = (int) $unpaidCount->fetchColumn();

        $ehrCount = $pdo->prepare('SELECT COUNT(*) FROM kartela_mjekesore WHERE data_vizites >= :from AND data_vizites < :to');
        $ehrCount->execute($rangeParams);
        $counts['kartela_muaj'] = (int) $ehrCount->fetchColumn();

        $revenueByDoctor = $pdo->prepare(
            "SELECT m.id_mjeku, m.emri, m.mbiemri,
                    COALESCE(i.faturuar, 0) AS faturuar, COALESCE(p.paguar, 0) AS paguar, COALESCE(i.mbetur, 0) AS mbetur
             FROM mjeku m
             LEFT JOIN (
                SELECT t.id_mjeku, SUM(f.shuma_totale) AS faturuar,
                       SUM(GREATEST(f.shuma_totale - f.shuma_paguar, 0)) AS mbetur
                FROM termini t INNER JOIN fatura f ON f.id_termini = t.id_termini
                WHERE f.statusi <> 'anuluar' AND f.data_fatures >= :invoice_from AND f.data_fatures < :invoice_to
                GROUP BY t.id_mjeku
             ) i ON i.id_mjeku = m.id_mjeku
             LEFT JOIN (
                SELECT t.id_mjeku, SUM(pg.shuma) AS paguar
                FROM pagesa pg INNER JOIN fatura f ON f.id_fatura = pg.id_fatura INNER JOIN termini t ON t.id_termini = f.id_termini
                WHERE f.statusi <> 'anuluar' AND pg.data_pageses >= :payment_from AND pg.data_pageses < :payment_to
                GROUP BY t.id_mjeku
             ) p ON p.id_mjeku = m.id_mjeku
             ORDER BY paguar DESC, m.emri"
        );
        $revenueByDoctor->execute(['invoice_from' => $periodRange['nga'], 'invoice_to' => $periodRange['deri'], 'payment_from' => $periodRange['nga'], 'payment_to' => $periodRange['deri']]);
        $doctorRevenueRows = $revenueByDoctor->fetchAll();
        $revenueByDepartment = $pdo->prepare(
            "SELECT r.id_reparti, r.emri, COALESCE(p.paguar, 0) AS paguar,
                    COALESCE(i.faturuar, 0) AS faturuar, COALESCE(i.mbetur, 0) AS mbetur
             FROM reparti r INNER JOIN mjeku m ON m.id_mjeku = r.id_mjeku
             LEFT JOIN (
                SELECT t.id_mjeku, SUM(f.shuma_totale) AS faturuar,
                       SUM(GREATEST(f.shuma_totale - f.shuma_paguar, 0)) AS mbetur
                FROM termini t INNER JOIN fatura f ON f.id_termini = t.id_termini
                WHERE f.statusi <> 'anuluar' AND f.data_fatures >= :invoice_from AND f.data_fatures < :invoice_to
                GROUP BY t.id_mjeku
             ) i ON i.id_mjeku = m.id_mjeku
             LEFT JOIN (
                SELECT t.id_mjeku, SUM(pg.shuma) AS paguar
                FROM pagesa pg INNER JOIN fatura f ON f.id_fatura = pg.id_fatura INNER JOIN termini t ON t.id_termini = f.id_termini
                WHERE f.statusi <> 'anuluar' AND pg.data_pageses >= :payment_from AND pg.data_pageses < :payment_to
                GROUP BY t.id_mjeku
             ) p ON p.id_mjeku = m.id_mjeku ORDER BY paguar DESC, r.emri"
        );
        $revenueByDepartment->execute(['invoice_from' => $periodRange['nga'], 'invoice_to' => $periodRange['deri'], 'payment_from' => $periodRange['nga'], 'payment_to' => $periodRange['deri']]);
        $departmentRevenueRows = $revenueByDepartment->fetchAll();

        $todayQuery = $pdo->query(
            'SELECT t.id_termini, t.id_pacienti, t.data_ora, t.statusi, t.lloji_vizites,
                    p.emri AS pacient_emri, p.mbiemri AS pacient_mbiemri,
                    m.emri AS mjek_emri, m.mbiemri AS mjek_mbiemri, m.specializimi
             FROM termini t
             INNER JOIN pacienti p ON p.id_pacienti = t.id_pacienti
             INNER JOIN mjeku m ON m.id_mjeku = t.id_mjeku
             WHERE t.data_ora >= CURDATE() AND t.data_ora < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
             ORDER BY t.data_ora ASC LIMIT 10'
        );
        $todayAppointments = $todayQuery->fetchAll();

        $weekQuery = $pdo->query(
            "SELECT DATE(data_ora) AS dita, COUNT(*) AS numri
             FROM termini
             WHERE statusi <> 'anuluar'
               AND data_ora >= CURDATE()
               AND data_ora < DATE_ADD(CURDATE(), INTERVAL 7 DAY)
             GROUP BY DATE(data_ora)"
        );
        $weekCounts = $weekQuery->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($weekDays as &$day) {
            $day['count'] = (int) ($weekCounts[$day['date']] ?? 0);
        }
        unset($day);

        $statusQuery = $pdo->prepare('SELECT statusi, COUNT(*) FROM termini WHERE data_ora >= :from AND data_ora < :to GROUP BY statusi');
        $statusQuery->execute($rangeParams);
        foreach ($statusQuery->fetchAll(PDO::FETCH_KEY_PAIR) as $st => $cnt) {
            if (isset($statusCounts[$st])) {
                $statusCounts[$st] = (int) $cnt;
            }
        }

        $unpaidStmt = $pdo->prepare(
            "SELECT f.id_fatura, f.nr_fatures, f.data_fatures, f.shuma_totale, f.shuma_paguar, f.statusi,
                    p.emri AS pacient_emri, p.mbiemri AS pacient_mbiemri
             FROM fatura f
             INNER JOIN pacienti p ON p.id_pacienti = f.id_pacienti
             WHERE f.statusi IN ('papaguar', 'pjeserisht') AND f.data_fatures >= :from AND f.data_fatures < :to
             ORDER BY f.data_fatures ASC, f.id_fatura DESC LIMIT 5"
        );
        $unpaidStmt->execute($rangeParams);
        $unpaidInvoices = $unpaidStmt->fetchAll();
    } catch (Throwable $exception) {
        error_log('Leximi i panelit të klinikës dështoi: ' . $exception->getMessage());
        $databaseError = 'Skema nuk duket e plotë. Importoni database/klinika_db.sql ose ekzekutoni migrimet 006 dhe 007.';
        $pdo = null;
    }
}

$weekChartJson = json_encode(array_map(static fn ($d) => [
    'label' => $d['label'],
    'sublabel' => $d['number'],
    'value' => $d['count'],
    'today' => $d['is_today'],
], $weekDays), JSON_UNESCAPED_UNICODE);

$statusChartJson = json_encode([
    ['label' => 'Planifikuar', 'value' => $statusCounts['planifikuar'], 'tone' => 'teal'],
    ['label' => 'Konfirmuar', 'value' => $statusCounts['konfirmuar'], 'tone' => 'sky'],
    ['label' => 'Në pritje', 'value' => $statusCounts['ne_pritje'], 'tone' => 'amber'],
    ['label' => 'Përfunduar', 'value' => $statusCounts['perfunduar'], 'tone' => 'emerald'],
    ['label' => 'Anuluar', 'value' => $statusCounts['anuluar'], 'tone' => 'rose'],
], JSON_UNESCAPED_UNICODE);
$doctorRevenueMax = 1.0;
foreach ($doctorRevenueRows as $doctorRevenue) { $doctorRevenueMax = max($doctorRevenueMax, (float) $doctorRevenue['paguar']); }
$departmentRevenueMax = 1.0;
foreach ($departmentRevenueRows as $departmentRevenue) { $departmentRevenueMax = max($departmentRevenueMax, (float) $departmentRevenue['paguar']); }

include __DIR__ . '/includes/header.php';
?>
<section class="page-head">
    <div>
        <p class="eyebrow">PANELI KRYESOR · <?= h($today->format('d.m.Y')) ?></p>
        <h1>Mirë se erdhe, <?= h($currentUser['username'] ?? 'Administrator') ?></h1>
        <p>Pamje e unifikuar e operacioneve klinike, termineve, kartelave EHR dhe performancës financiare.</p>
    </div>
    <div class="page-head-actions">
        <a class="button button-secondary" href="<?= h(APP_BASE_URL) ?>/pacientet/shto.php">Regjistro pacient</a>
        <a class="button button-secondary" href="<?= h(APP_BASE_URL) ?>/faturimi/shto.php">Krijo faturë</a>
        <a class="button button-primary" href="<?= h(APP_BASE_URL) ?>/terminet/shto.php"><span aria-hidden="true">+</span> Cakto termin</a>
    </div>
</section>

<form class="search-form dashboard-period-filter" method="get" action="<?= h(APP_BASE_URL) ?>/index.php">
    <label for="periudha">Periudha e raporteve</label>
    <select id="periudha" name="periudha">
        <?php foreach ($periodLabels as $key => $label): ?>
            <option value="<?= h($key) ?>" <?= $periodFilter === $key ? 'selected' : '' ?>><?= h($label) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="button button-secondary" type="submit">Apliko</button>
</form>

<?php if ($flash): ?>
    <div class="notice <?= $flash['type'] === 'success' ? 'notice-success' : 'notice-warning' ?>" role="status"><?= h($flash['message']) ?></div>
<?php endif; ?>

<?php if (!$pdo instanceof PDO): ?>
    <?php include __DIR__ . '/includes/database_notice.php'; ?>
<?php else: ?>
    <section class="kpi-grid" aria-label="Treguesit kryesorë të klinikës">
        <article class="kpi-card">
            <span class="kpi-label">Termine · <?= h($periodLabels[$periodFilter]) ?></span>
            <strong class="kpi-value tabular-nums"><?= h($counts['terminet_periudhe']) ?></strong>
            <span class="kpi-meta"><?= h($counts['termini_ardhshem']) ?> aktive në vijim</span>
        </article>
        <article class="kpi-card">
            <span class="kpi-label">Pacientë të regjistruar</span>
            <strong class="kpi-value tabular-nums"><?= h($counts['pacienti']) ?></strong>
            <span class="kpi-meta"><?= h($counts['mjeku']) ?> mjekë aktivë</span>
        </article>
        <article class="kpi-card">
            <span class="kpi-label">Vizita të përfunduara</span>
            <strong class="kpi-value tabular-nums"><?= h($counts['vizita_perfunduara']) ?></strong>
            <span class="kpi-meta">Në periudhën e zgjedhur</span>
        </article>
        <article class="kpi-card">
            <span class="kpi-label">Vlera e faturuar</span>
            <strong class="kpi-value tabular-nums"><?= h(format_money($counts['vlera_faturuar'])) ?></strong>
            <span class="kpi-meta">Në periudhën e zgjedhur</span>
        </article>
        <article class="kpi-card">
            <span class="kpi-label">Pagesa të pranuara</span>
            <strong class="kpi-value tabular-nums"><?= h(format_money($counts['pagesa_pranuar'])) ?></strong>
            <span class="kpi-meta"><?= h($counts['fatura_papaguara']) ?> fatura në pritje pagese</span>
        </article>
        <article class="kpi-card">
            <span class="kpi-label">Borxhi i pacientëve</span>
            <strong class="kpi-value tabular-nums"><?= h(format_money($counts['borxhi'])) ?></strong>
            <span class="kpi-meta">Fatura në periudhën e zgjedhur</span>
        </article>
        <article class="kpi-card">
            <span class="kpi-label">Dhoma të lira</span>
            <strong class="kpi-value tabular-nums"><?= h($counts['dhoma_lira']) ?></strong>
            <span class="kpi-meta"><?= h($counts['dhoma_zena']) ?> të zëna</span>
        </article>
        <article class="kpi-card">
            <span class="kpi-label">Kartela EHR</span>
            <strong class="kpi-value tabular-nums"><?= h($counts['kartela_muaj']) ?></strong>
            <span class="kpi-meta">Të dokumentuara në periudhë</span>
        </article>
    </section>

    <section class="analytics-grid" aria-label="Analitikat vizuale">
        <article class="content-card">
            <div class="card-heading">
                <div><p class="eyebrow">7 DITËT E ARDHSHME</p><h2>Ngarkesa ditore e termineve</h2></div>
                <a class="text-link" href="<?= h(APP_BASE_URL) ?>/terminet/lista.php?pamja=java">Kalendari javor →</a>
            </div>
            <div class="chart-host" data-bar-chart="<?= h($weekChartJson) ?>"></div>
        </article>

        <article class="content-card">
            <div class="card-heading">
                <div><p class="eyebrow">SHPËRNDARJA</p><h2>Statusi i termineve</h2></div>
                <a class="text-link" href="<?= h(APP_BASE_URL) ?>/terminet/lista.php">Lista e plotë →</a>
            </div>
            <div class="chart-host" data-status-chart="<?= h($statusChartJson) ?>"></div>
        </article>
    </section>

    <section class="dashboard-split">
        <article class="content-card">
            <div class="card-heading">
                <div><p class="eyebrow">PERFORMANCA FINANCIARE</p><h2>Arkëtimet sipas mjekut</h2></div>
                <a class="text-link" href="<?= h(APP_BASE_URL) ?>/mjeket/lista.php?periudha=<?= h($periodFilter) ?>">Filtrimi i mjekëve →</a>
            </div>
            <div class="finance-chart" role="list" aria-label="Arkëtimet sipas mjekut">
                <?php foreach ($doctorRevenueRows as $doctorRevenue): ?>
                    <div class="finance-chart-row" role="listitem">
                        <div class="finance-chart-label"><a class="text-link" href="<?= h(APP_BASE_URL) ?>/mjeket/profili.php?id=<?= h($doctorRevenue['id_mjeku']) ?>"><?= h($doctorRevenue['emri'] . ' ' . $doctorRevenue['mbiemri']) ?></a><strong><?= h(format_money($doctorRevenue['paguar'])) ?> / <?= h(format_money($doctorRevenue['faturuar'])) ?></strong></div>
                        <progress max="<?= h($doctorRevenueMax) ?>" value="<?= h($doctorRevenue['paguar']) ?>" aria-label="<?= h($doctorRevenue['emri'] . ' ' . $doctorRevenue['mbiemri'] . ': paguar ' . format_money($doctorRevenue['paguar'])) ?>"></progress>
                        <small class="muted">Mbetur <?= h(format_money($doctorRevenue['mbetur'])) ?></small>
                    </div>
                <?php endforeach; ?>
                <?php if (!$doctorRevenueRows): ?><p class="empty-state">Nuk ka mjekë të regjistruar.</p><?php endif; ?>
            </div>
        </article>
        <article class="content-card">
            <div class="card-heading">
                <div><p class="eyebrow">ORGANIZIMI I KLINIKËS</p><h2>Raportet sipas repartit</h2></div>
                <a class="text-link" href="<?= h(APP_BASE_URL) ?>/repartet/lista.php">Menaxho repartet →</a>
            </div>
            <div class="finance-chart" role="list" aria-label="Arkëtimet sipas repartit">
                <?php foreach ($departmentRevenueRows as $departmentRevenue): ?>
                    <div class="finance-chart-row" role="listitem">
                        <div class="finance-chart-label"><strong><?= h($departmentRevenue['emri']) ?></strong><strong><?= h(format_money($departmentRevenue['paguar'])) ?> / <?= h(format_money($departmentRevenue['faturuar'])) ?></strong></div>
                        <progress max="<?= h($departmentRevenueMax) ?>" value="<?= h($departmentRevenue['paguar']) ?>" aria-label="<?= h($departmentRevenue['emri'] . ': paguar ' . format_money($departmentRevenue['paguar'])) ?>"></progress>
                        <small class="muted">Mbetur <?= h(format_money($departmentRevenue['mbetur'])) ?></small>
                    </div>
                <?php endforeach; ?>
                <?php if (!$departmentRevenueRows): ?><p class="empty-state">Shtoni repart dhe caktoni mjek përgjegjës.</p><?php endif; ?>
            </div>
        </article>
    </section>

    <section class="dashboard-split">
        <article class="content-card">
            <div class="card-heading">
                <div><p class="eyebrow">AGJENDA E SOTME</p><h2>Terminet e ditës</h2></div>
                <a class="text-link" href="<?= h(APP_BASE_URL) ?>/terminet/lista.php">Menaxho →</a>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Ora</th><th>Pacienti</th><th>Mjeku &amp; Lloji</th><th>Statusi</th><th class="actions-heading">Veprime</th></tr></thead>
                    <tbody>
                    <?php foreach ($todayAppointments as $appointment): ?>
                        <tr>
                            <td class="tabular-nums"><strong><?= h(format_date_sq($appointment['data_ora'], 'H:i')) ?></strong></td>
                            <td>
                                <a class="text-link" href="<?= h(APP_BASE_URL) ?>/pacientet/profili.php?id=<?= h($appointment['id_pacienti']) ?>">
                                    <?= h($appointment['pacient_emri'] . ' ' . $appointment['pacient_mbiemri']) ?>
                                </a>
                            </td>
                            <td>
                                <strong><?= h($appointment['mjek_emri'] . ' ' . $appointment['mjek_mbiemri']) ?></strong>
                                <small class="muted"><?= h($appointment['lloji_vizites'] ?: $appointment['specializimi']) ?></small>
                            </td>
                            <td><span class="status-pill status-<?= h($appointment['statusi']) ?>"><?= h(appointment_status_label($appointment['statusi'])) ?></span></td>
                            <td class="actions-cell">
                                <a class="text-link" href="<?= h(APP_BASE_URL) ?>/kartela/shto.php?id_pacienti=<?= h($appointment['id_pacienti']) ?>&id_termini=<?= h($appointment['id_termini']) ?>">EHR</a>
                                <a class="text-link" href="<?= h(APP_BASE_URL) ?>/faturimi/shto.php?id_pacienti=<?= h($appointment['id_pacienti']) ?>&id_termini=<?= h($appointment['id_termini']) ?>">Faturë</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$todayAppointments): ?>
                        <tr><td class="empty-state" colspan="5">Nuk ka termine të regjistruara për ditën e sotme.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </article>

        <article class="content-card">
            <div class="card-heading">
                <div><p class="eyebrow">FINANCAT</p><h2>Fatura në pritje</h2></div>
                <a class="text-link" href="<?= h(APP_BASE_URL) ?>/faturimi/lista.php">Të gjitha →</a>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Fatura</th><th>Pacienti</th><th>Mbetja</th><th>Statusi</th></tr></thead>
                    <tbody>
                    <?php foreach ($unpaidInvoices as $inv): ?>
                        <?php $remaining = max(0, (float) $inv['shuma_totale'] - (float) $inv['shuma_paguar']); ?>
                        <tr>
                            <td class="tabular-nums"><a class="text-link" href="<?= h(APP_BASE_URL) ?>/faturimi/shiko.php?id=<?= h($inv['id_fatura']) ?>"><?= h($inv['nr_fatures']) ?></a><small class="muted"><?= h(format_date_sq($inv['data_fatures'])) ?></small></td>
                            <td><?= h($inv['pacient_emri'] . ' ' . $inv['pacient_mbiemri']) ?></td>
                            <td class="tabular-nums"><strong><?= h(format_money($remaining)) ?></strong></td>
                            <td><span class="status-pill status-<?= h($inv['statusi']) ?>"><?= h(invoice_status_label($inv['statusi'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$unpaidInvoices): ?>
                        <tr><td class="empty-state" colspan="4">Nuk ka fatura të papaguara.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </article>
    </section>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
