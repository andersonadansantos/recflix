<?php

/**
 * Ajusta o tamanho da imagem do TMDB. Imagens menores chegam mais rapido
 * sem perda visivel nos cards.
 */
function cat_img(?string $url, string $size): ?string
{
    if ($url === null || $url === '') {
        return $url;
    }
    if (preg_match('~^(https?://image\.tmdb\.org/t/p/)[^/]+(/.*)$~', $url, $m)) {
        return $m[1] . $size . $m[2];
    }
    return $url;
}

/** Campos publicos de um card. */
function cat_row(array $r): array
{
    return [
        'id' => (int) $r['id'],
        'type' => $r['type'],
        'name' => $r['name'],
        'poster' => cat_img($r['poster'], 'w342'),
        'year' => $r['year'] !== null ? (int) $r['year'] : null,
        'genre' => $r['genre'],
        'age_rating' => $r['age_rating'],
        'episode_count' => (int) ($r['episode_count'] ?? 0),
        'season_count' => (int) ($r['season_count'] ?? 0),
        'in_list' => isset($r['in_list']) ? ((int) $r['in_list'] > 0) : false,
        'rating' => isset($r['vote_average']) && $r['vote_average'] !== null && $r['vote_average'] !== ''
            ? round((float) $r['vote_average'], 1) : null,
        'platform' => isset($r['platform']) && $r['platform'] !== null && $r['platform'] !== '' ? (string) $r['platform'] : null,
        'kind' => isset($r['content_kind']) && $r['content_kind'] !== null && $r['content_kind'] !== '' ? (string) $r['content_kind'] : null,
        'release_date' => isset($r['release_date']) && $r['release_date'] !== null && $r['release_date'] !== '' ? (string) $r['release_date'] : null,
        'progress' => isset($r['duration']) && (int) $r['duration'] > 0
            ? min(100, (int) round(((int) $r['position'] / (int) $r['duration']) * 100)) : null,
        'watched_at' => $r['watched_at'] ?? null,
        'episode_id' => isset($r['episode_id']) ? (int) $r['episode_id'] : null,
        'views_count' => (int) ($r['views_count'] ?? 0),
        'rank' => isset($r['rank']) ? (int) $r['rank'] : null,
        'likes_count' => (int) ($r['likes_count'] ?? 0),
        'dislikes_count' => (int) ($r['dislikes_count'] ?? 0),
        'my_vote' => isset($r['my_vote']) ? (int) $r['my_vote'] : 0,
    ];
}

/** Contagens de likes/deslikes e voto do perfil para varios conteudos. */
function cat_attachRatings(array $rows, int $profileId): array
{
    $ids = [];
    foreach ($rows as $row) {
        $id = (int) ($row['id'] ?? 0);
        if ($id > 0) {
            $ids[$id] = true;
        }
    }
    if (!$ids) {
        return $rows;
    }
    $ids = array_keys($ids);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $params = $ids;
    $voteSql = '0 AS my_vote';
    if ($profileId > 0) {
        $voteSql = 'COALESCE((SELECT cr.vote FROM content_ratings cr WHERE cr.content_id = c.id AND cr.profile_id = ?), 0) AS my_vote';
        array_unshift($params, $profileId);
    }
    $stats = Db::all(
        "SELECT c.id,
                (SELECT COUNT(*) FROM content_ratings cr WHERE cr.content_id = c.id AND cr.vote = 1) AS likes_count,
                (SELECT COUNT(*) FROM content_ratings cr WHERE cr.content_id = c.id AND cr.vote = -1) AS dislikes_count,
                $voteSql
         FROM contents c WHERE c.id IN ($ph)",
        $params
    );
    $byId = [];
    foreach ($stats as $s) {
        $byId[(int) $s['id']] = $s;
    }
    foreach ($rows as $i => $row) {
        $s = $byId[(int) ($row['id'] ?? 0)] ?? null;
        if ($s) {
            $rows[$i]['likes_count'] = (int) $s['likes_count'];
            $rows[$i]['dislikes_count'] = (int) $s['dislikes_count'];
            $rows[$i]['my_vote'] = (int) $s['my_vote'];
        }
    }
    return $rows;
}

/** Resumo de avaliacao de um conteudo para o perfil atual. */
function cat_ratingSummary(int $contentId, int $profileId): array
{
    $row = Db::one(
        "SELECT
           (SELECT COUNT(*) FROM content_ratings WHERE content_id = ? AND vote = 1) AS likes_count,
           (SELECT COUNT(*) FROM content_ratings WHERE content_id = ? AND vote = -1) AS dislikes_count,
           (SELECT vote FROM content_ratings WHERE content_id = ? AND profile_id = ?) AS my_vote",
        [$contentId, $contentId, $contentId, max(0, $profileId)]
    );
    return [
        'likes_count' => (int) ($row['likes_count'] ?? 0),
        'dislikes_count' => (int) ($row['dislikes_count'] ?? 0),
        'my_vote' => isset($row['my_vote']) ? (int) $row['my_vote'] : 0,
    ];
}

/**
 * Memoriza resultados caros por alguns minutos. O catalogo mudou (Cache::flush)
 * invalida automaticamente, porque a versao entra na chave.
 */
function cat_memo(string $name, int $ttl, callable $fn): array
{
    $key = Cache::key('memo_' . $name, [], 0);
    $raw = Cache::get($key);
    if ($raw !== null) {
        $data = json_decode($raw, true);
        if (is_array($data)) {
            return $data;
        }
    }
    $data = $fn();
    Cache::set($key, json_encode($data), $ttl);
    return $data;
}

/** Valor de configuracao (tabela settings). */
function cat_setting(string $key, string $default = ''): string
{
    $v = Db::val('SELECT v FROM settings WHERE k = ?', [$key]);
    return $v === null ? $default : (string) $v;
}

/** Registra uma reproducao valida: 1 visualizacao por perfil/titulo/dia. */
function cat_registerView(int $contentId, int $profileId): void
{
    if ($contentId <= 0 || $profileId <= 0) {
        return;
    }
    try {
        $st = Db::q(
            'INSERT IGNORE INTO content_views (content_id, profile_id, view_date) VALUES (?,?,?)',
            [$contentId, $profileId, date('Y-m-d')]
        );
        if ($st->rowCount() > 0) {
            Db::q('UPDATE contents SET views_count = views_count + 1 WHERE id = ?', [$contentId]);
            Cache::flush();
        }
    } catch (Throwable $e) {
        // Contagem nunca deve impedir a reproducao.
    }
}

function cat_kidsFilter(?array $profile): array
{
    if (!$profile || !(int) $profile['is_kids']) {
        return ['', []];
    }
    $map = ['l' => 0, 'livre' => 0, '0' => 0, '6' => 6, '10' => 10, '12' => 12, '14' => 14, '16' => 16, '18' => 18];
    $max = $map[strtolower((string) ($profile['max_age'] ?? '10'))] ?? 10;
    $sql = " AND (c.age_rating IS NULL OR c.age_rating = '' OR LOWER(c.age_rating) IN ('l','livre')
              OR CAST(REGEXP_REPLACE(c.age_rating, '[^0-9]', '') AS UNSIGNED) <= ?)";
    return [$sql, [$max]];
}

/**
 * Consulta paginada de cards com progresso e favorito do perfil.
 */
