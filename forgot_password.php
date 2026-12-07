<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/email.php';

$sent = false;
$formError = '';
$email = (string) ($_SESSION['password_reset_email'] ?? '');
$step = $email !== '' ? 'verify' : 'request';
$codeExpired = !empty($_SESSION['password_reset_expires_at'])
    && (int) $_SESSION['password_reset_expires_at'] < time();

if (($_GET['new_email'] ?? '') === '1') {
    unset(
        $_SESSION['password_reset_email'],
        $_SESSION['password_reset_user_id'],
        $_SESSION['password_reset_expires_at']
    );
    $email = '';
    $step = 'request';
    $codeExpired = false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!valid_csrf_token($_POST['csrf_token'] ?? null)) {
        $formError = 'Kërkesa nuk u verifikua. Rifreskojeni faqen dhe provoni përsëri.';
    } elseif (($_POST['action'] ?? '') === 'request_code') {
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            $formError = 'Shkruani një adresë email të vlefshme.';
            $step = 'request';
        } elseif (!$pdo instanceof PDO) {
            $formError = 'Databaza nuk është e disponueshme. Aktivizoni MySQL dhe provoni përsëri.';
            $step = 'request';
        } elseif (!clinic_email_is_configured()) {
            $formError = 'Plotësoni APP_SMTP_USERNAME, APP_SMTP_PASSWORD dhe APP_MAIL_FROM në skedarin .env për të dërguar kodin.';
            $step = 'request';
        } else {
            $previousEmail = (string) ($_SESSION['password_reset_email'] ?? '');
            $_SESSION['password_reset_email'] = $email;
            if (!hash_equals($previousEmail, $email)) {
                unset($_SESSION['password_reset_user_id'], $_SESSION['password_reset_expires_at']);
            }
            $step = 'verify';
            try {
                $requestIdentity = 'password-reset-request:' . $email;
                $requestIp = 'password-reset-request:' . auth_client_ip();
                $lookup = $pdo->prepare(
                    'SELECT id_perdorues, email FROM perdorues
                     WHERE email = :email AND is_active = 1 LIMIT 1'
                );
                $lookup->execute(['email' => $email]);
                $user = $lookup->fetch();
                if ($user) {
                    $userId = (int) $user['id_perdorues'];
                    $codeIdentity = 'password-reset-code:' . $userId;
                    $codeIp = 'password-reset-code:' . auth_client_ip();
                    $recentCode = $pdo->prepare(
                        'SELECT id_reset_token, GREATEST(TIMESTAMPDIFF(SECOND, CURRENT_TIMESTAMP, expires_at), 0) AS seconds_left
                         FROM password_reset_tokens
                         WHERE id_perdorues = :user_id AND used_at IS NULL AND expires_at > CURRENT_TIMESTAMP
                           AND created_at > DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 60 SECOND)
                         ORDER BY id_reset_token DESC LIMIT 1'
                    );
                    $recentCode->execute(['user_id' => $userId]);
                    $activeCode = $recentCode->fetch();
                    if ($activeCode) {
                        $_SESSION['password_reset_user_id'] = $userId;
                        $_SESSION['password_reset_expires_at'] = time() + (int) $activeCode['seconds_left'];
                    }

                    $isRateLimited = login_is_rate_limited($pdo, $requestIdentity, $requestIp)
                        || login_is_rate_limited($pdo, $codeIdentity, $codeIp);
                    if (!$isRateLimited && !$activeCode) {
                        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                        $pdo->beginTransaction();
                        $pdo->prepare('DELETE FROM password_reset_tokens WHERE id_perdorues = :user_id')
                            ->execute(['user_id' => $userId]);
                        $insert = $pdo->prepare(
                            'INSERT INTO password_reset_tokens (id_perdorues, token_hash, expires_at)
                             VALUES (:user_id, :token_hash, DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 10 MINUTE))'
                        );
                        $insert->execute([
                            'user_id' => $userId,
                            'token_hash' => hash('sha256', $code),
                        ]);
                        $resetCodeId = (int) $pdo->lastInsertId();
                        $pdo->commit();

                        try {
                            send_clinic_verification_code((string) $user['email'], $code);
                        } catch (Throwable $mailException) {
                            $deleteCode = $pdo->prepare('DELETE FROM password_reset_tokens WHERE id_reset_token = :id');
                            $deleteCode->execute(['id' => $resetCodeId]);
                            throw $mailException;
                        }

                        $_SESSION['password_reset_user_id'] = $userId;
                        $_SESSION['password_reset_expires_at'] = time() + 600;
                        try {
                            record_failed_login($pdo, $requestIdentity, $requestIp);
                        } catch (Throwable $rateException) {
                            error_log('Kufizimi i kërkesave për kod email nuk u ruajt.');
                        }
                    } elseif ($isRateLimited && !$activeCode) {
                        unset($_SESSION['password_reset_user_id'], $_SESSION['password_reset_expires_at']);
                        $formError = 'U arrit kufiri i kërkesave ose provave. Prisni 15 minuta para se të kërkoni një kod të ri.';
                    } elseif ($isRateLimited) {
                        $formError = 'Prisni 15 minuta para se të provoni një kod tjetër.';
                    }
                }
                $sent = true;
                $codeExpired = false;
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Dërgimi i kodit për rivendosjen e fjalëkalimit dështoi: ' . $exception->getMessage());
                unset(
                    $_SESSION['password_reset_email'],
                    $_SESSION['password_reset_user_id'],
                    $_SESSION['password_reset_expires_at']
                );
                $formError = 'Email-i nuk u dërgua. Kontrolloni cilësimet SMTP dhe provoni përsëri.';
                $step = 'request';
            }
        }
    } elseif (($_POST['action'] ?? '') === 'verify_code') {
        $email = (string) ($_SESSION['password_reset_email'] ?? '');
        $step = $email !== '' ? 'verify' : 'request';
        $code = trim((string) ($_POST['code'] ?? ''));
        $userId = (int) ($_SESSION['password_reset_user_id'] ?? 0);
        if ($step !== 'verify') {
            $formError = 'Kërkoni fillimisht një kod verifikimi.';
        } elseif (!$pdo instanceof PDO) {
            $formError = 'Databaza nuk është e disponueshme. Provoni përsëri më vonë.';
        } elseif (!preg_match('/^[0-9]{6}$/', $code) || $userId < 1) {
            $formError = 'Kodi është i pavlefshëm ose ka skaduar. Kërkoni një kod të ri.';
        } else {
            $codeIdentity = 'password-reset-code:' . $userId;
            $codeIp = 'password-reset-code:' . auth_client_ip();
            try {
                if (login_is_rate_limited($pdo, $codeIdentity, $codeIp)) {
                    $formError = 'U arrit numri maksimal i provave. Prisni 15 minuta dhe kërkoni kod të ri.';
                } else {
                    $pdo->beginTransaction();
                    $lookup = $pdo->prepare(
                        'SELECT id_reset_token FROM password_reset_tokens
                         WHERE id_perdorues = :user_id AND token_hash = :token_hash
                           AND used_at IS NULL AND expires_at > CURRENT_TIMESTAMP
                         ORDER BY id_reset_token DESC LIMIT 1 FOR UPDATE'
                    );
                    $lookup->execute([
                        'user_id' => $userId,
                        'token_hash' => hash('sha256', $code),
                    ]);
                    $resetCode = $lookup->fetchColumn();
                    if (!$resetCode) {
                        $pdo->rollBack();
                        record_failed_login($pdo, $codeIdentity, $codeIp);
                        $formError = login_is_rate_limited($pdo, $codeIdentity, $codeIp)
                            ? 'U arrit numri maksimal i provave. Prisni 15 minuta dhe kërkoni kod të ri.'
                            : 'Kodi është i pasaktë ose ka skaduar. Provoni përsëri ose kërkoni një kod të ri.';
                    } else {
                        $resetToken = bin2hex(random_bytes(32));
                        $replaceCode = $pdo->prepare(
                            'UPDATE password_reset_tokens SET token_hash = :token_hash,
                             expires_at = DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 10 MINUTE)
                             WHERE id_reset_token = :id AND used_at IS NULL'
                        );
                        $replaceCode->execute([
                            'token_hash' => hash('sha256', $resetToken),
                            'id' => (int) $resetCode,
                        ]);
                        $pdo->commit();
                        clear_login_rate_limits($pdo, $codeIdentity, $codeIp);
                        unset(
                            $_SESSION['password_reset_email'],
                            $_SESSION['password_reset_user_id'],
                            $_SESSION['password_reset_expires_at']
                        );
                        redirect_to('/reset_password.php?token=' . rawurlencode($resetToken));
                    }
                }
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Verifikimi i kodit të rivendosjes dështoi: ' . $exception->getMessage());
                $formError = 'Kodi nuk u verifikua. Provoni përsëri ose kërkoni një kod të ri.';
            }
        }
    } else {
        $formError = 'Veprimi i kërkuar nuk është i vlefshëm.';
    }
}
?>
<!doctype html>
<html lang="sq">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Rivendos fjalëkalimin | Klinika</title>
    <link rel="stylesheet" href="<?= h(APP_BASE_URL) ?>/assets/css/tokens.css">
    <link rel="stylesheet" href="<?= h(APP_BASE_URL) ?>/assets/css/layout.css">
    <link rel="stylesheet" href="<?= h(APP_BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= h(APP_BASE_URL) ?>/assets/css/pages.css">
