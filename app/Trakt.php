<?php
/**
 * Integracao com a API da Trakt (titulos em alta).
 * Todas as requisicoes saem do back-end; o Client ID nunca vai ao navegador.
 * As respostas ficam em cache em arquivo, dentro de storage/cache/trakt.
 */
class Trakt
{
    private const API = 'https://api.trakt.tv';
    private const USER_AGENT = 'RECFLIX/1.0 (+Trakt em alta)';

    // ---------------- Configuracao ----------------

    public static function setting(string $key, string $default = ''): string
    {
        $v = Db::val('SELECT v FROM settings WHERE k = ?', [$key]);
        return $v === null ? $default : (string) $v;
    }

    public static function clientId(): string
    {
        return trim(self::setting('trakt_client_id'));
    }

    public static function configured(): bool
    {
        return self::clientId() !== '';
    }

    public static function enabled(): bool
    {
        return self::configured() && self::setting('trakt_enabled', '1') !== '0';
    }

    /** Minutos de cache da lista em alta. */
    public static function cacheMinutes(): int
    {
        return max(5, min(1440, (int) self::setting('trakt_cache_minutes', '60')));
    }

    // ---------------- Cache em arquivo ----------------

    private static function dir(): string
    {
        $dir = RECFLIX_STORAGE . '/cache/trakt';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir;
    }

    private static function cacheGet(string $name, int $ttl): ?array
    {
        $file = self::dir() . '/' . $name . '.json';
        if (!is_file($file)) {
            return null;
        }
        $raw = @file_get_contents($file);
        if ($raw === false || $raw === '') {
            return null;
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || !isset($data['expires'], $data['data'])) {
            return null;
        }
        if ((int) $data['expires'] < time()) {
            return null;
        }
        return is_array($data['data']) ? $data['data'] : null;
    }

    private static function cacheSet(string $name, array $data, int $ttl): void
    {
        if ($ttl <= 0) {
            return;
        }
        @file_put_contents(
            self::dir() . '/' . $name . '.json',
            json_encode(['expires' => time() + $ttl, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            LOCK_EX
        );
    }

    /** Esvazia o cache da Trakt (usado no painel). */
    public static function flush(): void
    {
        foreach ((array) glob(self::dir() . '/*.json') as $file) {
            @unlink($file);
        }
    }

    // ---------------- HTTP ----------------

    /** GET na API da Trakt. Autentica apenas com o Client ID do app. */
    public static function request(string $path, array $params = [], ?string $clientId = null): array
    {
        $key = trim((string) ($clientId ?? self::clientId()));
        if ($key === '') {
            throw new RuntimeException('Trakt nao configurada. Informe o Client ID no painel.');
        }
        $url = self::API . $path;
        if ($params) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($params);
        }
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Falha ao iniciar a conexao com a Trakt.');
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'trakt-api-version: 2',
                'trakt-api-key: ' . $key,
            ],
        ]);
        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($errno !== 0) {
            throw new RuntimeException('Falha de rede ao consultar a Trakt: ' . $err);
        }
        if ($status === 401 || $status === 403) {
            throw new RuntimeException('Client ID da Trakt recusado. Confira a chave no painel.');
        }
        if ($status === 429) {
            throw new RuntimeException('Limite de requisicoes da Trakt atingido. Tente novamente em instantes.');
        }
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('Trakt respondeu HTTP ' . $status . '.');
        }
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            throw new RuntimeException('Resposta invalida da Trakt.');
        }
        return $data;
    }

    /** Testa o Client ID configurado (ou um informado no painel). */
    public static function test(?string $clientId = null): array
    {
        self::request('/movies/trending', ['limit' => 1], $clientId);
        return ['ok' => true, 'message' => 'Conexao com a Trakt validada com sucesso.'];
    }

    // ---------------- Titulos em alta ----------------

    /**
     * Lista mesclada de filmes e series em alta na Trakt.
     * Formato: type (movie|series), tmdb_id, trakt_id, watchers, title, year, overview.
     */
    public static function trending(): array
    {
        if (!self::enabled()) {
            return [];
        }
        $cached = self::cacheGet('trending', self::cacheMinutes() * 60);
        if ($cached !== null) {
            return $cached;
        }
        $sources = [
            ['path' => '/movies/trending', 'type' => 'movie', 'key' => 'movie'],
            ['path' => '/shows/trending', 'type' => 'series', 'key' => 'show'],
        ];
        $out = [];
        foreach ($sources as $source) {
            $rows = self::request($source['path'], ['limit' => 30, 'extended' => 'full']);
            foreach ($rows as $row) {
                if (!is_array($row) || !isset($row[$source['key']]) || !is_array($row[$source['key']])) {
                    continue;
                }
                $item = $row[$source['key']];
                $ids = is_array($item['ids'] ?? null) ? $item['ids'] : [];
                $out[] = [
                    'type' => $source['type'],
                    'tmdb_id' => (int) ($ids['tmdb'] ?? 0),
                    'trakt_id' => (int) ($ids['trakt'] ?? 0),
                    'watchers' => (int) ($row['watchers'] ?? 0),
                    'title' => (string) ($item['title'] ?? ''),
                    'year' => isset($item['year']) ? (int) $item['year'] : null,
                    'overview' => trim((string) ($item['overview'] ?? '')),
                ];
            }
        }
        usort($out, static fn ($a, $b) => $b['watchers'] <=> $a['watchers']);
        $out = array_slice($out, 0, 40);
        self::cacheSet('trending', $out, self::cacheMinutes() * 60);
        return $out;
    }

    /** Sinopse em portugues (Trakt translations). Vazio quando nao houver. */
    public static function overview(int $traktId, string $media): string
    {
        $media = $media === 'show' ? 'show' : 'movie';
        if ($traktId <= 0) {
            return '';
        }
        $name = 'overview-' . $media . '-' . $traktId;
        $cached = self::cacheGet($name, 30 * 86400);
        if ($cached !== null) {
            return trim((string) ($cached['overview'] ?? ''));
        }
        $text = '';
        foreach (['pt', 'pt-br'] as $lang) {
            try {
                $rows = self::request('/' . $media . 's/' . $traktId . '/translations/' . $lang);
            } catch (Throwable $e) {
                continue;
            }
            foreach ($rows as $row) {
                $overview = trim((string) ($row['overview'] ?? ''));
                if ($overview !== '') {
                    $text = $overview;
                    break 2;
                }
            }
        }
        self::cacheSet($name, ['overview' => $text], 30 * 86400);
        return $text;
    }
}