function cat_query(array $opts, ?array $profile): array
{
    $pid = $profile ? (int) $profile['id'] : 0;
    $where = ["c.status = 'active' AND c.is_adult = 0 AND LOWER(c.name) NOT LIKE '%[xxx]%' AND LOWER(c.name) NOT LIKE '%[adulto]%' "];
    $params = [$pid, $pid, $pid];

    if (!empty($opts['types']) && is_array($opts['types'])) {
        $types = array_values($opts['types']);
        $where[] = 'c.type IN (' . implode(',', array_fill(0, count($types), '?')) . ')';
        $params = array_merge($params, $types);
    } elseif (!empty($opts['type'])) {
        $where[] = 'c.type = ?';
        $params[] = $opts['type'];
    }
    if (!empty($opts['kind'])) {
        $where[] = 'c.content_kind = ?';
        $params[] = $opts['kind'];
    }
    if (!empty($opts['q'])) {
        $where[] = '(c.name LIKE ? OR c.normalized LIKE ? OR c.genre LIKE ?)';
        $like = '%' . $opts['q'] . '%';
        $norm = '%' . M3U::normalize($opts['q']) . '%';
        array_push($params, $like, $norm, $like);
    }
    if (!empty($opts['category_id'])) {
        $where[] = 'c.category_id = ?';
        $params[] = (int) $opts['category_id'];
    }
    if (!empty($opts['category_ids']) && is_array($opts['category_ids'])) {
        $catIds = array_map('intval', $opts['category_ids']);
        $where[] = 'c.category_id IN (' . implode(',', array_fill(0, count($catIds), '?')) . ')';
        $params = array_merge($params, $catIds);
    }
    if (!empty($opts['exclude'])) {
        $where[] = 'c.id <> ?';
        $params[] = (int) $opts['exclude'];
    }
    if (!empty($opts['ids'])) {
        $ids = array_map('intval', $opts['ids']);
        $where[] = 'c.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
        $params = array_merge($params, $ids);
    }
    if (!empty($opts['years']) && is_array($opts['years'])) {
        $years = array_map('intval', $opts['years']);
        $where[] = 'c.year IN (' . implode(',', array_fill(0, count($years), '?')) . ')';
        $params = array_merge($params, $years);
    }
    [$kidsSql, $kidsParams] = cat_kidsFilter($profile);
    if ($kidsSql) {
        $where[] = ltrim($kidsSql, ' AND');
        $params = array_merge($params, $kidsParams);
    }

    $sort = $opts['sort'] ?? 'recent';
    $order = match ($sort) {
        'az' => 'c.sort_name ASC',
        'year' => 'c.year DESC, c.sort_name ASC',
        'popular' => 'watches DESC, c.created_at DESC',
        'top' => 'c.views_count DESC, c.created_at DESC',
        'release' => "COALESCE(NULLIF(m.release_date,''), c.release_date, '0000-01-01') DESC, c.id DESC",
        'newest' => "c.year DESC, COALESCE(NULLIF(m.release_date,''), c.release_date, '0000-01-01') DESC, c.id DESC",
        default => 'c.created_at DESC, c.id DESC',
    };
    // A contagem de reproducoes por titulo so e necessaria para ordenar por
    // popularidade; nas demais consultas ela e omitida para poupar o banco.
    $watchesSql = $sort === 'popular'
        ? '(SELECT COUNT(*) FROM history h2 WHERE h2.content_id = c.id) AS watches'
        : '0 AS watches';

    $whereSql = implode(' AND ', $where);
    $select = "SELECT c.id, c.type, c.name, c.poster, c.platform, c.year, c.genre, c.age_rating, c.episode_count, c.season_count, c.views_count, c.created_at, COALESCE(NULLIF(m.release_date,''), c.release_date) AS release_date,
        h.position, h.duration, h.episode_id, h.updated_at AS watched_at,
        m.vote_average,
        (SELECT COUNT(*) FROM favorites f WHERE f.content_id = c.id AND f.profile_id = ?) AS in_list,
        (SELECT COUNT(*) FROM content_ratings cr WHERE cr.content_id = c.id AND cr.vote = 1) AS likes_count,
        (SELECT COUNT(*) FROM content_ratings cr WHERE cr.content_id = c.id AND cr.vote = -1) AS dislikes_count,
        (SELECT cr.vote FROM content_ratings cr WHERE cr.content_id = c.id AND cr.profile_id = ?) AS my_vote,
        $watchesSql
        FROM contents c
        LEFT JOIN history h ON h.content_id = c.id AND h.profile_id = ?
        LEFT JOIN tmdb_meta m ON m.content_id = c.id
        WHERE $whereSql";

    if (!empty($opts['limit'])) {
        $limit = max(1, min(10000, (int) $opts['limit']));
        $offset = max(0, (int) ($opts['offset'] ?? 0));
        return Db::all("$select ORDER BY $order LIMIT $limit OFFSET $offset", $params);
    }

    $page = max(1, (int) ($opts['page'] ?? 1));
    $perPage = max(1, min(10000, (int) ($opts['per_page'] ?? 24)));
    $total = (int) Db::val("SELECT COUNT(*) FROM contents c WHERE $whereSql", array_slice($params, 3));
    $rows = Db::all("$select ORDER BY $order LIMIT $perPage OFFSET " . (($page - 1) * $perPage), $params);
    return ['rows' => $rows, 'pagination' => Http::paginate($total, $page, $perPage)];
}

function cat_animationCategoryIds(): array
{
    $rows = Db::all(
        "SELECT id FROM categories
         WHERE LOWER(name) LIKE '%anima%' OR LOWER(name) LIKE '%anime%'
            OR LOWER(name) LIKE '%desenho%' OR LOWER(name) LIKE '%animation%'"
    );
    return array_map('intval', array_column($rows, 'id'));
}

function cat_categories(string $type): array
{
    return Db::all(
        "SELECT cat.id, cat.name, cat.slug, COUNT(c.id) AS total
         FROM categories cat
         JOIN contents c ON c.category_id = cat.id AND c.status = 'active' AND c.is_adult = 0 AND LOWER(c.name) NOT LIKE '%[xxx]%' AND LOWER(c.name) NOT LIKE '%[adulto]%' 
         WHERE cat.type = ? AND c.type = ?
           AND LOWER(cat.name) NOT LIKE '%lançamento%' AND LOWER(cat.name) NOT LIKE '%lancamento%' AND LOWER(cat.name) NOT LIKE '%launch%'
         GROUP BY cat.id, cat.name, cat.slug, cat.sort
         ORDER BY cat.sort ASC, cat.name ASC",
        [$type, $type]
    );
}

/**
 * IDs de conteudos em lancamento nos ultimos 90 dias (janela movel).
 * Independente de TMDB/TVmaze: TMDB (confianca >= 0.72) com data de estreia
 * real + data manual + indicador M3U (grupo de lancamentos).
 * Para series considera tmdb_meta.media_type = 'tv' (first_air_date).
 * Series antigas com novos episodios/temporadas nao entram: apenas a data real
 * da primeira estreia e considerada.
 */
function cat_launchIds(string $type, int $days = 90): array
{
    // Varredura pesada: fica em cache por 6 horas (importacao invalida o cache).
    return cat_memo('launch_' . $type . '_' . $days, 21600, static fn (): array => cat_launchIdsCompute($type, $days));
}

function cat_launchIdsCompute(string $type, int $days = 90): array
{
    // Indicador M3U: grupo marcado como lancamento. Os itens dessas secoes
    // entram sempre nas linhas "Filmes em lancamento" e "Series em lancamento",
    // sem filtro de ano ou de data de estreia. Para series o grupo fica em
    // content_sources (c.group_title e nulo), entao verificamos via EXISTS.
    // Tambem entra quem ficou na categoria "Lancamentos" (mesmo que a fonte
    // ativa atual seja de outro grupo da lista).
    // Categorias e fontes de lancamento sao resolvidas uma unica vez em
    // subconsultas; antes um EXISTS correlacionado deixava isso muito lento.
    $launchCatSql = "SELECT ct.id FROM categories ct
                    WHERE LOWER(ct.name) LIKE '%lancamento%'
                       OR LOWER(ct.name) LIKE '%lançamento%'
                       OR LOWER(ct.name) LIKE '%launch%'";
    $launchSrcSql = "SELECT cs.content_id FROM content_sources cs
                    WHERE cs.is_active = 1
                      AND (LOWER(COALESCE(cs.group_title,'')) LIKE '%lancamento%'
                        OR LOWER(COALESCE(cs.group_title,'')) LIKE '%lançamento%'
                        OR LOWER(COALESCE(cs.group_title,'')) LIKE '%launch%')";
    if ($type === 'series') {
        $m3uIndicator = "(c.category_id IN ($launchCatSql) OR c.id IN ($launchSrcSql))";
    } else {
        $m3uIndicator = "(c.category_id IN ($launchCatSql)
                  OR LOWER(COALESCE(c.group_title,'')) LIKE '%lancamento%'
                  OR LOWER(COALESCE(c.group_title,'')) LIKE '%lançamento%'
                  OR LOWER(COALESCE(c.group_title,'')) LIKE '%launch%')";
    }

    // Somente itens das secoes de lancamento das listas entram nestas linhas.
    // Data de estreia (TMDB ou manual) nao coloca titulo antigo aqui: ele fica
    // apenas na categoria de origem.
    $sql = "SELECT c.id
         FROM contents c
         LEFT JOIN tmdb_meta m ON m.content_id = c.id
         WHERE c.type = ? AND c.status = 'active' AND c.is_adult = 0 AND LOWER(c.name) NOT LIKE '%[xxx]%' AND LOWER(c.name) NOT LIKE '%[adulto]%' 
           AND $m3uIndicator
         ORDER BY COALESCE(NULLIF(m.release_date,''), c.release_date, '0000-01-01') DESC, c.id DESC";
    $rows = Db::all($sql, [$type]);
    return array_map('intval', array_column($rows, 'id'));
}


/**
 * Series que NAO estrearam nos ultimos 90 dias, mas receberam nova temporada
 * ou novos episodios nesse periodo (com base nas datas de temporada do TMDB).
 * Retorna ids ordenados da atualizacao mais recente para a mais antiga.
 */
function cat_newSeasonSeriesIds(): array
{
    // Le o JSON de todas as series: guardado por 6 horas (importacao invalida o cache).
    return cat_memo('new_seasons', 21600, static fn (): array => cat_newSeasonSeriesIdsCompute());
}

