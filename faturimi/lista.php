<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_roles('admin', 'recepsionist', 'pacient', 'mjek');

$pageTitle = 'Faturimi & Financat';
$activePage = 'billing';
$isPatient = auth_user_has_role('pacient');
$isDoctor = auth_user_has_role('mjek');
$canManage = auth_user_has_role('admin', 'recepsionist');
$isAdmin = auth_user_has_role('admin');
$authUser = current_auth_user();
$patientId = (int) ($authUser['patient_id'] ?? 0);
$doctorId = (int) ($authUser['doctor_id'] ?? 0);
$patientFilter = filter_var((string) ($_GET['id_pacienti'] ?? ''), FILTER_VALIDATE_INT);
$doctorFilter = filter_var((string) ($_GET['id_mjeku'] ?? ''), FILTER_VALIDATE_INT);
$dateFrom = trim((string) ($_GET['nga'] ?? ''));
$dateTo = trim((string) ($_GET['deri'] ?? ''));
$methodFilter = trim((string) ($_GET['metoda'] ?? ''));
$paymentMethods = ['cash', 'karte', 'transferte', 'sigurim'];
if (!in_array($methodFilter, $paymentMethods, true)) { $methodFilter = ''; }
foreach (['dateFrom', 'dateTo'] as $dateVariable) {
    if ($$dateVariable !== '') {
        $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $$dateVariable);
        if (!$parsedDate || $parsedDate->format('Y-m-d') !== $$dateVariable) { $$dateVariable = ''; }
    }
}
$patients = [];
$doctors = [];

$search = trim((string) ($_GET['kerko'] ?? ''));
$statusFilter = trim((string) ($_GET['statusi'] ?? ''));
$validStatuses = ['papaguar', 'pjeserisht', 'paguar', 'anuluar'];
if ($statusFilter !== '' && !in_array($statusFilter, $validStatuses, true)) {
    $statusFilter = '';
}
$hasFilters = $search !== '' || $statusFilter !== '' || $methodFilter !== '' || $dateFrom !== '' || $dateTo !== ''
    || ($canManage && (($patientFilter !== false && $patientFilter > 0) || ($doctorFilter !== false && $doctorFilter > 0)));

$invoices = [];
$summary = ['total_fatura' => 0.0, 'total_paguar' => 0.0, 'mbetja' => 0.0, 'numri' => 0];
$flash = take_flash();

if ($pdo instanceof PDO) {
    try {
        $where = [];
        $params = [];

        if ($isPatient) {
            if ($patientId < 1) {
                $where[] = '1 = 0';
            } else {
                $where[] = 'f.id_pacienti = :patient_id';
                $params['patient_id'] = $patientId;
            }
        }
        if ($canManage && $patientFilter !== false && $patientFilter > 0) {
            $where[] = 'f.id_pacienti = :patient_filter';
            $params['patient_filter'] = $patientFilter;
        }
        if ($canManage && $doctorFilter !== false && $doctorFilter > 0) {
            $where[] = 't.id_mjeku = :doctor_filter';
            $params['doctor_filter'] = $doctorFilter;
        }
        if ($isDoctor) {
            if ($doctorId < 1) {
                $where[] = '1 = 0';
            } else {
                $where[] = 'f.id_termini IS NOT NULL AND t.id_mjeku = :doctor_id';
                $params['doctor_id'] = $doctorId;
            }
        }
        if ($statusFilter !== '') {
            $where[] = 'f.statusi = :status_filter';
            $params['status_filter'] = $statusFilter;
        }
        if ($search !== '') {
            $pattern = '%' . $search . '%';
            $where[] = '(f.nr_fatures LIKE :s_nr OR p.emri LIKE :s_emri OR p.mbiemri LIKE :s_mbiemri OR f.pershkrimi LIKE :s_desc)';
            $params += [
                's_nr' => $pattern,
                's_emri' => $pattern,
                's_mbiemri' => $pattern,
                's_desc' => $pattern,
            ];
        }
        if ($dateFrom !== '') {
            $where[] = 'f.data_fatures >= :date_from';
            $params['date_from'] = $dateFrom;
        }
        if ($dateTo !== '') {
            $where[] = 'f.data_fatures <= :date_to';
            $params['date_to'] = $dateTo;
        }
        if ($methodFilter !== '') {
            $where[] = 'EXISTS (SELECT 1 FROM pagesa px WHERE px.id_fatura = f.id_fatura AND px.metoda_pageses = :method_filter)';
            $params['method_filter'] = $methodFilter;
        }

        $sql = 'SELECT f.*, p.emri AS pacient_emri, p.mbiemri AS pacient_mbiemri, p.telefoni,
                       m.emri AS mjek_emri, m.mbiemri AS mjek_mbiemri
                FROM fatura f
                INNER JOIN pacienti p ON p.id_pacienti = f.id_pacienti
                LEFT JOIN termini t ON t.id_termini = f.id_termini
                LEFT JOIN mjeku m ON m.id_mjeku = t.id_mjeku'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY f.data_fatures DESC, f.id_fatura DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $invoices = $stmt->fetchAll();

        if ($canManage) {
            $patients = $pdo->query('SELECT id_pacienti, emri, mbiemri FROM pacienti ORDER BY emri, mbiemri')->fetchAll();
            $doctors = $pdo->query('SELECT id_mjeku, emri, mbiemri FROM mjeku ORDER BY emri, mbiemri')->fetchAll();
        }

        foreach ($invoices as $inv) {
            if ($inv['statusi'] !== 'anuluar') {
                $total = (float) $inv['shuma_totale'];
                $paid = (float) $inv['shuma_paguar'];
                $summary['total_fatura'] += $total;
                $summary['total_paguar'] += $paid;
                $summary['mbetja'] += max(0.0, $total - $paid);
            }
            $summary['numri']++;
        }
    } catch (Throwable $exception) {
        error_log('Leximi i faturave dështoi: ' . $exception->getMessage());
        $databaseError = 'Nuk u arrit leximi i faturave nga databaza.';
        $pdo = null;
    }
}

