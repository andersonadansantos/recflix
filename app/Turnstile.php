<?php

class Turnstile
{
    public static function siteKey(): string
    {
        $key = Db::val('SELECT v FROM settings WHERE k = ?', ['turnstile_site_key']);
        return $key !== null && $key !== '' ? (string) $key : '0x4AAAAAAGrN45WED5EHQxEK';
    }

    /**
     * O Cloudflare Turnstile so aceita os dominios cadastrados na chave.
     * Em localhost e na rede local (IP privado) o widget nao carrega,
     * entao a verificacao e dispensada nesses acessos.
     */
    public static function requiredForCurrentHost(): bool
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $host = trim((string) preg_replace('/:\d+$/', '', $host));
        $remote = strtolower((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        return !(self::isLocalHost($host) && self::isLocalAddress($remote));
    }

    private static function isLocalAddress(string $value): bool
    {
        $value = trim($value, '[]');
        if ($value === '') {
            return false;
        }
        if ($value === '::1' || str_starts_with($value, '127.')) {
            return true;
        }
        if (str_starts_with($value, '10.') || str_starts_with($value, '192.168.')) {
            return true;
        }
        if (preg_match('/^172\.(1[6-9]|2\d|3[01])\./', $value)) {
            return true;
        }
        return false;
    }

    private static function isLocalHost(string $host): bool
    {
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local')) {
            return true;
        }
        return self::isLocalAddress($host);
    }

    public static function verify(string $token, ?string $ip = null): void
    {
        if (!self::requiredForCurrentHost()) {
            return;
        }

        $token = trim($token);
        if ($token === '') {
            throw new RuntimeException('Verificacao de seguranca nao concluida. Complete o desafio e tente novamente.');
        }

        $secret = Db::val('SELECT v FROM settings WHERE k = ?', ['turnstile_secret_key']);
        if ($secret === null || $secret === '') {
            throw new RuntimeException('Verificacao de seguranca indisponivel no servidor. Avise o administrador.');
        }

        $payload = [
            'secret' => (string) $secret,
            'response' => $token,
        ];
        if ($ip !== null && $ip !== '') {
            $payload['remoteip'] = $ip;
        }

        $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
        if ($ch === false) {
            throw new RuntimeException('Falha ao iniciar a verificacao de seguranca.');
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false || $curlError !== '') {
            throw new RuntimeException('Nao foi possivel validar a verificacao de seguranca. Tente novamente.');
        }
        if ($httpCode !== 200) {
            throw new RuntimeException('Servico de verificacao de seguranca indisponivel. Tente novamente.');
        }

        $data = json_decode((string) $response, true);
        if (!is_array($data) || empty($data['success'])) {
            $codes = [];
            if (is_array($data['error-codes'] ?? null)) {
                $codes = $data['error-codes'];
            }
            $message = 'Verificacao de seguranca invalida ou expirada. Tente novamente.';
            if (in_array('timeout-or-duplicate', $codes, true)) {
                $message = 'A verificacao expirou ou ja foi utilizada. Refaca o desafio.';
            }
            throw new RuntimeException($message);
        }
    }
}
