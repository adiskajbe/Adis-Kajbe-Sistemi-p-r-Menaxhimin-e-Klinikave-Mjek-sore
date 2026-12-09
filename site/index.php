<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$pageTitle = 'Klinika | Informacion dhe rezervim';
$clinicUser = current_auth_user();
$clinicInfo = [
    'orari_klinikes' => '',
    'adresa_klinikes' => '',
    'telefoni_klinikes' => '',
    'email_klinikes' => '',
];
$publicDoctors = [];
$publicServices = [];
if ($pdo instanceof PDO) {
    try {
        $settings = $pdo->query("SELECT celesi, vlera FROM konfigurime_klinike WHERE celesi IN ('orari_klinikes','adresa_klinikes','telefoni_klinikes','email_klinikes')")->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($clinicInfo as $key => $value) {
            $clinicInfo[$key] = trim((string) ($settings[$key] ?? ''));
        }
    } catch (Throwable $exception) {
        error_log('Leximi i informatave publike të klinikës dështoi.');
    }
    try {
        $publicDoctors = $pdo->query('SELECT id_mjeku, emri, mbiemri, specializimi, orari_punes FROM mjeku ORDER BY emri, mbiemri LIMIT 8')->fetchAll();
    } catch (Throwable $exception) {
        error_log('Leximi i listës publike të mjekëve dështoi.');
    }
    try {
        $publicServices = $pdo->query('SELECT emri, kategoria, kohezgjatja_min FROM sherbimet_klinike WHERE aktiv = 1 ORDER BY kategoria, emri LIMIT 8')->fetchAll();
    } catch (Throwable $exception) {
        error_log('Leximi i katalogut publik të shërbimeve dështoi.');
    }
}
$serviceCount = count($publicServices);
$serviceGridClass = match (true) {
    $serviceCount === 1 => 'public-service-grid public-service-grid-single',
    $serviceCount === 2 => 'public-service-grid public-service-grid-compact',
    $serviceCount === 3 => 'public-service-grid public-service-grid-three',
    default => 'public-service-grid',
};
$bookingNext = rawurlencode('/terminet/shto.php');
$bookingUrl = APP_BASE_URL . '/login.php?reauth=1&next=' . $bookingNext;
$portalUrl = APP_BASE_URL . match ((string) ($clinicUser['role'] ?? '')) {
    'admin' => '/index.php',
    'mjek' => '/panels/doctor.php',
    'recepsionist' => '/panels/receptionist.php',
    'pacient' => '/panels/patient.php',
    default => '/login.php',
};
$phoneLink = preg_replace('/[^0-9+]/', '', $clinicInfo['telefoni_klinikes']);
$mapLink = $clinicInfo['adresa_klinikes'] !== ''
    ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($clinicInfo['adresa_klinikes'])
    : '';
?>
<!doctype html>
<html lang="sq">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f6f8fb">
    <meta name="description" content="Informacion për klinikën, ekipin, shërbimet, orarin dhe rezervimin e vizitave.">
    <title><?= h($pageTitle) ?></title>
    <base href="<?= h(APP_BASE_URL) ?>/">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="site/assets/css/landing.css">
    <link rel="stylesheet" href="site/assets/css/public.css">
