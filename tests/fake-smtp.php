<?php
// Faux serveur SMTP pour les tests : accepte tout (EHLO, AUTH LOGIN, MAIL, RCPT, DATA) et écrit chaque message
// reçu dans FAKE_SMTP_DIR (enveloppe + contenu). Usage : php tests/fake-smtp.php 2525
declare(strict_types=1);
$port = (int) ($argv[1] ?? 2525);
$dir = (string) getenv('FAKE_SMTP_DIR');
$srv = stream_socket_server('tcp://127.0.0.1:' . $port, $errno, $err);
if ($srv === false) {
    fwrite(STDERR, "fake-smtp : $err\n");
    exit(1);
}
while ($c = @stream_socket_accept($srv, -1)) {
    stream_set_timeout($c, 5);
    $say = static fn (string $l) => fwrite($c, $l . "\r\n");
    $say('220 fake-smtp ready');
    $env = ['from' => '', 'to' => [], 'auth' => ''];
    $authStep = 0;
    while (($line = fgets($c)) !== false) {
        $line = rtrim($line, "\r\n");
        if ($authStep > 0) {
            $env['auth'] .= base64_decode($line) . ($authStep === 1 ? ':' : '');
            $say($authStep === 1 ? '334 UGFzc3dvcmQ6' : '235 ok');
            $authStep = $authStep === 1 ? 2 : 0;
            continue;
        }
        $u = strtoupper($line);
        if (str_starts_with($u, 'EHLO') || str_starts_with($u, 'HELO')) {
            $say('250-fake-smtp');
            $say('250 AUTH LOGIN');
        } elseif ($u === 'AUTH LOGIN') {
            $authStep = 1;
            $say('334 VXNlcm5hbWU6');
        } elseif (str_starts_with($u, 'MAIL FROM:')) {
            $env['from'] = trim(substr($line, 10), '<> ');
            $say('250 ok');
        } elseif (str_starts_with($u, 'RCPT TO:')) {
            $env['to'][] = trim(substr($line, 8), '<> ');
            $say('250 ok');
        } elseif ($u === 'DATA') {
            $say('354 go');
            $data = '';
            while (($l = fgets($c)) !== false && rtrim($l, "\r\n") !== '.') {
                $data .= $l;
            }
            file_put_contents($dir . '/' . sprintf('%.6f', microtime(true)) . '.json', json_encode($env + ['data' => $data]));
            $say('250 queued');
        } elseif ($u === 'QUIT') {
            $say('221 bye');
            break;
        } else {
            $say('250 ok');
        }
    }
    fclose($c);
}
