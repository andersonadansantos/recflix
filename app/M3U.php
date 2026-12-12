<?php
/**
 * Leitor e interpretador de playlists M3U/M3U8.
 * Gera entradas normalizadas e classifica em filme, serie (com temporada/episodio) ou canal ao vivo.
 */
class M3U
{
    public const GENRES = [
        'acao' => 'Ação', 'action' => 'Ação',
        'aventura' => 'Aventura', 'adventure' => 'Aventura',
        'comedia' => 'Comédia', 'comedy' => 'Comédia',
        'drama' => 'Drama',
        'terror' => 'Terror', 'horror' => 'Terror',
        'ficcao' => 'Ficção científica', 'sci-fi' => 'Ficção científica', 'scifi' => 'Ficção científica', 'ficao' => 'Ficção científica',
        'romance' => 'Romance',
        'suspense' => 'Suspense', 'thriller' => 'Suspense',
        'animacao' => 'Animação', 'anime' => 'Animação', 'animes' => 'Animação', 'desenho' => 'Animação', 'desenhos' => 'Animação', 'animation' => 'Animação',
        'documentario' => 'Documentário', 'documentary' => 'Documentário', 'doc' => 'Documentário', 'docs' => 'Documentário',
        'guerra' => 'Guerra', 'war' => 'Guerra',
        'faroeste' => 'Faroeste', 'western' => 'Faroeste',
        'crime' => 'Crime', 'policial' => 'Crime', 'policiais' => 'Crime',
        'familia' => 'Família', 'family' => 'Família',
        'misterio' => 'Mistério', 'mystery' => 'Mistério',
        'musica' => 'Música', 'musical' => 'Música', 'music' => 'Música',
        'nacional' => 'Nacional', 'brasileira' => 'Nacional', 'brasileiro' => 'Nacional',
        'infantil' => 'Infantil', 'kids' => 'Infantil',
        'esporte' => 'Esporte', 'esportes' => 'Esporte', 'sports' => 'Esporte',
        'noticia' => 'Notícias', 'noticias' => 'Notícias', 'news' => 'Notícias',
        'religioso' => 'Religioso', 'religiosos' => 'Religioso',
        'novela' => 'Novela', 'novelas' => 'Novela',
        'fantasia' => 'Fantasia', 'fantasy' => 'Fantasia',
        'biografia' => 'Biografia', 'biography' => 'Biografia',
        'historico' => 'Histórico', 'history' => 'Histórico',
        'lancamentos' => 'Lançamentos', 'recentes' => 'Lançamentos',
    ];

    public const LIVE_CATEGORIES = [
        'abertos' => 'Canais abertos', 'aberto' => 'Canais abertos', 'open' => 'Canais abertos',
        'esportes' => 'Esportes', 'esporte' => 'Esportes', 'sports' => 'Esportes',
        'filmes' => 'Filmes', 'movie channels' => 'Filmes',
        'noticias' => 'Notícias', 'news' => 'Notícias',
        'documentarios' => 'Documentários', 'documentaries' => 'Documentários',
        'infantil' => 'Infantil', 'kids' => 'Infantil',
        'entretenimento' => 'Entretenimento', 'entertainment' => 'Entretenimento',
        'variedades' => 'Variedades', 'variety' => 'Variedades',
        'musica' => 'Música', 'music' => 'Música',
        'religiosos' => 'Religiosos', 'religioso' => 'Religiosos',
        '24h' => '24 Horas', '24 horas' => '24 Horas',
        'uhd' => 'UHD/4K', '4k' => 'UHD/4K', 'fhd' => 'HD',
    ];

    private const VOD_GROUPS = ['filme', 'filmes', 'movie', 'movies', 'vod', 'cinema', 'lancamento', 'lancamentos', 'serie', 'series', 'novela', 'novelas', 'anime', 'animes', 'desenho', 'desenhos', 'catalogo', 'catalog', 'conteudo'];
    private const LIVE_GROUPS = ['canal', 'canais', 'channel', 'channels', 'ao vivo', 'live', 'tv', 'aberto', 'abertos', 'esporte', 'esportes', 'sports', 'noticia', 'noticias', 'news', '24h', '24 horas', 'uhd', '4k', 'fhd'];

    /**
     * Le o texto da playlist e retorna entradas normalizadas.
     * @return array<int,array>
     */
    public static function parse(string $text): array
    {
        return iterator_to_array(self::parseStream($text), false);
    }