</head>
<body class="auth-page">
<main class="auth-layout auth-layout-setup">
    <section class="auth-visual" aria-label="Siguria e llogarisë">
        <a class="auth-brand" href="<?= h(APP_BASE_URL) ?>/login.php"><span class="auth-brand-mark" aria-hidden="true">+</span><span><strong>Klinika</strong><small>Menaxhimi i vizitave</small></span></a>
        <div class="auth-visual-copy"><span class="auth-kicker">SIGURI E LLOGARISË</span><h1>Riktheni qasjen në llogari.</h1><p>Verifikoni email-in me kod dhe pastaj vendosni fjalëkalim të ri.</p></div>
        <div class="auth-visual-footer"><span class="auth-shield" aria-hidden="true">✓</span> Kodi 6-shifror skadon pas 10 minutash</div>
    </section>
    <section class="auth-panel"><div class="auth-panel-inner">
        <div class="auth-mobile-brand"><span class="auth-brand-mark" aria-hidden="true">+</span><span><strong>Klinika</strong><small>Menaxhimi i vizitave</small></span></div>
        <div class="auth-heading"><p class="eyebrow">RIVENDOSJA</p><h2><?= $step === 'verify' ? 'Verifikoni email-in' : 'Keni harruar fjalëkalimin?' ?></h2><p><?= $step === 'verify' ? 'Shkruani kodin 6-shifror që ju dërguam në email.' : 'Shkruani email-in e llogarisë për të marrë kodin e verifikimit.' ?></p></div>
        <?php if ($formError !== ''): ?><div class="auth-notice auth-notice-error" role="alert"><?= h($formError) ?></div><?php endif; ?>
        <?php if ($sent): ?><div class="auth-notice auth-notice-success" role="status">Nëse email-i lidhet me një llogari aktive, kodi është dërguar. Kontrolloni edhe dosjen e postës së padëshiruar.</div><?php endif; ?>
        <?php if ($codeExpired): ?><div class="auth-notice auth-notice-error" role="alert">Kodi ka skaduar. Kërkoni një kod të ri.</div><?php endif; ?>
        <?php if (!$pdo instanceof PDO): ?><div class="auth-notice auth-notice-error" role="alert">Databaza nuk është e disponueshme. Aktivizoni MySQL dhe provoni përsëri.</div>
        <?php elseif ($step === 'request'): ?>
        <form class="auth-form" action="<?= h(APP_BASE_URL) ?>/forgot_password.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="request_code">
            <div class="auth-field"><label for="email">Email-i i llogarisë</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/></svg></span><input id="email" name="email" type="email" value="<?= h($email) ?>" autocomplete="email" maxlength="190" required></div></div>
            <button class="button button-primary auth-submit" type="submit">Dërgo kodin 6-shifror <span aria-hidden="true">→</span></button>
        </form>
        <?php else: ?>
        <form class="auth-form" action="<?= h(APP_BASE_URL) ?>/forgot_password.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="verify_code">
            <div class="auth-field"><label for="code">Kodi i verifikimit</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M7 9h.01M12 9h.01M17 9h.01M7 15h.01M12 15h.01M17 15h.01"/></svg></span><input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" placeholder="000000" required autofocus></div></div>
            <button class="button button-primary auth-submit" type="submit">Verifiko kodin <span aria-hidden="true">→</span></button>
        </form>
        <form class="inline-form" action="<?= h(APP_BASE_URL) ?>/forgot_password.php" method="post"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="request_code"><input type="hidden" name="email" value="<?= h($email) ?>"><button class="link-button" type="submit">Dërgo kodin përsëri</button><span aria-hidden="true"> · </span><a class="text-link" href="<?= h(APP_BASE_URL) ?>/forgot_password.php?new_email=1">Ndrysho email-in</a></form>
        <?php endif; ?>
        <footer class="auth-footer"><a href="<?= h(APP_BASE_URL) ?>/login.php">Kthehu te kyçja</a></footer>
    </div></section>
</main>
<script src="<?= h(APP_BASE_URL) ?>/assets/js/app.js" defer></script>
</body></html>