function cat_newSeasonSeriesIdsCompute(): array
{
    $launch = array_flip(cat_launchIds('series'));
    $rows = Db::all(
        "SELECT c.id, m.payload, m.release_date, c.release_date AS manual_date
         FROM contents c JOIN tmdb_meta m ON m.content_id = c.id
         WHERE c.type = 'series' AND c.status = 'active' AND c.is_adult = 0 AND LOWER(c.name) NOT LIKE '%[xxx]%' AND LOWER(c.name) NOT LIKE '%[adulto]%'  AND m.media_type = 'tv'"
    );
    $cutoff = date('Y-m-d', strtotime('-90 days'));
    $today = date('Y-m-d');
    $items = [];
    foreach ($rows as $r) {
        $id = (int) $r['id'];
        if (isset($launch[$id])) {
            continue;
        }
        $payload = json_decode((string) ($r['payload'] ?? ''), true);
        if (!is_array($payload)) {
            continue;
        }
        $premiere = (string) ($r['release_date'] ?? '');
        if ($premiere === '') {
            $premiere = (string) ($r['manual_date'] ?? '');
        }
        $premiereRecent = false;
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $premiere)) {
            if ($premiere >= $cutoff && $premiere <= $today) {
                $premiereRecent = true;
            }
        }
        if ($premiereRecent) {
            continue;
        }
        $latest = null;
        $seasons = $payload['seasons'] ?? [];
        if (is_array($seasons)) {
            foreach ($seasons as $season) {
                $air = (string) ($season['air_date'] ?? '');
                if (preg_match('/^\d{4}-\d{2}-\d{2}/', $air) && $air >= $cutoff && $air <= $today) {
                    if ($latest === null || $air > $latest) {
                        $latest = $air;
                    }
                }
                foreach (($season['episodes'] ?? []) as $ep) {
                    $eair = (string) ($ep['air_date'] ?? '');
                    if (preg_match('/^\d{4}-\d{2}-\d{2}/', $eair) && $eair >= $cutoff && $eair <= $today) {
                        if ($latest === null || $eair > $latest) {
                            $latest = $eair;
                        }
                    }
                }
            }
        }
        if ($latest !== null) {
            $items[] = ['id' => $id, 'date' => $latest];
        }
    }
    usort($items, static function ($a, $b) {
        return strcmp($b['date'], $a['date']);
    });
    return array_map(static fn ($x) => (int) $x['id'], $items);
}

/**
 * Banner Hero com os titulos em alta na Trakt, na ordem em alta.
 * Devolve no maximo 10 linhas de contents. Vazio quando a Trakt nao estiver pronta.
 */
function cat_traktHero(?array $profile): array
{
    if (!Trakt::enabled()) {
        return [];
    }
    try {
        $trending = Trakt::trending();
    } catch (Throwable $e) {
        return [];
    }
    if (!$trending) {
        return [];
    }
    $byTmdb = [];
    $byName = [];
    foreach ($trending as $pos => $item) {
        $tmdbId = (int) ($item['tmdb_id'] ?? 0);
        if ($tmdbId > 0) {
            $key = $item['type'] . ':' . $tmdbId;
            if (!isset($byTmdb[$key])) {
                $byTmdb[$key] = ['pos' => $pos, 'item' => $item];
            }
        }
        $norm = M3U::normalize((string) ($item['title'] ?? ''));
        if ($norm !== '') {
            $key = $item['type'] . ':' . $norm;
            if (!isset($byName[$key])) {
                $byName[$key] = ['pos' => $pos, 'item' => $item];
            }
        }
    }
    if (!$byTmdb && !$byName) {
        return [];
    }

    [$kidsSql, $kidsParams] = cat_kidsFilter($profile);
    $base = "SELECT c.* FROM contents c WHERE c.status = 'active' AND c.is_adult = 0 AND c.type IN ('movie','series')
           AND LOWER(c.name) NOT LIKE '%[xxx]%' AND LOWER(c.name) NOT LIKE '%[adulto]%'";
    $picked = [];
    $seen = [];

    // 1) Vinculo pelo ID do TMDB (mais confiavel).
    $ids = [];
    foreach ($byTmdb as $key => $_) {
        $parts = explode(':', (string) $key);
        $ids[] = (int) end($parts);
    }
    $ids = array_values(array_unique(array_filter($ids)));
    if ($ids) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        foreach (Db::all("$base AND c.tmdb_id IN ($ph) $kidsSql", array_merge($ids, $kidsParams)) as $row) {
            $key = $row['type'] . ':' . (int) $row['tmdb_id'];
            if (!isset($byTmdb[$key]) || isset($seen[(int) $row['id']])) {
                continue;
            }
            $seen[(int) $row['id']] = true;
            $row['_pos'] = $byTmdb[$key]['pos'];
            $row['_trakt'] = $byTmdb[$key]['item'];
            $picked[] = $row;
        }
    }

    // 2) Vinculo pelo nome normalizado, quando o catalogo nao tem o ID do TMDB.
    if (count($picked) < 10 && $byName) {
        $names = [];
        foreach ($byName as $key => $_) {
            $parts = explode(':', (string) $key, 2);
            if (isset($parts[1]) && $parts[1] !== '') {
                $names[] = $parts[1];
            }
        }
        $names = array_values(array_unique($names));
        if ($names) {
            $ph = implode(',', array_fill(0, count($names), '?'));
            foreach (Db::all("$base AND c.normalized IN ($ph) $kidsSql", array_merge($names, $kidsParams)) as $row) {
                $id = (int) $row['id'];
                if (isset($seen[$id])) {
                    continue;
                }
                $key = $row['type'] . ':' . (string) $row['normalized'];
                if (!isset($byName[$key])) {
                    continue;
                }
                $item = $byName[$key]['item'];
                // Ano muito diferente indica outro titulo.
                $year = $row['year'] !== null ? (int) $row['year'] : 0;
                $traktYear = (int) ($item['year'] ?? 0);
                if ($year > 0 && $traktYear > 0 && abs($year - $traktYear) > 1) {
                    continue;
                }
                $seen[$id] = true;
                $row['_pos'] = $byName[$key]['pos'];
                $row['_trakt'] = $item;
                $picked[] = $row;
            }
        }
    }
    if (!$picked) {
        return [];
    }
    usort($picked, static fn ($a, $b) => $a['_pos'] <=> $b['_pos']);
    $picked = array_slice($picked, 0, 10);

    // Sinopse: quando o catalogo nao tem, a Trakt completa (texto em portugues).
    foreach ($picked as $i => $row) {
        $description = trim((string) ($row['description'] ?? ''));
        if ($description === '') {
            $text = '';
            try {
                $text = Trakt::overview((int) ($row['_trakt']['trakt_id'] ?? 0), $row['type'] === 'series' ? 'show' : 'movie');
            } catch (Throwable $e) {
                $text = '';
            }
            if ($text === '') {
                $text = trim((string) ($row['_trakt']['overview'] ?? ''));
            }
            if ($text !== '') {
                $picked[$i]['description'] = $text;
                if ((int) ($row['manual_locked'] ?? 0) === 0) {
                    Db::update('contents', ['description' => mb_substr($text, 0, 4000)], 'id = ?', [(int) $row['id']]);
                }
            }
        }
        unset($picked[$i]['_pos'], $picked[$i]['_trakt']);
    }
    return $picked;
}