include __DIR__ . '/../includes/header.php';
?>
<section class="page-head">
    <div>
        <p class="eyebrow"><?= $isPatient ? 'FINANCAT E MIA' : ($isDoctor ? 'PAGESAT E PACIENTËVE TË MI' : 'ARKËTIMI &amp; FATURIMI') ?></p>
        <h1><?= $isPatient ? 'Faturat e mia' : ($isDoctor ? 'Pagesat e pacientëve' : 'Faturimi &amp; Financat') ?></h1>
        <p><?= $isPatient ? 'Historiku i faturave dhe pagesave tuaja në klinikë.' : ($isDoctor ? 'Faturat dhe shumat e paguara për terminet tuaja.' : 'Menaxhimi i faturave, arkëtimeve dhe shërbimeve të faturuara.') ?></p>
    </div>
    <?php if ($canManage): ?>
        <div class="page-head-actions">
            <?php if ($isAdmin): ?>
                <a class="button button-secondary" href="<?= h(APP_BASE_URL) ?>/faturimi/sherbimet.php">Katalogu i shërbimeve</a>
            <?php endif; ?>
            <a class="button button-primary" href="<?= h(APP_BASE_URL) ?>/faturimi/shto.php"><span aria-hidden="true">+</span> Krijo faturë</a>
        </div>
    <?php endif; ?>
</section>

<?php if ($flash): ?>
    <div class="notice <?= $flash['type'] === 'success' ? 'notice-success' : 'notice-warning' ?>" role="status"><?= h($flash['message']) ?></div>
<?php endif; ?>

<?php if (!$pdo instanceof PDO): ?>
    <?php include __DIR__ . '/../includes/database_notice.php'; ?>
