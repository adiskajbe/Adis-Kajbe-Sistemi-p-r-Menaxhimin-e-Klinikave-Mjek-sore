<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$user = current_auth_user();
$userId = (int) ($user['id'] ?? 0);
$pageTitle = 'Njoftimet';
$activePage = 'notifications';
$statusFilter = trim((string) ($_GET['statusi'] ?? 'te_gjitha'));
if (!in_array($statusFilter, ['te_gjitha', 'palexuara', 'lexuara'], true)) { $statusFilter = 'te_gjitha'; }
$selectedId = filter_var((string) ($_GET['id'] ?? ''), FILTER_VALIDATE_INT);
$notifications = [];
$unreadCount = 0;
$errors = [];
$flash = take_flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo instanceof PDO) {
    if (!valid_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Sesioni i formularit skadoi. Rifreskoni faqen dhe provoni përsëri.';
    } else {
        $action = trim((string) ($_POST['veprimi'] ?? ''));
        try {
            if ($action === 'lexo') {
                $notificationId = filter_var((string) ($_POST['id_njoftimi'] ?? ''), FILTER_VALIDATE_INT);
                if ($notificationId === false || $notificationId < 1) {
                    $errors[] = 'Njoftimi i zgjedhur nuk është i vlefshëm.';
                } else {
                    $update = $pdo->prepare('UPDATE njoftime SET lexuar = 1 WHERE id_njoftimi = :id AND id_perdorues = :user_id');
                    $update->execute(['id' => $notificationId, 'user_id' => $userId]);
                    set_flash('success', 'Njoftimi u shënua si i lexuar.');
                    redirect_to('/njoftimet/lista.php?statusi=' . rawurlencode($statusFilter));
                }
            } elseif ($action === 'lexo_te_gjitha') {
                $pdo->prepare('UPDATE njoftime SET lexuar = 1 WHERE id_perdorues = :user_id AND lexuar = 0')->execute(['user_id' => $userId]);
                set_flash('success', 'Të gjitha njoftimet u shënuan si të lexuara.');
                redirect_to('/njoftimet/lista.php?statusi=' . rawurlencode($statusFilter));
            } else {
                $errors[] = 'Veprimi i zgjedhur nuk është i vlefshëm.';
            }
        } catch (Throwable $exception) {
            error_log('Përditësimi i njoftimit dështoi: ' . $exception->getMessage());
            $errors[] = 'Njoftimi nuk u përditësua. Provoni përsëri.';
        }
    }
}

if ($pdo instanceof PDO) {
    try {
        $unreadQuery = $pdo->prepare('SELECT COUNT(*) FROM njoftime WHERE id_perdorues = :user_id AND lexuar = 0');
        $unreadQuery->execute(['user_id' => $userId]);
        $unreadCount = (int) $unreadQuery->fetchColumn();

        $where = ['id_perdorues = :user_id'];
        $params = ['user_id' => $userId];
        if ($statusFilter === 'palexuara') { $where[] = 'lexuar = 0'; }
        if ($statusFilter === 'lexuara') { $where[] = 'lexuar = 1'; }
        $stmt = $pdo->prepare('SELECT id_njoftimi, titulli, mesazhi, tipi, lexuar, krijuar_me FROM njoftime WHERE ' . implode(' AND ', $where) . ' ORDER BY krijuar_me DESC, id_njoftimi DESC LIMIT 100');
        $stmt->execute($params);
        $notifications = $stmt->fetchAll();
    } catch (Throwable $exception) {
        error_log('Leximi i njoftimeve dështoi: ' . $exception->getMessage());
        $databaseError = 'Nuk u arrit leximi i njoftimeve.';
        $pdo = null;
    }
}

$typeLabels = ['termin' => 'Termin', 'fature' => 'Faturë', 'kartele' => 'Kartelë mjekësore', 'sistem' => 'Sistem'];
include __DIR__ . '/../includes/header.php';
?>
<section class="page-head">
    <div><p class="eyebrow">INFORMACIONE PËR LLOGARINË</p><h1>Njoftimet</h1><p>Hapni çdo njoftim për të lexuar përmbajtjen e plotë.</p></div>
    <?php if ($unreadCount > 0 && $pdo instanceof PDO): ?><form method="post" action="<?= h(APP_BASE_URL) ?>/njoftimet/lista.php?statusi=<?= h($statusFilter) ?>"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="veprimi" value="lexo_te_gjitha"><button class="button button-secondary" type="submit">Shënoji të gjitha si të lexuara</button></form><?php endif; ?>
</section>
<?php if ($flash): ?><div class="notice notice-success" role="status"><?= h($flash['message']) ?></div><?php endif; ?>
<?php if ($errors): ?><div class="notice notice-warning" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if (!$pdo instanceof PDO): ?>
    <?php include __DIR__ . '/../includes/database_notice.php'; ?>
<?php else: ?>
    <section class="content-card">
        <form class="search-form" action="<?= h(APP_BASE_URL) ?>/njoftimet/lista.php" method="get">
            <label for="statusi">Shfaq</label>
            <select id="statusi" name="statusi"><option value="te_gjitha" <?= $statusFilter === 'te_gjitha' ? 'selected' : '' ?>>Të gjitha</option><option value="palexuara" <?= $statusFilter === 'palexuara' ? 'selected' : '' ?>>Të palexuara (<?= h($unreadCount) ?>)</option><option value="lexuara" <?= $statusFilter === 'lexuara' ? 'selected' : '' ?>>Të lexuara</option></select>
            <button class="button button-secondary" type="submit">Filtro</button>
        </form>
        <div class="notification-list">
            <?php foreach ($notifications as $notification): ?>
                <details class="notification-entry <?= (int) $notification['lexuar'] === 0 ? 'is-unread' : '' ?>" <?= $selectedId !== false && (int) $selectedId === (int) $notification['id_njoftimi'] ? 'open' : '' ?>>
                    <summary>
                        <span class="notification-entry-main"><strong><?= h($notification['titulli']) ?></strong><small><?= h($typeLabels[$notification['tipi']] ?? 'Njoftim') ?> · <?= h(format_date_sq($notification['krijuar_me'], 'd.m.Y H:i')) ?></small></span>
                        <span class="notification-entry-state"><?= (int) $notification['lexuar'] === 0 ? 'E palexuar' : 'E lexuar' ?></span>
                    </summary>
                    <div class="notification-entry-body"><p><?= nl2br(h($notification['mesazhi'])) ?></p>
                        <?php if ((int) $notification['lexuar'] === 0): ?><form method="post" action="<?= h(APP_BASE_URL) ?>/njoftimet/lista.php?statusi=<?= h($statusFilter) ?>"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="veprimi" value="lexo"><input type="hidden" name="id_njoftimi" value="<?= h($notification['id_njoftimi']) ?>"><button class="button button-secondary button-sm" type="submit">Shëno si të lexuar</button></form><?php endif; ?>
                    </div>
                </details>
            <?php endforeach; ?>
            <?php if (!$notifications): ?><p class="empty-state">Nuk ka njoftime për këtë filtër.</p><?php endif; ?>
        </div>
    </section>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
