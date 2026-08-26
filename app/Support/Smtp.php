<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Minimal but complete SMTP client (ESMTP, STARTTLS, AUTH LOGIN / PLAIN).
 *
 * Written in-house because this deployment has no Composer and no outbound
 * package access; the wire protocol is the same one PHPMailer speaks, so the
 * .env settings are interchangeable with a PHPMailer configuration.
 */
final class Smtp
{
    /** @var resource|null */
    private $socket = null;
    private string $host;
    private int $port;
    private string $encryption;
    private ?string $username;
    private ?string $password;
    private int $timeout;
    private array $transcript = [];

    public function __construct(
        string $host,
        int $port,
        string $encryption = 'tls',
        ?string $username = null,
        ?string $password = null,
        int $timeout = 20
    ) {
        $this->host       = $host;
        $this->port       = $port;
        $this->encryption = strtolower($encryption);
        $this->username   = $username;
        $this->password   = $password;
        $this->timeout    = $timeout;
    }

    /**
     * @param array{email:string,name?:string} $from
     * @param array<int, array{email:string,name?:string}> $to
     * @param array<int, array{cid:string,path:string,mime:string}> $inline
     *        Images the HTML refers to as "cid:<id>", carried inside the
     *        message so the reader's client never has to fetch anything.
     * @throws \RuntimeException on any protocol failure
     */
    public function send(
        array $from,
        array $to,
        string $subject,
        string $html,
        string $text,
        array $headers = [],
        array $inline = []
    ): void {
        $this->connect();

        try {
            $this->command('MAIL FROM:<' . $from['email'] . '>', [250]);

            foreach ($to as $recipient) {
                $this->command('RCPT TO:<' . $recipient['email'] . '>', [250, 251]);
            }

            $this->command('DATA', [354]);

            $message = $this->buildMessage($from, $to, $subject, $html, $text, $headers, $inline);

            // Dot-stuffing: a line consisting of a single "." would end DATA early.
            $message = preg_replace('/^\./m', '..', $message) ?? $message;

            $this->write($message . "\r\n.");
            $this->expect([250]);

            $this->command('QUIT', [221], false);
        } finally {
            $this->disconnect();
        }
    }

    private function connect(): void
    {
        $prefix = $this->encryption === 'ssl' ? 'ssl://' : '';
        $context = stream_context_create([
            'ssl' => [
                'verify_peer'       => true,
                'verify_peer_name'  => true,
                'allow_self_signed' => false,
                'SNI_enabled'       => true,
            ],
        ]);

        $socket = @stream_socket_client(
            $prefix . $this->host . ':' . $this->port,
            $errno,
            $errstr,
            $this->timeout,
            STREAM_CLIENT_CONNECT,
            $context
        );

        if ($socket === false) {
            throw new \RuntimeException(sprintf('Cannot reach the mail server %s:%d (%s)', $this->host, $this->port, $errstr ?: 'no response'));
        }

        $this->socket = $socket;
        stream_set_timeout($this->socket, $this->timeout);

        $this->expect([220]);

        $ehlo = $this->command('EHLO ' . $this->clientName(), [250]);

        if ($this->encryption === 'tls') {
            $this->command('STARTTLS', [220]);

            if (!@stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new \RuntimeException('The mail server refused to start an encrypted session (STARTTLS failed).');
            }

            $ehlo = $this->command('EHLO ' . $this->clientName(), [250]);
        }

        if ($this->username !== null && $this->username !== '' && $this->password !== null) {
            $this->authenticate($ehlo);
        }
    }

    private function authenticate(string $ehloResponse): void
    {
        $upper = strtoupper($ehloResponse);

        if (str_contains($upper, 'AUTH') && str_contains($upper, 'PLAIN')) {
            $credentials = base64_encode("\0" . $this->username . "\0" . $this->password);
            $this->command('AUTH PLAIN ' . $credentials, [235]);

            return;
        }

        $this->command('AUTH LOGIN', [334]);
        $this->command(base64_encode((string) $this->username), [334]);
        $this->command(base64_encode((string) $this->password), [235]);
    }

