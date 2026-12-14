<?php
/**
 * Integracao com a API REST do Mercado Pago.
 * Toda a comunicacao sai do back-end; credenciais nunca vao ao front-end.
 */
class MercadoPago
{
    private const API = 'https://api.mercadopago.com';

    public static function setting(string $key, string $default = ''): string
    {
        $v = Db::val('SELECT v FROM settings WHERE k = ?', [$key]);
        return $v === null ? $default : (string) $v;
    }

    public static function accessToken(): string
    {
        return trim(self::setting('mp_access_token'));
    }

    public static function publicKey(): string
    {
        return trim(self::setting('mp_public_key'));
    }

    public static function environment(): string
    {
        $e = strtolower(trim(self::setting('mp_environment', 'test')));
        return $e === 'production' ? 'production' : 'test';
    }

    public static function isProduction(): bool
    {
        return self::environment() === 'production';
    }

    public static function configured(): bool
    {
        return self::accessToken() !== '';
    }

    public static function webhookSecret(): string
    {
        return trim(self::setting('mp_webhook_secret'));
    }

    public static function webhookUrl(): string
    {
        $u = trim(self::setting('mp_webhook_url'));
        if ($u !== '') {
            return $u;
        }
        // Monta a partir da URL atual quando possivel.
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if ($host === '') {
            return '';
        }
        return $scheme . '://' . $host . '/recflix/api.php?action=webhook/mercadopago';
    }

    // ---------------- HTTP ----------------

