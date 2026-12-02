<?php
/**
 * PHPMailer — minimal compatible implementation for TUNEDIK.
 * Implements the subset of the PHPMailer 6.x API used by includes/mailer.php.
 * Supports SMTP with STARTTLS (port 587) and SMTPS/SSL (port 465).
 */

namespace PHPMailer\PHPMailer;

class PHPMailer
{
    // ── Encryption constants ──────────────────────────────────────
    const ENCRYPTION_STARTTLS = 'tls';
    const ENCRYPTION_SMTPS    = 'ssl';

    // ── SMTP settings ─────────────────────────────────────────────
    public string $Host       = 'localhost';
    public int    $Port       = 587;
    public bool   $SMTPAuth   = true;
    public string $Username   = '';
    public string $Password   = '';
    public string $SMTPSecure = self::ENCRYPTION_STARTTLS;
    public int    $SMTPDebug  = 0;
    public int    $Timeout    = 30;
    public bool   $SMTPAutoTLS = true;
    public array  $SMTPOptions = [];

    // ── Message fields ────────────────────────────────────────────
    public string $CharSet    = 'UTF-8';
    public string $Subject    = '';
    public string $Body       = '';
    public string $AltBody    = '';
    public bool   $isHtml     = false;

    // ── From / reply-to ───────────────────────────────────────────
    private array $from       = ['', ''];
    private array $replyTo    = [];
    private array $to         = [];
    private array $cc         = [];
    private array $bcc        = [];

    private bool  $useSmtp    = false;
    private bool  $exceptions;

    // ── Constructor ───────────────────────────────────────────────

    public function __construct(bool $exceptions = false)
    {
        $this->exceptions = $exceptions;
    }

    // ── Configuration helpers ─────────────────────────────────────

    public function isSMTP(): void
    {
        $this->useSmtp = true;
    }

    public function isMail(): void
    {
        $this->useSmtp = false;
    }

    public function isHTML(bool $isHtml = true): void
    {
        $this->isHtml = $isHtml;
    }

    public function setFrom(string $address, string $name = '', bool $auto = true): bool
    {
        $this->from = [trim($address), trim($name)];
        return true;
    }

    public function addAddress(string $address, string $name = ''): bool
    {
        $this->to[] = [trim($address), trim($name)];
        return true;
    }

    public function addCC(string $address, string $name = ''): bool
    {
        $this->cc[] = [trim($address), trim($name)];
        return true;
    }

    public function addBCC(string $address, string $name = ''): bool
    {
        $this->bcc[] = [trim($address), trim($name)];
        return true;
    }

    public function addReplyTo(string $address, string $name = ''): bool
    {
        $this->replyTo[] = [trim($address), trim($name)];
        return true;
    }

    public function clearAddresses(): void    { $this->to  = []; }
    public function clearCCs(): void          { $this->cc  = []; }
    public function clearBCCs(): void         { $this->bcc = []; }
    public function clearAllRecipients(): void { $this->to = $this->cc = $this->bcc = []; }

    // ── Send ──────────────────────────────────────────────────────

    public function send(): bool
    {
        if (empty($this->to)) {
            return $this->doException('No recipients specified.');
        }
        if (empty($this->from[0])) {
            return $this->doException('Sender address not set.');
        }

        try {
            if ($this->useSmtp) {
                return $this->sendViaSMTP();
            }
            return $this->sendViaMail();
        } catch (Exception $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->doException($e->getMessage());
        }
    }

    // ── SMTP sending ──────────────────────────────────────────────

    private function sendViaSMTP(): bool
    {
        $smtp = new SMTP();
        $smtp->do_debug = $this->SMTPDebug;

        $host    = $this->Host;
        $port    = $this->Port;
        $secure  = strtolower($this->SMTPSecure);

        // For SSL (port 465), prefix host with ssl://
        $connectHost = ($secure === self::ENCRYPTION_SMTPS)
            ? 'ssl://' . $host
            : 'tcp://' . $host;

        if (!$smtp->connect($connectHost, $port, $this->Timeout, $this->SMTPOptions)) {
            return $this->doException('SMTP connect failed: ' . $smtp->getError());
        }

        $localhost = gethostname() ?: 'localhost';
        if (!$smtp->hello($localhost)) {
            $smtp->close();
            return $this->doException('SMTP EHLO failed: ' . $smtp->getError());
        }

        // STARTTLS upgrade
        if ($secure === self::ENCRYPTION_STARTTLS || ($this->SMTPAutoTLS && $smtp->getServerExt('STARTTLS'))) {
            if (!$smtp->startTLS()) {
                $smtp->close();
                return $this->doException('STARTTLS failed: ' . $smtp->getError());
            }
            // Re-EHLO after TLS upgrade
            if (!$smtp->hello($localhost)) {
                $smtp->close();
                return $this->doException('Post-STARTTLS EHLO failed: ' . $smtp->getError());
            }
        }

        // Authenticate
        if ($this->SMTPAuth) {
            if (!$smtp->authenticate($this->Username, $this->Password)) {
                $smtp->close();
                return $this->doException('SMTP auth failed: ' . $smtp->getError());
            }
        }

        // MAIL FROM
        if (!$smtp->mail($this->from[0])) {
            $smtp->close();
            return $this->doException('MAIL FROM failed: ' . $smtp->getError());
        }

        // RCPT TO
        foreach (array_merge($this->to, $this->cc, $this->bcc) as [$addr, $_]) {
            if (!$smtp->recipient($addr)) {
                $smtp->close();
                return $this->doException("RCPT TO <{$addr}> failed: " . $smtp->getError());
            }
        }

        // DATA
        $raw = $this->buildMessage();
        if (!$smtp->data($raw)) {
            $smtp->close();
            return $this->doException('DATA failed: ' . $smtp->getError());
        }

        $smtp->quit();
        return true;
    }

