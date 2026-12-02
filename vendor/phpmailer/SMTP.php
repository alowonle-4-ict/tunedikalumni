<?php
/**
 * PHPMailer SMTP class — minimal compatible implementation.
 * Supports STARTTLS (port 587) and SMTPS/SSL (port 465).
 * AUTH LOGIN and AUTH PLAIN supported.
 */

namespace PHPMailer\PHPMailer;

class SMTP
{
    const DEFAULT_SMTP_PORT    = 25;
    const MAX_LINE_LENGTH      = 998;
    const DEBUG_OFF            = 0;
    const DEBUG_CLIENT         = 1;
    const DEBUG_SERVER         = 2;
    const DEBUG_CONNECTION     = 3;
    const DEBUG_LOWLEVEL       = 4;

    public int    $do_debug  = self::DEBUG_OFF;
    public string $Debugoutput = 'echo';

    /** @var resource|null */
    private $smtp_conn = null;
    private string $error     = '';
    private string $helo_rply = '';
    private array  $server_caps = [];

    // ── Connection ────────────────────────────────────────────────

    public function connect(string $host, int $port = self::DEFAULT_SMTP_PORT, int $timeout = 30, array $options = []): bool
    {
        $this->error = '';
        $this->smtp_conn = null;

        $context = stream_context_create(['ssl' => array_merge([
            'verify_peer'       => true,
            'verify_peer_name'  => true,
            'allow_self_signed' => false,
        ], $options['ssl'] ?? [])]);

        $errno  = 0;
        $errstr = '';

        $this->smtp_conn = @stream_socket_client(
            $host . ':' . $port,
            $errno,
            $errstr,
            $timeout,
            STREAM_CLIENT_CONNECT,
            $context
        );

        if (!is_resource($this->smtp_conn)) {
            $this->error = "Failed to connect to {$host}:{$port} — {$errstr} ({$errno})";
            return false;
        }

        stream_set_timeout($this->smtp_conn, $timeout);
        $announce = $this->get_lines();
        if (substr($announce, 0, 3) !== '220') {
            $this->error = 'Server did not respond with 220 greeting: ' . $announce;
            $this->close();
            return false;
        }
        return true;
    }

    public function startTLS(): bool
    {
        if (!$this->sendCommand('STARTTLS', 'STARTTLS', 220)) {
            return false;
        }
        $crypto = STREAM_CRYPTO_METHOD_TLS_CLIENT
                | STREAM_CRYPTO_METHOD_TLSv1_1_CLIENT
                | STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
        if (!stream_socket_enable_crypto($this->smtp_conn, true, $crypto)) {
            $this->error = 'Failed to start TLS encryption.';
            return false;
        }
        return true;
    }

    public function hello(string $host = ''): bool
    {
        return $this->sendHello('EHLO', $host) || $this->sendHello('HELO', $host);
    }

    private function sendHello(string $hello, string $host): bool
    {
        $noerror = $this->sendCommand($hello, "$hello $host", 250);
        $this->helo_rply = $this->last_reply;
        if ($noerror) {
            $this->parseCapabilities($this->helo_rply);
        }
        return $noerror;
    }

    private function parseCapabilities(string $response): void
    {
        $this->server_caps = [];
        foreach (explode("\n", $response) as $line) {
            $line = trim($line);
            if (preg_match('/^[0-9]+-(.+)$/', $line, $m) || preg_match('/^[0-9]+ (.+)$/', $line, $m)) {
                $parts = explode(' ', $m[1]);
                $cap   = strtoupper(array_shift($parts));
                $this->server_caps[$cap] = $parts;
            }
        }
    }

    public function getServerExt(string $name): bool|array
    {
        return $this->server_caps[strtoupper($name)] ?? false;
    }

    // ── Auth ──────────────────────────────────────────────────────

