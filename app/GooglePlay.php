<?php

class GooglePlay
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const API_BASE = 'https://androidpublisher.googleapis.com/androidpublisher/v3';
    private const SCOPE = 'https://www.googleapis.com/auth/androidpublisher';

    public static function setting(string $key, string $default = ''): string
    {
        $v = Db::val('SELECT v FROM settings WHERE k = ?', [$key]);
        return $v === null ? $default : (string) $v;
    }

    public static function enabled(): bool
    {
        return self::setting('gp_billing_enabled', '0') === '1';
    }

    public static function packageName(): string
    {
        return trim(self::setting('gp_package_name'));
    }

    public static function appName(): string
    {
        return trim(self::setting('gp_app_name', 'RECFLIX')) ?: 'RECFLIX';
    }

    public static function projectId(): string
    {
        return trim(self::setting('gp_project_id'));
    }

    public static function serviceAccountJson(): string
    {
        return trim(self::setting('gp_service_account_json'));
    }

    public static function configured(): bool
    {
        return self::packageName() !== '' && self::serviceAccountJson() !== '';
    }

    public static function markCommunication(string $status, string $message = ''): void
    {
        Db::q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', ['gp_last_communication', date('Y-m-d H:i:s')]);
        if ($status !== '') {
            Db::q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', ['gp_status', $status]);
        }
        if ($message !== '') {
            Db::q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', ['gp_last_error', mb_substr($message, 0, 500)]);
        } else {
            Db::q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', ['gp_last_error', '']);
        }
    }

    public static function test(?string $jsonOverride = null): array
    {
        $json = $jsonOverride !== null && trim($jsonOverride) !== '' ? trim($jsonOverride) : self::serviceAccountJson();
        if ($json === '') {
            throw new RuntimeException('Informe o JSON da conta de servico da Google Play.');
        }
        $data = json_decode($json, true);
        if (!is_array($data) || empty($data['client_email']) || empty($data['private_key'])) {
            throw new RuntimeException('JSON da conta de servico invalido.');
        }
        $token = self::fetchAccessToken($data);
        // Tenta uma chamada leve: lista de assinaturas nao existe sem produto; apenas valida token.
        self::markCommunication('connected', '');
        Db::q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', ['gp_last_test_result', 'Conexao validada com sucesso.']);
        return [
            'ok' => true,
            'message' => 'Conexao com a Google Play Developer API validada com sucesso.',
            'account' => $data['client_email'],
            'project' => $data['project_id'] ?? '',
        ];
    }

    private static function fetchAccessToken(array $sa): string
    {
        $now = time();
        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        $claim = [
            'iss' => $sa['client_email'],
            'scope' => self::SCOPE,
            'aud' => self::TOKEN_URL,
            'iat' => $now,
            'exp' => $now + 3600,
        ];
        $jwt = self::encodeJwt($header, $claim, $sa['private_key']);
        $ch = curl_init(self::TOKEN_URL);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_TIMEOUT => 30,
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($err !== '') {
            throw new RuntimeException('Falha de rede ao autenticar na Google: ' . $err);
        }
        $data = json_decode((string) $raw, true);
        if ($status < 200 || $status >= 300 || empty($data['access_token'])) {
            $msg = is_array($data) ? ($data['error_description'] ?? ($data['error'] ?? ('HTTP ' . $status))) : ('HTTP ' . $status);
            throw new RuntimeException('Falha ao obter token da Google: ' . $msg);
        }
        return (string) $data['access_token'];
    }

    private static function encodeJwt(array $header, array $claim, string $privateKey): string
    {
        $segments = [
            self::base64UrlEncode(json_encode($header, JSON_UNESCAPED_SLASHES)),
            self::base64UrlEncode(json_encode($claim, JSON_UNESCAPED_SLASHES)),
        ];
        $signingInput = implode('.', $segments);
        $signature = '';
        if (!openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Falha ao assinar JWT da conta de servico.');
        }
        $segments[] = self::base64UrlEncode($signature);
        return implode('.', $segments);
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function accessToken(): string
    {
        $sa = json_decode(self::serviceAccountJson(), true);
        if (!is_array($sa)) {
            throw new RuntimeException('Conta de servico nao configurada.');
        }
        return self::fetchAccessToken($sa);
    }

    /**
     * Consulta o estado de uma assinatura na Google Play Developer API.
     * Retorna array com campos relevantes.
     */
    public static function getSubscription(string $packageName, string $purchaseToken): array
    {
        if ($packageName === '' || $purchaseToken === '') {
            throw new InvalidArgumentException('Package name e purchase token sao obrigatorios.');
        }
        $token = self::accessToken();
        $url = self::API_BASE . '/applications/' . rawurlencode($packageName) . '/purchases/subscriptionsv2/tokens/' . rawurlencode($purchaseToken);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Accept: application/json'],
            CURLOPT_TIMEOUT => 30,
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($err !== '') {
            throw new RuntimeException('Falha de rede ao consultar a Google Play: ' . $err);
        }
        $data = json_decode((string) $raw, true);
        if ($status < 200 || $status >= 300) {
            $msg = is_array($data) ? ($data['error']['message'] ?? ('HTTP ' . $status)) : ('HTTP ' . $status);
            throw new RuntimeException('Google Play respondeu: ' . $msg);
        }
        return is_array($data) ? $data : [];
    }

    /**
     * Valida e sincroniza uma compra com o usuario Recflix.
     */
    public static function syncPurchase(int $userId, string $purchaseToken, ?string $expectedProductId = null): array
    {
        $packageName = self::packageName();
        if (!self::configured()) {
            throw new RuntimeException('Google Play Billing nao configurado.');
        }
        if ($userId <= 0) {
            throw new RuntimeException('Usuario invalido.');
        }
        $purchaseToken = trim($purchaseToken);
        if ($purchaseToken === '') {
            throw new RuntimeException('Purchase token obrigatorio.');
        }

        // Impedir vinculo do mesmo token a contas diferentes.
        $existing = Db::one('SELECT * FROM google_play_purchases WHERE purchase_token = ? LIMIT 1', [$purchaseToken]);
        if ($existing && (int) $existing['user_id'] !== $userId && (int) $existing['user_id'] > 0) {
            throw new RuntimeException('Este token de compra ja esta vinculado a outra conta.');
        }

        $data = self::getSubscription($packageName, $purchaseToken);
        $lineItem = null;
        if (!empty($data['lineItems']) && is_array($data['lineItems'])) {
            $lineItem = $data['lineItems'][0];
        }
        $productId = (string) ($lineItem['productId'] ?? ($expectedProductId ?? ''));
        $basePlanId = (string) ($lineItem['basePlanId'] ?? '');
        $expiryStr = $lineItem['expiryTime'] ?? null;
        $startTimeStr = $data['startTime'] ?? null;
        $autoRenewing = isset($lineItem['autoRenewingPlan']) ? 1 : (isset($data['autoRenewing']) ? (int) $data['autoRenewing'] : null);

        $state = (string) ($data['subscriptionState'] ?? 'SUBSCRIPTION_STATE_UNSPECIFIED');
        $orderId = (string) ($data['latestOrderId'] ?? '');

        // Mapear produto Google -> plano interno.
        $product = Db::one(
            'SELECT * FROM google_play_products WHERE product_id = ? AND (base_plan_id IS NULL OR base_plan_id = ? OR base_plan_id = "") AND is_active = 1 LIMIT 1',
            [$productId, $basePlanId]
        );
        if (!$product) {
            $product = Db::one('SELECT * FROM google_play_products WHERE product_id = ? AND is_active = 1 LIMIT 1', [$productId]);
        }
        if (!$product || empty($product['plan_id'])) {
            throw new RuntimeException('Produto Google nao vinculado a um plano interno.');
        }
        $planId = (int) $product['plan_id'];

        $status = 'pending';
        if (in_array($state, ['SUBSCRIPTION_STATE_ACTIVE', 'SUBSCRIPTION_STATE_IN_GRACE_PERIOD'], true)) {
            $status = 'active';
        } elseif (in_array($state, ['SUBSCRIPTION_STATE_CANCELED'], true)) {
            $status = 'canceled';
        } elseif (in_array($state, ['SUBSCRIPTION_STATE_EXPIRED', 'SUBSCRIPTION_STATE_ON_HOLD'], true)) {
            $status = 'expired';
        }

        $expiryTime = $expiryStr ? date('Y-m-d H:i:s', strtotime($expiryStr)) : null;
        $startTime = $startTimeStr ? date('Y-m-d H:i:s', strtotime($startTimeStr)) : date('Y-m-d H:i:s');

        // Upsert purchase record.
        $purchaseId = $existing ? (int) $existing['id'] : 0;
        $payload = [
            'user_id' => $userId,
            'purchase_token' => $purchaseToken,
            'product_id' => $productId,
            'base_plan_id' => $basePlanId !== '' ? $basePlanId : null,
            'google_order_id' => $orderId !== '' ? $orderId : null,
            'status' => $status,
            'purchase_state' => null,
            'auto_renewing' => $autoRenewing,
            'start_time' => $startTime,
            'expiry_time' => $expiryTime,
            'next_renewal_time' => $expiryTime,
            'raw_payload' => json_encode($data, JSON_UNESCAPED_UNICODE),
            'validated_at' => date('Y-m-d H:i:s'),
            'validation_status' => 'valid',
        ];
        if ($purchaseId > 0) {
            $sets = [];
            foreach (array_keys($payload) as $c) {
                $sets[] = "`$c` = ?";
            }
            Db::q('UPDATE google_play_purchases SET ' . implode(', ', $sets) . ' WHERE id = ?', array_merge(array_values($payload), [$purchaseId]));
        } else {
            $cols = array_keys($payload);
            $sql = 'INSERT INTO google_play_purchases (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
            Db::q($sql, array_values($payload));
            $purchaseId = (int) Db::pdo()->lastInsertId();
        }

        // Vincular a assinatura interna.
        $subId = null;
        if ($status === 'active') {
            // Expira outras assinaturas ativas do usuario.
            Db::q("UPDATE subscriptions SET status = 'expired' WHERE user_id = ? AND status = 'active' AND gateway <> 'google_play'", [$userId]);
            // Procura assinatura google existente.
            $sub = Db::one('SELECT id FROM subscriptions WHERE user_id = ? AND gateway = "google_play" AND gateway_subscription_id = ? LIMIT 1', [$userId, $purchaseToken]);
            if ($sub) {
                Db::update('subscriptions', [
                    'plan_id' => $planId,
                    'status' => 'active',
                    'started_at' => $startTime,
                    'expires_at' => $expiryTime,
                    'auto_renew' => $autoRenewing,
                    'updated_at' => date('Y-m-d H:i:s'),
                ], 'id = ?', [(int) $sub['id']]);
                $subId = (int) $sub['id'];
            } else {
                $subId = Db::insert('subscriptions', [
                    'user_id' => $userId,
                    'plan_id' => $planId,
                    'status' => 'active',
                    'started_at' => $startTime,
                    'expires_at' => $expiryTime,
                    'gateway' => 'google_play',
                    'gateway_subscription_id' => $purchaseToken,
                    'auto_renew' => $autoRenewing,
                ]);
            }
            Db::update('google_play_purchases', ['subscription_id' => $subId], 'id = ?', [$purchaseId]);
        } elseif ($status === 'canceled' || $status === 'expired') {
            Db::q("UPDATE subscriptions SET status = ? WHERE user_id = ? AND gateway = 'google_play' AND gateway_subscription_id = ?", [$status, $userId, $purchaseToken]);
        }

        self::markCommunication('connected', '');
        return [
            'status' => $status,
            'subscription_id' => $subId,
            'plan_id' => $planId,
            'product_id' => $productId,
            'expiry_time' => $expiryTime,
            'subscription_state' => $state,
        ];
    }

    /**
     * Processa notificacao RTDN (Pub/Sub push).
     */
    public static function handleNotification(array $envelope): array
    {
        $messageId = (string) ($envelope['message']['messageId'] ?? ($envelope['messageId'] ?? uniqid('msg_', true)));
        $dataB64 = $envelope['message']['data'] ?? '';
        $raw = $dataB64 !== '' ? base64_decode($dataB64, true) : '';
        $payload = $raw !== false && $raw !== '' ? json_decode($raw, true) : [];
        if (!is_array($payload)) {
            $payload = [];
        }

        // Idempotencia.
        $existing = Db::one('SELECT id, status FROM google_play_notifications WHERE message_id = ?', [$messageId]);
        if ($existing) {
            return ['duplicate' => true, 'message_id' => $messageId];
        }

        $notifType = (int) ($payload['subscriptionNotification']['notificationType'] ?? ($payload['oneTimeProductNotification']['notificationType'] ?? 0));
        $purchaseToken = (string) ($payload['subscriptionNotification']['purchaseToken'] ?? ($payload['oneTimeProductNotification']['purchaseToken'] ?? ''));
        $subscriptionId = (string) ($payload['subscriptionNotification']['subscriptionId'] ?? ($payload['oneTimeProductNotification']['sku'] ?? ''));

        Db::insert('google_play_notifications', [
            'message_id' => mb_substr($messageId, 0, 190),
            'notification_type' => $notifType ?: null,
            'purchase_token' => $purchaseToken !== '' ? $purchaseToken : null,
            'subscription_id' => $subscriptionId !== '' ? $subscriptionId : null,
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'status' => 'received',
        ]);
        $notifDbId = (int) Db::pdo()->lastInsertId();

        try {
            if ($purchaseToken !== '' && self::configured()) {
                // Encontra usuario vinculado ao token, se houver.
                $pur = Db::one('SELECT user_id FROM google_play_purchases WHERE purchase_token = ? LIMIT 1', [$purchaseToken]);
                $userId = $pur ? (int) $pur['user_id'] : 0;
                if ($userId > 0) {
                    self::syncPurchase($userId, $purchaseToken, $subscriptionId !== '' ? $subscriptionId : null);
                }
            }
            Db::update('google_play_notifications', [
                'status' => 'processed',
                'processed_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [$notifDbId]);
        } catch (Throwable $e) {
            Db::update('google_play_notifications', [
                'status' => 'failed',
                'error' => mb_substr($e->getMessage(), 0, 1000),
                'processed_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [$notifDbId]);
            throw $e;
        }

        self::markCommunication('connected', '');
        return ['duplicate' => false, 'message_id' => $messageId, 'notification_type' => $notifType];
    }
}