    // ── PHP mail() fallback ───────────────────────────────────────

    private function sendViaMail(): bool
    {
        $headers = $this->buildHeaders();
        $subject = $this->Subject;
        $body    = $this->isHtml ? $this->Body : ($this->AltBody ?: $this->Body);
        $to      = implode(', ', array_map(fn($r) => $this->formatAddress($r), $this->to));

        if (!mail($to, $subject, $body, $headers)) {
            return $this->doException('mail() function failed.');
        }
        return true;
    }

    // ── Message building ──────────────────────────────────────────

    private function buildMessage(): string
    {
        $headers = $this->buildHeaders();
        $body    = $this->buildBody();
        return $headers . "\r\n\r\n" . $body;
    }

    private function buildHeaders(bool $forMail = false): string
    {
        $h  = '';
        $nl = "\r\n";

        $fromFmt = $this->formatAddress($this->from);
        if (!$forMail) {
            foreach ($this->to as $r)  $h .= 'To: '   . $this->formatAddress($r) . $nl;
        }
        $h .= 'From: '    . $fromFmt . $nl;
        $h .= 'Subject: ' . $this->encodeHeader($this->Subject) . $nl;
        $h .= 'Date: '    . date('r') . $nl;
        $h .= 'MIME-Version: 1.0' . $nl;
        $h .= 'Message-ID: <' . md5(uniqid(microtime(true), true)) . '@' . (gethostname() ?: 'localhost') . '>' . $nl;
        $h .= 'X-Mailer: PHPMailer' . $nl;

        if ($this->cc) {
            $h .= 'Cc: ' . implode(', ', array_map(fn($r) => $this->formatAddress($r), $this->cc)) . $nl;
        }
        foreach ($this->replyTo as $r) {
            $h .= 'Reply-To: ' . $this->formatAddress($r) . $nl;
        }

        if ($this->isHtml && $this->AltBody !== '') {
            $boundary = 'b_' . md5(uniqid('', true));
            $h .= "Content-Type: multipart/alternative; boundary=\"{$boundary}\"" . $nl;
            // Store boundary for body building
            $this->_boundary = $boundary;
        } else {
            if ($this->isHtml) {
                $h .= "Content-Type: text/html; charset={$this->CharSet}" . $nl;
            } else {
                $h .= "Content-Type: text/plain; charset={$this->CharSet}" . $nl;
            }
            $h .= 'Content-Transfer-Encoding: base64' . $nl;
        }

        return rtrim($h);
    }

    private string $_boundary = '';

    private function buildBody(): string
    {
        $nl = "\r\n";

        if ($this->isHtml && $this->AltBody !== '' && $this->_boundary !== '') {
            $boundary = $this->_boundary;
            $body  = "--{$boundary}{$nl}";
            $body .= "Content-Type: text/plain; charset={$this->CharSet}{$nl}";
            $body .= "Content-Transfer-Encoding: base64{$nl}{$nl}";
            $body .= chunk_split(base64_encode($this->AltBody), 76, $nl);
            $body .= "{$nl}--{$boundary}{$nl}";
            $body .= "Content-Type: text/html; charset={$this->CharSet}{$nl}";
            $body .= "Content-Transfer-Encoding: base64{$nl}{$nl}";
            $body .= chunk_split(base64_encode($this->Body), 76, $nl);
            $body .= "{$nl}--{$boundary}--{$nl}";
            return $body;
        }

        $content = $this->isHtml ? $this->Body : ($this->AltBody ?: $this->Body);
        return chunk_split(base64_encode($content), 76, $nl);
    }

    // ── Utilities ─────────────────────────────────────────────────

    private function formatAddress(array $addr): string
    {
        [$email, $name] = $addr;
        if ($name === '') return $email;
        return $this->encodeHeader($name) . ' <' . $email . '>';
    }

    private function encodeHeader(string $str): string
    {
        if (preg_match('/[^\x20-\x7E]/', $str)) {
            return '=?' . $this->CharSet . '?B?' . base64_encode($str) . '?=';
        }
        return $str;
    }

    private function doException(string $msg): bool
    {
        if ($this->exceptions) {
            throw new Exception($msg);
        }
        error_log('PHPMailer: ' . $msg);
        return false;
    }

    // ── Static helpers used by some codebases ─────────────────────

    public static function rfcDate(): string
    {
        return date('r');
    }

    public function getLastMessageID(): string
    {
        return '';
    }
}
