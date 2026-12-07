<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_roles('admin', 'recepsionist');

$pageTitle = 'Radha e pacientëve';
$activePage = 'queue';
$selectedDate = trim((string) ($_GET['data'] ?? date('Y-m-d')));
$parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $selectedDate);
if (!$parsedDate || $parsedDate->format('Y-m-d') !== $selectedDate) { $selectedDate = date('Y-m-d'); }
$queueRows = [];
$errors = [];
$flash = take_flash();
$queueStatuses = ['ne_pritje' => 'Në pritje', 'ne_kontroll' => 'Në kontroll', 'perfunduar' => 'Përfunduar', 'anuluar' => 'Anuluar'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo instanceof PDO) {
    if (!valid_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Sesioni i formularit skadoi. Provoni përsëri.';
    } else {
        $appointmentId = filter_var((string) ($_POST['id_termini'] ?? ''), FILTER_VALIDATE_INT);
        $action = trim((string) ($_POST['veprimi'] ?? ''));
        try {
            if ($appointmentId === false || $appointmentId < 1) {
                $errors[] = 'Zgjidhni një termin të vlefshëm.';
            } elseif ($action === 'ardhja') {
                $pdo->beginTransaction();
                $appointment = $pdo->prepare("SELECT id_termini FROM termini WHERE id_termini = :id AND statusi <> 'anuluar' FOR UPDATE");
                $appointment->execute(['id' => $appointmentId]);
                if (!$appointment->fetchColumn()) {
                    $pdo->rollBack();
                    $errors[] = 'Termini nuk u gjet ose është anuluar.';
                } else {
                    $upsert = $pdo->prepare(
                        "INSERT INTO pritja_pacientit (id_termini, statusi, ardhur_me, filluar_kontrolli, perfunduar_me)
                         VALUES (:id, 'ne_pritje', NOW(), NULL, NULL)
                         ON DUPLICATE KEY UPDATE statusi = 'ne_pritje', ardhur_me = NOW(), filluar_kontrolli = NULL, perfunduar_me = NULL"
                    );
                    $upsert->execute(['id' => $appointmentId]);
                    $pdo->prepare("UPDATE termini SET statusi = 'ne_pritje' WHERE id_termini = :id AND statusi <> 'anuluar'")->execute(['id' => $appointmentId]);
                    $pdo->commit();
                    set_flash('success', 'Ardhja e pacientit u regjistrua në radhë.');
                    redirect_to('/terminet/pritja.php?data=' . rawurlencode($selectedDate));
                }
            } elseif ($action === 'status') {
                $newStatus = trim((string) ($_POST['statusi'] ?? ''));
                if (!array_key_exists($newStatus, $queueStatuses)) {
                    $errors[] = 'Statusi i radhës nuk është i vlefshëm.';
                } else {
                    $pdo->beginTransaction();
                    $queue = $pdo->prepare('SELECT id_radha, statusi FROM pritja_pacientit WHERE id_termini = :id FOR UPDATE');
                    $queue->execute(['id' => $appointmentId]);
                    $queueRecord = $queue->fetch();
                    if (!$queueRecord) {
                        $pdo->rollBack();
                        $errors[] = 'Regjistroni fillimisht ardhjen e pacientit.';
                    } else {
                        $startAt = $newStatus === 'ne_kontroll' ? date('Y-m-d H:i:s') : null;
                        $finishAt = $newStatus === 'perfunduar' ? date('Y-m-d H:i:s') : null;
                        $update = $pdo->prepare('UPDATE pritja_pacientit SET statusi = :status, filluar_kontrolli = COALESCE(:start_at, filluar_kontrolli), perfunduar_me = :finish_at WHERE id_termini = :id');
                        $update->execute(['status' => $newStatus, 'start_at' => $startAt, 'finish_at' => $finishAt, 'id' => $appointmentId]);
                        if ($newStatus === 'perfunduar') {
                            $pdo->prepare("UPDATE termini SET statusi = 'perfunduar' WHERE id_termini = :id")->execute(['id' => $appointmentId]);
                        } elseif ($newStatus === 'anuluar') {
                            $pdo->prepare("UPDATE termini SET statusi = 'anuluar' WHERE id_termini = :id")->execute(['id' => $appointmentId]);
                        } elseif ($newStatus === 'ne_pritje') {
                            $pdo->prepare("UPDATE termini SET statusi = 'ne_pritje' WHERE id_termini = :id AND statusi <> 'anuluar'")->execute(['id' => $appointmentId]);
                        }
                        $pdo->commit();
                        set_flash('success', 'Statusi i radhës u përditësua.');
                        redirect_to('/terminet/pritja.php?data=' . rawurlencode($selectedDate));
                    }
                }
            } else {
                $errors[] = 'Veprimi nuk është i vlefshëm.';
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            error_log('Përditësimi i radhës dështoi: ' . $exception->getMessage());
            $errors[] = 'Radha nuk u përditësua. Provoni përsëri.';
        }
    }
}

if ($pdo instanceof PDO) {
    try {
        $stmt = $pdo->prepare(
            'SELECT t.id_termini, t.data_ora, t.statusi AS statusi_terminit, t.lloji_vizites,
                    p.id_pacienti, p.emri AS pacient_emri, p.mbiemri AS pacient_mbiemri,
                    m.emri AS mjek_emri, m.mbiemri AS mjek_mbiemri,
                    q.id_radha, q.statusi AS statusi_radha, q.ardhur_me
             FROM termini t
             INNER JOIN pacienti p ON p.id_pacienti = t.id_pacienti
             INNER JOIN mjeku m ON m.id_mjeku = t.id_mjeku
             LEFT JOIN pritja_pacientit q ON q.id_termini = t.id_termini
             WHERE t.data_ora >= :start_at AND t.data_ora < DATE_ADD(:end_at, INTERVAL 1 DAY)
             ORDER BY CASE WHEN q.statusi = \'ne_kontroll\' THEN 0 WHEN q.statusi = \'ne_pritje\' THEN 1 ELSE 2 END, q.ardhur_me, t.data_ora'
        );
        $stmt->execute(['start_at' => $selectedDate, 'end_at' => $selectedDate]);
        $queueRows = $stmt->fetchAll();
    } catch (Throwable $exception) {
        error_log('Leximi i radhës dështoi: ' . $exception->getMessage());
        $databaseError = 'Nuk u arrit leximi i radhës. Ekzekutoni migrimin 007.';
        $pdo = null;
    }
}

include __DIR__ . '/../includes/header.php';
?>
<section class="page-head"><div><p class="eyebrow">RECEPSIONI</p><h1>Radha e pacientëve</h1><p>Regjistroni ardhjen dhe ndiqni hyrjen e pacientëve në kontroll.</p></div></section>
<?php if ($flash): ?><div class="notice notice-success" role="status"><?= h($flash['message']) ?></div><?php endif; ?>
<?php if ($errors): ?><div class="notice notice-warning" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if (!$pdo instanceof PDO): ?><?php include __DIR__ . '/../includes/database_notice.php'; ?><?php else: ?>
<section class="content-card">
    <form class="search-form" method="get" action="<?= h(APP_BASE_URL) ?>/terminet/pritja.php"><label for="data">Data</label><input id="data" type="date" name="data" value="<?= h($selectedDate) ?>"><button class="button button-secondary" type="submit">Shfaq</button></form>
    <div class="table-wrap"><table>
        <thead><tr><th>Ora / Ardhja</th><th>Pacienti</th><th>Mjeku</th><th>Termini</th><th>Statusi i radhës</th><th>Veprimi</th></tr></thead>
        <tbody><?php foreach ($queueRows as $row): ?>
            <tr>
                <td class="tabular-nums"><strong><?= h(format_date_sq($row['data_ora'], 'H:i')) ?></strong><small class="muted"><?= $row['ardhur_me'] ? 'Ardhur: ' . h(format_date_sq($row['ardhur_me'], 'H:i')) : 'Nuk është regjistruar ardhja' ?></small></td>
                <td><a class="text-link" href="<?= h(APP_BASE_URL) ?>/pacientet/profili.php?id=<?= h($row['id_pacienti']) ?>"><?= h($row['pacient_emri'] . ' ' . $row['pacient_mbiemri']) ?></a></td>
                <td><?= h($row['mjek_emri'] . ' ' . $row['mjek_mbiemri']) ?></td>
                <td><?= h($row['lloji_vizites']) ?></td>
                <td><?php if ($row['statusi_radha']): ?><span class="status-pill queue-status-<?= h($row['statusi_radha']) ?>"><?= h($queueStatuses[$row['statusi_radha']]) ?></span><?php else: ?><span class="muted">Pa ardhje</span><?php endif; ?></td>
                <td>
                    <?php if (!$row['id_radha']): ?>
                        <form class="inline-form" method="post" action="<?= h(APP_BASE_URL) ?>/terminet/pritja.php?data=<?= h($selectedDate) ?>"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="id_termini" value="<?= h($row['id_termini']) ?>"><input type="hidden" name="veprimi" value="ardhja"><button class="button button-primary button-sm" type="submit">Regjistro ardhjen</button></form>
                    <?php else: ?>
                        <form class="queue-status-form" method="post" action="<?= h(APP_BASE_URL) ?>/terminet/pritja.php?data=<?= h($selectedDate) ?>"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="id_termini" value="<?= h($row['id_termini']) ?>"><input type="hidden" name="veprimi" value="status"><select name="statusi" aria-label="Statusi i radhës për <?= h($row['pacient_emri'] . ' ' . $row['pacient_mbiemri']) ?>"><?php foreach ($queueStatuses as $status => $label): ?><option value="<?= h($status) ?>" <?= $row['statusi_radha'] === $status ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select><button class="button button-secondary button-sm" type="submit">Ruaj</button></form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?><?php if (!$queueRows): ?><tr><td class="empty-state" colspan="6">Nuk ka termine për këtë datë.</td></tr><?php endif; ?></tbody>
    </table></div>
</section>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
