<?php
/**
 * Envio de notificacoes push via Firebase Cloud Messaging (HTTP v1).
 */
class FcmPush
{
    /** Limite diario de pushes automaticos por usuario (ou por token anonimo). */
    private const DAILY_LIMIT = 10;

    /** @var string|null Token OAuth reaproveitado dentro da mesma requisicao. */
    private static ?string $accessToken = null;

    /** Le configuração direto da tabela para funcionar tambem em CLI (sync/cron). */
    private static function setting(string $key, string $default = ''): string
    {
        $v = Db::val('SELECT v FROM settings WHERE k = ?', [$key]);
        return $v === null ? $default : (string) $v;
    }

    public static function enabled(): bool
    {
        return self::setting('fcm_enabled', '0') === '1';
    }

    public static function configured(): bool
    {
        $json = trim((string) self::setting('fcm_service_account_json', ''));
        $projectId = trim((string) self::setting('fcm_project_id', ''));
        if ($json === '' || $projectId === '') {
            return false;
        }
        $sa = json_decode($json, true);
        return is_array($sa) && !empty($sa['client_email']) && !empty($sa['private_key']);
    }

    /**
     * Envia para todos os dispositivos com token registrado.
     * Retorna ['sent' => int, 'failed' => int, 'errors' => string[], 'total' => int].
     */
    public static function sendBroadcast(string $title, string $body, string $link = '', string $imageUrl = ''): array
    {
        $tokens = array_column(Db::all('SELECT DISTINCT token FROM push_tokens'), 'token');
        return self::sendToTokens($tokens, $title, $body, $link, $imageUrl);
    }

