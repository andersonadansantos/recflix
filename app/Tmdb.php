<?php
/**
 * Integracao com a API oficial do TMDB (The Movie Database).
 * Todas as requisicoes saem do back-end; a credencial nunca vai ao front-end.
 * Os metadados ficam em cache persistente na tabela tmdb_meta (payload JSON).
 */
class Tmdb
{
    private const API = 'https://api.themoviedb.org/3';
    private const IMAGE = 'https://image.tmdb.org/t/p/';
    private const USER_AGENT = 'RECFLIX/1.0 (+TMDB metadata)';

    // ---------------- Configuracao ----------------

    public static function setting(string $key, string $default = ''): string
    {
        $v = Db::val('SELECT v FROM settings WHERE k = ?', [$key]);
        return $v === null ? $default : (string) $v;
    }

    public static function token(): string
    {
        return trim(self::setting('tmdb_token'));
    }

    public static function configured(): bool
    {
        return self::token() !== '';
    }

    public static function enabled(): bool
    {
        return self::configured() && self::setting('tmdb_enabled', '1') === '1';
    }

    public static function language(): string
    {
        $lang = self::setting('tmdb_language', 'pt-BR');
        return preg_match('/^[a-z]{2}-[A-Z]{2}$/', $lang) ? $lang : 'pt-BR';
    }

    public static function cacheDays(): int
    {
        return max(1, min(365, (int) self::setting('tmdb_cache_days', '30')));
    }

    // ---------------- HTTP ----------------

    /** GET na API. Autentica por Read Access Token (Bearer) ou API Key (v3). */
    private static function request(string $path, array $params = []): array
    {
        $token = self::token();
        if ($token === '') {
            throw new RuntimeException('TMDB nao configurado. Informe a API Key ou o Read Access Token no painel.');
        }
        $params['language'] = $params['language'] ?? self::language();
        $params['include_adult'] = $params['include_adult'] ?? 'false';
        $url = self::API . $path;
        $headers = ['Accept: application/json'];
        if (str_starts_with($token, 'eyJ') || strlen($token) > 50) {
            $headers[] = 'Authorization: Bearer ' . $token;
        } else {
            $params['api_key'] = $token;
        }
        if ($params) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($params);
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        // Pequena pausa para respeitar o limite de requisicoes em lote.
        usleep(120000);

        if ($errno !== 0) {
            throw new RuntimeException('Falha de rede ao consultar o TMDB: ' . $err);
        }
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if ($status === 401 || $status === 403) {
            throw new RuntimeException('Credencial do TMDB recusada. Confira a API Key ou o token.');
        }
        if ($status === 429) {
            throw new RuntimeException('Limite de requisicoes do TMDB atingido. Tente novamente em instantes.');
        }
        if ($status < 200 || $status >= 300) {
            $msg = is_array($data) && !empty($data['status_message']) ? (string) $data['status_message'] : ('HTTP ' . $status);
            throw new RuntimeException('TMDB respondeu: ' . $msg);
        }
        if (!is_array($data)) {
            throw new RuntimeException('Resposta invalida do TMDB.');
        }
        return $data;
    }

    /** Testa a credencial configurada. */
    public static function test(?string $tokenOverride = null): array
    {
        if ($tokenOverride !== null && trim($tokenOverride) !== '') {
            $old = self::token();
            Db::q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', ['tmdb_token', trim($tokenOverride)]);
            try {
                self::request('/configuration');
            } finally {
                Db::q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', ['tmdb_token', $old]);
            }
        } else {
            self::request('/configuration');
        }
        return ['ok' => true, 'message' => 'Conexao com o TMDB validada com sucesso.'];
    }

    // ---------------- Utilidades de titulo ----------------

    /** Remove ruido do nome M3U: qualidade, idioma, ano, temporada/episodio, extensao. */
    public static function cleanTitle(string $name): string
    {
        $t = html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = preg_replace('/\[[^\]]*\]|\([^)]*\)|\{[^}]*\}/u', ' ', $t);
        $t = preg_replace('/\bS\d{1,2}\s*E\d{1,4}\b/i', ' ', $t);
        $t = preg_replace('/\b(19|20)\d{2}\b/', ' ', $t);
        $t = preg_replace(
            '/\b(4k|8k|uhd|fhd|hd|sd|h264|h265|hevc|1080p|720p|480p|2160p|bluray|blu-ray|web-?dl|webrip|brrip|dvdrip|hdtv|dublado|legendado|dual|audio|nacional|completo|completa|todos os episodios|mkv|mp4|avi)\b/i',
            ' ',
            $t
        );
        $t = preg_replace('/[|•]+/', ' ', $t);
        $t = preg_replace('/\s*[-–:]\s*$/', '', $t);
        $t = preg_replace('/\s+/', ' ', $t);
        return trim((string) $t, " \t\n\r\0\x0B-_.:/");
    }

