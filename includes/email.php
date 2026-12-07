<?php
declare(strict_types=1);

function clinic_email_env(string $key, string $fallback = ''): string
{
    $value = getenv($key);
    if ($value !== false && trim((string) $value) !== '') {
        return trim((string) $value);
    }

    static $localValues = null;
    if ($localValues === null) {
        $localValues = [];
        $environmentFile = dirname(__DIR__) . '/.env';
        if (is_file($environmentFile) && is_readable($environmentFile)) {
            $parsed = @parse_ini_file($environmentFile, false, INI_SCANNER_RAW);
            if (is_array($parsed)) {
                $localValues = $parsed;
            }
        }
    }

    return trim((string) ($localValues[$key] ?? $fallback));
}

function clinic_email_is_configured(): bool
{
    $host = clinic_email_env('APP_SMTP_HOST');
    $port = filter_var(clinic_email_env('APP_SMTP_PORT', '587'), FILTER_VALIDATE_INT);
    $security = strtolower(clinic_email_env('APP_SMTP_SECURITY', 'tls'));
    $username = clinic_email_env('APP_SMTP_USERNAME');
    $password = clinic_email_env('APP_SMTP_PASSWORD');
    $from = clinic_email_env('APP_MAIL_FROM', $username);

    return preg_match('/^[A-Za-z0-9.-]+$/', $host) === 1
        && $port !== false && $port >= 1 && $port <= 65535
        && in_array($security, ['tls', 'ssl'], true)
        && $username !== '' && $password !== ''
        && filter_var($from, FILTER_VALIDATE_EMAIL) !== false;
}

function clinic_smtp_expect($socket, array $allowedCodes, string $stage): void
{
    $response = '';
    do {
        $line = fgets($socket, 515);
        if ($line === false) {
            throw new RuntimeException('SMTP server closed the connection during ' . $stage . '.');
        }
        $response .= $line;
    } while (preg_match('/^\d{3}-/', $line) === 1);

    $code = (int) substr($line, 0, 3);
    if (!in_array($code, $allowedCodes, true)) {
        throw new RuntimeException('SMTP rejected the ' . $stage . ' command with status ' . $code . '.');
    }
}

function clinic_smtp_write($socket, string $data): void
{
    $length = strlen($data);
    $offset = 0;
    while ($offset < $length) {
        $written = fwrite($socket, substr($data, $offset));
        if ($written === false || $written === 0) {
            throw new RuntimeException('Could not write to the SMTP connection.');
        }
        $offset += $written;
    }
}

function clinic_smtp_command($socket, string $command, array $allowedCodes, string $stage): void
{
    clinic_smtp_write($socket, $command . "\r\n");
    clinic_smtp_expect($socket, $allowedCodes, $stage);
}

function send_clinic_verification_code(string $recipient, string $code): void
{
    if (!clinic_email_is_configured()) {
        throw new RuntimeException('Email delivery is not configured.');
    }

    $host = clinic_email_env('APP_SMTP_HOST');
    $port = (int) clinic_email_env('APP_SMTP_PORT', '587');
    $security = strtolower(clinic_email_env('APP_SMTP_SECURITY', 'tls'));
    $username = clinic_email_env('APP_SMTP_USERNAME');
    $password = clinic_email_env('APP_SMTP_PASSWORD');
    $from = clinic_email_env('APP_MAIL_FROM', $username);
    $fromName = preg_replace('/[\r\n]+/', ' ', clinic_email_env('APP_MAIL_FROM_NAME', 'Klinika')) ?: 'Klinika';

    if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
        throw new RuntimeException('The email recipient is invalid.');
    }

    $timeout = max(5, min(30, (int) clinic_email_env('APP_SMTP_TIMEOUT', '15')));
    $transport = $security === 'ssl' ? 'ssl' : 'tcp';
    $context = stream_context_create([
        'ssl' => [
            'peer_name' => $host,
            'verify_peer' => true,
            'verify_peer_name' => true,
            'allow_self_signed' => false,
        ],
    ]);
    $errorNumber = 0;
    $errorMessage = '';
    $socket = @stream_socket_client(
        $transport . '://' . $host . ':' . $port,
        $errorNumber,
        $errorMessage,
        $timeout,
        STREAM_CLIENT_CONNECT,
        $context
    );
    if ($socket === false) {
        throw new RuntimeException('Could not connect to SMTP server (' . $errorNumber . ').');
    }

    stream_set_timeout($socket, $timeout);
    try {
        clinic_smtp_expect($socket, [220], 'connection greeting');
        clinic_smtp_command($socket, 'EHLO localhost', [250], 'EHLO');
        if ($security === 'tls') {
            clinic_smtp_command($socket, 'STARTTLS', [220], 'STARTTLS');
            $cryptoEnabled = stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($cryptoEnabled !== true) {
                throw new RuntimeException('Could not establish the SMTP TLS connection.');
            }
            clinic_smtp_command($socket, 'EHLO localhost', [250], 'EHLO after TLS');
        }

        clinic_smtp_command($socket, 'AUTH LOGIN', [334], 'SMTP authentication');
        clinic_smtp_command($socket, base64_encode($username), [334], 'SMTP username');
        clinic_smtp_command($socket, base64_encode($password), [235], 'SMTP password');
        clinic_smtp_command($socket, 'MAIL FROM:<' . $from . '>', [250], 'sender');
        clinic_smtp_command($socket, 'RCPT TO:<' . $recipient . '>', [250, 251], 'recipient');
        clinic_smtp_command($socket, 'DATA', [354], 'message body');

        $subject = 'Kodi 6-shifror për rivendosjen e fjalëkalimit';
        $headers = [
            'From: =?UTF-8?B?' . base64_encode($fromName) . '?= <' . $from . '>',
            'To: <' . $recipient . '>',
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'Date: ' . date(DATE_RFC2822),
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
        ];
        $body = "Kodi juaj i verifikimit është: " . $code . "\n\n"
            . "Vendoseni këtë kod në faqen e rikthimit të llogarisë brenda 10 minutave. "
            . "Pas verifikimit mund të vendosni një fjalëkalim të ri.\n\n"
            . "Kodi përdoret vetëm një herë. Nëse nuk e kërkuat, shpërfilleni këtë email.";
        $bodyLines = explode("\n", str_replace(["\r\n", "\r"], "\n", $body));
        foreach ($bodyLines as &$bodyLine) {
            if (isset($bodyLine[0]) && $bodyLine[0] === '.') {
                $bodyLine = '.' . $bodyLine;
            }
        }
        unset($bodyLine);
        $message = implode("\r\n", $headers) . "\r\n\r\n" . implode("\r\n", $bodyLines) . "\r\n.\r\n";
        clinic_smtp_write($socket, $message);
        clinic_smtp_expect($socket, [250], 'message acceptance');
        clinic_smtp_write($socket, "QUIT\r\n");
    } finally {
        fclose($socket);
    }
}