    public function authenticate(string $username, string $password, ?string $authtype = null): bool
    {
        if (!$authtype) {
            $authtype = 'LOGIN';
            if ($this->getServerExt('AUTH') !== false) {
                $auths = (array)$this->getServerExt('AUTH');
                if (in_array('PLAIN', $auths))  $authtype = 'PLAIN';
                if (in_array('LOGIN', $auths))  $authtype = 'LOGIN';
                if (in_array('XOAUTH2', $auths) && $password === '') $authtype = 'XOAUTH2';
            }
        }

        switch ($authtype) {
            case 'PLAIN':
                if (!$this->sendCommand('AUTH PLAIN', 'AUTH PLAIN ' . base64_encode("\0" . $username . "\0" . $password), 235)) {
                    return false;
                }
                break;

            case 'LOGIN':
                if (!$this->sendCommand('AUTH LOGIN', 'AUTH LOGIN', 334)) {
                    return false;
                }
                if (!$this->sendCommand('Username', base64_encode($username), 334)) {
                    return false;
                }
                if (!$this->sendCommand('Password', base64_encode($password), 235)) {
                    return false;
                }
                break;

            default:
                $this->error = "Unsupported auth type: {$authtype}";
                return false;
        }
        return true;
    }

    // ── Message ───────────────────────────────────────────────────

    public function mail(string $from): bool
    {
        return $this->sendCommand('MAIL FROM', "MAIL FROM:<{$from}>", 250);
    }

    public function recipient(string $address, ?int $dsn = null): bool
    {
        return $this->sendCommand('RCPT TO', "RCPT TO:<{$address}>", [250, 251]);
    }

    public function data(string $msg_data): bool
    {
        if (!$this->sendCommand('DATA', 'DATA', 354)) {
            return false;
        }

        // Ensure lines ending with \r\n, escape leading dots
        $lines = explode("\r\n", str_replace(["\r\n", "\r", "\n"], "\r\n", $msg_data));
        $data  = '';
        foreach ($lines as $line) {
            if (strlen($line) > 0 && $line[0] === '.') {
                $line = '.' . $line;
            }
            $data .= $line . "\r\n";
        }
        $data .= ".\r\n";

        fwrite($this->smtp_conn, $data);
        return $this->get_lines() !== '' && substr(ltrim($this->last_reply), 0, 3) === '250';
    }

    public function quit(bool $close_on_error = true): bool
    {
        $this->sendCommand('QUIT', 'QUIT', 221);
        $this->close();
        return true;
    }

    public function close(): void
    {
        if (is_resource($this->smtp_conn)) {
            fclose($this->smtp_conn);
            $this->smtp_conn = null;
        }
    }

    public function connected(): bool
    {
        return is_resource($this->smtp_conn);
    }

    // ── Low-level helpers ─────────────────────────────────────────

    private string $last_reply = '';

    private function sendCommand(string $command, string $commandstring, int|array $expect): bool
    {
        if (!is_resource($this->smtp_conn)) {
            $this->error = "SMTP not connected when sending {$command}";
            return false;
        }
        fwrite($this->smtp_conn, $commandstring . "\r\n");
        $this->last_reply = $this->get_lines();
        $code = (int)substr(ltrim($this->last_reply), 0, 3);
        $expect = (array)$expect;
        if (!in_array($code, $expect, true)) {
            $this->error = "{$command} command failed: {$this->last_reply}";
            return false;
        }
        return true;
    }

    private function get_lines(): string
    {
        if (!is_resource($this->smtp_conn)) return '';
        $data = '';
        $endtime = time() + 60;
        while (is_resource($this->smtp_conn) && !feof($this->smtp_conn)) {
            $str = fgets($this->smtp_conn, 515);
            if ($str === false) break;
            $data .= $str;
            // A response line not starting with a dash (continuation marker) signals end
            if (strlen($str) >= 4 && $str[3] !== '-') break;
            if (time() > $endtime) break;
        }
        $this->last_reply = $data;
        return $data;
    }

    public function getError(): string
    {
        return $this->error;
    }

    public function getServerCapabilities(): array
    {
        return $this->server_caps;
    }
}
