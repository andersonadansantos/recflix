<?php

/**
 * Envio de e-mail por SMTP e template do e-mail de boas-vindas.
 * As credenciais ficam na tabela settings; nada de senha no codigo.
 */
class Mailer
{
    const DEFAULT_SUBJECT = 'Bem-vindo ao RECFLIX';

    const DEFAULT_BODY = '<h1 style="margin:0 0 12px;font-size:24px;line-height:1.25;color:#111111;">Bem-vindo(a), {{nome}}!</h1>
<p style="margin:0 0 16px;font-size:15px;line-height:1.6;color:#333333;">Sua conta no {{site}} foi criada com sucesso. Guarde os dados de acesso abaixo.</p>
<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;margin:0 0 18px;background:#f6f6f7;border-radius:8px;">
  <tr>
    <td style="padding:16px 18px;font-size:15px;line-height:1.7;color:#111111;">
      <strong>E-mail de acesso:</strong> {{email}}<br>
      <strong>Senha:</strong> {{senha}}
    </td>
  </tr>
</table>
<p style="margin:0 0 22px;">
  <a href="{{link_login}}" style="display:inline-block;background:#e50914;color:#ffffff;text-decoration:none;font-weight:700;font-size:15px;padding:13px 26px;border-radius:6px;">Entrar na plataforma</a>
</p>
<p style="margin:0 0 8px;font-size:13.5px;line-height:1.6;color:#555555;">Por seguranca, troque a senha em Minha conta &gt; Seguranca no primeiro acesso.</p>
<p style="margin:0;font-size:13.5px;line-height:1.6;color:#555555;">Se o botao nao abrir, copie e cole este link no navegador:<br><span style="color:#111111;word-break:break-all;">{{link_login}}</span></p>';

    public static function setting(string $key, string $default = ''): string
    {
        $v = Db::val('SELECT v FROM settings WHERE k = ?', [$key]);
        return $v === null || $v === '' ? $default : (string) $v;
    }

    public static function save(string $key, string $value): void
    {
        Db::q(
            'INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)',
            [$key, mb_substr($value, 0, 20000)]
        );
    }

    public static function smtpConfig(): array
    {
        return [
            'enabled' => self::setting('smtp_enabled', '0') === '1',
            'host' => self::setting('smtp_host'),
            'port' => (int) (self::setting('smtp_port', '587') ?: 587),
            'secure' => self::setting('smtp_secure', 'tls'),
            'user' => self::setting('smtp_user'),
            'pass' => self::setting('smtp_pass'),
            'from_email' => self::setting('smtp_from_email'),
            'from_name' => self::setting('smtp_from_name', 'RECFLIX'),
        ];
    }

    public static function ready(): bool
    {
        $c = self::smtpConfig();
        return $c['enabled'] && $c['host'] !== '' && $c['from_email'] !== '';
    }