<?php else: ?>
    <section class="kpi-grid" aria-label="Përmbledhja financiare">
        <article class="kpi-card">
            <span class="kpi-label">Fatura të listuara</span>
            <strong class="kpi-value tabular-nums"><?= h($summary['numri']) ?></strong>
            <span class="kpi-meta">Sipas filtrit aktiv</span>
        </article>
        <article class="kpi-card">
            <span class="kpi-label">Vlera e faturuar</span>
            <strong class="kpi-value tabular-nums"><?= h(format_money($summary['total_fatura'])) ?></strong>
            <span class="kpi-meta">Pa përfshirë faturat e anuluara</span>
        </article>
        <article class="kpi-card">
            <span class="kpi-label">Shuma e paguar</span>
            <strong class="kpi-value tabular-nums"><?= h(format_money($summary['total_paguar'])) ?></strong>
            <span class="kpi-meta">Pagesa të regjistruara</span>
        </article>
        <article class="kpi-card">
            <span class="kpi-label">Mbetja për pagesë</span>
            <strong class="kpi-value tabular-nums"><?= h(format_money($summary['mbetja'])) ?></strong>
            <span class="kpi-meta">Balanci i hapur</span>
        </article>
    </section>

    <section class="content-card mt-section">
        <form class="appointment-filters" action="<?= h(APP_BASE_URL) ?>/faturimi/lista.php" method="get">
            <div class="filter-field filter-search">
                <label for="kerko">Kërko</label>
                <input id="kerko" name="kerko" type="search" value="<?= h($search) ?>" placeholder="<?= $isPatient ? 'Nr. i faturës ose shënimet' : 'Nr. faturës, emri i pacientit ose përshkrimi' ?>">
            </div>
            <div class="filter-field">
                <label for="statusi">Statusi</label>
                <select id="statusi" name="statusi">
                    <option value="">Të gjitha</option>
                    <?php foreach ($validStatuses as $st): ?>
                        <option value="<?= h($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= h(invoice_status_label($st)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-field"><label for="metoda">Metoda e pagesës</label><select id="metoda" name="metoda"><option value="">Të gjitha</option><?php foreach ($paymentMethods as $method): ?><option value="<?= h($method) ?>" <?= $methodFilter === $method ? 'selected' : '' ?>><?= h(payment_method_label($method)) ?></option><?php endforeach; ?></select></div>
            <?php if ($canManage): ?>
                <div class="filter-field"><label for="filter-patient">Pacienti</label><select id="filter-patient" name="id_pacienti"><option value="">Të gjithë</option><?php foreach ($patients as $patient): ?><option value="<?= h($patient['id_pacienti']) ?>" <?= (string) $patientFilter === (string) $patient['id_pacienti'] ? 'selected' : '' ?>><?= h($patient['emri'] . ' ' . $patient['mbiemri']) ?></option><?php endforeach; ?></select></div>
                <div class="filter-field"><label for="filter-doctor">Mjeku</label><select id="filter-doctor" name="id_mjeku"><option value="">Të gjithë</option><?php foreach ($doctors as $doctor): ?><option value="<?= h($doctor['id_mjeku']) ?>" <?= (string) $doctorFilter === (string) $doctor['id_mjeku'] ? 'selected' : '' ?>><?= h($doctor['emri'] . ' ' . $doctor['mbiemri']) ?></option><?php endforeach; ?></select></div>
            <?php endif; ?>
            <div class="filter-field"><label for="nga">Nga data</label><input id="nga" name="nga" type="date" value="<?= h($dateFrom) ?>"></div>
            <div class="filter-field"><label for="deri">Deri më</label><input id="deri" name="deri" type="date" value="<?= h($dateTo) ?>"></div>
            <div class="filter-actions">
                <button class="button button-secondary" type="submit">Filtro</button>
                <?php if ($hasFilters): ?><a class="filter-clear" href="<?= h(APP_BASE_URL) ?>/faturimi/lista.php">Pastro</a><?php endif; ?>
            </div>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Nr. Faturës</th>
                        <th>Data</th>
                        <?php if (!$isPatient): ?><th>Pacienti</th><?php endif; ?>
                        <?php if ($canManage): ?><th>Mjeku</th><?php endif; ?>
                        <th>Totali</th>
                        <th>Paguar</th>
                        <th>Mbetja</th>
                        <th>Metoda</th>
                        <th>Statusi</th>
                        <?php if (!$isDoctor): ?><th class="actions-heading">Veprimet</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                <?php if ($invoices): ?>
                    <?php foreach ($invoices as $inv): ?>
                        <?php $remaining = max(0.0, (float) $inv['shuma_totale'] - (float) $inv['shuma_paguar']); ?>
                        <tr>
                            <td class="tabular-nums"><strong><?= h($inv['nr_fatures']) ?></strong></td>
                            <td class="tabular-nums"><?= h(format_date_sq($inv['data_fatures'])) ?></td>
                            <?php if (!$isPatient): ?>
                                <td>
                                    <a class="text-link" href="<?= h(APP_BASE_URL) ?>/pacientet/profili.php?id=<?= h($inv['id_pacienti']) ?>">
                                        <?= h($inv['pacient_emri'] . ' ' . $inv['pacient_mbiemri']) ?>
                                    </a>
                                </td>
                            <?php endif; ?>
                            <?php if ($canManage): ?><td><?= h($inv['mjek_emri'] ? $inv['mjek_emri'] . ' ' . $inv['mjek_mbiemri'] : '—') ?></td><?php endif; ?>
                            <td class="tabular-nums"><?= h(format_money($inv['shuma_totale'])) ?></td>
                            <td class="tabular-nums"><?= h(format_money($inv['shuma_paguar'])) ?></td>
                            <td class="tabular-nums"><strong><?= h(format_money($remaining)) ?></strong></td>
                            <td><?= h(payment_method_label($inv['metoda_pageses'] ?? null)) ?></td>
                            <td><span class="status-pill status-<?= h($inv['statusi']) ?>"><?= h(invoice_status_label($inv['statusi'])) ?></span></td>
                            <?php if (!$isDoctor): ?><td class="actions-cell"><a class="text-link" href="<?= h(APP_BASE_URL) ?>/faturimi/shiko.php?id=<?= h($inv['id_fatura']) ?>">Hap faturën</a></td><?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td class="empty-state" colspan="<?= $canManage ? 10 : 8 ?>"><?= $hasFilters ? 'Nuk u gjet faturë sipas filtrave.' : 'Nuk ka fatura të regjistruara.' ?></td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