    /**
     * Versao em streaming: gera entradas uma a uma (evita carregar tudo em memoria).
     * @return Generator<int,array>
     */
    public static function parseStream(string $text): Generator
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3);
        }
        // Processa linha a linha sem explode() (economiza memoria).
        $handle = fopen('php://memory', 'r+');
        fwrite($handle, $text);
        rewind($handle);
        unset($text);
        $pending = null;
        while (($raw = fgets($handle)) !== false) {
            $line = trim($raw);
            if ($line === '') {
                continue;
            }
            if (str_starts_with($line, '#EXTINF')) {
                $pending = self::parseExtinf($line);
                continue;
            }
            if (str_starts_with($line, '#EXTGRP:')) {
                if ($pending !== null) {
                    $g = trim(substr($line, 8));
                    if ($g !== '' && $pending['group'] === '') {
                        $pending['group'] = $g;
                    }
                }
                continue;
            }
            if (str_starts_with($line, '#EXTVLCOPT') && $pending !== null) {
                if (preg_match('/http-user-agent=([^\s]+)/i', $line, $m)) {
                    $pending['attrs']['user-agent'] = $m[1];
                }
                if (preg_match('/http-referrer=([^\s]+)/i', $line, $m) || preg_match('/http-referer=([^\s]+)/i', $line, $m)) {
                    $pending['attrs']['referer'] = $m[1];
                }
                continue;
            }
            if (str_starts_with($line, '#')) {
                continue;
            }
            if ($pending === null) {
                if (!preg_match('~^https?://~i', $line)) {
                    continue;
                }
                $pending = self::parseExtinf('#EXTINF:-1,' . self::baseNameFromUrl($line));
            }
            if (!preg_match('~^https?://~i', $line)) {
                $pending = null;
                continue;
            }
            yield self::finalize($pending, $line);
            $pending = null;
        }
        fclose($handle);
    }

    private static function baseNameFromUrl(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH) ?: '';
        $base = urldecode(basename($path));
        $base = preg_replace('/\.[a-z0-9]{2,5}$/i', '', $base);
        return $base !== '' ? $base : 'Canal';
    }

    private static function parseExtinf(string $line): array
    {
        $attrs = [];
        if (preg_match_all('/([A-Za-z0-9_-]+)="([^"]*)"/', $line, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $attrs[strtolower($m[1])] = $m[2];
            }
        }
        $name = '';
        $commaPos = self::lastCommaPosition($line);
        if ($commaPos !== false) {
            $name = trim(substr($line, $commaPos + 1));
        }
        return [
            'name' => $name,
            'group' => $attrs['group-title'] ?? '',
            'attrs' => $attrs,
            'tvg_id' => $attrs['tvg-id'] ?? '',
            'tvg_name' => $attrs['tvg-name'] ?? '',
            'tvg_logo' => $attrs['tvg-logo'] ?? '',
            'tvg_shift' => $attrs['timeshift'] ?? '',
        ];
    }

    /** Ultima virgula fora de aspas (nome vem depois dos atributos). */
    private static function lastCommaPosition(string $line)
    {
        $inQuotes = false;
        $pos = false;
        $len = strlen($line);
        for ($i = 0; $i < $len; $i++) {
            $ch = $line[$i];
            if ($ch === '"') {
                $inQuotes = !$inQuotes;
            } elseif ($ch === ',' && !$inQuotes) {
                $pos = $i;
            }
        }
        return $pos;
    }

    private static function finalize(array $pending, string $url): array
    {
        $attrs = $pending['attrs'];
        $rawName = $pending['name'] !== '' ? $pending['name'] : ($pending['tvg_name'] !== '' ? $pending['tvg_name'] : self::baseNameFromUrl($url));
        $name = self::cleanName($rawName);
        return [
            'name' => $name !== '' ? $name : self::baseNameFromUrl($url),
            'raw_name' => $rawName,
            'group' => trim($pending['group']),
            'tvg_id' => trim((string) $pending['tvg_id']),
            'tvg_name' => self::cleanName((string) $pending['tvg_name']),
            'logo' => trim((string) $pending['tvg_logo']),
            'url' => $url,
            'attrs' => $attrs,
        ];
    }

    public static function cleanName(string $name): string
    {
        $name = html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $name = str_replace(['|', '•'], ' ', $name);
        $name = preg_replace('/\s+/', ' ', $name);
        return trim((string) $name, " \t\n\r\0\x0B-_.:");
    }

    public static function normalize(string $s): string
    {
        $s = mb_strtolower($s, 'UTF-8');
        $s = str_replace(
            ['á','à','â','ã','ä','å','é','è','ê','ë','í','ì','î','ï','ó','ò','ô','õ','ö','ú','ù','û','ü','ç','ñ'],
            ['a','a','a','a','a','a','e','e','e','e','i','i','i','i','o','o','o','o','o','u','u','u','u','c','n'],
            $s
        );
        $s = preg_replace('/[^a-z0-9]+/', ' ', $s);
        return trim(preg_replace('/\s+/', ' ', (string) $s));
    }

    /** Detecta temporada e episodio no nome. */
    public static function detectSeasonEpisode(string $name): ?array
    {
        $patterns = [
            '/\bS(\d{1,2})[\s._-]*E(\d{1,4})\b/i',
            '/\bT(\d{1,2})\s*E(\d{1,4})\b/i',
            '/\b(\d{1,2})x(\d{1,4})\b/',
            '/\btemporada\s*(\d{1,2}).*?\bepis[oó]dio\s*(\d{1,4})\b/i',
            '/\bseason\s*(\d{1,2}).*?\bepisode\s*(\d{1,4})\b/i',
            '/\bepis[oó]dio\s*(\d{1,4})\b/i',
        ];
        foreach ($patterns as $i => $pattern) {
            if (preg_match($pattern, $name, $m)) {
                if ($i === 5) {
                    return ['season' => 1, 'episode' => (int) $m[1], 'match' => $m[0]];
                }
                return ['season' => max(1, (int) $m[1]), 'episode' => max(1, (int) $m[2]), 'match' => $m[0]];
            }
        }
        return null;
    }

    /** Remove marcadores de temporada/episodio do nome da serie. */
    public static function seriesTitle(string $name, ?string $match): string
    {
        $title = $name;
        if ($match) {
            $title = str_ireplace($match, ' ', $title);
        }
        $title = preg_replace('/\b(temporada|season|epis[oó]dio|episode|ep)\s*\d+\b/i', ' ', $title);
        $title = preg_replace('/\b(completa|completo|dublado|legendado|dual audio)\b/i', ' ', $title);
        $title = preg_replace('/(?:S\d{1,2}\s*$)/i', ' ', (string) $title);
        $title = preg_replace('/\s*[-–]\s*$/', '', trim((string) $title));
        $title = preg_replace('/\s+/', ' ', (string) $title);
        return trim((string) $title, " \t-_.|:");
    }

    public static function detectYear(string $name): ?int
    {
        if (preg_match('/\b(19\d{2}|20\d{2})\b/', $name, $m)) {
            $y = (int) $m[1];
            if ($y >= 1900 && $y <= (int) date('Y') + 1) {
                return $y;
            }
        }
        return null;
    }

    /** Mapeia um texto de grupo (e depois o nome) para um genero padrao. */
    public static function detectGenre(string $group, string $name = ''): ?string
    {
        foreach ([$group, $name] as $source) {
            if (trim($source) === '') {
                continue;
            }
            $tokens = preg_split('/[|\/\-–,:()\[\]]+/', mb_strtolower($source, 'UTF-8'));
            $keys = [];
            foreach ($tokens as $token) {
                $key = self::normalize(trim($token));
                if ($key === '') {
                    continue;
                }
                if (isset(self::GENRES[$key])) {
                    return self::GENRES[$key];
                }
                $keys[] = $key;
            }
            // Correspondencia por palavra inteira (evita "animacao" casar com "acao").
            foreach ($keys as $key) {
                if (strlen($key) < 4) {
                    continue;
                }
                foreach (self::GENRES as $k => $label) {
                    if (strlen($k) >= 4 && preg_match('/\b' . preg_quote($k, '/') . '\b/', $key)) {
                        return $label;
                    }
                }
            }
        }
        return null;
    }

    /** Categoria de canal ao vivo a partir do group-title. */
    public static function liveCategory(string $group, string $name = ''): string
    {
        $norm = mb_strtolower($group, 'UTF-8');
        foreach (self::LIVE_CATEGORIES as $key => $label) {
            if ($norm !== '' && str_contains($norm, $key)) {
                return $label;
            }
        }
        $last = trim((string) preg_replace('/^.*[|]|[|].*$/', '', $group));
        $last = $last !== '' ? $last : trim($group);
        if ($group === '') {
            $n = mb_strtolower($name, 'UTF-8');
            if (preg_match('/\b(esporte|sport|premiere|espn)\b/', $n)) {
                return 'Esportes';
            }
            if (preg_match('/\b(news|noticia|cnn|globo news|band news)\b/', $n)) {
                return 'Notícias';
            }
            return 'Outros';
        }
        return mb_substr(self::cleanGroupLabel($group), 0, 100);
    }

    public static function cleanGroupLabel(string $group): string
    {
        $group = trim($group);
        $group = preg_replace('/^(canais?|channels?|tv)\s*[|\/:–-]\s*/i', '', $group);
        $group = preg_replace('/\s*[|]\s*(fhd|hd|sd|4k|uhd|h265)\s*$/i', '', $group);
        return trim($group);
    }

    /** Classifica uma entrada: movie | series | live, com dados derivados. */
    public static function classify(array $entry): array
    {
        $name = $entry['name'];
        $group = $entry['group'];
        $groupNorm = self::normalize($group);
        $se = self::detectSeasonEpisode($name);
        $type = 'live';
        $seriesTitle = null;
        $season = null;
        $episode = null;
        $genre = null;

        $isVodGroup = false;
        foreach (self::VOD_GROUPS as $v) {
            if ($groupNorm !== '' && str_contains($groupNorm, $v)) {
                $isVodGroup = true;
                break;
            }
        }
        $isLiveGroup = false;
        foreach (self::LIVE_GROUPS as $l) {
            if ($groupNorm !== '' && preg_match('/\b' . preg_quote($l, '/') . '\b/', $groupNorm)) {
                $isLiveGroup = true;
                break;
            }
        }
        $isFileVod = (bool) preg_match('~\.(mp4|mkv|avi|mov|wmv|webm|mpg|mpeg|flv|m4v)(\?|$)~i', $entry['url']);

        if ($se !== null) {
            $type = 'series';
            $seriesTitle = self::seriesTitle($name, $se['match']);
            if ($seriesTitle === '') {
                $seriesTitle = self::seriesTitle($entry['tvg_name'] ?: $name, null);
            }
            $season = $se['season'];
            $episode = $se['episode'];
        } elseif ($isVodGroup && !$isLiveGroup) {
            $type = 'movie';
        } elseif ($isFileVod && !$isLiveGroup) {
            $type = 'movie';
        } elseif (!$isVodGroup && $isLiveGroup) {
            $type = 'live';
        } elseif ($isFileVod) {
            $type = 'movie';
        } elseif (preg_match('/\.m3u8?(\?|$)/i', $entry['url'])) {
            $type = 'live';
        } else {
            $type = 'movie';
        }

        // Um grupo explicito de filmes/series prevalece sobre a URL.
        if ($type === 'live' && $isVodGroup && !$isLiveGroup && $se === null) {
            $type = preg_match('/\b(serie|series|novela|anime|desenho)\b/', $groupNorm) ? 'series' : 'movie';
            if ($type === 'series') {
                $seriesTitle = $name;
                $season = 1;
                $episode = 0;
            }
        }

        if ($type === 'movie') {
            $genre = self::detectGenre($group, $name);
        } elseif ($type === 'series') {
            $genre = self::detectGenre($group, '');
        }

        return [
            'type' => $type,
            'series_title' => $seriesTitle,
            'season' => $season,
            'episode' => $episode,
            'genre' => $genre,
            'year' => self::detectYear($name),
        ];
    }

    public static function dedupeKey(string $type, string $name, ?int $season = null, ?int $episode = null, string $tvgId = ''): string
    {
        $base = $type . '|' . self::normalize($name);
        if ($type === 'series' && $season !== null) {
            $base .= '|s' . (int) $season . 'e' . (int) $episode;
        }
        return md5($base);
    }

    public static function streamHost(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);
        return $host ? mb_strtolower($host) : '';
    }

    /** Nome exibido de um episodio: "Título S01E02". */
    public static function episodeLabel(string $series, int $season, int $episode): string
    {
        return sprintf('%s S%02dE%02d', $series, $season, $episode);
    }
}