    /** Endereco publico do site, usado no link do e-mail. */
    public static function siteUrl(): string
    {
        $configured = trim(self::setting('site_url'));
        if ($configured !== '') {
            return rtrim($configured, '/');
        }
        $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '/');
        $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
        if (PHP_SAPI === 'cli') {
            // Sem requisicao web (cron, testes), usa a pasta do projeto.
            $host = 'localhost';
            $dir = '/' . basename(RECFLIX_ROOT);
        }
        return ($https ? 'https://' : 'http://') . $host . $dir;
    }

    public static function loginUrl(): string
    {
        return self::siteUrl() . '/#/login';
    }

    public static function logoUrl(): string
    {
        return self::siteUrl() . '/assets/img/recflix.webp';
    }

    public static function subject(): string
    {
        return self::setting('welcome_email_subject', self::DEFAULT_SUBJECT);
    }

    public static function body(): string
    {
        return self::setting('welcome_email_body', self::DEFAULT_BODY);
    }

    /** Troca as marcas {{...}} pelos dados do usuario. */
    public static function fill(string $template, array $vars): string
    {
        foreach ($vars as $key => $value) {
            $template = str_replace('{{' . $key . '}}', (string) $value, $template);
        }
        return $template;
    }

    /**
     * Monta o HTML final: faixa preta com a logo no topo (fixa),
     * mensagem editavel no meio e rodape do site.
     */
    public static function wrap(string $bodyHtml): string
    {
        $site = htmlspecialchars(self::setting('site_name', 'RECFLIX'), ENT_QUOTES, 'UTF-8');
        $logo = htmlspecialchars(self::logoUrl(), ENT_QUOTES, 'UTF-8');
        $url = htmlspecialchars(self::siteUrl(), ENT_QUOTES, 'UTF-8');
        return '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="color-scheme" content="light">'
            . '<title>' . $site . '</title></head>'
            . '<body style="margin:0;padding:0;background:#f2f2f4;">'
            . '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;background:#f2f2f4;padding:24px 12px;">'
            . '<tr><td align="center">'
            . '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="width:100%;max-width:600px;border-collapse:collapse;background:#ffffff;border-radius:10px;overflow:hidden;">'
            // Faixa preta com a logo (nao editavel)
            . '<tr><td align="center" style="background:#000000;padding:22px 20px;">'
            . '<img src="' . $logo . '" alt="' . $site . '" width="164" height="31" style="display:block;border:0;outline:none;text-decoration:none;height:31px;width:auto;max-width:60%;">'
            . '</td></tr>'
            . '<tr><td style="padding:30px 30px 26px;font-family:Arial,Helvetica,sans-serif;color:#111111;">' . $bodyHtml . '</td></tr>'
            . '<tr><td style="padding:18px 30px 26px;border-top:1px solid #e6e6e8;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.6;color:#7a7a80;">'
            . 'Voce recebeu este e-mail porque criou uma conta em ' . $site . '. '
            . '<a href="' . $url . '" style="color:#7a7a80;">' . $url . '</a>'
            . '</td></tr>'
            . '</table></td></tr></table></body></html>';
    }

    public static function welcomeHtml(string $name, string $email, string $password): string
    {
        $body = self::fill(self::body(), [
            'nome' => htmlspecialchars($name, ENT_QUOTES, 'UTF-8'),
            'email' => htmlspecialchars($email, ENT_QUOTES, 'UTF-8'),
            'senha' => htmlspecialchars($password, ENT_QUOTES, 'UTF-8'),
            'link_login' => htmlspecialchars(self::loginUrl(), ENT_QUOTES, 'UTF-8'),
            'site' => htmlspecialchars(self::setting('site_name', 'RECFLIX'), ENT_QUOTES, 'UTF-8'),
        ]);
        return self::wrap($body);
    }

    /** Envia o e-mail de boas-vindas. Nunca quebra o cadastro. */
    public static function sendWelcome(string $email, string $name, string $password): bool
    {
        try {
            $html = self::welcomeHtml($name, $email, $password);
            return self::send($email, $name, self::subject(), $html);
        } catch (Throwable $e) {
            self::log('falha ao enviar boas-vindas para ' . $email . ': ' . $e->getMessage());
            return false;
        }
    }

    public static function log(string $line): void
    {
        @file_put_contents(
            RECFLIX_STORAGE . '/logs/mail.log',
            date('c') . ' ' . $line . "\n",
            FILE_APPEND
        );
    }

    /** Envia um HTML por SMTP. Devolve true quando o servidor aceita a mensagem. */
    public static function send(string $toEmail, string $toName, string $subject, string $html): bool
    {
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('E-mail de destino invalido.');
        }
        if (!self::ready()) {
            self::log('SMTP desativado; mensagem para ' . $toEmail . ' nao enviada ("' . $subject . '").');
            return false;
        }
        $c = self::smtpConfig();
        $host = $c['host'];
        $port = $c['port'] > 0 ? $c['port'] : 587;
        $secure = strtolower($c['secure']);
        $remote = ($secure === 'ssl' ? 'ssl://' : '') . $host . ':' . $port;
        $ctx = stream_context_create(['ssl' => ['SNI_enabled' => true, 'peer_name' => $host]]);
        $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            throw new RuntimeException('Nao foi possivel conectar em ' . $remote . ': ' . ($errstr ?: 'erro ' . $errno));
        }
        stream_set_timeout($fp, 15);
        try {
            self::expect($fp, 220);
            $name = self::hostname();
            self::command($fp, 'EHLO ' . $name, 250);
            if ($secure === 'tls') {
                $crypto = STREAM_CRYPTO_METHOD_TLS_CLIENT;
                if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) {
                    $crypto |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
                }
                if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                    $crypto |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
                }
                if (!@stream_socket_enable_crypto($fp, true, $crypto)) {
                    throw new RuntimeException('O servidor nao aceitou iniciar TLS. Verifique a porta e a opcao de seguranca.');
                }
                self::command($fp, 'EHLO ' . $name, 250);
            }
            if ($c['user'] !== '') {
                self::command($fp, 'AUTH LOGIN', 334);
                self::command($fp, base64_encode($c['user']), 334);
                self::command($fp, base64_encode($c['pass']), 235);
            }
            $from = $c['from_email'];
            self::command($fp, 'MAIL FROM:<' . $from . '>', 250);
            self::command($fp, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
            self::command($fp, 'DATA', 354);

            $headers = [
                'Date: ' . date('r'),
                'From: ' . self::encodeName($c['from_name']) . ' <' . $from . '>',
                'To: ' . self::encodeName($toName !== '' ? $toName : $toEmail) . ' <' . $toEmail . '>',
                'Subject: ' . self::encodeHeader($subject),
                'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . self::hostname() . '>',
                'MIME-Version: 1.0',
                'Content-Type: text/html; charset=UTF-8',
                'Content-Transfer-Encoding: 8bit',
            ];
            $data = implode("\r\n", $headers) . "\r\n\r\n" . str_replace("\n", "\r\n", $html);
            $data = preg_replace('/(?m)^\./', '..', $data);
            fwrite($fp, $data . "\r\n.\r\n");
            self::expect($fp, 250);
            self::command($fp, 'QUIT', [221, 250]);
            self::log('enviado para ' . $toEmail . ' ("' . $subject . '")');
            return true;
        } finally {
            @fclose($fp);
        }
    }

    /** Teste de configuracao com mensagem simples. */
    public static function test(string $toEmail): array
    {
        if (!self::ready()) {
            return ['ok' => false, 'message' => 'Ative o envio e preencha servidor e remetente antes de testar.'];
        }
        $html = self::wrap(
            '<h1 style="margin:0 0 10px;font-size:22px;color:#111111;">Teste de envio</h1>'
            . '<p style="margin:0 0 10px;font-size:15px;line-height:1.6;color:#333333;">Se voce recebeu esta mensagem, o SMTP do RECFLIX esta funcionando.</p>'
            . '<p style="margin:0;font-size:13px;color:#666666;">Servidor: ' . htmlspecialchars(self::smtpConfig()['host'], ENT_QUOTES, 'UTF-8') . '</p>'
        );
        try {
            $ok = self::send($toEmail, '', 'Teste de e-mail do RECFLIX', $html);
            return $ok
                ? ['ok' => true, 'message' => 'E-mail de teste enviado para ' . $toEmail . '.']
                : ['ok' => false, 'message' => 'Envio desativado. Ative e salve a configuracao primeiro.'];
        } catch (Throwable $e) {
            self::log('teste SMTP falhou: ' . $e->getMessage());
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    private static function hostname(): string
    {
        $host = (string) ($_SERVER['SERVER_NAME'] ?? '');
        if ($host === '' || $host === 'localhost') {
            $host = 'recflix.local';
        }
        return preg_replace('/[^a-z0-9.\-]/i', '', $host) ?: 'recflix.local';
    }

    private static function encodeHeader(string $value): string
    {
        if (preg_match('/[\x80-\xFF]/', $value)) {
            return '=?UTF-8?B?' . base64_encode($value) . '?=';
        }
        return $value;
    }

    private static function encodeName(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return 'RECFLIX';
        }
        $name = str_replace(['\\', '"'], '', $name);
        return preg_match('/[\x80-\xFF]/', $name) ? self::encodeHeader($name) : '"' . $name . '"';
    }

    private static function command($fp, string $line, $expect): string
    {
        fwrite($fp, $line . "\r\n");
        return self::expect($fp, $expect);
    }

    private static function expect($fp, $expect): string
    {
        $codes = is_array($expect) ? $expect : [$expect];
        $out = '';
        $code = 0;
        while (($line = fgets($fp, 515)) !== false) {
            $out .= $line;
            $code = (int) substr($line, 0, 3);
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        if ($out === '') {
            throw new RuntimeException('O servidor SMTP encerrou a conexao sem resposta.');
        }
        if (!in_array($code, $codes, true)) {
            $clean = trim(preg_replace('/\s+/', ' ', $out));
            throw new RuntimeException('SMTP respondeu ' . $code . ': ' . mb_substr($clean, 0, 300));
        }
        return $out;
    }
}