    /** Envia para todos os dispositivos de um usuario especifico. */
    public static function sendToUser(int $userId, string $title, string $body, string $link = '', string $imageUrl = ''): array
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Usuario invalido.');
        }
        $tokens = array_column(
            Db::all('SELECT DISTINCT token FROM push_tokens WHERE user_id = ?', [$userId]),
            'token'
        );
        return self::sendToTokens($tokens, $title, $body, $link, $imageUrl);
    }

    /** Envia para uma lista explicita de tokens. */
    public static function sendToTokens(array $tokens, string $title, string $body, string $link = '', string $imageUrl = ''): array
    {
        if (!self::configured()) {
            throw new RuntimeException('FCM nao configurado.');
        }
        $tokens = array_values(array_unique(array_filter(array_map('strval', $tokens), static fn ($t) => $t !== '')));
        $sent = 0;
        $failed = 0;
        $errors = [];
        foreach ($tokens as $token) {
            try {
                self::sendOne($token, $title, $body, $link, $imageUrl);
                $sent++;
            } catch (Throwable $e) {
                $failed++;
                if (count($errors) < 5) {
                    $errors[] = $e->getMessage();
                }
                // Remove tokens invalidos para nao repetir falhas nas proximas execucoes.
                if (stripos($e->getMessage(), 'UNREGISTERED') !== false || stripos($e->getMessage(), 'INVALID_ARGUMENT') !== false) {
                    Db::q('DELETE FROM push_tokens WHERE token = ?', [$token]);
                }
            }
        }
        return ['sent' => $sent, 'failed' => $failed, 'errors' => $errors, 'total' => count($tokens)];
    }

    /** Ultimos titulos exibidos na linha "Chegando agora" da home. */
    public static function latestTitles(int $limit = 5): array
    {
        $limit = max(1, min(20, $limit));
        $rows = Db::all(
            "SELECT id, name FROM contents
             WHERE status = 'active' AND is_adult = 0
               AND LOWER(name) NOT LIKE '%[xxx]%'
               AND LOWER(name) NOT LIKE '%[adulto]%'
               AND type IN ('movie','series')
             ORDER BY created_at DESC, id DESC LIMIT $limit"
        );
        return array_map(static fn ($r) => [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
        ], $rows);
    }

    /**
     * Metade da sinopse, sem HTML, limitada a 500 caracteres para nao estourar
     * o payload da notificacao. Sem sinopse retorna string vazia.
     */
    public static function synopsisExcerpt(?string $text, int $maxChars = 500): string
    {
        $text = trim((string) $text);
        if ($text === '') {
            return '';
        }
        $text = preg_replace('/\s+/u', ' ', strip_tags($text)) ?? '';
        $length = mb_strlen($text);
        if ($length === 0) {
            return '';
        }
        $half = (int) ceil($length / 2);
        $excerpt = mb_substr($text, 0, $half);
        if ($half < $length) {
            $excerpt = rtrim($excerpt) . '...';
        }
        $maxChars = max(80, $maxChars);
        if (mb_strlen($excerpt) > $maxChars) {
            $excerpt = rtrim(mb_substr($excerpt, 0, $maxChars - 3)) . '...';
        }
        return $excerpt;
    }

    /** URL absoluta da capa, em tamanho reduzido para a notificacao. */
    private static function pushImageUrl(?string $poster): string
    {
        $url = trim((string) $poster);
        if ($url === '') {
            return '';
        }
        if (str_starts_with($url, '//')) {
            return 'https:' . $url;
        }
        if (preg_match('~^(https?://image\.tmdb\.org/t/p/)[^/]+(/.*)$~i', $url, $m)) {
            return $m[1] . 'w342' . $m[2];
        }
        if (preg_match('~^https?://~i', $url)) {
            return $url;
        }
        return rtrim(Mailer::siteUrl(), '/') . '/' . ltrim($url, '/');
    }

    /**
     * Seleciona os cinco ultimos conteudos das secoes "Chegando agora",
     * "Filmes em lancamento", "Series em lancamento" e "Filmes em destaque".
     * Filmes e series sao intercalados, na mesma ordem da home, para o push
     * refletir o que o usuario ve na secao "Chegando agora".
     */
    public static function latestPushItems(int $limit = 5): array
    {
        $limit = max(1, min(5, $limit));
        require_once RECFLIX_ROOT . '/app/handlers/catalog.php';

        $launchMovies = array_flip(cat_launchIds('movie', 180));
        $launchSeries = array_flip(cat_launchIds('series', 90));
        $year = (int) date('Y');
        $featuredYears = [$year - 1, $year];

        $fetch = static function (string $type) use ($limit): array {
            return Db::all(
                "SELECT c.id, c.type, c.name, c.year,
                        COALESCE(NULLIF(TRIM(c.description), ''), m.overview) AS description,
                        COALESCE(NULLIF(c.poster, ''), NULLIF(c.backdrop, '')) AS poster
                   FROM contents c
                   LEFT JOIN tmdb_meta m ON m.content_id = c.id
                  WHERE c.status = 'active' AND c.is_adult = 0
                    AND LOWER(c.name) NOT LIKE '%[xxx]%'
                    AND LOWER(c.name) NOT LIKE '%[adulto]%'
                    AND c.type = ?
                  ORDER BY c.created_at DESC, c.id DESC LIMIT $limit",
                [$type]
            );
        };

        $movies = $fetch('movie');
        $series = $fetch('series');
        $rows = [];
        for ($i = 0; $i < $limit; $i++) {
            if (isset($movies[$i])) {
                $rows[] = $movies[$i];
            }
            if (isset($series[$i])) {
                $rows[] = $series[$i];
            }
        }
        $rows = array_slice($rows, 0, $limit);

        return self::buildItems($rows);
    }

    /** Itens de push para uma lista explicita de conteudos recem-adicionados. */
    public static function pushItemsByIds(array $contentIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $contentIds), static fn ($id) => $id > 0)));
        if (!$ids) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = Db::all(
            "SELECT c.id, c.type, c.name, c.year,
                    COALESCE(NULLIF(TRIM(c.description), ''), m.overview) AS description,
                    COALESCE(NULLIF(c.poster, ''), NULLIF(c.backdrop, '')) AS poster
               FROM contents c
               LEFT JOIN tmdb_meta m ON m.content_id = c.id
              WHERE c.id IN ($placeholders)
                AND c.status = 'active' AND c.is_adult = 0
                AND LOWER(c.name) NOT LIKE '%[xxx]%'
                AND LOWER(c.name) NOT LIKE '%[adulto]%'
                AND c.type IN ('movie','series')
              ORDER BY c.created_at DESC, c.id DESC",
            $ids
        );
        return self::buildItems($rows);
    }

    /** Converte linhas do banco no formato usado pelas notificacoes. */
    private static function buildItems(array $rows): array
    {
        if (!$rows) {
            return [];
        }
        require_once RECFLIX_ROOT . '/app/handlers/catalog.php';

        $launchMovies = array_flip(cat_launchIds('movie', 180));
        $launchSeries = array_flip(cat_launchIds('series', 90));
        $year = (int) date('Y');
        $featuredYears = [$year - 1, $year];

        $items = [];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $type = (string) $r['type'];
            $sections = ['Chegando agora'];
            if ($type === 'movie' && isset($launchMovies[$id])) {
                $sections[] = 'Filmes em lancamento';
            }
            if ($type === 'series' && isset($launchSeries[$id])) {
                $sections[] = 'Series em lancamento';
            }
            if ($type === 'movie' && in_array((int) $r['year'], $featuredYears, true)) {
                $sections[] = 'Filmes em destaque';
            }
            $body = self::synopsisExcerpt((string) ($r['description'] ?? ''));
            if ($body === '') {
                $body = 'Novo titulo na RECFLIX';
                if (!empty($r['year'])) {
                    $body .= ' (' . (int) $r['year'] . ')';
                }
                $body .= '.';
            }
            $items[] = [
                'id' => $id,
                'type' => $type,
                'title' => (string) $r['name'],
                'body' => $body,
                'image' => self::pushImageUrl((string) ($r['poster'] ?? '')),
                'link' => '#/title/' . $type . '/' . $id,
                'sections' => $sections,
            ];
        }
        return $items;
    }

    /**
     * Notifica todos os dispositivos sobre os conteudos recem-adicionados.
     * Limite: 10 mensagens por dia por usuario (agrupado por user_id; tokens sem
     * login sao contados individualmente). O limite vale apenas para este fluxo
     * automatico - o envio manual do admin continua sem esse teto.
     *
     * @param array $contentIds IDs exatos dos conteudos novos.
     */
    public static function notifyNewArrivals(array $contentIds = []): array
    {
        if (!self::enabled() || !self::configured()) {
            return ['sent' => 0, 'failed' => 0, 'skipped' => true, 'total' => 0];
        }
        $items = self::pushItemsByIds($contentIds);
        if (!$items) {
            return ['sent' => 0, 'failed' => 0, 'skipped' => true, 'total' => 0];
        }
        $tokens = Db::all('SELECT token, user_id FROM push_tokens ORDER BY id');
        if (!$tokens) {
            return ['sent' => 0, 'failed' => 0, 'skipped' => true, 'total' => 0, 'items' => count($items)];
        }

        $today = date('Y-m-d');
        $counts = [];
        foreach (Db::all('SELECT user_key, COUNT(*) AS c FROM push_send_log WHERE day = ? GROUP BY user_key', [$today]) as $r) {
            $counts[(string) $r['user_key']] = (int) $r['c'];
        }

        $sent = 0;
        $failed = 0;
        $skipped = 0;
        $errors = [];

        foreach ($items as $item) {
            foreach ($tokens as $tok) {
                $token = (string) $tok['token'];
                $userId = (int) ($tok['user_id'] ?? 0);
                $userKey = $userId > 0 ? 'u:' . $userId : 't:' . $token;

                if (($counts[$userKey] ?? 0) >= self::DAILY_LIMIT) {
                    $skipped++;
                    continue;
                }

                try {
                    self::sendOne($token, (string) $item['title'], (string) $item['body'], (string) $item['link'], (string) $item['image']);
                    $sent++;
                    $counts[$userKey] = ($counts[$userKey] ?? 0) + 1;
                    // O log e complementar: se falhar, o push ja foi entregue e
                    // nao pode ser contabilizado como erro para o usuario.
                    try {
                        Db::q(
                            'INSERT INTO push_send_log (user_key, user_id, token, content_id, day, sent_at) VALUES (?,?,?,?,?,NOW())',
                            [$userKey, $userId > 0 ? $userId : null, $token, (int) $item['id'], $today]
                        );
                    } catch (Throwable $logError) {
                        // Ignorado: nao invalida o envio realizado.
                    }
                } catch (Throwable $e) {
                    $failed++;
                    if (count($errors) < 5) {
                        $errors[] = $e->getMessage();
                    }
                    if (stripos($e->getMessage(), 'UNREGISTERED') !== false || stripos($e->getMessage(), 'INVALID_ARGUMENT') !== false) {
                        Db::q('DELETE FROM push_tokens WHERE token = ?', [$token]);
                    }
                }
            }
        }

        return [
            'sent' => $sent,
            'failed' => $failed,
            'skipped' => $skipped,
            'errors' => $errors,
            'total' => $sent + $failed + $skipped,
            'items' => count($items),
            'titles' => array_column($items, 'title'),
        ];
    }

    private static function sendOne(string $token, string $title, string $body, string $link, string $imageUrl): void
    {
        $projectId = trim((string) self::setting('fcm_project_id', ''));
        $accessToken = self::accessToken();
        $url = 'https://fcm.googleapis.com/v1/projects/' . rawurlencode($projectId) . '/messages:send';

        $message = [
            'message' => [
                'token' => $token,
                'notification' => [
                    'title' => $title,
                    'body' => $body,
                ],
                'data' => array_filter([
                    'title' => $title,
                    'body' => $body,
                    'link' => $link,
                    // O app monta a propria notificacao, entao a capa tambem
                    // precisa viajar nos dados para virar BigPictureStyle.
                    'image' => $imageUrl,
                ], static fn ($v) => $v !== ''),
            ],
        ];
        if ($imageUrl !== '') {
            $message['message']['notification']['image'] = $imageUrl;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $accessToken,
                'Content-Type: application/json; charset=utf-8',
            ],
            CURLOPT_POSTFIELDS => json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_TIMEOUT => 20,
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($err !== '') {
            throw new RuntimeException('cURL: ' . $err);
        }
        if ($code < 200 || $code >= 300) {
            throw new RuntimeException('FCM HTTP ' . $code . ': ' . (string) $resp);
        }
    }

    private static function accessToken(): string
    {
        if (self::$accessToken !== null) {
            return self::$accessToken;
        }
        $sa = json_decode((string) self::setting('fcm_service_account_json', ''), true);
        if (!is_array($sa)) {
            throw new RuntimeException('Service account invalido.');
        }
        $clientEmail = (string) ($sa['client_email'] ?? '');
        $privateKey = (string) ($sa['private_key'] ?? '');
        if ($clientEmail === '' || $privateKey === '') {
            throw new RuntimeException('Service account incompleto.');
        }

        $now = time();
        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        $claim = [
            'iss' => $clientEmail,
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ];
        $jwt = self::encodeJwt($header, $claim, $privateKey);

        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]),
            CURLOPT_TIMEOUT => 20,
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($err !== '' || $code < 200 || $code >= 300) {
            throw new RuntimeException('OAuth token falhou: ' . $err . ' ' . (string) $resp);
        }
        $data = json_decode((string) $resp, true);
        if (!is_array($data) || empty($data['access_token'])) {
            throw new RuntimeException('Access token ausente.');
        }
        self::$accessToken = (string) $data['access_token'];
        return self::$accessToken;
    }

    private static function encodeJwt(array $header, array $claim, string $privateKey): string
    {
        $segments = [];
        $segments[] = self::base64UrlEncode(json_encode($header));
        $segments[] = self::base64UrlEncode(json_encode($claim));
        $signingInput = implode('.', $segments);
        $signature = '';
        $ok = openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        if (!$ok) {
            throw new RuntimeException('Falha ao assinar JWT.');
        }
        $segments[] = self::base64UrlEncode($signature);
        return implode('.', $segments);
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