function handle_catalog(string $action, string $method): void
{
    $body = $method === 'POST' ? Http::body() : [];

    // Configuracao publica de anuncios do site (banner do player e banner do rodape).
    if ($action === 'ads/config') {
        $on = cat_setting('ads_enabled', '1') === '1';
        Http::ok([
            'enabled' => $on,
            'adsterra_banner_code' => $on ? cat_setting('adsterra_banner_code') : '',
            'adsterra_footer_code' => $on ? cat_setting('adsterra_footer_code') : '',
            'adsense_banner_code' => $on ? cat_setting('adsense_banner_code') : '',
            'adsense_footer_code' => $on ? cat_setting('adsense_footer_code') : '',
            'hilltopads_banner_code' => $on ? cat_setting('hilltopads_banner_code') : '',
            'hilltopads_footer_code' => $on ? cat_setting('hilltopads_footer_code') : '',
            'hilltopads_mobile_banner_code' => $on ? cat_setting('hilltopads_mobile_banner_code') : '',
            'provider' => $on ? cat_setting('ads_provider', 'hilltopads') : 'hilltopads',
        ]);
        return;
    }

    // Registro de token FCM (app Android).
    if ($action === 'push/register' && $method === 'POST') {
        $token = trim((string) ($body['token'] ?? ''));
        $platform = trim((string) ($body['platform'] ?? 'android'));
        $version = trim((string) ($body['app_version'] ?? ''));
        if ($token === '' || strlen($token) > 512) {
            Http::fail('Token invalido.', 422, 'invalid_token');
            return;
        }
        $profile = Auth::profile();
        $user = Auth::user();
        $userId = $user ? (int) $user['id'] : null;
        $profileId = $profile ? (int) $profile['id'] : null;
        $pdo = Db::pdo();
        $existing = Db::one('SELECT id FROM push_tokens WHERE token = ?', [$token]);
        if ($existing) {
            Db::q('UPDATE push_tokens SET user_id=?, profile_id=?, platform=?, app_version=?, last_seen_at=NOW(), updated_at=NOW() WHERE token=?',
                [$userId, $profileId, $platform, $version ?: null, $token]);
        } else {
            Db::q('INSERT INTO push_tokens (user_id, profile_id, token, platform, app_version, last_seen_at) VALUES (?,?,?,?,?,NOW())',
                [$userId, $profileId, $token, $platform, $version ?: null]);
        }
        Http::ok(['registered' => true]);
        return;
    }

    if ($action === 'home') {
        $profile = Auth::profile();
        $pid = $profile ? (int) $profile['id'] : 0;
        $cards = static fn (array $rows) => array_map('cat_row', $rows);
        [$kidsSql, $kidsParams] = cat_kidsFilter($profile);
        $kidsWhere = $kidsSql ? ' AND ' . ltrim($kidsSql, ' AND') : '';

        // Banner Hero: so os titulos em alta na Trakt, na ordem em alta (maximo 10).
        $heroTrending = true;
        $hero = cat_traktHero($profile);
        if (!$hero) {
            // Trakt desligada, sem chave ou sem titulos do catalogo na lista em alta.
            $heroTrending = false;
            $hero = Db::all(
                "SELECT c.* FROM contents c WHERE c.status='active' AND c.is_adult = 0 AND LOWER(c.name) NOT LIKE '%[xxx]%' AND LOWER(c.name) NOT LIKE '%[adulto]%'  AND c.type IN ('movie','series') AND (c.poster IS NOT NULL AND c.poster <> '') $kidsWhere
                 ORDER BY c.release_date IS NULL, c.release_date DESC, c.created_at DESC LIMIT 10",
                $kidsParams
            );
        }
        // Contagens de likes/deslikes tambem valem para o banner Hero.
        $hero = cat_attachRatings($hero, $pid);

        $continue = Db::all(
            "SELECT c.id, c.type, c.name, c.poster, c.year, c.genre, c.age_rating, c.episode_count, c.season_count,
                    h.position, h.duration, h.episode_id, h.updated_at AS watched_at,
                    (SELECT COUNT(*) FROM favorites f WHERE f.content_id=c.id AND f.profile_id=?) AS in_list
             FROM history h JOIN contents c ON c.id = h.content_id
             WHERE h.profile_id = ? AND c.status='active' AND c.is_adult = 0 AND LOWER(c.name) NOT LIKE '%[xxx]%' AND LOWER(c.name) NOT LIKE '%[adulto]%'  AND h.position > 10 AND h.completed = 0 $kidsWhere
             ORDER BY h.updated_at DESC LIMIT 20",
            array_merge([$pid, $pid], $kidsParams)
        );
        $continue = cat_attachRatings($continue, $pid);

        $favIds = array_column(Db::all('SELECT content_id FROM favorites WHERE profile_id = ? ORDER BY created_at DESC LIMIT 20', [$pid]), 'content_id');
        $mylist = $favIds ? cat_query(['limit' => 20, 'ids' => $favIds], $profile) : [];

        // Busca mais itens do que o necessario: a remocao de repetidos na home
        // pode esvaziar a linha, e o excesso serve de reserva.
        $recentMovies = $cards(cat_query(['type' => 'movie', 'limit' => 80, 'sort' => 'recent'], $profile));
        $recentSeries = $cards(cat_query(['type' => 'series', 'limit' => 80, 'sort' => 'recent'], $profile));
        // Filmes em destaque: os filmes mais recentes de 2025 e 2026.
        $latestYears = [2025, 2026];
        $popularMovies = $cards(cat_query(['type' => 'movie', 'limit' => 80, 'sort' => 'newest', 'years' => $latestYears], $profile));
        $popularSeries = $cards(cat_query(['type' => 'series', 'limit' => 80, 'sort' => 'popular'], $profile));
        $ranked = static function (array $list): array {
            $out = [];
            $i = 0;
            foreach ($list as $r) {
                $r['rank'] = ++$i;
                $out[] = cat_row($r);
            }
            return $out;
        };
        $topMovies = $ranked(cat_query(['type' => 'movie', 'limit' => 30, 'sort' => 'top'], $profile));
        // Top 10 geral: filmes, series e animacoes juntos, por mais assistidos.
        $topAll = $ranked(cat_query(['types' => ['movie', 'series'], 'limit' => 30, 'sort' => 'top'], $profile));
        // Adicionados recentemente: filmes e series intercalados, do mais novo
        // para o mais antigo dentro de cada tipo.
        $recentAll = [];
        for ($i = 0, $n = max(count($recentMovies), count($recentSeries)); $i < $n; $i++) {
            if (isset($recentMovies[$i])) {
                $recentAll[] = $recentMovies[$i];
            }
            if (isset($recentSeries[$i])) {
                $recentAll[] = $recentSeries[$i];
            }
        }
        $recentAll = array_slice($recentAll, 0, 80);

        // Lancamentos: filmes e series lancados nos ultimos 90 dias do ano vigente.
        // Independente de TMDB/TVmaze: TMDB (confianca >= 0.72) + data manual + indicador M3U.
        $buildLaunch = static function (string $type) use ($profile): array {
            $days = $type === 'movie' ? 180 : 90;
            $ids = cat_launchIds($type, $days);
            if (!$ids) {
                return [];
            }
            // A home mostra no maximo 20 itens por linha. Busca uma reserva
            // ordenada pela data de estreia, em vez de carregar todos os IDs.
            $rows = cat_query(['limit' => 140, 'ids' => $ids, 'sort' => 'release'], $profile);
            return array_map('cat_row', $rows);
        };
        $launchMovies = $buildLaunch('movie');
        $launchSeries = $buildLaunch('series');

        // Novas temporadas e episodios (series antigas com novidade recente).
        $newSeasonIds = cat_newSeasonSeriesIds();
        $newSeasonSeries = [];
        if ($newSeasonIds) {
            // Pega apenas os primeiros IDs (ja ordenados do mais recente).
            $pick = array_slice($newSeasonIds, 0, 140);
            $byId = [];
            foreach (cat_query(['limit' => 140, 'ids' => $pick], $profile) as $row) {
                $byId[(int) $row['id']] = $row;
            }
            foreach ($pick as $id) {
                if (isset($byId[$id])) {
                    $newSeasonSeries[] = cat_row($byId[$id]);
                }
            }
        }

        $rows = [];
        $add = static function (string $id, string $title, array $items, string $kind = 'content', ?int $categoryId = null, bool $allowRepeat = false) use (&$rows) {
            if (count($items) > 0) {
                $row = ['id' => $id, 'title' => $title, 'kind' => $kind, 'category_id' => $categoryId, 'items' => $items];
                if ($allowRepeat) {
                    $row['allow_repeat'] = true;
                }
                $rows[] = $row;
            }
        };

        $add('continue', 'Continuar assistindo', $cards($continue), 'continue');
        $add('mylist', 'Minha lista', $cards($mylist), 'mylist');
        // "Chegando agora" fica acima do Top 10 e mostra filmes e series.
        $add('recent-movies', 'Chegando agora', $recentAll);

        // Top 10 geral (filmes, series e animacoes) fica acima de "Filmes em destaque".
        $topSeriesRow = null;
        if (count($topAll) > 0 && ($topAll[0]['views_count'] ?? 0) > 0) {
            $topSeriesRow = ['id' => 'top-series', 'title' => 'Top 10 mais assistidos', 'kind' => 'top10', 'category_id' => null, 'items' => $topAll];
        }
        // Top 10 filmes fica imediatamente abaixo da categoria Animacao.
        $topMoviesRow = null;
        if (count($topMovies) > 0 && ($topMovies[0]['views_count'] ?? 0) > 0) {
            $topMoviesRow = ['id' => 'top-movies', 'title' => 'Top 10 filmes mais assistidos', 'kind' => 'top10', 'category_id' => null, 'items' => $topMovies];
        }

        if ($topSeriesRow) {
            $rows[] = $topSeriesRow;
        }
        // Lancamentos ficam imediatamente abaixo do Top 10 series.
        $add('new-releases-movies', 'Filmes em lançamento', $launchMovies);
        $add('new-releases-series', 'Séries em lançamento', $launchSeries);
        $add('new-seasons-series', 'Novas temporadas e episódios', $newSeasonSeries);
        $add('popular-movies', 'Filmes em destaque', $popularMovies, 'content', null, true);
        $add('recent-series', 'Séries adicionadas recentemente', $recentSeries);
        $add('popular-series', 'Séries populares', $popularSeries);

        $categoryRows = [];
        // Secoes de genero: mais recentes de 2025 e 2026, do ano mais novo para o
        // mais antigo. Essas linhas repetem titulos de 2026 que ja aparecem em
        // outras linhas da home (allow_repeat).
        $latestMovieCats = ['acao', 'comedia', 'crime', 'aventura', 'animacao'];
        foreach (cat_categories('movie') as $i => $cat) {
            $norm = M3U::normalize($cat['name']);
            $isAnimation = (bool) preg_match('/anima/i', $norm);
            // Fora das seis primeiras, apenas a categoria de animacao entra (posicao atual preservada).
            if ($i >= 6 && !$isAnimation) {
                continue;
            }
            $isLatest = in_array($norm, $latestMovieCats, true);
            $catOpts = ['type' => 'movie', 'limit' => 80, 'category_id' => $cat['id'], 'sort' => $isLatest ? 'newest' : 'recent'];
            if ($isLatest) {
                $catOpts['years'] = $latestYears;
            }
            $items = $cards(cat_query($catOpts, $profile));
            if ($items) {
                $catOut = ['id' => 'cat-movie-' . $cat['id'], 'title' => $cat['name'], 'kind' => 'category', 'category_id' => (int) $cat['id'], 'is_animation' => $isAnimation, 'items' => $items];
                if ($isLatest) {
                    $catOut['allow_repeat'] = true;
                }
                $categoryRows[] = $catOut;
            }
        }
        foreach (cat_categories('series') as $i => $cat) {
            if ($i >= 3) {
                break;
            }
            $isLatest = (bool) preg_match('/anima/i', M3U::normalize($cat['name']));
            $catOpts = ['type' => 'series', 'limit' => 80, 'category_id' => $cat['id'], 'sort' => $isLatest ? 'newest' : 'recent'];
            if ($isLatest) {
                $catOpts['years'] = $latestYears;
            }
            $items = $cards(cat_query($catOpts, $profile));
            if ($items) {
                $catOut = ['id' => 'cat-series-' . $cat['id'], 'title' => 'Séries: ' . $cat['name'], 'kind' => 'category', 'category_id' => (int) $cat['id'], 'is_animation' => false, 'items' => $items];
                if ($isLatest) {
                    $catOut['allow_repeat'] = true;
                }
                $categoryRows[] = $catOut;
            }
        }
        $moviesPlaced = false;
        foreach ($categoryRows as $catRow) {
            $rows[] = $catRow;
            if (!$moviesPlaced && $topMoviesRow && !empty($catRow['is_animation'])) {
                $rows[] = $topMoviesRow;
                $moviesPlaced = true;
            }
        }
        if ($topMoviesRow && !$moviesPlaced) {
            $rows[] = $topMoviesRow;
        }

        $liveCats = Db::all(
            "SELECT cat.id, cat.name, COUNT(c.id) AS total FROM categories cat
             JOIN contents c ON c.category_id = cat.id AND c.type = 'live' AND c.status='active' AND c.is_adult = 0 AND LOWER(c.name) NOT LIKE '%[xxx]%' AND LOWER(c.name) NOT LIKE '%[adulto]%' 
             WHERE LOWER(cat.name) LIKE '%canais abertos%'
             GROUP BY cat.id, cat.name, cat.sort ORDER BY total DESC LIMIT 4"
        );
        foreach ($liveCats as $cat) {
            $items = $cards(cat_query(['type' => 'live', 'limit' => 20, 'category_id' => $cat['id']], $profile));
            $add('live-' . $cat['id'], 'Ao vivo: ' . $cat['name'], $items, 'live', (int) $cat['id']);
        }

        // Sem repeticao na home: cada titulo entra so na primeira linha em que
        // aparece. Linhas que ficam sem itens saem da pagina, e as demais sao
        // completadas pelos itens extras buscados acima.
        $seen = [];
        $unique = [];
        foreach ($rows as $row) {
            $allowRepeat = !empty($row['allow_repeat']);
            unset($row['allow_repeat']);
            $items = [];
            foreach ($row['items'] as $item) {
                $id = (int) ($item['id'] ?? 0);
                if ($id > 0 && isset($seen[$id]) && !$allowRepeat) {
                    continue;
                }
                if ($id > 0) {
                    $seen[$id] = true;
                }
                $items[] = $item;
            }
            // Toda linha fica com 20 itens no maximo.
            if (count($items) > 20) {
                $items = array_slice($items, 0, 20);
            }
            // Top 10 mostra no maximo 10 titulos.
            if ($row['kind'] === 'top10') {
                $items = array_slice($items, 0, 10);
                foreach ($items as $i => &$it) {
                    $it['rank'] = $i + 1;
                }
                unset($it);
            }
            // Linha vazia sai da pagina. Linha de catalogo com menos de 3 itens
            // tambem sai, para nao ficar quase vazia; minhas listas continuam.
            $personal = in_array($row['kind'], ['continue', 'mylist'], true);
            $min = $row['kind'] === 'top10' ? 5 : 3;
            if (!$personal && count($items) < $min) {
                continue;
            }
            if (count($items) > 0) {
                $row['items'] = $items;
                $unique[] = $row;
            }
        }
        $rows = $unique;

        Http::ok([
            'hero' => array_map(static fn ($c) => cat_row($c) + [
                'description' => $c['description'],
                'backdrop' => cat_img($c['backdrop'], 'w1280'),
                'featured' => (int) $c['featured'],
                'trending' => $heroTrending,
            ], $hero),
            'rows' => $rows,
            'profile' => $profile ? ['id' => $pid, 'name' => $profile['name'], 'avatar' => $profile['avatar'], 'is_kids' => (int) $profile['is_kids']] : null,
            'guest' => !Auth::user(),
            'empty' => !$recentMovies && !$recentSeries && !$liveCats,
        ]);
        return;
    }

    if ($action === 'animations') {
        $profile = Auth::profile();
        $catIds = cat_animationCategoryIds();
        if (!$catIds) {
            Http::ok(['items' => [], 'pagination' => Http::paginate(0, 1, 24), 'categories' => []]);
            return;
        }
        $res = cat_query([
            'types' => ['movie', 'series'],
            'category_ids' => $catIds,
            'q' => mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100),
            'page' => (int) ($_GET['page'] ?? 1),
            'per_page' => (int) ($_GET['per_page'] ?? 24),
            'sort' => (string) ($_GET['sort'] ?? 'recent'),
        ], $profile);
        Http::ok([
            'items' => array_map('cat_row', $res['rows']),
            'pagination' => $res['pagination'],
            'categories' => [],
        ]);
        return;
    }

    if (in_array($action, ['movies', 'series', 'live'], true)) {
        $profile = Auth::profile();
        $type = rtrim($action, 's');
        if ($action === 'series') {
            $type = 'series';
        }
        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
        $res = cat_query([
            'type' => $type,
            'q' => $q,
            'category_id' => (int) ($_GET['category'] ?? 0),
            'page' => (int) ($_GET['page'] ?? 1),
            'per_page' => (int) ($_GET['per_page'] ?? ($action === 'live' ? 60 : 24)),
            'sort' => (string) ($_GET['sort'] ?? 'recent'),
        ], $profile);
        Http::ok([
            'items' => array_map('cat_row', $res['rows']),
            'pagination' => $res['pagination'],
            'categories' => cat_categories($type),
        ]);
        return;
    }

    if ($action === 'categories') {
        $profile = Auth::profile();
        $type = (string) ($_GET['type'] ?? 'movie');
        if (!in_array($type, ['movie', 'series', 'live'], true)) {
            $type = 'movie';
        }
        Http::ok(cat_categories($type));
        return;
    }

    if ($action === 'search') {
        $profile = Auth::profile();
        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
        if (mb_strlen($q) < 2) {
            Http::ok(['movies' => [], 'series' => [], 'live' => [], 'total' => 0]);
            return;
        }
        $out = ['movies' => [], 'series' => [], 'live' => [], 'total' => 0];
        foreach (['movie' => 'movies', 'series' => 'series', 'live' => 'live'] as $type => $key) {
            $res = cat_query(['type' => $type, 'q' => $q, 'limit' => 40], $profile);
            $out[$key] = array_map('cat_row', $res);
            $out['total'] += count($out[$key]);
        }
        Http::ok($out);
        return;
    }

    if ($action === 'item') {
        $profile = Auth::profile();
        $id = (int) ($_GET['id'] ?? 0);
        $content = Db::one("SELECT * FROM contents WHERE id = ? AND status='active' AND is_adult = 0", [$id]);
        if (!$content) {
            Http::fail('Conteudo nao encontrado.', 404, 'not_found');
        }
        $content = array_merge($content, cat_ratingSummary($id, $profile ? (int) $profile['id'] : 0));
        $item = cat_row($content) + [
            'description' => $content['description'],
            'stream_url' => null,
            'group_title' => $content['group_title'],
            'seasons' => [],
            'episode_count' => (int) $content['episode_count'],
            'views_count' => (int) $content['views_count'],
        ];
        $history = $profile ? Db::one('SELECT * FROM history WHERE profile_id = ? AND content_id = ?', [$profile['id'], $id]) : null;
        if ($content['type'] === 'series') {
            $eps = Db::all("SELECT id, season, episode, name, description, still, duration FROM episodes WHERE series_id = ? AND status='active' ORDER BY season ASC, episode ASC", [$id]);
            $seasons = [];
            foreach ($eps as $ep) {
                $seasons[(int) $ep['season']][] = [
                    'id' => (int) $ep['id'],
                    'season' => (int) $ep['season'],
                    'episode' => (int) $ep['episode'],
                    'name' => $ep['name'],
                    'description' => $ep['description'],
                    'still' => $ep['still'],
                    'duration' => $ep['duration'] !== null ? (int) $ep['duration'] : null,
                ];
            }
            ksort($seasons);
            $item['seasons'] = array_values(array_map(static fn ($s, $n) => ['season' => (int) $n, 'episodes' => $s], $seasons, array_keys($seasons)));
            $item['season_count'] = count($seasons);
            $item['episode_count'] = count($eps);
        }
        $tmdbRow = Db::one('SELECT * FROM tmdb_meta WHERE content_id = ?', [$id]);
        $item['tmdb'] = Tmdb::publicMeta($tmdbRow);
        $item['history'] = $history ? [
            'position' => (int) $history['position'],
            'duration' => (int) $history['duration'],
            'episode_id' => $history['episode_id'] ? (int) $history['episode_id'] : null,
            'completed' => (int) $history['completed'],
        ] : null;
        Http::ok($item);
        return;
    }

    if ($action === 'play') {
        $user = Auth::requireUser();
        $profile = Auth::requireProfile();
        $contentId = (int) ($_GET['content_id'] ?? 0);
        $episodeId = (int) ($_GET['episode_id'] ?? 0);
        $content = Db::one("SELECT * FROM contents WHERE id = ? AND status='active' AND is_adult = 0", [$contentId]);
        if (!$content) {
            Http::fail('Conteudo indisponivel.', 404, 'not_found');
        }
        $url = $content['stream_url'];
        $subtitle = null;
        $sourceUrls = [];
        $nextEpisodeId = null;
        $episode = null;
        if ($episodeId) {
            $episode = Db::one("SELECT * FROM episodes WHERE id = ? AND series_id = ? AND status='active'", [$episodeId, $contentId]);
            if (!$episode) {
                Http::fail('Episodio indisponivel.', 404, 'not_found');
            }
            $url = $episode['stream_url'];
            $subtitle = 'T' . (int) $episode['season'] . ' E' . (int) $episode['episode'] . ' · ' . $episode['name'];
            $next = Db::one(
                "SELECT id FROM episodes WHERE series_id = ? AND status='active'
                 AND (season > ? OR (season = ? AND episode > ?))
                 ORDER BY season ASC, episode ASC LIMIT 1",
                [$contentId, $episode['season'], $episode['season'], $episode['episode']]
            );
            $nextEpisodeId = $next ? (int) $next['id'] : null;
        }
        // Fontes alternativas para failover no player.
        $srcRows = Db::all(
            "SELECT s.stream_url, s.is_active, l.priority FROM content_sources s JOIN m3u_lists l ON l.id = s.list_id
             WHERE s.content_id = ? AND " . ($episodeId ? "s.episode_id = ?" : "s.episode_id IS NULL") . "
             ORDER BY s.is_active DESC, l.priority ASC, s.id ASC",
            $episodeId ? [$contentId, $episodeId] : [$contentId]
        );
        foreach ($srcRows as $sr) {
            if (!empty($sr['stream_url']) && !in_array($sr['stream_url'], $sourceUrls, true)) {
                $sourceUrls[] = $sr['stream_url'];
            }
        }
        if (!$sourceUrls && $url) {
            $sourceUrls[] = $url;
        }

        if (!$url) {
            Http::fail('Este conteudo nao possui URL de reproducao.', 409, 'no_stream');
        }

        // Acesso conforme o plano de assinatura do usuario.
        $access = Plans::current((int) $user['id']);
        if (!$access['active']) {
            Http::fail('Seu plano nao permite reproducao. Escolha um plano para continuar.', 402, 'subscription_required');
        }

        // Anuncio apenas para planos com anuncios (plano gratuito), dentro do player.
        $ads = null;
        if ($access['show_ads'] && cat_setting('ads_enabled', '1') === '1') {
            $video = cat_setting('ad_video_url');
            $image = cat_setting('ad_image_url');
            $banner = cat_setting('adsterra_banner_code');
            $adsenseBanner = cat_setting('adsense_banner_code');
            $hilltopadsBanner = cat_setting('hilltopads_banner_code');
            if ($video !== '' || $image !== '' || $banner !== '' || $adsenseBanner !== '') {
                $ads = [
                    'enabled' => true,
                    'video_url' => $video,
                    'image_url' => $image,
                    'click_url' => cat_setting('ad_click_url'),
                    'skip_after' => max(0, (int) cat_setting('ad_skip_seconds', '5')),
                    'provider' => cat_setting('ads_provider', 'hilltopads'),
                    'adsterra_banner_code' => $banner,
                    'adsense_banner_code' => $adsenseBanner,
                    'hilltopads_banner_code' => $hilltopadsBanner,
                ];
            }
        }

        // Contagem de visualizacao valida (uma por perfil/titulo/dia).
        cat_registerView((int) $content['id'], (int) $profile['id']);

        $history = Db::one('SELECT * FROM history WHERE profile_id = ? AND content_id = ?', [$profile['id'], $contentId]);
        $rating = cat_ratingSummary($contentId, (int) $profile['id']);
        Http::ok([
            'content_id' => (int) $content['id'],
            'type' => $content['type'],
            'name' => $content['name'],
            'subtitle' => $subtitle,
            'poster' => $content['poster'],
            'url' => $url,
            'sources' => $sourceUrls,
            'is_live' => $content['type'] === 'live',
            'episode_id' => $episodeId ? (int) $episodeId : null,
            'next_episode_id' => $nextEpisodeId,
            'autoplay' => (int) $profile['autoplay'],
            'preferred_quality' => $profile['preferred_quality'],
            'likes_count' => $rating['likes_count'],
            'dislikes_count' => $rating['dislikes_count'],
            'my_vote' => $rating['my_vote'],
            'resume' => ($history && $history['episode_id'] == ($episodeId ?: null) && !(int) $history['completed'] && (int) $history['position'] > 10)
                ? (int) $history['position'] : 0,
            'ads' => $ads,
            'plan' => $access['plan'] ? [
                'name' => $access['plan']['name'],
                'show_ads' => $access['show_ads'],
                'is_paid' => $access['is_paid'],
            ] : null,
        ]);
        return;
    }

    if ($action === 'plans/list') {
        $rows = Db::all('SELECT * FROM plans WHERE is_active = 1 ORDER BY sort ASC, price ASC, id ASC');
        Http::ok(array_map('Plans::publicRow', $rows));
        return;
    }

    if ($action === 'subscription/status') {
        $user = Auth::user();
        $access = Plans::current($user ? (int) $user['id'] : 0);
        Http::ok([
            'plan' => $access['plan'] ? Plans::publicRow($access['plan']) : null,
            'is_paid' => $access['is_paid'],
            'active' => $access['active'],
            'show_ads' => $access['show_ads'],
            'expires_at' => $access['subscription']['expires_at'] ?? null,
            'pending' => $access['pending'] ? [
                'id' => (int) $access['pending']['id'],
                'plan_name' => $access['pending']['plan_name'],
                'created_at' => $access['pending']['created_at'],
            ] : null,
        ]);
        return;
    }

    if ($action === 'subscription/request') {
        $user = Auth::requireUser();
        $planId = (int) Http::input($body, 'plan_id', 0);
        $plan = Db::one('SELECT * FROM plans WHERE id = ? AND is_active = 1', [$planId]);
        if (!$plan) {
            Http::fail('Plano indisponivel.', 404, 'not_found');
        }
        if ((float) $plan['price'] <= 0) {
            Db::q("UPDATE subscriptions SET status = 'canceled' WHERE user_id = ? AND status IN ('pending','active')", [$user['id']]);
            Http::ok(['message' => 'Voce esta no plano gratuito.', 'plan' => Plans::publicRow($plan)]);
            return;
        }
        Db::q("UPDATE subscriptions SET status = 'canceled' WHERE user_id = ? AND status = 'pending'", [$user['id']]);
        Db::insert('subscriptions', [
            'user_id' => (int) $user['id'],
            'plan_id' => (int) $plan['id'],
            'status' => 'pending',
        ]);
        Auth::log(null, 'info', "Solicitacao de assinatura: usuario {$user['id']} / plano {$plan['name']}");
        Http::ok([
            'message' => 'Solicitacao registrada. A assinatura sera liberada apos a confirmacao do pagamento pelo administrador.',
            'pending' => ['plan_name' => $plan['name'], 'price' => (float) $plan['price']],
        ]);
        return;
    }

    if ($action === 'list' || $action === 'favorites') {
        $profile = Auth::requireProfile();
        $rows = Db::all(
            "SELECT c.id, c.type, c.name, c.poster, c.year, c.genre, c.age_rating, c.episode_count, c.season_count, f.created_at AS watched_at
             FROM favorites f JOIN contents c ON c.id = f.content_id
             WHERE f.profile_id = ? AND c.status = 'active' AND c.is_adult = 0 AND LOWER(c.name) NOT LIKE '%[xxx]%' AND LOWER(c.name) NOT LIKE '%[adulto]%' 
             ORDER BY f.created_at DESC LIMIT 200",
            [$profile['id']]
        );
        $rows = cat_attachRatings($rows, (int) $profile['id']);
        Http::ok(array_map(static fn ($r) => cat_row($r) + ['in_list' => true], $rows));
        return;
    }

    if ($action === 'rate') {
        if ($method !== 'POST') {
            Http::fail('Metodo invalido.', 405, 'method');
        }
        $profile = Auth::requireProfile();
        $contentId = (int) Http::input($body, 'content_id', 0);
        $vote = (int) Http::input($body, 'vote', 0);
        if (!in_array($vote, [-1, 1], true)) {
            throw new InvalidArgumentException('Avaliacao invalida.');
        }
        if (!Db::val("SELECT id FROM contents WHERE id = ? AND status='active' AND is_adult = 0", [$contentId])) {
            Http::fail('Conteudo nao encontrado.', 404, 'not_found');
        }
        $existing = Db::one('SELECT vote FROM content_ratings WHERE content_id = ? AND profile_id = ?', [$contentId, $profile['id']]);
        if ($existing && (int) $existing['vote'] === $vote) {
            Db::q('DELETE FROM content_ratings WHERE content_id = ? AND profile_id = ?', [$contentId, $profile['id']]);
        } else {
            Db::q(
                'INSERT INTO content_ratings (content_id, profile_id, vote) VALUES (?,?,?)
                 ON DUPLICATE KEY UPDATE vote = VALUES(vote), updated_at = NOW()',
                [$contentId, $profile['id'], $vote]
            );
        }
        $rating = cat_ratingSummary($contentId, (int) $profile['id']);
        Cache::flush();
        Http::ok($rating + ['content_id' => $contentId]);
        return;
    }

    if ($action === 'list/toggle') {
        $profile = Auth::requireProfile();
        $contentId = (int) Http::input($body, 'content_id', 0);
        if (!Db::val("SELECT id FROM contents WHERE id = ? AND status='active'", [$contentId])) {
            Http::fail('Conteudo nao encontrado.', 404, 'not_found');
        }
        $exists = Db::val('SELECT content_id FROM favorites WHERE profile_id = ? AND content_id = ?', [$profile['id'], $contentId]);
        if ($exists) {
            Db::q('DELETE FROM favorites WHERE profile_id = ? AND content_id = ?', [$profile['id'], $contentId]);
            Cache::flush();
            Http::ok(['in_list' => false]);
        } else {
            Db::insert('favorites', ['profile_id' => $profile['id'], 'content_id' => $contentId]);
            Cache::flush();
            Http::ok(['in_list' => true]);
        }
        return;
    }

    if ($action === 'history') {
        $profile = Auth::requireProfile();
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $per = 30;
        $rows = Db::all(
            "SELECT c.id, c.type, c.name, c.poster, c.year, c.genre, c.age_rating, c.episode_count, c.season_count,
                    h.position, h.duration, h.episode_id, h.updated_at AS watched_at, h.completed,
                    (SELECT COUNT(*) FROM favorites f WHERE f.content_id=c.id AND f.profile_id=?) AS in_list
             FROM history h JOIN contents c ON c.id = h.content_id
             WHERE h.profile_id = ? AND c.status = 'active' AND c.is_adult = 0 AND LOWER(c.name) NOT LIKE '%[xxx]%' AND LOWER(c.name) NOT LIKE '%[adulto]%' 
             ORDER BY h.updated_at DESC LIMIT $per OFFSET " . (($page - 1) * $per),
            [$profile['id'], $profile['id']]
        );
        $total = (int) Db::val('SELECT COUNT(*) FROM history h JOIN contents c ON c.id = h.content_id WHERE h.profile_id = ? AND c.status="active" AND c.is_adult = 0', [$profile['id']]);
        $rows = cat_attachRatings($rows, (int) $profile['id']);
        Http::ok(['items' => array_map('cat_row', $rows), 'pagination' => Http::paginate($total, $page, $per)]);
        return;
    }

    if ($action === 'history/remove') {
        $profile = Auth::requireProfile();
        $contentId = (int) Http::input($body, 'content_id', 0);
        Db::q('DELETE FROM history WHERE profile_id = ? AND content_id = ?', [$profile['id'], $contentId]);
        Cache::flush();
        Http::ok();
        return;
    }

    if ($action === 'progress') {
        $profile = Auth::requireProfile();
        $contentId = (int) Http::input($body, 'content_id', 0);
        $episodeId = (int) Http::input($body, 'episode_id', 0) ?: null;
        $position = max(0, (int) Http::input($body, 'position', 0));
        $duration = max(0, (int) Http::input($body, 'duration', 0));
        if ($contentId <= 0) {
            Http::fail('Conteudo invalido.', 422, 'validation');
        }
        $completed = ($duration > 0 && $position / max(1, $duration) > 0.92) ? 1 : 0;
        Db::q(
            'INSERT INTO history (profile_id, content_id, episode_id, position, duration, completed, updated_at)
             VALUES (?,?,?,?,?,?,NOW())
             ON DUPLICATE KEY UPDATE episode_id = VALUES(episode_id), position = VALUES(position),
               duration = VALUES(duration), completed = VALUES(completed), updated_at = NOW()',
            [$profile['id'], $contentId, $episodeId, $position, $duration, $completed]
        );
        // Progresso muda apenas "continuar assistindo" e o card do item aberto.
        Cache::flushFor(['home', 'item']);
        Http::ok();
        return;
    }

    // ---------------- Relatos de erro enviados pelos usuarios ----------------
    if ($action === 'reports/create') {
        $user = Auth::requireUser();
        $title = trim((string) Http::input($body, 'title', ''));
        $description = trim((string) Http::input($body, 'description', ''));
        if ($title === '' || $description === '') {
            Http::fail('Preencha o titulo e a descricao do erro.', 422, 'validation');
        }
        if (mb_strlen($title) > 200) {
            throw new InvalidArgumentException('O titulo do erro deve ter no maximo 200 caracteres.');
        }
        if (mb_strlen($description) > 5000) {
            throw new InvalidArgumentException('A descricao deve ter no maximo 5000 caracteres.');
        }
        Db::insert('error_reports', [
            'user_id' => (int) $user['id'],
            'user_name' => mb_substr((string) $user['name'], 0, 120),
            'user_email' => mb_substr((string) $user['email'], 0, 190),
            'title' => $title,
            'description' => $description,
        ]);
        Http::ok(['message' => 'Seu erro foi reportado com sucesso. Nossa equipe irá analisar o ocorrido.']);
        return;
    }

    // ---------------- Checkout Mercado Pago ----------------
    if ($action === 'subscription/checkout') {
        $user = Auth::requireUser();
        $planId = (int) Http::input($body, 'plan_id', 0);
        $plan = Db::one('SELECT * FROM plans WHERE id = ? AND is_active = 1', [$planId]);
        if (!$plan || (float) $plan['price'] <= 0) {
            Http::fail('Plano pago indisponivel.', 404, 'not_found');
        }
        if (!MercadoPago::configured()) {
            Http::fail('Pagamento nao configurado pelo administrador.', 409, 'payment_not_configured');
        }
        // Cancela pendencias anteriores.
        Db::q("UPDATE subscriptions SET status = 'canceled' WHERE user_id = ? AND status = 'pending'", [$user['id']]);
        $subId = Db::insert('subscriptions', [
            'user_id' => (int) $user['id'],
            'plan_id' => (int) $plan['id'],
            'status' => 'pending',
        ]);
        $paymentId = Db::insert('payments', [
            'user_id' => (int) $user['id'],
            'plan_id' => (int) $plan['id'],
            'subscription_id' => $subId,
            'status' => 'pending',
            'amount' => number_format((float) $plan['price'], 2, '.', ''),
            'currency' => 'BRL',
            'environment' => MercadoPago::environment(),
            'external_reference' => (string) $subId,
        ]);
        Db::update('payments', ['external_reference' => (string) $paymentId], 'id = ?', [$paymentId]);

        $webhookUrl = MercadoPago::webhookUrl();
        try {
            $pref = MercadoPago::createPreference($plan, $user, $paymentId, $webhookUrl);
        } catch (Throwable $e) {
            Db::update('payments', ['status' => 'error'], 'id = ?', [$paymentId]);
            Http::fail('Falha ao criar checkout: ' . $e->getMessage(), 502, 'upstream');
        }
        Db::update('payments', ['mp_payment_id' => $pref['preference_id']], 'id = ?', [$paymentId]);

        Http::ok([
            'payment_id' => $paymentId,
            'subscription_id' => $subId,
            'init_point' => $pref['init_point'],
            'preference_id' => $pref['preference_id'],
        ]);
        return;
    }

        // ---------------- Checkout Pix Mercado Pago ----------------
    if ($action === 'subscription/pix') {
        $user = Auth::requireUser();
        $planId = (int) Http::input($body, 'plan_id', 0);
        $cpf = (string) Http::input($body, 'cpf', '');
        $plan = Db::one('SELECT * FROM plans WHERE id = ? AND is_active = 1', [$planId]);
        if (!$plan || (float) $plan['price'] <= 0) {
            Http::fail('Plano pago indisponivel.', 404, 'not_found');
        }
        if (!MercadoPago::configured()) {
            Http::fail('Pagamento nao configurado pelo administrador.', 409, 'payment_not_configured');
        }
        Db::q("UPDATE subscriptions SET status = 'canceled' WHERE user_id = ? AND status = 'pending'", [$user['id']]);
        $subId = Db::insert('subscriptions', [
            'user_id' => (int) $user['id'],
            'plan_id' => (int) $plan['id'],
            'status' => 'pending',
        ]);
        $paymentId = Db::insert('payments', [
            'user_id' => (int) $user['id'],
            'plan_id' => (int) $plan['id'],
            'subscription_id' => $subId,
            'status' => 'pending',
            'amount' => number_format((float) $plan['price'], 2, '.', ''),
            'currency' => 'BRL',
            'environment' => MercadoPago::environment(),
            'external_reference' => (string) $subId,
        ]);
        Db::update('payments', ['external_reference' => (string) $paymentId], 'id = ?', [$paymentId]);

        $webhookUrl = MercadoPago::webhookUrl();
        try {
            $pix = MercadoPago::createPixPayment($plan, $user, $paymentId, $webhookUrl, $cpf);
        } catch (Throwable $e) {
            Db::update('payments', ['status' => 'error'], 'id = ?', [$paymentId]);
            Http::fail('Falha ao gerar Pix: ' . $e->getMessage(), 502, 'upstream');
        }
        Db::update('payments', [
            'mp_payment_id' => $pix['mp_payment_id'],
            'payment_method' => 'pix',
            'status' => $pix['status'] !== '' ? $pix['status'] : 'pending',
        ], 'id = ?', [$paymentId]);

        Http::ok([
            'payment_id' => $paymentId,
            'subscription_id' => $subId,
            'amount' => (float) $plan['price'],
            'plan_name' => $plan['name'],
            'qr_code' => $pix['qr_code'],
            'qr_code_base64' => $pix['qr_code_base64'],
            'ticket_url' => $pix['ticket_url'],
            'mp_payment_id' => $pix['mp_payment_id'],
        ]);
        return;
    }

        // ---------------- Consulta status Pix (frontend) ----------------
    if ($action === 'subscription/pix/status') {
        $user = Auth::requireUser();
        $paymentId = (int) Http::input($body, 'payment_id', 0);
        if ($paymentId <= 0) {
            $paymentId = (int) ($_GET['payment_id'] ?? 0);
        }
        $payment = Db::one('SELECT * FROM payments WHERE id = ? AND user_id = ?', [$paymentId, (int) $user['id']]);
        if (!$payment) {
            Http::fail('Pagamento nao encontrado.', 404, 'not_found');
        }
        if ((string) $payment['status'] !== 'approved') {
            $mpId = (string) ($payment['mp_payment_id'] ?? '');
            if ($mpId !== '') {
                try {
                    $mpPayment = MercadoPago::getPayment($mpId);
                    $status = (string) ($mpPayment['status'] ?? '');
                    if ($status !== '') {
                        Db::update('payments', [
                            'mp_payment_id' => (string) ($mpPayment['id'] ?? $mpId),
                            'status' => $status,
                        ], 'id = ?', [$paymentId]);
                        if ($status === 'approved' && empty($payment['processed_at'])) {
                            $amount = (float) ($mpPayment['transaction_amount'] ?? $payment['amount']);
                            Plans::activatePaid((int) $payment['user_id'], (int) $payment['plan_id'], $paymentId, $amount > 0 ? $amount : (float) $payment['amount']);
                            $payment['processed_at'] = date('Y-m-d H:i:s');
                        }
                    }
                } catch (Throwable $e) {
                    Auth::log(null, 'warning', 'Falha ao consultar Pix no MP: ' . $e->getMessage());
                }
            }
        }
        $access = Plans::current((int) $user['id']);
        Http::ok([
            'is_paid' => $access['is_paid'],
            'plan' => $access['plan'] ? Plans::publicRow($access['plan']) : null,
        ]);
        return;
    }

        // ---------------- Webhook Mercado Pago (publico) ----------------
    if ($action === 'webhook/mercadopago') {
        // Le o corpo bruto.
        $raw = file_get_contents('php://input');
        $payload = json_decode($raw ?: '', true);
        if (!is_array($payload)) {
            $payload = [];
        }
        $xSignature = (string) ($_SERVER['HTTP_X_SIGNATURE'] ?? '');
        $xRequestId = (string) ($_SERVER['HTTP_X_REQUEST_ID'] ?? '');

        // Determina o id do pagamento/notificacao.
        $dataId = '';
        if (isset($payload['data']['id'])) {
            $dataId = (string) $payload['data']['id'];
        } elseif (isset($_GET['data.id'])) {
            $dataId = (string) $_GET['data.id'];
        } elseif (isset($_GET['id'])) {
            $dataId = (string) $_GET['id'];
        }
        $type = (string) ($payload['type'] ?? ($_GET['type'] ?? ''));

        if ($dataId !== '' && !MercadoPago::verifyWebhookSignature($xSignature, $xRequestId, $dataId)) {
            Auth::log(null, 'warning', 'Webhook MP com assinatura invalida.');
            Http::fail('Assinatura invalida.', 401, 'invalid_signature');
        }

        // Consulta o status real na API do Mercado Pago.
        $mpPayment = null;
        try {
            if ($dataId !== '') {
                $mpPayment = MercadoPago::getPayment($dataId);
            }
        } catch (Throwable $e) {
            Auth::log(null, 'error', 'Falha ao consultar pagamento MP: ' . $e->getMessage());
            Http::ok(['received' => true]);
            return;
        }

        if (is_array($mpPayment)) {
            $mpId = (string) ($mpPayment['id'] ?? $dataId);
            $status = (string) ($mpPayment['status'] ?? '');
            $externalRef = (string) ($mpPayment['external_reference'] ?? '');
            $amount = (float) ($mpPayment['transaction_amount'] ?? 0);
            $method = (string) ($mpPayment['payment_method_id'] ?? '');

            // Localiza o pagamento interno.
            $payment = null;
            if ($externalRef !== '') {
                $payment = Db::one('SELECT * FROM payments WHERE id = ? OR external_reference = ?', [(int) $externalRef, $externalRef]);
            }
            if (!$payment && $mpId !== '') {
                $payment = Db::one('SELECT * FROM payments WHERE mp_payment_id = ?', [$mpId]);
            }

            if ($payment) {
                // Idempotencia: se ja processado como aprovado, nao reprocessa.
                $alreadyApproved = ((string) $payment['status'] === 'approved' && !empty($payment['processed_at']));
                Db::update('payments', [
                    'mp_payment_id' => $mpId,
                    'status' => $status !== '' ? $status : (string) $payment['status'],
                    'amount' => number_format($amount > 0 ? $amount : (float) $payment['amount'], 2, '.', ''),
                    'payment_method' => $method !== '' ? $method : $payment['payment_method'],
                    'raw_payload' => json_encode($mpPayment, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ], 'id = ?', [(int) $payment['id']]);

                if ($status === 'approved' && !$alreadyApproved) {
                    try {
                        Plans::activatePaid(
                            (int) $payment['user_id'],
                            (int) $payment['plan_id'],
                            (int) $payment['id'],
                            $amount > 0 ? $amount : (float) $payment['amount']
                        );
                    } catch (Throwable $e) {
                        Auth::log(null, 'error', 'Falha ao ativar assinatura MP: ' . $e->getMessage());
                    }
                }
                if (in_array($status, ['rejected', 'cancelled', 'refunded'], true)) {
                    Db::update('payments', ['status' => $status], 'id = ?', [(int) $payment['id']]);
                }
            } else {
                // Pagamento sem vinculo interno: registra para auditoria.
                Auth::log(null, 'warning', 'Webhook MP sem pagamento interno correspondente: ' . $mpId);
            }
        }

        Http::ok(['received' => true]);
        return;
    }

    // ---------------- Webhook Google Play RTDN (publico) ----------------
    if ($action === 'webhook/googleplay') {
        $raw = file_get_contents('php://input');
        $payload = json_decode($raw ?: '', true);
        if (!is_array($payload)) {
            $payload = [];
        }
        try {
            $res = GooglePlay::handleNotification($payload);
            Http::ok(array_merge(['received' => true], $res));
        } catch (Throwable $e) {
            Auth::log(null, 'error', 'Falha RTDN Google Play: ' . $e->getMessage());
            Http::ok(['received' => true]);
        }
        return;
    }

    Http::fail('Acao nao encontrada.', 404, 'not_found');
}