    private static function request(string $method, string $path, ?array $body = null, array $query = []): array
    {
        $token = self::accessToken();
        if ($token === '') {
            throw new RuntimeException('Mercado Pago nao configurado. Informe o Access Token no painel.');
        }
        $url = self::API . $path;
        if ($query) {
            $url .= '?' . http_build_query($query);
        }
        $ch = curl_init($url);
        $headers = ['Accept: application/json', 'Content-Type: application/json', 'Authorization: Bearer ' . $token];
        if (in_array(strtoupper($method), ['POST', 'PUT'], true)) {
            $headers[] = 'X-Idempotency-Key: ' . bin2hex(random_bytes(16));
        }
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_USERAGENT => 'RECFLIX/1.0 (+MercadoPago)',
            CURLOPT_HTTPHEADER => $headers,
        ];
        if (strtoupper($method) === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = json_encode($body ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } elseif (strtoupper($method) === 'PUT') {
            $opts[CURLOPT_CUSTOMREQUEST] = 'PUT';
            $opts[CURLOPT_POSTFIELDS] = json_encode($body ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } elseif (strtoupper($method) === 'GET') {
            // default
        } else {
            $opts[CURLOPT_CUSTOMREQUEST] = strtoupper($method);
            if ($body !== null) {
                $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($errno !== 0) {
            throw new RuntimeException('Falha de rede ao consultar o Mercado Pago: ' . $err);
        }
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
        if ($status === 401 || $status === 403) {
            throw new RuntimeException('Credencial do Mercado Pago recusada. Confira o Access Token.');
        }
        if ($status === 429) {
            throw new RuntimeException('Limite de requisicoes do Mercado Pago atingido. Tente novamente em instantes.');
        }
        if ($status < 200 || $status >= 300) {
            $msg = is_array($data) ? ($data['message'] ?? ($data['error'] ?? ('HTTP ' . $status))) : ('HTTP ' . $status);
            if (is_array($data) && !empty($data['cause'][0]['description'])) {
                $msg .= ': ' . $data['cause'][0]['description'];
            }
            throw new RuntimeException('Mercado Pago respondeu: ' . $msg);
        }
        return is_array($data) ? $data : [];
    }

    public static function test(?string $tokenOverride = null): array
    {
        $old = null;
        if ($tokenOverride !== null && trim($tokenOverride) !== '') {
            $old = self::accessToken();
            Db::q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', ['mp_access_token', trim($tokenOverride)]);
        }
        try {
            $me = self::request('GET', '/users/me');
            $name = (string) ($me['nickname'] ?? ($me['first_name'] ?? 'conta'));
            $email = (string) ($me['email'] ?? '');
            return [
                'ok' => true,
                'message' => 'Conexao com o Mercado Pago validada com sucesso.',
                'account' => $name,
                'email' => $email,
                'environment' => self::environment(),
            ];
        } finally {
            if ($old !== null) {
                Db::q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', ['mp_access_token', $old]);
            }
        }
    }

    /**
     * Cria uma preferencia de checkout para um plano.
     * Retorna init_point (URL do checkout seguro).
     */
    public static function createPreference(array $plan, array $user, int $paymentId, string $webhookUrl): array
    {
        $isProd = self::isProduction();
        $currency = 'BRL';
        $title = (string) $plan['name'];
        $price = (float) $plan['price'];
        $body = [
            'items' => [[
                'title' => $title,
                'quantity' => 1,
                'unit_price' => $price,
                'currency_id' => $currency,
            ]],
            'payer' => [
                'name' => (string) $user['name'],
                'email' => (string) $user['email'],
            ],
            'external_reference' => (string) $paymentId,
            'statement_descriptor' => 'RECFLIX',
            'back_urls' => [
                'success' => self::frontUrl('plans?payment=success'),
                'failure' => self::frontUrl('plans?payment=failure'),
                'pending' => self::frontUrl('plans?payment=pending'),
            ],
            'auto_return' => 'approved',
        ];
        if ($webhookUrl !== '') {
            $body['notification_url'] = $webhookUrl;
        }
        $res = self::request('POST', '/checkout/preferences', $body);
        $initPoint = $isProd ? ($res['init_point'] ?? '') : ($res['sandbox_init_point'] ?? ($res['init_point'] ?? ''));
        if ($initPoint === '') {
            throw new RuntimeException('Mercado Pago nao retornou a URL de checkout.');
        }
        return [
            'preference_id' => (string) ($res['id'] ?? ''),
            'init_point' => $initPoint,
        ];
    }

    /**
     * Cria um pagamento Pix para um plano.
     * Retorna qr_code (copia e cola), qr_code_base64 (imagem) e o id do pagamento no MP.
     */
    public static function createPixPayment(array $plan, array $user, int $paymentId, string $webhookUrl, string $cpf = ''): array
    {
        $cpfDigits = preg_replace('/\D/', '', $cpf);
        $price = (float) $plan['price'];
        $title = (string) $plan['name'];
        $payer = [
            'email' => (string) $user['email'],
            'first_name' => (string) $user['name'],
        ];
        if (strlen($cpfDigits) === 11) {
            $payer['identification'] = [
                'type' => 'CPF',
                'number' => $cpfDigits,
            ];
        }
        $body = [
            'transaction_amount' => $price,
            'description' => 'RECFLIX - ' . $title,
            'payment_method_id' => 'pix',
            'payer' => $payer,
            'external_reference' => (string) $paymentId,
        ];
        if ($webhookUrl !== '') {
            $body['notification_url'] = $webhookUrl;
        }
        $res = self::request('POST', '/v1/payments', $body);
        $mpId = (string) ($res['id'] ?? '');
        if ($mpId === '') {
            throw new RuntimeException('Mercado Pago nao retornou o pagamento Pix.');
        }
        $tx = $res['point_of_interaction']['transaction_data'] ?? [];
        $qrCode = (string) ($tx['qr_code'] ?? '');
        $qrBase64 = (string) ($tx['qr_code_base64'] ?? '');
        if ($qrCode === '' && $qrBase64 === '') {
            throw new RuntimeException('Mercado Pago nao retornou o QR Code Pix.');
        }
        return [
            'mp_payment_id' => $mpId,
            'status' => (string) ($res['status'] ?? 'pending'),
            'qr_code' => $qrCode,
            'qr_code_base64' => $qrBase64,
            'ticket_url' => (string) ($tx['ticket_url'] ?? ''),
        ];
    }

    /** Busca um pagamento pelo id. */
    public static function getPayment(string $id): array
    {
        return self::request('GET', '/v1/payments/' . urlencode($id));
    }

    /** Valida a assinatura do webhook (HMAC SHA256) quando um segredo estiver configurado. */
    public static function verifyWebhookSignature(string $xSignature, string $xRequestId, string $dataId): bool
    {
        $secret = self::webhookSecret();
        if ($secret === '') {
            // Sem segredo configurado, nao bloqueia (validacao feita pela consulta a API).
            return true;
        }
        if ($xSignature === '') {
            return false;
        }
        // Formato: "ts=...,v1=..."
        $parts = [];
        foreach (explode(',', $xSignature) as $chunk) {
            $kv = explode('=', trim($chunk), 2);
            if (count($kv) === 2) {
                $parts[$kv[0]] = $kv[1];
            }
        }
        $ts = $parts['ts'] ?? '';
        $v1 = $parts['v1'] ?? '';
        if ($ts === '' || $v1 === '') {
            return false;
        }
        $manifest = 'id:' . $dataId . ';request-id:' . $xRequestId . ';ts:' . $ts . ';';
        $calc = hash_hmac('sha256', $manifest, $secret);
        return hash_equals($calc, $v1);
    }

    private static function frontUrl(string $path): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return $scheme . '://' . $host . '/recflix/' . ltrim($path, '/');
    }
}