    /** Compara o titulo pesquisado com um resultado e devolve 0..1 (ou null se incompativel). */
    private static function score(string $query, string $candTitle, string $origTitle, ?int $year, ?int $candYear): ?float
    {
        $q = M3U::normalize($query);
        if ($q === '') {
            return null;
        }
        $best = 0.0;
        foreach ([$candTitle, $origTitle] as $title) {
            $c = M3U::normalize($title);
            if ($c === '') {
                continue;
            }
            if ($c === $q) {
                $sim = 1.0;
            } else {
                $max = max(strlen($q), strlen($c));
                $lev = $max > 0 ? 1 - (levenshtein($q, $c) / $max) : 0.0;
                similar_text($q, $c, $pct);
                $sim = max($lev, $pct / 100);
                // Diferenca de uma palavra curta derruba a confianca.
                $qWords = explode(' ', $q);
                $cWords = explode(' ', $c);
                $extra = count(array_diff($cWords, $qWords));
                if ($extra > 1 && $sim < 0.95) {
                    $sim -= 0.12;
                }
            }
            $best = max($best, $sim);
        }
        if ($best < 0.6) {
            return null;
        }
        if ($year && $candYear) {
            $diff = abs($year - $candYear);
            if ($diff === 0) {
                $best = min(1.0, $best + 0.1);
            } elseif ($diff === 1) {
                $best += 0.02;
            } elseif ($diff > 2) {
                return null;
            } else {
                $best -= 0.08;
            }
        }
        return round(max(0.0, min(1.0, $best)), 3);
    }

