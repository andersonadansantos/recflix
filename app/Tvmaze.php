<?php
/**
 * Integracao complementar com a API publica do TVmaze.
 * Regra: o TMDB e a fonte principal. O TVmaze so preenche campos ausentes,
 * nunca sobrescreve dados ja obtidos do TMDB. Nenhuma chave e necessaria.
 */
class Tvmaze
{
    private const API = 'https://api.tvmaze.com';
    private const USER_AGENT = 'RECFLIX/1.0 (+TVmaze complement)';

    public static function setting(string $key, string $default = ''): string
    {
        $v = Db::val('SELECT v FROM settings WHERE k = ?', [$key]);
        return $v === null ? $default : (string) $v;
    }

    public static function enabled(): bool
    {
        return self::setting('tvmaze_enabled', '1') === '1';
    }

    // ---------------- HTTP ----------------

    private static function request(string $path, array $params = []): ?array
    {
        $url = self::API . $path;
        if ($params) {
            $url .= '?' . http_build_query($params);
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        // TVmaze aceita cerca de 20 requisicoes a cada 10 segundos.
        usleep(180000);

        if ($errno !== 0) {
            throw new RuntimeException('Falha de rede ao consultar o TVmaze: ' . $err);
        }
        if ($status === 404) {
            return null;
        }
        if ($status === 429) {
            throw new RuntimeException('Limite de requisicoes do TVmaze atingido.');
        }
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('TVmaze respondeu HTTP ' . $status . '.');
        }
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            throw new RuntimeException('Resposta invalida do TVmaze.');
        }
        return $data;
    }

    /** Testa a disponibilidade da API (nao exige credencial). */
    public static function test(): array
    {
        $res = self::request('/search/shows', ['q' => 'breaking bad']);
        if (!$res) {
            throw new RuntimeException('TVmaze nao retornou resultados no teste.');
        }
        return ['ok' => true, 'message' => 'Conexao com o TVmaze validada com sucesso.'];
    }

    // ---------------- Correspondencia ----------------

    private static function score(string $query, string $name, ?int $year, ?int $premiered): ?float
    {
        $q = M3U::normalize($query);
        $c = M3U::normalize($name);
        if ($q === '' || $c === '') {
            return null;
        }
        if ($c === $q) {
            $sim = 1.0;
        } else {
            $max = max(strlen($q), strlen($c));
            $lev = $max > 0 ? 1 - (levenshtein($q, $c) / $max) : 0.0;
            similar_text($q, $c, $pct);
            $sim = max($lev, $pct / 100);
            $extra = count(array_diff(explode(' ', $c), explode(' ', $q)));
            if ($extra > 1 && $sim < 0.95) {
                $sim -= 0.12;
            }
        }
        if ($sim < 0.6) {
            return null;
        }
        if ($year && $premiered) {
            $diff = abs($year - $premiered);
            if ($diff === 0) {
                $sim = min(1.0, $sim + 0.1);
            } elseif ($diff === 1) {
                $sim += 0.02;
            } elseif ($diff > 2) {
                return null;
            } else {
                $sim -= 0.08;
            }
        }
        return round(max(0.0, min(1.0, $sim)), 3);
    }

    /** Melhor serie para o titulo. Retorna null quando nao ha correspondencia segura. */
    public static function searchBest(string $title, ?int $year): ?array
    {
        $clean = Tmdb::cleanTitle($title);
        if ($clean === '') {
            return null;
        }
        try {
            $res = self::request('/search/shows', ['q' => $clean]);
        } catch (Throwable $e) {
            throw $e;
        }
        $candidates = [];
        foreach (($res ?? []) as $row) {
            $show = $row['show'] ?? null;
            if (!is_array($show) || empty($show['id'])) {
                continue;
            }
            $premiered = preg_match('/^\d{4}/', (string) ($show['premiered'] ?? '')) ? (int) substr((string) $show['premiered'], 0, 4) : null;
            $score = self::score($clean, (string) ($show['name'] ?? ''), $year, $premiered);
            if ($score !== null) {
                $candidates[] = ['show' => $show, 'score' => $score];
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
        if (isset($candidates[1]) && $candidates[1]['score'] >= $best['score'] - 0.02) {
            if (M3U::normalize((string) $best['show']['name']) !== M3U::normalize($clean)) {
                return null;
            }
        }
        return $best;
    }

    private static function text(?string $html): string
    {
        $plain = html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/\s+/', ' ', $plain) ?? '');
    }

    private static function yearOf(?string $date): ?int
    {
        return preg_match('/^\d{4}/', (string) $date) ? (int) substr((string) $date, 0, 4) : null;
    }

    /**
     * Completa um payload do TMDB com dados do TVmaze.
     * So preenche campos vazios; nunca troca o que o TMDB entregou.
     */
    public static function complement(array $payload, string $title, ?int $year = null): array
    {
        $payload['tvmaze_id'] = $payload['tvmaze_id'] ?? null;
        $payload['tvmaze_url'] = $payload['tvmaze_url'] ?? null;
        $payload['sources'] = $payload['sources'] ?? ['tmdb' => true, 'tvmaze' => null];
        $payload['sources']['tvmaze'] = ['matched' => false, 'fields' => []];

        if (($payload['media_type'] ?? '') !== 'tv' || !self::enabled()) {
            return $payload;
        }

        try {
            $best = self::searchBest($title, $year ?? ($payload['year'] ?? null));
        } catch (Throwable $e) {
            $payload['sources']['tvmaze']['error'] = $e->getMessage();
            return $payload;
        }
        if (!$best) {
            return $payload;
        }

        $show = $best['show'];
        $id = (int) $show['id'];
        $payload['tvmaze_id'] = $id;
        $payload['tvmaze_url'] = (string) ($show['url'] ?? ('https://www.tvmaze.com/shows/' . $id));
        $payload['sources']['tvmaze'] = [
            'matched' => true,
            'id' => $id,
            'url' => $payload['tvmaze_url'],
            'confidence' => $best['score'],
            'fields' => [],
        ];

        $fields = &$payload['sources']['tvmaze']['fields'];
        $full = $show;
        try {
            $embedded = self::request('/shows/' . $id . '?embed[]=episodes&embed[]=cast');
            if (is_array($embedded)) {
                $full = $embedded + $show;
            }
        } catch (Throwable $e) {
            // Sem os embeds o show basico ainda complementa os campos principais.
        }

        if (trim((string) ($payload['overview'] ?? '')) === '') {
            $summary = self::text($full['summary'] ?? '');
            if ($summary !== '') {
                $payload['overview'] = $summary;
                $fields[] = 'overview';
            }
        }

        $image = $full['image']['original'] ?? ($full['image']['medium'] ?? null);
        if (empty($payload['poster_url']) && $image) {
            $payload['poster_url'] = (string) $image;
            $fields[] = 'poster_url';
        }
        if (empty($payload['backdrop_url']) && $image) {
            $payload['backdrop_url'] = (string) $image;
            $fields[] = 'backdrop_url';
        }
        if (empty($payload['images']['posters']) && $image) {
            $payload['images']['posters'] = [['path' => '', 'url' => (string) $image, 'width' => 0, 'height' => 0]];
            $fields[] = 'images';
        }

        if (empty($payload['release_date']) && !empty($full['premiered'])) {
            $payload['release_date'] = (string) $full['premiered'];
            $fields[] = 'release_date';
        }
        if (empty($payload['year']) && !empty($full['premiered'])) {
            $payload['year'] = self::yearOf((string) $full['premiered']);
            $fields[] = 'year';
        }
        if (empty($payload['runtime']) && (int) ($full['averageRuntime'] ?? $full['runtime'] ?? 0) > 0) {
            $payload['runtime'] = (int) ($full['averageRuntime'] ?? $full['runtime']);
            $fields[] = 'runtime';
        }
        if (empty($payload['status']) && !empty($full['status'])) {
            $payload['status'] = (string) $full['status'];
            $fields[] = 'status';
        }
        if (empty($payload['original_language']) && !empty($full['language'])) {
            $payload['original_language'] = (string) $full['language'];
            $fields[] = 'original_language';
        }
        if (empty($payload['genres']) && !empty($full['genres'])) {
            $payload['genres'] = array_values(array_filter(array_map('strval', $full['genres'])));
            $fields[] = 'genres';
        }
        if (empty($payload['countries'])) {
            $country = $full['network']['country']['name'] ?? ($full['webChannel']['country']['name'] ?? null);
            if ($country) {
                $payload['countries'] = [(string) $country];
                $fields[] = 'countries';
            }
        }
        if (empty($payload['vote_average']) && !empty($full['rating']['average'])) {
            $payload['vote_average'] = (float) $full['rating']['average'];
            $fields[] = 'vote_average';
        }

        $cast = $payload['credits']['cast'] ?? [];
        if (!$cast && !empty($full['_embedded']['cast'])) {
            $out = [];
            foreach (array_slice($full['_embedded']['cast'], 0, 24) as $entry) {
                $person = $entry['person'] ?? [];
                if (empty($person['name'])) {
                    continue;
                }
                $out[] = [
                    'id' => (int) ($person['id'] ?? 0),
                    'name' => (string) $person['name'],
                    'character' => (string) ($entry['character']['name'] ?? ''),
                    'profile_url' => $person['image']['medium'] ?? ($person['image']['original'] ?? null),
                ];
            }
            if ($out) {
                $payload['credits']['cast'] = $out;
                $fields[] = 'cast';
            }
        }

        $episodes = $full['_embedded']['episodes'] ?? null;
        if (is_array($episodes) && $episodes) {
            if (empty($payload['seasons'])) {
                $grouped = [];
                foreach ($episodes as $ep) {
                    $seasonNumber = (int) ($ep['season'] ?? 0);
                    if ($seasonNumber <= 0) {
                        continue;
                    }
                    if (!isset($grouped[$seasonNumber])) {
                        $grouped[$seasonNumber] = [
                            'season' => $seasonNumber,
                            'name' => 'Temporada ' . $seasonNumber,
                            'overview' => '',
                            'air_date' => null,
                            'episode_count' => 0,
                            'poster_url' => null,
                            'episodes' => [],
                        ];
                    }
                    $airDate = $ep['airdate'] ?? null;
                    if (!$grouped[$seasonNumber]['air_date'] && $airDate) {
                        $grouped[$seasonNumber]['air_date'] = $airDate;
                    }
                    $grouped[$seasonNumber]['episode_count']++;
                    $grouped[$seasonNumber]['episodes'][] = [
                        'episode' => (int) ($ep['number'] ?? 0),
                        'name' => (string) ($ep['name'] ?? ''),
                        'overview' => self::text($ep['summary'] ?? ''),
                        'air_date' => $airDate,
                        'runtime' => isset($ep['runtime']) ? (int) $ep['runtime'] : null,
                        'still_url' => $ep['image']['original'] ?? ($ep['image']['medium'] ?? null),
                    ];
                }
                if ($grouped) {
                    ksort($grouped);
                    $payload['seasons'] = array_values($grouped);
                    $fields[] = 'seasons';
                }
            }
            if (empty($payload['number_of_seasons'])) {
                $numbers = array_unique(array_map(static fn ($ep) => (int) ($ep['season'] ?? 0), $episodes));
                $payload['number_of_seasons'] = count(array_filter($numbers));
                $fields[] = 'number_of_seasons';
            }
            if (empty($payload['number_of_episodes'])) {
                $payload['number_of_episodes'] = count($episodes);
                $fields[] = 'number_of_episodes';
            }
        }

        unset($fields);
        return $payload;
    }
}
