<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_roles('admin', 'recepsionist');

$pageTitle = 'Bisedat e pacientëve';
$activePage = 'conversations';
$user = current_auth_user();
$statusFilter = trim((string) ($_GET['statusi'] ?? 'hapur'));
if (!in_array($statusFilter, ['hapur', 'mbyllur'], true)) { $statusFilter = 'hapur'; }
$selectedId = filter_var((string) ($_GET['id'] ?? ''), FILTER_VALIDATE_INT);
$conversations = [];
$conversation = null;
$messages = [];
$errors = [];
$flash = take_flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo instanceof PDO) {
    if (!valid_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Sesioni i formularit skadoi. Provoni përsëri.';
    } else {
        $conversationId = filter_var((string) ($_POST['id_biseda'] ?? ''), FILTER_VALIDATE_INT);
        $action = trim((string) ($_POST['veprimi'] ?? ''));
        try {
            if ($conversationId === false || $conversationId < 1) {
                $errors[] = 'Biseda e zgjedhur nuk është e vlefshme.';
            } elseif ($action === 'pergjigju') {
                $message = trim((string) ($_POST['mesazhi'] ?? ''));
                if ($message === '' || mb_strlen($message, 'UTF-8') > 2000) {
                    $errors[] = 'Shkruani përgjigje deri në 2000 karaktere.';
                } else {
                    $pdo->beginTransaction();
                    $lock = $pdo->prepare("SELECT statusi FROM biseda WHERE id_biseda = :id FOR UPDATE");
                    $lock->execute(['id' => $conversationId]);
                    if ($lock->fetchColumn() !== 'hapur') {
                        $pdo->rollBack();
                        $errors[] = 'Biseda është mbyllur dhe nuk pranon përgjigje.';
                    } else {
                        $insert = $pdo->prepare("INSERT INTO biseda_mesazhe (id_biseda, id_perdorues, roli_derguesit, mesazhi) VALUES (:conversation_id, :user_id, 'recepsionist', :message)");
                        $insert->execute(['conversation_id' => $conversationId, 'user_id' => (int) ($user['id'] ?? 0) ?: null, 'message' => $message]);
                        $pdo->prepare('UPDATE biseda SET kerkon_recepcionista = 0, perditesuar_me = NOW() WHERE id_biseda = :id')->execute(['id' => $conversationId]);
                        $pdo->commit();
                        set_flash('success', 'Përgjigjja u dërgua te pacienti.');
                        redirect_to('/bisedat/lista.php?statusi=hapur&id=' . $conversationId);
                    }
                }
            } elseif ($action === 'mbyll') {
                $close = $pdo->prepare("UPDATE biseda SET statusi = 'mbyllur', kerkon_recepcionista = 0, mbyllur_me = NOW(), perditesuar_me = NOW() WHERE id_biseda = :id AND statusi = 'hapur'");
                $close->execute(['id' => $conversationId]);
                set_flash('success', 'Biseda u mbyll. Historiku u ruajt.');
                redirect_to('/bisedat/lista.php?statusi=mbyllur&id=' . $conversationId);
            } else {
                $errors[] = 'Veprimi nuk është i vlefshëm.';
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            error_log('Menaxhimi i bisedës dështoi: ' . $exception->getMessage());
            $errors[] = 'Përgjigjja nuk u ruajt. Provoni përsëri.';
        }
    }
}

if ($pdo instanceof PDO) {
    try {
        $list = $pdo->prepare(
            'SELECT b.id_biseda, b.statusi, b.kerkon_recepcionista, b.perditesuar_me,
                    p.id_pacienti, p.emri, p.mbiemri,
                    (SELECT bm.mesazhi FROM biseda_mesazhe bm WHERE bm.id_biseda = b.id_biseda ORDER BY bm.id_mesazhi DESC LIMIT 1) AS mesazhi_fundit
             FROM biseda b INNER JOIN pacienti p ON p.id_pacienti = b.id_pacienti
             WHERE b.statusi = :status ORDER BY b.kerkon_recepcionista DESC, b.perditesuar_me DESC'
        );
        $list->execute(['status' => $statusFilter]);
        $conversations = $list->fetchAll();
        if ($selectedId !== false && $selectedId > 0) {
            $detail = $pdo->prepare('SELECT b.*, p.id_pacienti, p.emri, p.mbiemri FROM biseda b INNER JOIN pacienti p ON p.id_pacienti = b.id_pacienti WHERE b.id_biseda = :id');
            $detail->execute(['id' => $selectedId]);
            $conversation = $detail->fetch();
            if ($conversation) {
                $messageStmt = $pdo->prepare('SELECT bm.*, u.username FROM biseda_mesazhe bm LEFT JOIN perdorues u ON u.id_perdorues = bm.id_perdorues WHERE bm.id_biseda = :id ORDER BY bm.id_mesazhi ASC');
                $messageStmt->execute(['id' => $selectedId]);
                $messages = $messageStmt->fetchAll();
            }
        }
    } catch (Throwable $exception) {
        error_log('Leximi i bisedave dështoi: ' . $exception->getMessage());
        $databaseError = 'Nuk u arrit leximi i bisedave. Ekzekutoni migrimin 007.';
        $pdo = null;
    }
}

include __DIR__ . '/../includes/header.php';
?>
<section class="page-head"><div><p class="eyebrow">SHËRBIMI I PACIENTIT</p><h1>Bisedat</h1><p>Përgjigjuni pyetjeve të pacientëve, shihni historikun dhe mbyllni bisedat e përfunduara.</p></div></section>
<?php if ($flash): ?><div class="notice notice-success" role="status"><?= h($flash['message']) ?></div><?php endif; ?>
<?php if ($errors): ?><div class="notice notice-warning" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if (!$pdo instanceof PDO): ?><?php include __DIR__ . '/../includes/database_notice.php'; ?><?php else: ?>
    <section class="content-card">
        <form class="search-form" action="<?= h(APP_BASE_URL) ?>/bisedat/lista.php" method="get"><label for="statusi">Bisedat</label><select id="statusi" name="statusi"><option value="hapur" <?= $statusFilter === 'hapur' ? 'selected' : '' ?>>Të hapura</option><option value="mbyllur" <?= $statusFilter === 'mbyllur' ? 'selected' : '' ?>>Historiku i mbyllura</option></select><button class="button button-secondary" type="submit">Shfaq</button></form>
        <div class="table-wrap"><table><thead><tr><th>Pacienti</th><th>Mesazhi i fundit</th><th>Përditësuar</th><th>Statusi</th><th></th></tr></thead><tbody>
        <?php foreach ($conversations as $item): ?><tr><td><a class="text-link" href="<?= h(APP_BASE_URL) ?>/pacientet/profili.php?id=<?= h($item['id_pacienti']) ?>"><?= h($item['emri'] . ' ' . $item['mbiemri']) ?></a></td><td><?= h(mb_strimwidth((string) $item['mesazhi_fundit'], 0, 100, '…', 'UTF-8')) ?><?= (int) $item['kerkon_recepcionista'] === 1 ? ' <strong>· Kërkon përgjigje</strong>' : '' ?></td><td class="tabular-nums"><?= h(format_date_sq($item['perditesuar_me'], 'd.m.Y H:i')) ?></td><td><span class="status-pill <?= $item['statusi'] === 'hapur' ? 'queue-status-ne_pritje' : 'queue-status-perfunduar' ?>"><?= $item['statusi'] === 'hapur' ? 'Hapur' : 'Mbyllur' ?></span></td><td><a class="button button-secondary button-sm" href="<?= h(APP_BASE_URL) ?>/bisedat/lista.php?statusi=<?= h($statusFilter) ?>&amp;id=<?= h($item['id_biseda']) ?>">Hap</a></td></tr><?php endforeach; ?>
        <?php if (!$conversations): ?><tr><td class="empty-state" colspan="5"><?= $statusFilter === 'hapur' ? 'Nuk ka biseda të hapura.' : 'Nuk ka biseda të mbyllura.' ?></td></tr><?php endif; ?>
        </tbody></table></div>
    </section>

    <?php if ($conversation): ?>
    <section class="content-card mt-section">
        <div class="card-heading"><div><p class="eyebrow">Biseda #<?= h($conversation['id_biseda']) ?></p><h2><?= h($conversation['emri'] . ' ' . $conversation['mbiemri']) ?></h2></div><span class="status-pill <?= $conversation['statusi'] === 'hapur' ? 'queue-status-ne_pritje' : 'status-anuluar' ?>"><?= $conversation['statusi'] === 'hapur' ? 'Hapur' : 'Mbyllur' ?></span></div>
        <div class="conversation-history" aria-live="polite">
            <?php foreach ($messages as $message): ?>
                <article class="conversation-message conversation-<?= h($message['roli_derguesit']) ?>"><strong><?= h($message['roli_derguesit'] === 'pacient' ? 'Pacienti' : ($message['roli_derguesit'] === 'bot' ? 'Asistenti automatik' : 'Recepsioni')) ?></strong><p><?= nl2br(h($message['mesazhi'])) ?></p><small class="muted"><?= h(format_date_sq($message['krijuar_me'], 'd.m.Y H:i')) ?></small></article>
            <?php endforeach; ?>
            <?php if (!$messages): ?><p class="empty-state">Biseda nuk ka ende mesazhe.</p><?php endif; ?>
        </div>
        <?php if ($conversation['statusi'] === 'hapur'): ?>
            <form class="form-grid mt-section" method="post" action="<?= h(APP_BASE_URL) ?>/bisedat/lista.php?statusi=hapur&amp;id=<?= h($conversation['id_biseda']) ?>"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="veprimi" value="pergjigju"><input type="hidden" name="id_biseda" value="<?= h($conversation['id_biseda']) ?>"><div class="form-field form-field-full"><label for="mesazhi">Përgjigjja</label><textarea id="mesazhi" name="mesazhi" maxlength="2000" rows="3" required></textarea></div><div class="form-actions form-field-full"><button class="button button-primary" type="submit">Dërgo përgjigjen</button></div></form>
            <form class="inline-form mt-section" method="post" action="<?= h(APP_BASE_URL) ?>/bisedat/lista.php?statusi=hapur" data-confirm="A dëshironi ta mbyllni këtë bisedë?"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="veprimi" value="mbyll"><input type="hidden" name="id_biseda" value="<?= h($conversation['id_biseda']) ?>"><button class="button button-secondary button-sm" type="submit">Mbyll bisedën</button></form>
        <?php endif; ?>
    </section>
    <?php endif; ?>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