    /** Pesquisa o melhor candidato para um titulo. Retorna null quando nao ha correspondencia segura. */
    public static function searchBest(string $title, string $type, ?int $year): ?array
    {
        $media = $type === 'series' ? 'tv' : 'movie';
        $query = self::cleanTitle($title);
        if ($query === '') {
            return null;
        }
        $attempts = [];
        if ($year) {
            $attempts[] = [$query, $year];
        }
        $attempts[] = [$query, null];

        $candidates = [];
        $seen = [];
        foreach ($attempts as [$q, $y]) {
            $params = ['query' => $q];
            if ($y) {
                $params[$media === 'tv' ? 'first_air_date_year' : 'year'] = $y;
            }
            try {
                $res = self::request('/search/' . $media, $params);
            } catch (Throwable $e) {
                return null;
            }
            foreach (($res['results'] ?? []) as $r) {
                $id = (int) ($r['id'] ?? 0);
                if (!$id || isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;
                $candTitle = (string) ($r['title'] ?? $r['name'] ?? '');
                $orig = (string) ($r['original_title'] ?? $r['original_name'] ?? '');
                $date = (string) ($r['release_date'] ?? $r['first_air_date'] ?? '');
                $cy = preg_match('/^\d{4}/', $date) ? (int) substr($date, 0, 4) : null;
                $score = self::score($query, $candTitle, $orig, $year, $cy);
                if ($score !== null) {
                    $candidates[] = ['result' => $r, 'score' => $score];
                }
            }
            if ($candidates && $candidates[0]['score'] >= 0.9) {
                break;
            }
        }
        if (!$candidates) {
            return null;
        }
        usort($candidates, static fn ($a, $b) => $b['score'] <=> $a['score']);
        $best = $candidates[0];
        if ($best['score'] < 0.72) {
            return null;
        }
        // Evita ambiguidade entre titulos semelhantes: so aceita se o nome for nitidamente melhor.
        if (isset($candidates[1]) && $candidates[1]['score'] >= $best['score'] - 0.02) {
            $bestNorm = M3U::normalize((string) ($best['result']['title'] ?? $best['result']['name'] ?? ''));
            if ($bestNorm !== M3U::normalize($query)) {
                return null;
            }
        }
        return ['item' => $best['result'], 'score' => $best['score']];
    }

    /** Lista de candidatos para correcao manual no painel. */
    public static function searchList(string $query, string $type): array
    {
        $media = $type === 'series' ? 'tv' : 'movie';
        $clean = self::cleanTitle($query) !== '' ? self::cleanTitle($query) : trim($query);
        $res = self::request('/search/' . $media, ['query' => $clean]);
        $out = [];
        foreach (array_slice(($res['results'] ?? []), 0, 12) as $r) {
            $date = (string) ($r['release_date'] ?? $r['first_air_date'] ?? '');
            $out[] = [
                'tmdb_id' => (int) ($r['id'] ?? 0),
                'media_type' => $media,
                'title' => (string) ($r['title'] ?? $r['name'] ?? ''),
                'original_title' => (string) ($r['original_title'] ?? $r['original_name'] ?? ''),
                'year' => preg_match('/^\d{4}/', $date) ? (int) substr($date, 0, 4) : null,
                'overview' => (string) ($r['overview'] ?? ''),
                'poster_url' => self::img($r['poster_path'] ?? null, 'w185'),
                'vote_average' => isset($r['vote_average']) ? (float) $r['vote_average'] : null,
            ];
        }
        return $out;
    }

    // ---------------- Detalhes ----------------

    public static function img(?string $path, string $size = 'w500'): ?string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }
        if (preg_match('~^https?://~i', $path)) {
            return $path;
        }
        return self::IMAGE . $size . '/' . ltrim($path, '/');
    }

    private static function rating(string $value): string
    {
        $v = strtoupper(trim($value));
        $map = [
            'L' => 'L', '0' => 'L', 'G' => 'L', 'PG' => '10', 'PG-13' => '14', 'R' => '18', 'NC-17' => '18',
            'TV-G' => 'L', 'TV-PG' => '10', 'TV-14' => '14', 'TV-MA' => '18', 'NR' => '', 'N/A' => '',
        ];
        if (isset($map[$v])) {
            return $map[$v];
        }
        return preg_match('/^\d{1,2}$/', $v) ? $v : mb_substr($v, 0, 10);
    }

    private static function ageRating(array $d, string $media): ?string
    {
        if ($media === 'movie') {
            foreach (['BR', 'US'] as $country) {
                foreach (($d['release_dates']['results'] ?? []) as $r) {
                    if (($r['iso_3166_1'] ?? '') !== $country) {
                        continue;
                    }
                    foreach (($r['release_dates'] ?? []) as $rd) {
                        $cert = trim((string) ($rd['certification'] ?? ''));
                        if ($cert !== '') {
                            $normalized = self::rating($cert);
                            if ($normalized !== '') {
                                return $normalized;
                            }
                        }
                    }
                }
            }
            return null;
        }
        foreach (['BR', 'US'] as $country) {
            foreach (($d['content_ratings']['results'] ?? []) as $r) {
                if (($r['iso_3166_1'] ?? '') === $country && !empty($r['rating'])) {
                    $normalized = self::rating((string) $r['rating']);
                    if ($normalized !== '') {
                        return $normalized;
                    }
                }
            }
        }
        return null;
    }

    private static function videos(array $d): array
    {
        $out = [];
        foreach (($d['videos']['results'] ?? []) as $v) {
            if (($v['site'] ?? '') !== 'YouTube' || empty($v['key'])) {
                continue;
            }
            $type = (string) ($v['type'] ?? 'Clip');
            if (!in_array($type, ['Trailer', 'Teaser', 'Featurette', 'Clip'], true)) {
                continue;
            }
            $out[] = [
                'key' => (string) $v['key'],
                'name' => (string) ($v['name'] ?? 'Video'),
                'type' => $type,
                'official' => !empty($v['official']),
                'url' => 'https://www.youtube.com/watch?v=' . $v['key'],
                'embed' => 'https://www.youtube.com/embed/' . $v['key'],
            ];
        }
        usort($out, static function ($a, $b) {
            $rank = ['Trailer' => 0, 'Teaser' => 1, 'Featurette' => 2, 'Clip' => 3];
            return [$rank[$a['type']] ?? 9, !$a['official']] <=> [$rank[$b['type']] ?? 9, !$b['official']];
        });
        return array_slice($out, 0, 8);
    }

    private static function images(array $d): array
    {
        $pick = static function (array $list, string $size, int $limit): array {
            $out = [];
            foreach (array_slice($list, 0, $limit) as $img) {
                if (empty($img['file_path'])) {
                    continue;
                }
                $out[] = [
                    'path' => (string) $img['file_path'],
                    'url' => self::img($img['file_path'], $size),
                    'width' => (int) ($img['width'] ?? 0),
                    'height' => (int) ($img['height'] ?? 0),
                ];
            }
            return $out;
        };
        return [
            'posters' => $pick(($d['images']['posters'] ?? []), 'w342', 8),
            'backdrops' => $pick(($d['images']['backdrops'] ?? []), 'w780', 10),
            'logos' => $pick(($d['images']['logos'] ?? []), 'w300', 6),
        ];
    }

    private static function credits(array $d): array
    {
        $cast = [];
        foreach (array_slice(($d['credits']['cast'] ?? []), 0, 24) as $c) {
            $cast[] = [
                'id' => (int) ($c['id'] ?? 0),
                'name' => (string) ($c['name'] ?? ''),
                'character' => (string) ($c['character'] ?? ''),
                'profile_url' => self::img($c['profile_path'] ?? null, 'w185'),
            ];
        }
        $groups = ['director' => [], 'creator' => [], 'writer' => [], 'producer' => [], 'crew' => []];
        foreach (($d['created_by'] ?? []) as $c) {
            $name = trim((string) ($c['name'] ?? ''));
            if ($name !== '') {
                $groups['creator'][] = $name;
            }
        }
        $crewSeen = [];
        foreach (($d['credits']['crew'] ?? []) as $c) {
            $job = (string) ($c['job'] ?? '');
            $dept = (string) ($c['department'] ?? '');
            $name = (string) ($c['name'] ?? '');
            if ($name === '') {
                continue;
            }
            if ($job === 'Director') {
                $groups['director'][] = $name;
            } elseif (in_array($job, ['Screenplay', 'Writer', 'Story', 'Teleplay'], true)) {
                $groups['writer'][] = $name;
            } elseif ($job === 'Producer' || $job === 'Executive Producer') {
                $groups['producer'][] = $name;
            } elseif (in_array($dept, ['Directing', 'Writing', 'Production', 'Sound', 'Camera', 'Editing', 'Art'], true)) {
                $key = $name . '|' . $job;
                if (!isset($crewSeen[$key])) {
                    $crewSeen[$key] = true;
                    $groups['crew'][] = ['name' => $name, 'job' => $job, 'department' => $dept];
                }
            }
        }
        foreach (['director', 'creator', 'writer', 'producer'] as $k) {
            $groups[$k] = array_values(array_unique($groups[$k]));
        }
        $groups['crew'] = array_slice($groups['crew'], 0, 20);
        return ['cast' => $cast, 'crew' => $groups];
    }

    private static function related(array $list, string $media): array
    {
        $out = [];
        $seen = [];
        foreach ($list as $r) {
            $id = (int) ($r['id'] ?? 0);
            if (!$id || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $date = (string) ($r['release_date'] ?? $r['first_air_date'] ?? '');
            $out[] = [
                'tmdb_id' => $id,
                'media_type' => (string) ($r['media_type'] ?? $media) === 'tv' ? 'tv' : 'movie',
                'title' => (string) ($r['title'] ?? $r['name'] ?? ''),
                'original_title' => (string) ($r['original_title'] ?? $r['original_name'] ?? ''),
                'year' => preg_match('/^\d{4}/', $date) ? (int) substr($date, 0, 4) : null,
                'poster_url' => self::img($r['poster_path'] ?? null, 'w342'),
                'vote_average' => isset($r['vote_average']) ? (float) $r['vote_average'] : null,
            ];
            if (count($out) >= 10) {
                break;
            }
        }
        return $out;
    }

    /** Busca os detalhes completos e retorna o payload normalizado. */
    public static function details(int $tmdbId, string $media): array
    {
        $media = $media === 'tv' ? 'tv' : 'movie';
        $append = 'credits,videos,images,recommendations,similar,external_ids,';
        $append .= $media === 'movie' ? 'release_dates' : 'content_ratings';
        $d = self::request('/' . $media . '/' . $tmdbId, ['append_to_response' => $append]);

        $title = (string) ($d['title'] ?? $d['name'] ?? '');
        $original = (string) ($d['original_title'] ?? $d['original_name'] ?? '');
        $date = (string) ($d['release_date'] ?? $d['first_air_date'] ?? '');
        $year = preg_match('/^\d{4}/', $date) ? (int) substr($date, 0, 4) : null;
        $genres = array_map(static fn ($g) => (string) ($g['name'] ?? ''), $d['genres'] ?? []);
        $genres = array_values(array_filter($genres));
        $countries = array_map(static fn ($c) => (string) ($c['name'] ?? $c['iso_3166_1'] ?? ''), $d['production_countries'] ?? []);
        $countries = array_values(array_filter($countries));

        $seasons = [];
        if ($media === 'tv') {
            $seasonList = array_values(array_filter($d['seasons'] ?? [], static fn ($s) => (int) ($s['season_number'] ?? 0) > 0));
            $fetchEpisodes = count($seasonList) <= 8;
            foreach ($seasonList as $s) {
                $number = (int) ($s['season_number'] ?? 0);
                $season = [
                    'season' => $number,
                    'name' => (string) ($s['name'] ?? ('Temporada ' . $number)),
                    'overview' => (string) ($s['overview'] ?? ''),
                    'air_date' => $s['air_date'] ?? null,
                    'episode_count' => (int) ($s['episode_count'] ?? 0),
                    'poster_url' => self::img($s['poster_path'] ?? null, 'w342'),
                    'episodes' => [],
                ];
                if ($fetchEpisodes) {
                    try {
                        $sd = self::request('/tv/' . $tmdbId . '/season/' . $number);
                        foreach (($sd['episodes'] ?? []) as $ep) {
                            $season['episodes'][] = [
                                'episode' => (int) ($ep['episode_number'] ?? 0),
                                'name' => (string) ($ep['name'] ?? ''),
                                'overview' => (string) ($ep['overview'] ?? ''),
                                'air_date' => $ep['air_date'] ?? null,
                                'runtime' => isset($ep['runtime']) ? (int) $ep['runtime'] : null,
                                'still_url' => self::img($ep['still_path'] ?? null, 'w300'),
                            ];
                        }
                    } catch (Throwable $e) {
                        // Sem os episodios desta temporada o restante continua valido.
                    }
                }
                $seasons[] = $season;
            }
        }

        $runtime = $media === 'movie'
            ? (int) ($d['runtime'] ?? 0)
            : (int) (($d['episode_run_time'][0] ?? 0));
        $relatedList = $d['recommendations']['results'] ?? ($d['similar']['results'] ?? []);

        return [
            'tmdb_id' => $tmdbId,
            'media_type' => $media,
            'title' => $title,
            'original_title' => $original,
            'tagline' => (string) ($d['tagline'] ?? ''),
            'overview' => (string) ($d['overview'] ?? ''),
            'release_date' => $date !== '' ? $date : null,
            'year' => $year,
            'runtime' => $runtime > 0 ? $runtime : null,
            'number_of_seasons' => $media === 'tv' ? (int) ($d['number_of_seasons'] ?? 0) : null,
            'number_of_episodes' => $media === 'tv' ? (int) ($d['number_of_episodes'] ?? 0) : null,
            'status' => (string) ($d['status'] ?? ''),
            'genres' => $genres,
            'vote_average' => isset($d['vote_average']) ? (float) $d['vote_average'] : null,
            'vote_count' => (int) ($d['vote_count'] ?? 0),
            'original_language' => (string) ($d['original_language'] ?? ''),
            'countries' => $countries,
            'age_rating' => self::ageRating($d, $media),
            'poster_path' => (string) ($d['poster_path'] ?? ''),
            'backdrop_path' => (string) ($d['backdrop_path'] ?? ''),
            'poster_url' => self::img($d['poster_path'] ?? null, 'w500'),
            'backdrop_url' => self::img($d['backdrop_path'] ?? null, 'w1280'),
            'images' => self::images($d),
            'videos' => self::videos($d),
            'credits' => self::credits($d),
            'seasons' => $seasons,
            'recommendations' => self::related($relatedList, $media),
            'homepage' => (string) ($d['homepage'] ?? ''),
            'tvmaze_id' => null,
            'tvmaze_url' => null,
            'adult' => !empty($d['adult']),
            'sources' => ['tmdb' => true, 'tvmaze' => null],
        ];
    }

    // ---------------- Banco ----------------

    private static function logError(?int $contentId, string $message): void
    {
        try {
            Db::insert('tmdb_errors', [
                'content_id' => $contentId ?: null,
                'message' => mb_substr($message, 0, 500),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            // Log nunca deve interromper o processamento.
        }
    }

    private static function store(int $contentId, array $payload, float $confidence, bool $manual): void
    {
        $data = [
            'tmdb_id' => (int) $payload['tmdb_id'],
            'media_type' => $payload['media_type'] === 'tv' ? 'tv' : 'movie',
            'title' => mb_substr((string) $payload['title'], 0, 255),
            'original_title' => mb_substr((string) $payload['original_title'], 0, 255),
            'overview' => (string) $payload['overview'],
            'release_date' => $payload['release_date'],
            'year' => $payload['year'],
            'runtime' => $payload['runtime'],
            'genres' => mb_substr(implode(', ', $payload['genres']), 0, 255),
            'vote_average' => $payload['vote_average'],
            'vote_count' => $payload['vote_count'],
            'original_language' => mb_substr((string) $payload['original_language'], 0, 10),
            'origin_country' => mb_substr(implode(', ', $payload['countries']), 0, 120),
            'status' => mb_substr((string) $payload['status'], 0, 60),
            'age_rating' => $payload['age_rating'],
            'poster_path' => $payload['poster_path'] !== '' ? mb_substr($payload['poster_path'], 0, 255) : null,
            'backdrop_path' => $payload['backdrop_path'] !== '' ? mb_substr($payload['backdrop_path'], 0, 255) : null,
            'confidence' => round($confidence, 3),
            'manual' => $manual ? 1 : 0,
            'tvmaze_id' => !empty($payload['tvmaze_id']) ? (int) $payload['tvmaze_id'] : null,
            'tvmaze_url' => !empty($payload['tvmaze_url']) ? mb_substr((string) $payload['tvmaze_url'], 0, 255) : null,
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'matched_at' => date('Y-m-d H:i:s'),
        ];
        $existing = Db::val('SELECT content_id FROM tmdb_meta WHERE content_id = ?', [$contentId]);
        if ($existing) {
            Db::update('tmdb_meta', $data, 'content_id = ?', [$contentId]);
        } else {
            $data['content_id'] = $contentId;
            Db::insert('tmdb_meta', $data);
        }
    }

    /**
     * Enriquecimento de um titulo.
     * Retorna status: matched | not_found | skipped | error.
     */
    public static function enrich(int $contentId, bool $force = false): array
    {
        if (!self::enabled()) {
            return ['status' => 'skipped', 'message' => 'Integracao TMDB desativada ou sem credencial.'];
        }
        $content = Db::one('SELECT * FROM contents WHERE id = ?', [$contentId]);
        if (!$content || !in_array($content['type'], ['movie', 'series'], true)) {
            return ['status' => 'skipped', 'message' => 'Conteudo invalido para enriquecimento.'];
        }
        $meta = Db::one('SELECT * FROM tmdb_meta WHERE content_id = ?', [$contentId]);
        if ($meta && !$force) {
            $fresh = strtotime((string) $meta['updated_at']) >= strtotime('-' . self::cacheDays() . ' days');
            if ($fresh || (int) $meta['manual'] === 1) {
                return ['status' => 'skipped', 'message' => 'Metadados em cache.'];
            }
        }

        try {
            $best = self::searchBest((string) $content['name'], (string) $content['type'], $content['year'] !== null ? (int) $content['year'] : null);
            if (!$best) {
                self::logError($contentId, 'Sem correspondencia segura para: ' . $content['name']);
                return ['status' => 'not_found', 'message' => 'Nenhum titulo correspondente encontrado.'];
            }
            $media = $content['type'] === 'series' ? 'tv' : 'movie';
            $payload = self::details((int) $best['item']['id'], $media);
            $payload = Tvmaze::complement($payload, (string) $content['name'], $content['year'] !== null ? (int) $content['year'] : null);
            self::store($contentId, $payload, (float) $best['score'], false);
            self::applyToContent($content, $payload);
            return ['status' => 'matched', 'message' => 'Correspondencia: ' . $payload['title'], 'tmdb_id' => $payload['tmdb_id']];
        } catch (Throwable $e) {
            self::logError($contentId, $e->getMessage());
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /** Preenche campos vazios do catalogo sem sobrescrever edicoes manuais. */
    private static function applyToContent(array $content, array $payload): void
    {
        if ((int) $content['manual_locked'] === 1) {
            return;
        }
        $update = [];
        if (trim((string) $content['poster']) === '' && $payload['poster_url']) {
            $update['poster'] = $payload['poster_url'];
        }
        if (trim((string) $content['backdrop']) === '' && $payload['backdrop_url']) {
            $update['backdrop'] = $payload['backdrop_url'];
        }
        if (trim((string) $content['description']) === '' && $payload['overview'] !== '') {
            $update['description'] = $payload['overview'];
        }
        if (trim((string) $content['genre']) === '' && $payload['genres']) {
            $update['genre'] = mb_substr(implode(', ', array_slice($payload['genres'], 0, 2)), 0, 100);
        }
        if (($content['year'] === null || $content['year'] === '') && $payload['year']) {
            $update['year'] = $payload['year'];
        }
        if (trim((string) $content['age_rating']) === '' && $payload['age_rating']) {
            $update['age_rating'] = $payload['age_rating'];
        }
        // Sinalizacao explicita de conteudo adulto vinda do TMDB.
        if (!empty($payload['adult'])) {
            $update['is_adult'] = 1;
            $update['status'] = 'hidden';
        }
        if ($update) {
            Db::update('contents', $update, 'id = ?', [(int) $content['id']]);
        }
    }

    /** Vinculo manual escolhido no painel. */
    public static function manualMatch(int $contentId, int $tmdbId, string $media): array
    {
        $content = Db::one('SELECT * FROM contents WHERE id = ?', [$contentId]);
        if (!$content) {
            throw new RuntimeException('Conteudo nao encontrado.');
        }
        $media = $media === 'tv' || $content['type'] === 'series' ? 'tv' : 'movie';
        $payload = self::details($tmdbId, $media);
        $payload = Tvmaze::complement($payload, $payload['title'] !== '' ? $payload['title'] : (string) $content['name'], $payload['year']);
        self::store($contentId, $payload, 1.0, true);
        self::applyToContent($content, $payload);
        return ['message' => 'Correspondencia vinculada: ' . $payload['title']];
    }

    public static function unmatch(int $contentId): array
    {
        Db::q('DELETE FROM tmdb_meta WHERE content_id = ?', [$contentId]);
        return ['message' => 'Correspondencia removida.'];
    }

    /** Metadados publicos para o front-end (sem credenciais). */
    public static function publicMeta(?array $row): ?array
    {
        if (!$row) {
            return null;
        }
        $payload = json_decode((string) ($row['payload'] ?? ''), true);
        if (!is_array($payload)) {
            $payload = [
                'tmdb_id' => (int) $row['tmdb_id'],
                'media_type' => $row['media_type'],
                'title' => $row['title'],
                'overview' => $row['overview'],
                'genres' => $row['genres'] !== '' ? explode(', ', (string) $row['genres']) : [],
                'vote_average' => $row['vote_average'] !== null ? (float) $row['vote_average'] : null,
                'poster_url' => self::img($row['poster_path'], 'w500'),
                'backdrop_url' => self::img($row['backdrop_path'], 'w1280'),
                'credits' => ['cast' => [], 'crew' => ['director' => [], 'creator' => [], 'writer' => [], 'producer' => [], 'crew' => []]],
                'videos' => [],
                'images' => ['posters' => [], 'backdrops' => [], 'logos' => []],
                'seasons' => [],
                'recommendations' => [],
                'tvmaze_id' => $row['tvmaze_id'] ?? null,
                'tvmaze_url' => $row['tvmaze_url'] ?? null,
                'sources' => ['tmdb' => true, 'tvmaze' => null],
            ];
        }
        $payload['poster_url'] = $payload['poster_url'] ?? self::img($row['poster_path'], 'w500');
        $payload['backdrop_url'] = $payload['backdrop_url'] ?? self::img($row['backdrop_path'], 'w1280');
        $payload['confidence'] = (float) $row['confidence'];
        $payload['manual'] = (int) $row['manual'] === 1;
        return $payload;
    }

    public static function stats(): array
    {
        $tvmazeComplemented = 0;
        try {
            $tvmazeComplemented = (int) Db::val('SELECT COUNT(*) FROM tmdb_meta WHERE tvmaze_id IS NOT NULL');
        } catch (Throwable $e) {
            // Coluna ainda nao migrada.
        }
        return [
            'configured' => self::configured(),
            'enabled' => self::enabled(),
            'tvmaze_enabled' => Tvmaze::enabled(),
            'tvmaze_complemented' => $tvmazeComplemented,
            'matched' => (int) Db::val('SELECT COUNT(*) FROM tmdb_meta'),
            'unmatched' => (int) Db::val("SELECT COUNT(*) FROM contents c LEFT JOIN tmdb_meta m ON m.content_id = c.id WHERE c.type IN ('movie','series') AND c.status = 'active' AND m.content_id IS NULL"),
            'errors' => (int) Db::val('SELECT COUNT(*) FROM tmdb_errors'),
            'last_match' => Db::val('SELECT MAX(matched_at) FROM tmdb_meta'),
            'token_hint' => self::configured() ? '••••' . substr(self::token(), -4) : '',
        ];
    }

    public static function items(string $tab, string $q, int $page, int $per = 25): array
    {
        $page = max(1, $page);
        $per = max(5, min(100, $per));
        $offset = ($page - 1) * $per;
        $where = [];
        $params = [];
        if ($q !== '') {
            $like = '%' . $q . '%';
            $where[] = '(c.name LIKE ? OR m.title LIKE ? OR m.original_title LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        if ($tab === 'unmatched') {
            $where[] = "c.type IN ('movie','series') AND c.status = 'active' AND m.content_id IS NULL";
            $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
            $total = (int) Db::val("SELECT COUNT(*) FROM contents c LEFT JOIN tmdb_meta m ON m.content_id = c.id $whereSql", $params);
            $rows = Db::all(
                "SELECT c.id AS content_id, c.name, c.type, c.year, c.views_count, c.poster
                 FROM contents c LEFT JOIN tmdb_meta m ON m.content_id = c.id
                 $whereSql ORDER BY c.views_count DESC, c.id ASC LIMIT $per OFFSET $offset",
                $params
            );
            return ['items' => $rows, 'pagination' => Http::paginate($total, $page, $per)];
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $total = (int) Db::val("SELECT COUNT(*) FROM tmdb_meta m JOIN contents c ON c.id = m.content_id $whereSql", $params);
        $rows = Db::all(
            "SELECT m.*, c.name AS content_name, c.type AS content_type
             FROM tmdb_meta m JOIN contents c ON c.id = m.content_id
             $whereSql ORDER BY m.updated_at DESC, m.content_id DESC LIMIT $per OFFSET $offset",
            $params
        );
        foreach ($rows as &$r) {
            $r['poster_url'] = self::img($r['poster_path'], 'w92');
            $r['confidence'] = (float) $r['confidence'];
            unset($r['payload']);
        }
        unset($r);
        return ['items' => $rows, 'pagination' => Http::paginate($total, $page, $per)];
    }

    public static function errors(int $limit = 200): array
    {
        $limit = max(1, min(500, $limit));
        return Db::all(
            "SELECT e.*, c.name AS content_name FROM tmdb_errors e
             LEFT JOIN contents c ON c.id = e.content_id
             ORDER BY e.id DESC LIMIT $limit"
        );
    }

    /** Processa alguns titulos sem correspondencia, respeitando o intervalo configurado. */
    public static function autoTick(): void
    {
        if (!self::enabled() || self::setting('tmdb_auto_sync', '0') !== '1') {
            return;
        }
        $lockFile = RECFLIX_STORAGE . '/locks/tmdb.lock';
        $lock = @fopen($lockFile, 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            return;
        }
        try {
            $interval = max(5, min(1440, (int) self::setting('tmdb_auto_interval_minutes', '15')));
            $last = (int) self::setting('tmdb_last_auto_tick', '0');
            if (time() - $last < $interval * 60) {
                return;
            }
            Db::q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', ['tmdb_last_auto_tick', (string) time()]);
            $rows = Db::all(
                "SELECT c.id FROM contents c LEFT JOIN tmdb_meta m ON m.content_id = c.id
                 WHERE c.type IN ('movie','series') AND c.status = 'active' AND m.content_id IS NULL
                 ORDER BY c.views_count DESC, c.id ASC LIMIT 2"
            );
            foreach ($rows as $row) {
                self::enrich((int) $row['id']);
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