    private function buildMessage(
        array $from,
        array $to,
        string $subject,
        string $html,
        string $text,
        array $extra,
        array $inline = []
    ): string {
        $altBoundary = 'vvu-alt-' . bin2hex(random_bytes(10));

        // Only files that are actually readable earn a part; a missing logo
        // must not cost the reader their message.
        $inline = array_values(array_filter(
            $inline,
            static fn (array $image): bool => is_file($image['path']) && is_readable($image['path'])
        ));

        $recipients = implode(', ', array_map(
            static fn (array $r): string => isset($r['name']) && $r['name'] !== ''
                ? self::encodeHeader($r['name']) . ' <' . $r['email'] . '>'
                : $r['email'],
            $to
        ));

        $headers = [
            'Date'         => gmdate('D, d M Y H:i:s') . ' +0000',
            'From'         => (isset($from['name']) ? self::encodeHeader($from['name']) . ' ' : '') . '<' . $from['email'] . '>',
            'To'           => $recipients,
            'Subject'      => self::encodeHeader($subject),
            'Message-ID'   => '<' . bin2hex(random_bytes(12)) . '@' . $this->clientName() . '>',
            'MIME-Version' => '1.0',
        ];

        // The alternative part — plain text and HTML — is the message proper.
        $alternative = [
            '--' . $altBoundary,
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: quoted-printable',
            '',
            quoted_printable_encode($text),
            '--' . $altBoundary,
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: quoted-printable',
            '',
            quoted_printable_encode($html),
            '--' . $altBoundary . '--',
        ];

        if ($inline === []) {
            $headers['Content-Type'] = 'multipart/alternative; boundary="' . $altBoundary . '"';
            $body = array_merge([''], $alternative);
        } else {
            // With images to carry, the alternative part is wrapped in a
            // "related" one and the pictures ride alongside it, each named by
            // the Content-ID the HTML refers to.
            $relBoundary = 'vvu-rel-' . bin2hex(random_bytes(10));

            $headers['Content-Type'] = 'multipart/related; type="multipart/alternative"; boundary="' . $relBoundary . '"';

            $body = array_merge(
                ['', '--' . $relBoundary, 'Content-Type: multipart/alternative; boundary="' . $altBoundary . '"', ''],
                $alternative
            );

            foreach ($inline as $image) {
                $name = basename($image['path']);
                $cid  = self::sanitiseHeader($image['cid']);

                $body = array_merge($body, [
                    '--' . $relBoundary,
                    'Content-Type: ' . self::sanitiseHeader($image['mime']) . '; name="' . $name . '"',
                    'Content-Transfer-Encoding: base64',
                    'Content-ID: <' . $cid . '>',
                    'Content-Disposition: inline; filename="' . $name . '"',
                    '',
                    trim(chunk_split(base64_encode((string) file_get_contents($image['path'])), 76, "\r\n")),
                ]);
            }

            $body[] = '--' . $relBoundary . '--';
        }

        foreach ($extra as $key => $value) {
            if ($value !== null && $value !== '') {
                $headers[$key] = self::sanitiseHeader((string) $value);
            }
        }

        $lines = [];
        foreach ($headers as $key => $value) {
            $lines[] = $key . ': ' . $value;
        }

        return implode("\r\n", array_merge($lines, $body));
    }

    public static function encodeHeader(string $value): string
    {
        $value = self::sanitiseHeader($value);

        if (preg_match('/^[\x20-\x7E]*$/', $value)) {
            return str_contains($value, ',') || str_contains($value, '<') ? '"' . str_replace('"', '', $value) . '"' : $value;
        }

        return '=?UTF-8?B?' . base64_encode($value) . '?=';
    }

    /** Strip CR/LF so a value can never inject extra headers. */
    public static function sanitiseHeader(string $value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], ' ', $value));
    }

    private function clientName(): string
    {
        $host = $_SERVER['SERVER_NAME'] ?? 'localhost';

        return preg_match('/^[A-Za-z0-9.\-]+$/', $host) ? $host : 'localhost';
    }

    private function command(string $command, array $expected, bool $checkReply = true): string
    {
        $this->write($command);

        return $checkReply ? $this->expect($expected) : '';
    }

    private function write(string $data): void
    {
        if ($this->socket === null) {
            throw new \RuntimeException('The mail connection is not open.');
        }

        $this->transcript[] = '> ' . (str_starts_with($data, 'AUTH') ? 'AUTH …' : substr($data, 0, 120));

        if (@fwrite($this->socket, $data . "\r\n") === false) {
            throw new \RuntimeException('Lost the connection to the mail server while sending.');
        }
    }

    private function expect(array $codes): string
    {
        if ($this->socket === null) {
            throw new \RuntimeException('The mail connection is not open.');
        }

        $response = '';

        while (($line = fgets($this->socket, 1024)) !== false) {
            $response .= $line;

            // Multi-line replies use "250-"; the final line uses "250 ".
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }

        $this->transcript[] = '< ' . trim(substr($response, 0, 200));

        $code = (int) substr(trim($response), 0, 3);

        if (!in_array($code, $codes, true)) {
            throw new \RuntimeException(sprintf(
                'Mail server replied %d where %s was expected: %s',
                $code,
                implode('/', $codes),
                trim($response)
            ));
        }

        return $response;
    }

    private function disconnect(): void
    {
        if ($this->socket !== null) {
            @fclose($this->socket);
            $this->socket = null;
        }
    }

    /** Protocol transcript, shown on the Settings → Mail test screen. */
    public function transcript(): array
    {
        return $this->transcript;
    }
}
