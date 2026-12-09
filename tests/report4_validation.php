<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$passed = 0;
$failed = 0;

function report4_check(string $id, string $description, bool $condition): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "PASS {$id} — {$description}\n";
        return;
    }
    $failed++;
    echo "FAIL {$id} — {$description}\n";
}

function appointment_input(array $overrides = []): array
{
    return $overrides + [
        'id_pacienti' => 1,
        'id_mjeku' => 2,
        'data_ora' => '2099-01-15T10:00',
        'kohezgjatja_min' => 30,
        'lloji_vizites' => 'Kontrollë e përgjithshme',
        'statusi' => 'planifikuar',
    ];
}

[$validValues, $validErrors] = valid_appointment_fields(appointment_input());
report4_check('T01', 'Termini me të dhëna dhe kohëzgjatje të vlefshme pranohet', $validErrors === [] && $validValues['kohezgjatja_min'] === 30);

[$defaultValues, $defaultErrors] = valid_appointment_fields(appointment_input(['kohezgjatja_min' => null]));
report4_check('T02', 'Kohëzgjatja e lënë pa vlerë përdor parazgjedhjen 30 minuta', $defaultErrors === [] && $defaultValues['kohezgjatja_min'] === 30);

foreach ([9, 241, 'abc', '30.5'] as $index => $duration) {
    [$values, $errors] = valid_appointment_fields(appointment_input(['kohezgjatja_min' => $duration]));
    report4_check('T' . str_pad((string) (3 + $index), 2, '0', STR_PAD_LEFT), 'Kohëzgjatja e pavlefshme refuzohet: ' . (string) $duration, count($errors) === 1 && str_contains($errors[0], 'Kohëzgjatja'));
}

[$impossibleDateValues, $impossibleDateErrors] = valid_appointment_fields(appointment_input(['data_ora' => '2099-02-30T10:00']));
report4_check('T07', 'Datë kalendarike e pamundur refuzohet', in_array('Zgjidhni një datë dhe orë të vlefshme.', $impossibleDateErrors, true));

[$pastDateValues, $pastDateErrors] = valid_appointment_fields(appointment_input(['data_ora' => '2000-01-01T10:00']));
report4_check('T08', 'Termini i planifikuar në të kaluarën refuzohet', in_array('Termini i planifikuar ose i konfirmuar nuk mund të caktohet në të kaluarën.', $pastDateErrors, true));

[$badStatusValues, $badStatusErrors] = valid_appointment_fields(appointment_input(['statusi' => 'admin']));
report4_check('T09', 'Statusi jashtë listës së lejuar refuzohet', in_array('Statusi i terminit nuk është i vlefshëm.', $badStatusErrors, true));

report4_check('T10', 'Terminet që mbivendosen refuzohen', appointment_intervals_overlap('2099-01-15 10:00:00', 60, '2099-01-15 10:30:00', 30));
report4_check('T11', 'Terminet që takohen saktësisht në kufi pranohen', !appointment_intervals_overlap('2099-01-15 10:00:00', 30, '2099-01-15 10:30:00', 30));
report4_check('T12', 'Termini që përfshin një termin më të shkurtër identifikohet si konflikt', appointment_intervals_overlap('2099-01-15 09:45:00', 120, '2099-01-15 10:00:00', 15));

report4_check('T13', 'Teksti i futur në HTML escape-ohet për të shmangur XSS', h('<script>alert(1)</script>') === '&lt;script&gt;alert(1)&lt;/script&gt;');

$_SESSION['csrf_token'] = str_repeat('a', 64);
report4_check('T14', 'Token CSRF i vlefshëm pranohet', valid_csrf_token(str_repeat('a', 64)));
report4_check('T15', 'Token CSRF i pasaktë refuzohet', !valid_csrf_token(str_repeat('b', 64)));
report4_check('T16', 'Rruga e rezervimit lejohet pas kyçjes për pacientin', safe_login_return_path('/terminet/shto.php', 'pacient') === '/terminet/shto.php');
report4_check('T17', 'Rruga e jashtme refuzohet për të parandaluar open redirect', safe_login_return_path('https://example.com', 'pacient') === null);
report4_check('T18', 'Rruga e rezervimit nuk i jepet rolit mjek', safe_login_return_path('/terminet/shto.php', 'mjek') === null);

echo "Përmbledhje: {$passed} kaluan, {$failed} dështuan.\n";
exit($failed === 0 ? 0 : 1);
