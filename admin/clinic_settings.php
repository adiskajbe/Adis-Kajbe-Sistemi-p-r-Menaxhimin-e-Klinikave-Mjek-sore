<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_roles('admin');

$pageTitle = 'Konfigurimi i klinikës';
$activePage = 'admin-settings';
$clinicInfo = [
    'orari_klinikes' => '',
    'adresa_klinikes' => '',
    'telefoni_klinikes' => '',
    'email_klinikes' => '',
];
$error = '';
$flash = take_flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo instanceof PDO) {
    if (!valid_csrf_token($_POST['csrf_token'] ?? null)) {
        $error = 'Sesioni i formularit skadoi. Rifreskoni faqen dhe provoni përsëri.';
    } else {
        foreach ($clinicInfo as $key => $unused) {
            $clinicInfo[$key] = trim((string) ($_POST[$key] ?? ''));
        }
        if (mb_strlen($clinicInfo['orari_klinikes'], 'UTF-8') > 500) {
            $error = 'Orari duhet të jetë deri në 500 karaktere.';
        } elseif (mb_strlen($clinicInfo['adresa_klinikes'], 'UTF-8') > 255) {
            $error = 'Adresa duhet të jetë deri në 255 karaktere.';
        } elseif (strlen($clinicInfo['telefoni_klinikes']) > 30 || preg_match('/^[0-9+().\s-]*$/u', $clinicInfo['telefoni_klinikes']) !== 1) {
            $error = 'Shkruani një numër telefoni të vlefshëm.';
        } elseif (strlen($clinicInfo['email_klinikes']) > 190 || ($clinicInfo['email_klinikes'] !== '' && filter_var($clinicInfo['email_klinikes'], FILTER_VALIDATE_EMAIL) === false)) {
            $error = 'Shkruani një adresë email të vlefshme ose lëreni bosh.';
        } else {
            try {
                $save = $pdo->prepare(
                    'INSERT INTO konfigurime_klinike (celesi, vlera) VALUES (:key_name, :value)
                     ON DUPLICATE KEY UPDATE vlera = VALUES(vlera)'
                );
                foreach ($clinicInfo as $key => $value) {
                    $save->execute(['key_name' => $key, 'value' => $value]);
                }
                set_flash('success', 'Orari dhe kontaktet publike u ruajtën. Faqja kryesore do t’i shfaqë menjëherë.');
                redirect_to('/admin/clinic_settings.php');
            } catch (Throwable $exception) {
                error_log('Ruajtja e konfigurimit publik të klinikës dështoi: ' . $exception->getMessage());
                $error = 'Informacionet nuk u ruajtën. Kontrolloni nëse migrimi 008 është aplikuar.';
            }
        }
    }
}

if ($pdo instanceof PDO && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    try {
        $stmt = $pdo->query("SELECT celesi, vlera FROM konfigurime_klinike WHERE celesi IN ('orari_klinikes','adresa_klinikes','telefoni_klinikes','email_klinikes')");
        foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $key => $value) {
            if (array_key_exists($key, $clinicInfo)) {
                $clinicInfo[$key] = (string) $value;
            }
        }
    } catch (Throwable $exception) {
        error_log('Leximi i konfigurimit të klinikës dështoi: ' . $exception->getMessage());
        $error = 'Nuk u arrit leximi i konfigurimit. Ekzekutoni migrimin 008.';
    }
}

include __DIR__ . '/../includes/header.php';
?>
<section class="page-head"><div><p class="eyebrow">ADMINISTRIMI</p><h1>Konfigurimi i klinikës</h1><p>Vendosni orarin dhe kontaktet që do të shfaqen në faqen publike të klinikës.</p></div></section>
<?php if ($flash): ?><div class="notice notice-success" role="status"><?= h($flash['message']) ?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="notice notice-warning" role="alert"><?= h($error) ?></div><?php endif; ?>
<?php if (!$pdo instanceof PDO): ?>
    <?php include __DIR__ . '/../includes/database_notice.php'; ?>
<?php else: ?>
    <section class="content-card">
        <form class="form-grid" action="<?= h(APP_BASE_URL) ?>/admin/clinic_settings.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <div class="form-field form-field-full"><label for="orari_klinikes">Orari i punës së klinikës</label><textarea id="orari_klinikes" name="orari_klinikes" rows="3" maxlength="500" placeholder="p.sh. E hënë–e premte 08:00–18:00; e shtunë 09:00–13:00"><?= h($clinicInfo['orari_klinikes']) ?></textarea><small class="field-hint">Shkruani orarin zyrtar. Nëse e lini bosh, faqja do të tregojë se orari nuk është publikuar.</small></div>
            <div class="form-field"><label for="adresa_klinikes">Adresa e klinikës</label><input id="adresa_klinikes" name="adresa_klinikes" type="text" maxlength="255" value="<?= h($clinicInfo['adresa_klinikes']) ?>" placeholder="Qyteti, rruga, numri"></div>
            <div class="form-field"><label for="telefoni_klinikes">Telefoni i recepsionit</label><input id="telefoni_klinikes" name="telefoni_klinikes" type="tel" maxlength="30" value="<?= h($clinicInfo['telefoni_klinikes']) ?>" placeholder="+383 ..."></div>
            <div class="form-field form-field-full"><label for="email_klinikes">Email-i i kontaktit</label><input id="email_klinikes" name="email_klinikes" type="email" maxlength="190" value="<?= h($clinicInfo['email_klinikes']) ?>" placeholder="info@klinika.example"><small class="field-hint">Përdorni vetëm adresë që kontrollohet nga recepsioni. Kjo adresë shfaqet publikisht.</small></div>
            <div class="form-actions form-field-full"><button class="button button-primary" type="submit">Ruaj informacionet publike</button></div>
        </form>
    </section>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
