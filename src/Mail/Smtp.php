<?php

declare(strict_types=1);

namespace DeepFind\Mail;

use DeepFind\Config;

/**
 * Envoi d'e-mails par un serveur SMTP (sans bibliothèque externe), réglé dans .env :
 *   SMTP_HOST, SMTP_PORT (587), SMTP_SECURE (tls = STARTTLS | ssl | none), SMTP_USER, SMTP_PASS,
 *   SMTP_FROM (adresse d'expédition), SMTP_FROM_NAME (défaut « DeepFind »), SMTP_TIMEOUT (10 s).
 * Le mot de passe reste dans .env : il n'est jamais stocké en base ni affiché dans l'extranet.
 * Texte brut UTF-8, ou HTML avec sa version texte (multipart/alternative).
 */
final class Smtp
{
    /** @var resource|null */
    private $sock = null;

    public static function configured(): bool
    {
        return trim((string) Config::get('SMTP_HOST', '')) !== '' && filter_var(self::from(), FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function from(): string
    {
        return trim((string) Config::get('SMTP_FROM', ''));
    }

    /** Résumé affichable (sans mot de passe) : « smtp.office365.com:587 (STARTTLS), expéditeur alertes@… ». */
    public static function describe(): string
    {
        if (!self::configured()) {
            return '';
        }
        $secure = self::secure();
        return Config::get('SMTP_HOST', '') . ':' . self::port() . ' (' . ['tls' => 'STARTTLS', 'ssl' => 'SSL', 'none' => 'sans chiffrement'][$secure] . ')'
            . ', expéditeur ' . self::from() . (Config::get('SMTP_USER', '') !== '' ? ', identifiant ' . Config::get('SMTP_USER', '') : '');
    }

    private static function secure(): string
    {
        $s = strtolower(trim((string) Config::get('SMTP_SECURE', 'tls')));
        return in_array($s, ['tls', 'ssl', 'none'], true) ? $s : 'tls';
    }

    private static function port(): int
    {
        $p = (int) Config::get('SMTP_PORT', '0');
        return $p > 0 ? $p : (self::secure() === 'ssl' ? 465 : 587);
    }

    /**
     * Envoie un message texte à une ou plusieurs adresses (une seule connexion, destinataires en copie cachée
     * les uns des autres : chacun ne voit que son adresse).
     * @param list<string> $to
     * @throws \RuntimeException en cas d'échec (message lisible, sans mot de passe)
     */
    public static function send(array $to, string $subject, string $body, ?string $html = null): void
    {
        if (!self::configured()) {
            throw new \RuntimeException('Envoi d\'e-mails non configuré (SMTP_HOST et SMTP_FROM dans .env).');
        }
        $to = array_values(array_unique(array_filter($to, static fn ($a) => filter_var($a, FILTER_VALIDATE_EMAIL) !== false)));
        if ($to === []) {
            throw new \RuntimeException('Aucune adresse valide.');
        }
        $m = new self();
        try {
            $m->connect();
            $m->cmd('MAIL FROM:<' . self::from() . '>', [250]);
            foreach ($to as $a) {
                $m->cmd('RCPT TO:<' . $a . '>', [250, 251]);
            }
            $m->cmd('DATA', [354]);
            $m->cmd(self::message($subject, $body, $html) . "\r\n.", [250], true, 'envoi du message');
            $m->cmd('QUIT', [221], false);
        } finally {
            $m->close();
        }
    }

    /** En-têtes + corps (base64 ; texte seul ou texte + HTML), lignes commençant par un point doublées. */
    public static function message(string $subject, string $body, ?string $html = null): string
    {
        $host = (string) (parse_url((string) Config::get('APP_URL', ''), PHP_URL_HOST) ?: 'deepfind.local');
        $name = (string) Config::get('SMTP_FROM_NAME', 'DeepFind');
        $headers = [
            'Date: ' . date('r'),
            'From: ' . self::encode($name) . ' <' . self::from() . '>',
            'To: undisclosed-recipients:;',
            'Subject: ' . self::encode($subject),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $host . '>',
            'MIME-Version: 1.0',
            'Auto-Submitted: auto-generated',
        ];
        $b64 = static fn (string $s): string => rtrim(chunk_split(base64_encode(str_replace(["\r\n", "\r"], "\n", $s)), 76, "\r\n"));
        if ($html === null) {
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
            $headers[] = 'Content-Transfer-Encoding: base64';
            $data = implode("\r\n", $headers) . "\r\n\r\n" . $b64($body);
        } else {
            $bd = 'df-' . bin2hex(random_bytes(10));
            $headers[] = 'Content-Type: multipart/alternative; boundary="' . $bd . '"';
            $data = implode("\r\n", $headers) . "\r\n\r\n"
                . '--' . $bd . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $b64($body) . "\r\n"
                . '--' . $bd . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $b64($html) . "\r\n"
                . '--' . $bd . '--';
        }
        return (string) preg_replace('/^\./m', '..', $data);
    }

    private static function encode(string $s): string
    {
        $s = str_replace(["\r", "\n"], ' ', $s);
        return preg_match('/[^\x20-\x7e]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
    }

    private function connect(): void
    {
        $secure = self::secure();
        $host = (string) Config::get('SMTP_HOST', '');
        $timeout = max(2, (int) Config::get('SMTP_TIMEOUT', '10'));
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]]);
        $sock = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . self::port(), $errno, $err, $timeout, STREAM_CLIENT_CONNECT, $ctx);
        if ($sock === false) {
            throw new \RuntimeException('Connexion au serveur SMTP impossible (' . $host . ':' . self::port() . ') : ' . $err);
        }
        stream_set_timeout($sock, $timeout);
        $this->sock = $sock;
        $this->read([220]);
        $ehlo = 'EHLO ' . (gethostname() ?: 'deepfind');
        $caps = $this->cmd($ehlo, [250]);
        if ($secure === 'tls') {
            if (!str_contains(strtoupper($caps), 'STARTTLS')) {
                throw new \RuntimeException('Le serveur SMTP ne propose pas STARTTLS (réglez SMTP_SECURE=ssl ou none).');
            }
            $this->cmd('STARTTLS', [220]);
            if (!@stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new \RuntimeException('Échec du chiffrement TLS avec le serveur SMTP (certificat ?).');
            }
            $this->cmd($ehlo, [250]);
        }
        $user = (string) Config::get('SMTP_USER', '');
        if ($user !== '') {
            $this->cmd('AUTH LOGIN', [334]);
            $this->cmd(base64_encode($user), [334], true, 'identifiant');
            $this->cmd(base64_encode((string) Config::get('SMTP_PASS', '')), [235], true, 'mot de passe');
        }
    }

    /** @param list<int> $ok codes attendus */
    private function cmd(string $line, array $ok, bool $strict = true, string $what = ''): string
    {
        if ($this->sock === null || @fwrite($this->sock, $line . "\r\n") === false) {
            throw new \RuntimeException('Connexion SMTP interrompue.');
        }
        return $strict ? $this->read($ok, $what !== '' ? $what : strtok($line, ':') . '') : (string) @fgets($this->sock, 1024);
    }

    /** @param list<int> $ok */
    private function read(array $ok, string $after = 'connexion'): string
    {
        $all = '';
        while ($this->sock !== null && ($l = fgets($this->sock, 1024)) !== false) {
            $all .= $l;
            if (strlen($l) < 4 || $l[3] !== '-') {
                break;
            }
        }
        $code = (int) substr($all, 0, 3);
        if (!in_array($code, $ok, true)) {
            $reply = trim(mb_substr(preg_replace('/\s+/', ' ', $all) ?? '', 0, 200));
            throw new \RuntimeException('Réponse SMTP inattendue après ' . (str_starts_with($after, 'AUTH') ? 'AUTH' : $after) . ' : ' . ($reply !== '' ? $reply : 'aucune réponse (délai dépassé)'));
        }
        return $all;
    }

    private function close(): void
    {
        if ($this->sock !== null) {
            @fclose($this->sock);
            $this->sock = null;
        }
    }
}
