<?php
/**
 * Importador de playlists: grava conteúdos no banco com deduplicacao,
 * controle de fontes por lista e preservacao de dados editados manualmente.
 */
class Importer
{
    private int $listId;
    private string $mode;
    private int $runId;
    private array $catCache = [];
    private array $stats = ['found' => 0, 'added' => 0, 'updated' => 0, 'errors' => 0, 'skipped' => 0];
    private array $touchedSeries = [];
    private array $newContentIds = [];
    private array $errors = [];

    public function __construct(int $listId, string $mode = 'manual')
    {
        $this->listId = $listId;
        $this->mode = $mode;
    }

    /**
     * Executa a importacao. $text opcional (conteudo colado/upload).
     * Retorna o id da execucao e as estatisticas.
     */
    public static function run(int $listId, string $mode = 'manual', ?string $text = null, int $existingRunId = 0): array
    {
        $runId = $existingRunId;
        if (!$runId) {
            $runId = Db::insert('sync_runs', [
                'list_id' => $listId,
                'mode' => $mode,
                'status' => 'queued',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
        $imp = new self($listId, $mode);
        return $imp->execute($runId, $text);
    }

    private function execute(int $runId, ?string $text): array
    {
        $this->runId = $runId;
        $lock = @fopen(RECFLIX_LOCKS . '/list-' . $this->listId . '.lock', 'c');
        if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) {
            Db::update('sync_runs', [
                'status' => 'error',
                'started_at' => date('Y-m-d H:i:s'),
                'finished_at' => date('Y-m-d H:i:s'),
                'message' => 'Outra sincronizacao desta lista ja esta em andamento.',
            ], 'id = ?', [$runId]);
            if ($lock) {
                fclose($lock);
            }
            throw new RuntimeException('Outra sincronizacao desta lista ja esta em andamento.');
        }

        Db::update('sync_runs', [
            'status' => 'running',
            'started_at' => date('Y-m-d H:i:s'),
            'heartbeat_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$runId]);

        $this->heartbeat();

        $list = Db::one('SELECT * FROM m3u_lists WHERE id = ?', [$this->listId]);
        if (!$list) {
            $this->finishError('Lista nao encontrada.');
            if ($lock) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
            throw new RuntimeException('Lista nao encontrada.');
        }

        $startedAt = date('Y-m-d H:i:s');

        try {
            if ($text === null) {
                $text = Http::fetch($list['url']);
            }
            $entries = M3U::parseStream($text);
            unset($text);

            Db::pdo()->beginTransaction();
            $i = 0;
            $found = 0;
            $lastCommit = microtime(true);
            foreach ($entries as $entry) {
                $found++;
                try {
                    $this->processEntry($entry, (int) $list['priority']);
                } catch (Throwable $e) {
                    $this->stats['errors']++;
                    if (count($this->errors) < 20) {
                        $this->errors[] = mb_substr($entry['name'] . ': ' . $e->getMessage(), 0, 300);
                    }
                }
                // Commits curtos (por volume ou por tempo): a transacao nao pode
                // ficar aberta durante checagens externas de URL, senao bloqueia
                // as leituras da API e o watchdog de sincronizacao.
                if (++$i % 100 === 0 || microtime(true) - $lastCommit >= 5) {
                    Db::pdo()->commit();
                    // Heartbeat fora da transacao para nao manter lock em sync_runs.
                    $this->heartbeat();
                    Db::pdo()->beginTransaction();
                    $lastCommit = microtime(true);
                }
            }
            $this->stats['found'] = $found;
            if ($found === 0) {
                throw new RuntimeException('Nenhum conteudo valido encontrado no arquivo M3U.');
            }
            Db::pdo()->commit();
        } catch (Throwable $e) {
            if (Db::pdo()->inTransaction()) {
                Db::pdo()->rollBack();
            }
            $this->deactivateFailedListSources();
            $this->finishError($e->getMessage());
            Auth::log($this->listId, 'error', 'Falha ao sincronizar lista: ' . $e->getMessage());
            if ($lock) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
            throw $e;
        }

        // Fontes desta lista que nao apareceram nesta execucao ficam inativas.
        Db::q('UPDATE content_sources SET is_active = 0 WHERE list_id = ? AND last_seen_at < ?', [$this->listId, $startedAt]);

        // Recalcula contadores das series afetadas.
        $this->refreshSeriesCounts();

        $sourceCount = (int) Db::val('SELECT COUNT(*) FROM content_sources WHERE list_id = ?', [$this->listId]);
        $message = sprintf(
            '%d itens lidos, %d novos, %d atualizados, %d erros.',
            $this->stats['found'], $this->stats['added'], $this->stats['updated'], $this->stats['errors']
        );
        if ($this->errors) {
            $message .= ' Exemplos: ' . implode(' | ', array_slice($this->errors, 0, 3));
        }
        Db::update('sync_runs', [
            'status' => 'success',
            'finished_at' => date('Y-m-d H:i:s'),
            'found' => $this->stats['found'],
            'added' => $this->stats['added'],
            'updated' => $this->stats['updated'],
            'errors' => $this->stats['errors'],
            'message' => $message,
        ], 'id = ?', [$runId]);

        Db::update('m3u_lists', [
            'last_sync_at' => date('Y-m-d H:i:s'),
            'last_status' => 'success',
            'last_error' => null,
            'contents_count' => $sourceCount,
        ], 'id = ?', [$this->listId]);

        if ($this->stats['errors'] > 0) {
            Auth::log($this->listId, 'warning', $message);
        }
        Cache::flush();

        // Avisa todos os dispositivos apenas sobre os conteudos realmente novos.
        if ($this->newContentIds) {
            try {
                FcmPush::notifyNewArrivals($this->newContentIds);
            } catch (Throwable $e) {
                // Push e complementar: uma falha nunca pode abortar a importacao.
                Auth::log($this->listId, 'warning', 'Falha ao notificar novos titulos: ' . $e->getMessage());
            }
        }

        if ($lock) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        return ['run_id' => $runId, 'stats' => $this->stats, 'message' => $message];
    }

    /** Atualiza o sinal de vida da execucao (usado pelo watchdog de runs orfas). */
    private function heartbeat(): void
    {
        try {
            Db::update('sync_runs', ['heartbeat_at' => date('Y-m-d H:i:s')], 'id = ?', [$this->runId]);
        } catch (Throwable $e) {
            // Coluna ainda nao migrada: o watchdog usa started_at como fallback.
        }
    }

    private function finishError(string $message): void
    {
        Db::update('sync_runs', [
            'status' => 'error',
            'finished_at' => date('Y-m-d H:i:s'),
            'found' => $this->stats['found'],
            'added' => $this->stats['added'],
            'updated' => $this->stats['updated'],
            'errors' => $this->stats['errors'] + 1,
            'message' => mb_substr($message, 0, 2000),
        ], 'id = ?', [$this->runId]);
        Db::update('m3u_lists', [
            'last_sync_at' => date('Y-m-d H:i:s'),
            'last_status' => 'error',
            'last_error' => mb_substr($message, 0, 2000),
        ], 'id = ?', [$this->listId]);
    }

    private function processEntry(array $entry, int $listPriority): void
    {
        $info = M3U::classify($entry);
        $titles = [$entry['name'] ?? '', $info['series_title'] ?? '', $entry['group'] ?? ''];
        foreach ($titles as $t) {
            if (self::isAdultContent((string) $t)) {
                $this->stats['skipped']++;
                return;
            }
        }
        $type = $info['type'];
        $now = date('Y-m-d H:i:s');

        if ($type === 'series') {
            $title = $info['series_title'] ?: $entry['name'];
            $seriesKey = M3U::dedupeKey('series', $title);
            $series = Db::one('SELECT * FROM contents WHERE type = ? AND dedupe_key = ? LIMIT 1', ['series', $seriesKey]);
            if (!$series) {
                $catId = $this->category('series', $info['genre'] ?: 'Séries');
                $id = Db::insert('contents', [
                    'type' => 'series',
                    'name' => $title,
                    'sort_name' => self::sortName($title),
                    'normalized' => M3U::normalize($title),
                    'genre' => $info['genre'],
                    'poster' => $entry['logo'] ?: null,
                    'year' => $info['year'],
                    'platform' => $this->detectPlatform((string) ($entry['group'] ?? ''), (string) $entry['name']),
                    'category_id' => $catId,
                    'status' => 'active',
                    'dedupe_key' => $seriesKey,
                    'source_list_id' => $this->listId,
                ]);
                $this->stats['added']++;
                $this->newContentIds[] = (int) $id;
                $series = Db::one('SELECT * FROM contents WHERE id = ?', [$id]);
            } else {
                $this->stats['updated']++;
                $upd = [];
                if (empty($series['poster']) && $entry['logo']) {
                    $upd['poster'] = $entry['logo'];
                }
                if (empty($series['genre']) && $info['genre']) {
                    $upd['genre'] = $info['genre'];
                }
                $detectedPlatform = $this->detectPlatform((string) ($entry['group'] ?? ''), (string) $entry['name']);
                if (empty($series['platform']) && $detectedPlatform) {
                    $upd['platform'] = $detectedPlatform;
                }
                if ($upd) {
                    Db::update('contents', $upd, 'id = ?', [$series['id']]);
                }
            }

            $this->touchedSeries[(int) $series['id']] = true;
            $this->upsertSeriesSource((int) $series['id'], null, $seriesKey, $entry, $listPriority);
            $this->upsertEpisode($series, $info, $entry, $listPriority);
            return;
        }

        if ($type === 'live') {
            $existing = null;
            if (!empty($entry['tvg_id'])) {
                $existing = Db::one('SELECT * FROM contents WHERE type = ? AND tvg_id = ? LIMIT 1', ['live', $entry['tvg_id']]);
            }
            if (!$existing) {
                $existing = Db::one('SELECT * FROM contents WHERE type = ? AND normalized = ? LIMIT 1', ['live', M3U::normalize($entry['name'])]);
            }
            if ($existing) {
                $key = $existing['dedupe_key'];
            } else {
                $keyBase = !empty($entry['tvg_id']) ? 'live|tvg:' . mb_strtolower($entry['tvg_id']) : 'live|' . M3U::normalize($entry['name']);
                $key = md5($keyBase);
            }
            $categoryName = M3U::liveCategory($entry['group'], $entry['name']);
        } else {
            $key = M3U::dedupeKey('movie', $entry['name']);
            $existing = Db::one('SELECT * FROM contents WHERE type = ? AND dedupe_key = ? LIMIT 1', ['movie', $key]);
            $categoryName = $info['genre'] ?: 'Outros';
        }

        if (!$existing) {
            $catId = $this->category($type, $categoryName);
            $contentId = Db::insert('contents', [
                'type' => $type,
                'name' => $entry['name'],
                'sort_name' => self::sortName($entry['name']),
                'normalized' => M3U::normalize($entry['name']),
                'year' => $info['year'],
                'genre' => $info['genre'],
                'poster' => $entry['logo'] ?: null,
                'stream_url' => $entry['url'],
                'tvg_id' => $entry['tvg_id'] ?: null,
                'group_title' => $entry['group'] ?: null,
                'platform' => $this->detectPlatform((string) ($entry['group'] ?? ''), (string) $entry['name']),
                'category_id' => $catId,
                'status' => 'active',
                'dedupe_key' => $key,
                'source_list_id' => $this->listId,
            ]);
            $this->stats['added']++;
            $this->newContentIds[] = (int) $contentId;
            $this->upsertSource($contentId, null, $key, $entry, $listPriority, true);
            return;
        }

        $this->stats['updated']++;
        $upd = [];
        if (empty($existing['poster']) && $entry['logo']) {
            $upd['poster'] = $entry['logo'];
        }
        if ($existing['category_id'] === null) {
            $upd['category_id'] = $this->category($type, $categoryName);
        }
        if (empty($existing['tvg_id']) && $entry['tvg_id']) {
            $upd['tvg_id'] = $entry['tvg_id'];
        }
        $detectedPlatform = $this->detectPlatform((string) ($entry['group'] ?? ''), (string) $entry['name']);
        if (empty($existing['platform']) && $detectedPlatform) {
            $upd['platform'] = $detectedPlatform;
        }
        if ($upd) {
            Db::update('contents', $upd, 'id = ?', [$existing['id']]);
        }
        $this->upsertSource((int) $existing['id'], null, $key, $entry, $listPriority, false);
    }

    private function upsertEpisode(array $series, array $info, array $entry, int $listPriority): void
    {
        $season = max(0, (int) $info['season']);
        $number = max(0, (int) $info['episode']);
        $epKey = md5('ep|' . $series['dedupe_key'] . '|s' . $season . 'e' . $number);
        $ep = Db::one('SELECT * FROM episodes WHERE series_id = ? AND season = ? AND episode = ?', [$series['id'], $season, $number]);

        if (!$ep) {
            $epId = Db::insert('episodes', [
                'series_id' => $series['id'],
                'season' => $season,
                'episode' => $number,
                'name' => $entry['name'],
                'still' => $entry['logo'] ?: null,
                'stream_url' => $entry['url'],
                'dedupe_key' => $epKey,
                'source_list_id' => $this->listId,
                'status' => 'active',
            ]);
            $this->stats['added']++;
            $this->upsertSource((int) $series['id'], $epId, $epKey, $entry, $listPriority, true);
            return;
        }

        $this->stats['updated']++;
        $upd = [];
        if (empty($ep['still']) && $entry['logo']) {
            $upd['still'] = $entry['logo'];
        }
        if ($upd) {
            Db::update('episodes', $upd, 'id = ?', [$ep['id']]);
        }
        $this->upsertSource((int) $series['id'], (int) $ep['id'], $epKey, $entry, $listPriority, false);
    }

    private function upsertSeriesSource(int $seriesId, ?int $episodeId, string $key, array $entry, int $listPriority): void
    {
        $this->upsertSource($seriesId, $episodeId, $key, $entry, $listPriority, false);
    }

    /**
     * Registra a fonte (lista) do conteudo. A fonte ativa e a da lista com menor prioridade numerica.
     */
    private function upsertSource(int $contentId, ?int $episodeId, string $key, array $entry, int $listPriority, bool $isNewContent): void
    {
        $now = date('Y-m-d H:i:s');
        $existing = Db::one('SELECT * FROM content_sources WHERE list_id = ? AND dedupe_key = ?', [$this->listId, $key]);

        $activeSource = Db::one(
            'SELECT s.id, s.list_id, l.priority FROM content_sources s
             JOIN m3u_lists l ON l.id = s.list_id
             WHERE s.content_id = ? AND s.episode_id ' . ($episodeId === null ? 'IS NULL' : '= ?') . ' AND s.is_active = 1
             ORDER BY l.priority ASC, s.id ASC LIMIT 1',
            $episodeId === null ? [$contentId] : [$contentId, $episodeId]
        );

        $shouldBeActive = $isNewContent || !$activeSource || $listPriority < (int) $activeSource['priority'];
        // Valida a saude do link antes de promover a fonte.
        $promote = $shouldBeActive;
        if ($promote && !Http::isReachable($entry['url'])) {
            $promote = false;
        }

        if ($existing) {
            Db::update('content_sources', [
                'name' => $entry['name'],
                'stream_url' => $entry['url'],
                'tvg_id' => $entry['tvg_id'] ?: null,
                'group_title' => $entry['group'] ?: null,
                'is_active' => $promote ? 1 : (int) $existing['is_active'],
                'last_seen_at' => $now,
            ], 'id = ?', [$existing['id']]);
            if ($promote && (int) $existing['is_active'] === 0) {
                $this->deactivateOthers($contentId, $episodeId, (int) $existing['id']);
                $this->pointStreamTo($contentId, $episodeId, $entry['url']);
            }
            return;
        }

        $srcId = Db::insert('content_sources', [
            'content_id' => $contentId,
            'episode_id' => $episodeId,
            'list_id' => $this->listId,
            'name' => $entry['name'],
            'stream_url' => $entry['url'],
            'tvg_id' => $entry['tvg_id'] ?: null,
            'group_title' => $entry['group'] ?: null,
            'dedupe_key' => $key,
            'is_active' => $promote ? 1 : 0,
            'first_seen_at' => $now,
            'last_seen_at' => $now,
        ]);

        if ($promote) {
            $this->deactivateOthers($contentId, $episodeId, $srcId);
            $this->pointStreamTo($contentId, $episodeId, $entry['url']);
        }
    }

    private function deactivateOthers(int $contentId, ?int $episodeId, int $keepSourceId): void
    {
        $sql = 'UPDATE content_sources SET is_active = 0 WHERE content_id = ? AND id <> ? AND episode_id ' . ($episodeId === null ? 'IS NULL' : '= ?');
        $params = $episodeId === null ? [$contentId, $keepSourceId] : [$contentId, $keepSourceId, $episodeId];
        Db::q($sql, $params);
    }

    private function pointStreamTo(int $contentId, ?int $episodeId, string $url): void
    {
        $row = Db::one('SELECT manual_locked FROM ' . ($episodeId === null ? 'contents' : 'episodes') . ' WHERE id = ?', [$episodeId ?? $contentId]);
        if ($row && (int) $row['manual_locked'] === 1) {
            return; // URL editada manualmente nao e sobrescrita
        }
        if ($episodeId === null) {
            Db::update('contents', ['stream_url' => $url], 'id = ?', [$contentId]);
        } else {
            Db::update('episodes', ['stream_url' => $url], 'id = ?', [$episodeId]);
        }
    }

    private function detectPlatform(string $group, string $name): ?string
    {
        $hay = M3U::normalize($group . ' ' . $name);
        $map = [
            'netflix' => 'Netflix',
            'hbo' => 'HBO Max',
            'max' => 'HBO Max',
            'prime' => 'Prime Video',
            'amazon' => 'Prime Video',
            'apple' => 'Apple TV+',
            'disney' => 'Disney+',
            'crunchyroll' => 'Crunchyroll',
        ];
        foreach ($map as $needle => $label) {
            if (str_contains($hay, $needle)) {
                return $label;
            }
        }
        return null;
    }

    private function deactivateFailedListSources(): void
    {
        $rows = Db::all('SELECT id, content_id, episode_id, stream_url FROM content_sources WHERE list_id = ? AND is_active = 1', [$this->listId]);
        foreach ($rows as $src) {
            $episodeId = $src['episode_id'] !== null ? (int) $src['episode_id'] : null;
            $params = $episodeId === null
                ? [$src['content_id'], $this->listId]
                : [$src['content_id'], $episodeId, $this->listId];
            $sql = 'SELECT s.id, s.stream_url, s.list_id, l.priority FROM content_sources s
                    JOIN m3u_lists l ON l.id = s.list_id
                    WHERE s.content_id = ? AND ' . ($episodeId === null ? 's.episode_id IS NULL' : 's.episode_id = ?') . '
                      AND s.list_id <> ? AND s.is_active = 1
                    ORDER BY l.priority ASC, s.id ASC LIMIT 1';
            $backup = Db::one($sql, $params);
            if (!$backup) {
                continue;
            }
            Db::update('content_sources', ['is_active' => 0], 'id = ?', [(int) $src['id']]);
            $table = $episodeId === null ? 'contents' : 'episodes';
            $rowId = $episodeId === null ? (int) $src['content_id'] : $episodeId;
            $row = Db::one('SELECT manual_locked FROM ' . $table . ' WHERE id = ?', [$rowId]);
            if (!$row || (int) $row['manual_locked'] !== 1) {
                Db::update($table, ['stream_url' => $backup['stream_url'], 'source_list_id' => (int) $backup['list_id']], 'id = ?', [$rowId]);
            }
        }
    }

    private function refreshSeriesCounts(): void
    {
        foreach (array_keys($this->touchedSeries) as $sid) {
            $row = Db::one('SELECT COUNT(*) c, COUNT(DISTINCT season) s FROM episodes WHERE series_id = ?', [$sid]);
            Db::update('contents', [
                'episode_count' => (int) ($row['c'] ?? 0),
                'season_count' => (int) ($row['s'] ?? 0),
            ], 'id = ?', [$sid]);
        }
    }

    private function category(string $type, string $name): int
    {
        $name = mb_substr(trim($name), 0, 100) ?: 'Outros';
        $slug = M3U::normalize($name) ?: 'outros';
        $cacheKey = $type . '|' . $slug;
        if (isset($this->catCache[$cacheKey])) {
            return $this->catCache[$cacheKey];
        }
        $row = Db::one('SELECT id FROM categories WHERE type = ? AND slug = ?', [$type, $slug]);
        if ($row) {
            return $this->catCache[$cacheKey] = (int) $row['id'];
        }
        $id = Db::insert('categories', ['type' => $type, 'name' => $name, 'slug' => $slug, 'sort' => 100]);
        return $this->catCache[$cacheKey] = $id;
    }

    private static function isAdultContent(string $text): bool
    {
        // Filtro literal solicitado: titulos com [XXX] ou [Adulto].
        $raw = mb_strtolower($text, 'UTF-8');
        if (str_contains($raw, '[xxx]') || str_contains($raw, '[adulto]')) {
            return true;
        }
        $hay = M3U::normalize($text);
        $terms = [
            'porn', 'porno', 'pornograf', 'xxx', 'adult', 'sexo', 'erot', 'nude',
            'nsfw', 'xvideos', 'pornhub', 'xhamster', 'redtube', 'onlyfans',
            'hentai', 'fetiche', 'camgirl', 'webcam', '18 plus', 'maiores de 18',
            'sensual', 'putaria', 'conteudo adulto', 'sexo explicito',
        ];
        foreach ($terms as $term) {
            if (str_contains($hay, $term)) {
                return true;
            }
        }
        return false;
    }

    private static function sortName(string $name): string
    {
        $n = M3U::normalize($name);
        $n = preg_replace('/^(o|a|os|as|the|an)\s+/', '', $n);
        return $n;
    }
}