</head>
<body>
    <a class="skip-link" href="#permbajtja">Kalo te përmbajtja</a>
    <div class="topline"><div class="container topline-inner"><span class="status-dot" aria-hidden="true"></span><span>Informacion i qartë për vizitën dhe shërbimet e klinikës</span><a href="login.php">Hapësira e pacientit <span aria-hidden="true">↗</span></a></div></div>
    <header class="site-header" id="krye"><div class="container nav-wrap">
        <a class="brand" href="#fillimi" aria-label="Klinika — faqja kryesore"><span class="brand-symbol" aria-hidden="true"><span></span><i></i></span><span class="brand-copy"><strong>Klinika</strong><small>kujdes, me më shumë qartësi</small></span></a>
        <button class="menu-toggle" type="button" aria-label="Hap menynë" aria-expanded="false" aria-controls="main-nav"><span></span><span></span></button>
        <nav class="main-nav" id="main-nav" aria-label="Navigimi kryesor"><a href="#sherbimet">Shërbimet</a><a href="#mjeket">Mjekët</a><a href="#si-funksionon">Si funksionon</a><a href="#pyetje">Pyetje të shpeshta</a><a href="#kontakti">Kontakti</a></nav>
        <a class="button button-dark nav-cta" href="<?= h($bookingUrl) ?>">Rezervo vizitë <span aria-hidden="true">↗</span></a>
    </div></header>

    <main id="permbajtja">
        <div class="demo-notice"><div class="container"><strong>Projekt demonstrues</strong><span>Kjo platformë është krijuar për mësim dhe demonstrim. Përdorni vetëm të dhëna sintetike, jo të dhëna reale mjekësore.</span></div></div>
        <section class="hero section-pad" id="fillimi"><div class="container hero-grid">
            <div class="hero-copy reveal"><p class="eyebrow"><span class="eyebrow-line"></span> KLINIKA NË NJË VEND</p><h1>Informacion i qartë. <em>Vizitë më e organizuar.</em></h1><p class="hero-lede">Gjeni shërbimet, njihuni me ekipin dhe ndiqni hapat për të rezervuar një vizitë.</p><div class="hero-actions"><a class="button button-green" href="<?= h($bookingUrl) ?>">Rezervo vizitë <span aria-hidden="true">→</span></a><a class="text-action" href="#sherbimet"><span class="play-icon" aria-hidden="true">↓</span> Shiko shërbimet</a></div><div class="hero-proof"><div class="proof-avatars" aria-hidden="true"><span>+</span><span>✓</span><span>♥</span></div><p><strong>Informacioni në një hapësirë</strong><small>Shërbime · ekip · termine</small></p></div></div>
            <div class="hero-visual reveal" aria-label="Ambient i klinikës"><div class="hero-image-main"><img src="assets/img/hero.jpg" alt="Ambient i pritjes në klinikë" fetchpriority="high"><div class="image-caption"><span class="caption-icon" aria-hidden="true">✳</span><span><strong>Mirë se vini</strong><small>Informohuni para vizitës</small></span></div></div><div class="hero-image-small"><img src="assets/img/doctors.jpg" alt="Ekip mjekësor në ambient pune"></div><div class="hero-note"><span class="note-check" aria-hidden="true">✓</span><span><strong>Rezervim i organizuar</strong><small>Ndiqni hapat në portal</small></span></div><span class="hero-orbit orbit-one" aria-hidden="true"></span><span class="hero-orbit orbit-two" aria-hidden="true"></span></div>
        </div><div class="container hero-bottom reveal"><span class="bottom-label">INFORMACION PËR</span><div class="bottom-items"><span>Pacientët</span><i></i><span>Mjekët</span><i></i><span>Shërbimet</span><i></i><span>Terminet</span></div><a href="#rreth-nesh" class="scroll-cue">Zbulo më shumë <span aria-hidden="true">↓</span></a></div></section>

        <section class="intro section-pad" id="rreth-nesh"><div class="container intro-grid"><div class="intro-photo reveal"><img src="assets/img/patients.jpg" alt="Pajisje të përdorura në ambient klinik" loading="lazy"><div class="photo-stamp"><span aria-hidden="true">✳</span><strong>Kujdes me<br>vazhdimësi</strong></div><span class="photo-index">01 / RRETH KLINIKËS</span></div><div class="intro-copy reveal"><p class="eyebrow"><span class="eyebrow-line"></span> RRETH NESH</p><h2>Një pikënisje e qartë për <em>kujdesin tuaj.</em></h2><p class="body-copy">Këtu mund të njiheni me shërbimet, ekipin dhe mënyrën e rezervimit. Portali ju ndihmon të shihni terminet dhe informacionin e llogarisë suaj.</p><p class="body-copy muted-copy">Informacioni publik është për orientim. Për pyetje të veçanta rreth vizitës suaj, kontaktoni recepsionin.</p><a class="underlined-link" href="#kontakti">Shiko mënyrat e kontaktit <span aria-hidden="true">→</span></a><div class="intro-stats"><div><strong>01</strong><span>zgjidhni shërbimin</span></div><div><strong>02</strong><span>zgjidhni mjekun</span></div><div><strong>03</strong><span>rezervoni vizitën</span></div></div></div></div></section>

        <section class="services section-pad" id="sherbimet"><div class="container"><div class="section-heading reveal"><div><p class="eyebrow"><span class="eyebrow-line"></span> SHËRBIMET</p><h2>Gjeni <?= $serviceCount === 1 ? 'shërbimin' : 'shërbimet' ?> <em><?= $serviceCount === 1 ? 'që ju nevojitet.' : 'që ju nevojiten.' ?></em></h2></div><p class="body-copy">Lista paraqet shërbimet aktive në katalogun e klinikës.</p></div>
            <div class="service-grid <?= h($serviceGridClass) ?>">
            <?php if ($publicServices): foreach ($publicServices as $index => $service): ?>
                <article class="service-card reveal"><div class="service-number"><?= h(str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT)) ?> <span>/ <?= h(str_pad((string) count($publicServices), 2, '0', STR_PAD_LEFT)) ?></span></div><div class="icon-box"><span aria-hidden="true">✚</span></div><h3><?= h($service['emri']) ?></h3><p><?= h($service['kategoria']) ?><?php if ((int) $service['kohezgjatja_min'] > 0): ?> · Kohëzgjatja orientuese <?= h($service['kohezgjatja_min']) ?> minuta<?php endif; ?></p><a href="<?= h($bookingUrl) ?>" aria-label="Rezervo shërbimin <?= h($service['emri']) ?>">→</a></article>
            <?php endforeach; else: ?>
                <article class="service-card service-feature reveal"><div class="service-number">01 <span>/ 04</span></div><div class="icon-box"><span aria-hidden="true">▦</span></div><h3>Rezervimi i vizitave</h3><p>Shihni hapat për të caktuar dhe ndjekur një termin në portal.</p><a href="#si-funksionon" aria-label="Mëso si të rezervosh">→</a></article>
                <article class="service-card reveal"><div class="service-number">02 <span>/ 04</span></div><div class="icon-box icon-sand"><span aria-hidden="true">✚</span></div><h3>Informacion për mjekët</h3><p>Shihni specializimet dhe oraret e regjistruara për ekipin.</p><a href="#mjeket" aria-label="Shiko mjekët">→</a></article>
                <article class="service-card reveal"><div class="service-number">03 <span>/ 04</span></div><div class="icon-box icon-blue"><span aria-hidden="true">▤</span></div><h3>Portali i pacientit</h3><p>Qasje në terminet, faturat dhe rezultatet e lidhura me llogarinë.</p><a href="login.php" aria-label="Hyr në portalin e pacientit">→</a></article>
                <article class="service-card reveal"><div class="service-number">04 <span>/ 04</span></div><div class="icon-box icon-rose"><span aria-hidden="true">☏</span></div><h3>Ndihma e recepsionit</h3><p>Pyetjet rreth termineve dhe organizimit mund t’i drejtohen recepsionit.</p><a href="#kontakti" aria-label="Shiko kontaktet">→</a></article>
            <?php endif; ?>
            </div><p class="public-note">Përshkrimet dhe oraret informojnë për demonstrimin. Për konfirmim, kontaktoni recepsionin.</p>
        </div></section>

        <section class="public-team section-pad" id="mjeket"><div class="container"><div class="section-heading team-heading reveal"><div><p class="eyebrow"><span class="eyebrow-line"></span> EKIPI MJEKËSOR</p><h2>Njihuni me <em>mjekët e klinikës.</em></h2></div><p class="body-copy">Shfaqen të dhënat profesionale publike të regjistruara në sistem.</p></div>
            <?php if ($publicDoctors): ?><div class="public-doctor-grid">
                <?php foreach ($publicDoctors as $doctor): $initials = mb_strtoupper(mb_substr((string) $doctor['emri'], 0, 1, 'UTF-8') . mb_substr((string) $doctor['mbiemri'], 0, 1, 'UTF-8'), 'UTF-8'); ?>
                    <article class="public-doctor-card reveal"><div class="doctor-initials" aria-hidden="true"><?= h($initials) ?></div><p class="doctor-specialty"><?= h($doctor['specializimi']) ?></p><h3><?= h($doctor['emri'] . ' ' . $doctor['mbiemri']) ?></h3><p class="doctor-hours"><span aria-hidden="true">◷</span> <?= h($doctor['orari_punes'] ?: 'Orari caktohet nga klinika') ?></p><a class="underlined-link" href="<?= h($bookingUrl) ?>">Rezervo vizitë <span aria-hidden="true">→</span></a></article>
                <?php endforeach; ?></div>
            <?php else: ?><div class="empty-public-card"><strong>Lista e mjekëve do të shfaqet këtu.</strong><p>Kur të dhënat e mjekëve të shtohen në sistem, emrat, specializimet dhe oraret do të paraqiten automatikisht.</p><a class="underlined-link" href="login.php">Hyr në aplikacion <span aria-hidden="true">→</span></a></div><?php endif; ?>
            <p class="public-note">Profili publik përmban vetëm emrin, specializimin dhe orarin; informacionet e pacientëve dhe të dhënat e tjera private nuk shfaqen këtu.</p>
        </div></section>

        <section class="work section-pad" id="si-funksionon"><div class="container work-grid"><div class="work-copy reveal"><p class="eyebrow eyebrow-light"><span class="eyebrow-line"></span> SI FUNKSIONON</p><h2>Rezervoni vizitën <em>në disa hapa.</em></h2><p class="work-lede">Përdorni portalin për të kërkuar terminin dhe për të parë përditësimet e tij.</p><ol class="booking-steps"><li><span>1</span><div><strong>Kyçuni në llogarinë tuaj</strong><small>Nëse nuk keni llogari, kërkoni ndihmë nga recepsioni.</small></div></li><li><span>2</span><div><strong>Hapni “Terminet e mia”</strong><small>Zgjidhni “Rezervo termin”.</small></div></li><li><span>3</span><div><strong>Zgjidhni mjekun dhe orarin</strong><small>Plotësoni të dhënat e vizitës dhe dërgojeni kërkesën.</small></div></li></ol><a class="button button-light" href="<?= h($bookingUrl) ?>">Vazhdo te rezervimi <span aria-hidden="true">↗</span></a></div><div class="work-visual reveal"><div class="work-photo work-photo-large"><img src="assets/img/appointments.jpg" alt="Planifikimi i një vizite" loading="lazy"></div><div class="work-photo work-photo-small"><img src="assets/img/reception.jpg" alt="Hapësira e pritjes" loading="lazy"></div><div class="work-photo work-photo-wide"><img src="assets/img/patients.jpg" alt="Pajisje në ambient klinik" loading="lazy"></div><span class="work-decoration" aria-hidden="true">K</span></div></div></section>

        <section class="guides section-pad" id="udhezime"><div class="container"><div class="section-heading reveal"><div><p class="eyebrow"><span class="eyebrow-line"></span> UDHËZIME PËR PORTALIN</p><h2>Informacion i dobishëm <em>para se të kyçeni.</em></h2></div><p class="body-copy">Udhëzime për përdorimin e platformës, jo këshilla apo diagnoza mjekësore.</p></div><div class="guide-grid">
            <article class="guide-card reveal"><span>01 · REZERVIMI</span><h3>Si ta gjeni terminin tuaj</h3><p>Pas kyçjes, hapni “Terminet e mia” për të parë statusin, mjekun dhe orarin e vizitës.</p><a href="login.php">Hyr në portal <span aria-hidden="true">→</span></a></article>
            <article class="guide-card reveal"><span>02 · REZULTATET</span><h3>Ku shihen rezultatet</h3><p>Rezultatet e lidhura me llogarinë gjenden te “Rezultatet laboratorike”. Për pyetje, kontaktoni klinikën.</p><a href="login.php">Hyr në portal <span aria-hidden="true">→</span></a></article>
            <article class="guide-card reveal"><span>03 · FATURAT</span><h3>Si t’i kontrolloni faturat</h3><p>Te “Faturat e mia” mund të shihni faturat dhe shumën e mbetur të regjistruar në sistem.</p><a href="login.php">Hyr në portal <span aria-hidden="true">→</span></a></article>
        </div></div></section>

        <section class="faq-section section-pad" id="pyetje"><div class="container faq-layout"><div class="faq-intro reveal"><p class="eyebrow"><span class="eyebrow-line"></span> PYETJE TË SHPESHTA</p><h2>Përgjigje të shkurtra <em>për përdorimin e klinikës.</em></h2><p class="body-copy">Asistenti dhe këto udhëzime ndihmojnë me informacion organizativ. Për raste personale, kontaktoni recepsionin ose mjekun tuaj.</p><a class="button button-green" href="#kontakti">Kontakto recepsionin <span aria-hidden="true">→</span></a></div><div class="faq-list reveal">
            <details><summary>Si mund të rezervoj një vizitë?</summary><p>Kyçuni në llogarinë e pacientit, hapni “Terminet e mia” dhe zgjidhni “Rezervo termin”. Nëse nuk keni llogari, kërkoni udhëzim nga recepsioni.</p></details>
            <details><summary>Si e di nëse termini është konfirmuar?</summary><p>Kontrolloni statusin te “Terminet e mia”. Nëse statusi nuk është i qartë, kontaktoni recepsionin për konfirmim.</p></details>
            <details><summary>Ku mund t’i shoh faturat dhe rezultatet?</summary><p>Pas kyçjes, faturat gjenden te “Faturat e mia”, ndërsa analizat te “Rezultatet laboratorike”.</p></details>
            <details><summary>A jep asistenti diagnoza ose këshilla mjekësore?</summary><p>Jo. Asistenti ndihmon me informacione për terminet, faturat, orarin dhe përdorimin e portalit. Pyetjet mjekësore i drejtohen mjekut ose recepsionit.</p></details>
            <details><summary>A mund ta ndryshoj ose anuloj terminin?</summary><p>Shikoni veprimet që ofrohen pranë terminit në portal. Nëse nuk shfaqet opsioni i duhur, kontaktoni recepsionin.</p></details>
            <details><summary>A përmban kjo faqe vlerësime reale të pacientëve?</summary><p>Jo. Ky është projekt demonstrues dhe nuk publikon vlerësime të sajuara ose të dhëna reale të pacientëve.</p></details>
        </div></div></section>

        <section class="contact-section section-pad" id="kontakti"><div class="container contact-card reveal"><div class="contact-copy"><p class="eyebrow eyebrow-light"><span class="eyebrow-line"></span> KONTAKTI DHE ORARI</p><h2>Recepsioni ju ndihmon <em>me organizimin e vizitës.</em></h2><p>Kontaktoni klinikën për pyetje rreth termineve, llogarisë ose mënyrës së përdorimit të portalit.</p><a class="button button-light" href="<?= h($portalUrl) ?>">Hap portalin <span aria-hidden="true">↗</span></a></div><div class="contact-details">
            <div><span class="contact-icon" aria-hidden="true">◷</span><p><strong>Orari i klinikës</strong><span><?= $clinicInfo['orari_klinikes'] !== '' ? nl2br(h($clinicInfo['orari_klinikes'])) : 'Orari nuk është publikuar ende. Kontaktoni recepsionin.' ?></span></p></div>
            <?php if ($clinicInfo['telefoni_klinikes'] !== ''): ?><div><span class="contact-icon" aria-hidden="true">☏</span><p><strong>Telefoni</strong><a href="tel:<?= h($phoneLink) ?>"><?= h($clinicInfo['telefoni_klinikes']) ?></a></p></div><?php endif; ?>
            <?php if ($clinicInfo['email_klinikes'] !== '' && filter_var($clinicInfo['email_klinikes'], FILTER_VALIDATE_EMAIL)): ?><div><span class="contact-icon" aria-hidden="true">✉</span><p><strong>Email</strong><a href="mailto:<?= h($clinicInfo['email_klinikes']) ?>"><?= h($clinicInfo['email_klinikes']) ?></a></p></div><?php endif; ?>
            <?php if ($clinicInfo['adresa_klinikes'] !== ''): ?><div><span class="contact-icon" aria-hidden="true">⌖</span><p><strong>Adresa</strong><a href="<?= h($mapLink) ?>" target="_blank" rel="noopener noreferrer"><?= h($clinicInfo['adresa_klinikes']) ?> <span aria-hidden="true">↗</span></a></p></div><?php endif; ?>
            <?php if ($clinicInfo['adresa_klinikes'] === '' && $clinicInfo['telefoni_klinikes'] === '' && $clinicInfo['email_klinikes'] === ''): ?><p class="contact-hint">Të dhënat publike të kontaktit mund të plotësohen nga administratori te “Konfigurimi i klinikës”.</p><?php endif; ?>
        </div></div></section>

        <section class="closing section-pad"><div class="container closing-card reveal"><div class="closing-decoration" aria-hidden="true">✳</div><div><p class="eyebrow eyebrow-light"><span class="eyebrow-line"></span> HAPI I RADHËS</p><h2>Gati të organizoni <em>vizitën tuaj?</em></h2><p>Kyçuni në portal ose kërkoni ndihmë nga recepsioni.</p></div><a class="button button-light" href="<?= h($bookingUrl) ?>">Vazhdo te rezervimi <span aria-hidden="true">↗</span></a></div></section>
    </main>
    <footer class="site-footer"><div class="container footer-main"><a class="brand brand-footer" href="#fillimi"><span class="brand-symbol" aria-hidden="true"><span></span><i></i></span><span class="brand-copy"><strong>Klinika</strong><small>kujdes, me më shumë qartësi</small></span></a><p>Projekt demonstrues për menaxhimin e klinikës.</p><nav aria-label="Lidhje në fund të faqes"><a href="#sherbimet">Shërbimet</a><a href="#mjeket">Mjekët</a><a href="#pyetje">Pyetje të shpeshta</a><a href="login.php">Kyçu</a></nav></div><div class="container footer-bottom"><span>© <?= h(date('Y')) ?> Klinika · Projekt mësimor demonstrues</span><a href="#krye">Kthehu lart ↑</a></div></footer>
    <script src="site/assets/js/landing.js" defer></script>
</body></html>

