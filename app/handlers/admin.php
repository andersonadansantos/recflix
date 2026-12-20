<?php

function adm_superonly(array $user): void
{
    if ($user['role'] !== 'superadmin') {
        Http::fail('Apenas o superadministrador pode fazer isso.', 403, 'forbidden');
    }
}

function adm_safeImage(?string $url): ?string
{
    $url = trim((string) $url);
    if ($url === '') {
        return null;
    }
    if (!preg_match('~^https?://~i', $url)) {
        throw new InvalidArgumentException('A imagem deve ser uma URL http(s).');
    }
    return mb_substr($url, 0, 1400);
}

function adm_safeStream(?string $url): ?string
{
    $url = trim((string) $url);
    if ($url === '') {
        return null;
    }
    Http::safeUrl($url);
    return mb_substr($url, 0, 1900);
}

function handle_admin(string $action, string $method): void
{
    $user = Auth::requireAdmin();
    $body = $method === 'POST' ? Http::body() : [];
    $path = substr($action, 6);

    // ---------------- Dashboard ----------------
    if ($path === 'dashboard') {
        $counts = [
            'movies' => (int) Db::val("SELECT COUNT(*) FROM contents WHERE type='movie'"),
            'series' => (int) Db::val("SELECT COUNT(*) FROM contents WHERE type='series'"),
            'episodes' => (int) Db::val('SELECT COUNT(*) FROM episodes'),
            'live' => (int) Db::val("SELECT COUNT(*) FROM contents WHERE type='live'"),
            'lists' => (int) Db::val('SELECT COUNT(*) FROM m3u_lists'),
            'lists_enabled' => (int) Db::val('SELECT COUNT(*) FROM m3u_lists WHERE enabled = 1'),
            'lists_error' => (int) Db::val("SELECT COUNT(*) FROM m3u_lists WHERE last_status='error'"),
            'users' => (int) Db::val('SELECT COUNT(*) FROM users'),
            'profiles' => (int) Db::val('SELECT COUNT(*) FROM profiles'),
            'categories' => (int) Db::val('SELECT COUNT(*) FROM categories'),
            'hidden' => (int) Db::val("SELECT COUNT(*) FROM contents WHERE status='hidden'"),
        ];
        $lastSync = Db::one('SELECT r.*, l.name AS list_name FROM sync_runs r LEFT JOIN m3u_lists l ON l.id = r.list_id ORDER BY r.id DESC LIMIT 1');
        $tick = (int) Db::val('SELECT v FROM settings WHERE k = ?', ['last_scheduler_tick']);
        $running = Db::one("SELECT id, status, started_at FROM sync_runs WHERE status IN ('queued','running') ORDER BY id DESC LIMIT 1");
        $recentRuns = Db::all(
            'SELECT r.*, l.name AS list_name FROM sync_runs r LEFT JOIN m3u_lists l ON l.id = r.list_id ORDER BY r.id DESC LIMIT 8'
        );
        Http::ok([
            'counts' => $counts,
            'last_sync' => $lastSync,
            'recent_runs' => $recentRuns,
            'running' => $running,
            'services' => [
                'database' => ['ok' => true, 'label' => 'Banco de dados'],
                'scheduler' => [
                    'ok' => $tick > 0 && (time() - $tick) < 900,
                    'label' => 'Agendador automatico',
                    'last_tick' => $tick ? date('Y-m-d H:i:s', $tick) : null,
                ],
                'auto_sync' => ['ok' => (string) Db::val('SELECT v FROM settings WHERE k=?', ['auto_sync_enabled']) === '1', 'label' => 'Atualizacao automatica'],
            ],
            'user' => $user,
        ]);
        return;
    }

    // ---------------- Listas M3U ----------------
    if ($path === 'lists/list') {
        // Agregacoes em subconsultas (indexadas) evitam varredura por linha em content_sources.
        $lists = Db::all(
            'SELECT l.*, COALESCE(s.active_sources, 0) AS active_sources, COALESCE(r.error_runs, 0) AS error_runs
             FROM m3u_lists l
             LEFT JOIN (SELECT list_id, COUNT(*) AS active_sources FROM content_sources WHERE is_active = 1 GROUP BY list_id) s ON s.list_id = l.id
             LEFT JOIN (SELECT list_id, COUNT(*) AS error_runs FROM sync_runs WHERE status = "error" GROUP BY list_id) r ON r.list_id = l.id
             WHERE l.is_server = 0
             ORDER BY l.priority ASC, l.id ASC'
        );
        foreach ($lists as &$l) {
            $l['interval_options'] = Config::get('intervals');
            $l['url_display'] = preg_replace('~(//[^/]+).*~', '$1/…', $l['url']);
        }
        unset($l);
        Http::ok($lists);
        return;
    }

    if ($path === 'lists/save') {
        $id = (int) Http::input($body, 'id', 0);
        $name = trim((string) Http::input($body, 'name', ''));
        $url = trim((string) Http::input($body, 'url', ''));
        if (mb_strlen($name) < 2) {
            Http::fail('Informe um nome para a lista.', 422, 'validation');
        }
        $url = Http::safeUrl($url);
        $interval = (int) Http::input($body, 'interval_hours', 12);
        if (!in_array($interval, Config::get('intervals'), true)) {
            $interval = 12;
        }
        $data = [
            'name' => mb_substr($name, 0, 150),
            'url' => $url,
            'enabled' => !isset($body['enabled']) || !empty($body['enabled']) ? 1 : 0,
            'priority' => max(1, min(999, (int) Http::input($body, 'priority', 100))),
            'interval_hours' => $interval,
        ];
        // Limite de 50 listas cadastradas.
        if (!$id) {
            $total = (int) Db::val('SELECT COUNT(*) FROM m3u_lists');
            if ($total >= 50) {
                Http::fail('Limite de 50 listas M3U atingido.', 422, 'limit');
            }
        }
        // Limite de 10 listas ativas.
        if ($data['enabled']) {
            $active = (int) Db::val('SELECT COUNT(*) FROM m3u_lists WHERE enabled = 1' . ($id ? ' AND id <> ?' : ''), $id ? [$id] : []);
            if ($active >= 10) {
                Http::fail('Limite de 10 listas ativas atingido.', 422, 'limit');
            }
        }
        if ($id) {
            $existing = Db::one('SELECT * FROM m3u_lists WHERE id = ?', [$id]);
            if (!$existing) {
                Http::fail('Lista nao encontrada.', 404, 'not_found');
            }
            $changedUrl = $existing['url'] !== $url;
            Db::update('m3u_lists', $data, 'id = ?', [$id]);
            $result = null;
            if ($changedUrl && $data['enabled']) {
                $result = SyncService::start($id, 'manual');
            }
            Http::ok(['id' => $id, 'sync' => $result, 'message' => $changedUrl ? 'Lista atualizada. Nova sincronizacao iniciada.' : 'Lista atualizada.']);
            return;
        }
        $data['last_status'] = 'never';
        $newId = Db::insert('m3u_lists', $data);
        $sync = $data['enabled'] ? SyncService::start($newId, 'manual') : null;
        Http::ok(['id' => $newId, 'sync' => $sync, 'message' => $data['enabled'] ? 'Lista criada. Processamento iniciado.' : 'Lista criada desativada.']);
        return;
    }

    if ($path === 'lists/delete') {
        $id = (int) Http::input($body, 'id', 0);
        $list = Db::one('SELECT * FROM m3u_lists WHERE id = ?', [$id]);
        if (!$list) {
            Http::fail('Lista nao encontrada.', 404, 'not_found');
        }
        Db::q('DELETE FROM m3u_lists WHERE id = ?', [$id]);
        Auth::log(null, 'info', "Lista removida: {$list['name']}");
        Http::ok(['message' => 'Lista excluida. Os conteudos ja importados foram mantidos.']);
        return;
    }

    if ($path === 'lists/toggle') {
        $id = (int) Http::input($body, 'id', 0);
        $list = Db::one('SELECT * FROM m3u_lists WHERE id = ?', [$id]);
        if (!$list) {
            Http::fail('Lista nao encontrada.', 404, 'not_found');
        }
        if (!(int) $list['enabled']) {
            $active = (int) Db::val('SELECT COUNT(*) FROM m3u_lists WHERE enabled = 1');
            if ($active >= 10) {
                Http::fail('Limite de 10 listas ativas atingido.', 422, 'limit');
            }
        }
        Db::update('m3u_lists', ['enabled' => $list['enabled'] ? 0 : 1], 'id = ?', [$id]);
        Http::ok(['enabled' => !$list['enabled']]);
        return;
    }

    if ($path === 'lists/sync') {
        $id = (int) Http::input($body, 'id', 0);
        $result = SyncService::start($id, 'manual');
        Http::ok($result);
        return;
    }

    if ($path === 'lists/bulk') {
        $text = (string) Http::input($body, 'text', '');
        $lines = preg_split('/\r?\n/', $text);
        $added = 0;
        $skipped = 0;
        $errors = [];
        $total = (int) Db::val('SELECT COUNT(*) FROM m3u_lists WHERE is_server = 0');
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $name = '';
            $url = $line;
            if (str_contains($line, '|')) {
                [$name, $url] = array_map('trim', explode('|', $line, 2));
            } elseif (str_contains($line, ';')) {
                [$name, $url] = array_map('trim', explode(';', $line, 2));
            }
            if ($url === '') {
                $skipped++;
                continue;
            }
            try {
                $url = Http::safeUrl($url);
            } catch (Throwable $e) {
                $errors[] = $line . ': ' . $e->getMessage();
                $skipped++;
                continue;
            }
            if ($name === '') {
                $parts = parse_url($url);
                $name = $parts['host'] ?? 'Lista';
            }
            if ($total >= 50) {
                $errors[] = 'Limite de 50 listas atingido.';
                break;
            }
            $dupe = Db::one('SELECT id FROM m3u_lists WHERE is_server = 0 AND url = ?', [$url]);
            if ($dupe) {
                $skipped++;
                continue;
            }
            $active = (int) Db::val('SELECT COUNT(*) FROM m3u_lists WHERE is_server = 0 AND enabled = 1');
            $enabled = $active < 10 ? 1 : 0;
            $newId = Db::insert('m3u_lists', [
                'name' => mb_substr($name, 0, 150),
                'url' => $url,
                'enabled' => $enabled,
                'priority' => 100,
                'interval_hours' => 12,
                'is_server' => 0,
                'last_status' => 'never',
            ]);
            $total++;
            $added++;
            if ($enabled) {
                try {
                    SyncService::start((int) $newId, 'manual');
                } catch (Throwable $e) {
                    // segue
                }
            }
        }
        Http::ok(['added' => $added, 'skipped' => $skipped, 'errors' => $errors, 'message' => "{$added} lista(s) adicionada(s), {$skipped} ignorada(s)."]);
        return;
    }

    // ---------------- Servidores de conteudo (ate 5) ----------------
    if ($path === 'servers/list') {
        $servers = Db::all(
            'SELECT l.*, COALESCE(s.active_sources, 0) AS active_sources, COALESCE(r.error_runs, 0) AS error_runs
             FROM m3u_lists l
             LEFT JOIN (SELECT list_id, COUNT(*) AS active_sources FROM content_sources WHERE is_active = 1 GROUP BY list_id) s ON s.list_id = l.id
             LEFT JOIN (SELECT list_id, COUNT(*) AS error_runs FROM sync_runs WHERE status = "error" GROUP BY list_id) r ON r.list_id = l.id
             WHERE l.is_server = 1
             ORDER BY l.priority ASC, l.id ASC'
        );
        foreach ($servers as &$s) {
            $s['interval_options'] = Config::get('intervals');
            $s['url_display'] = preg_replace('~(//[^/]+).*~', '$1/…', $s['url']);
        }
        unset($s);
        Http::ok($servers);
        return;
    }

    if ($path === 'servers/save') {
        $id = (int) Http::input($body, 'id', 0);
        $name = trim((string) Http::input($body, 'name', ''));
        $url = trim((string) Http::input($body, 'url', ''));
        if (mb_strlen($name) < 2) {
            Http::fail('Informe um nome para o servidor.', 422, 'validation');
        }
        $url = Http::safeUrl($url);
        $interval = (int) Http::input($body, 'interval_hours', 12);
        if (!in_array($interval, Config::get('intervals'), true)) {
            $interval = 12;
        }
        $data = [
            'name' => mb_substr($name, 0, 150),
            'url' => $url,
            'enabled' => !isset($body['enabled']) || !empty($body['enabled']) ? 1 : 0,
            'priority' => max(1, min(999, (int) Http::input($body, 'priority', 100))),
            'interval_hours' => $interval,
            'is_server' => 1,
        ];
        if (!$id) {
            $total = (int) Db::val('SELECT COUNT(*) FROM m3u_lists WHERE is_server = 1');
            if ($total >= 5) {
                Http::fail('Limite de 5 servidores atingido.', 422, 'limit');
            }
        }
        if ($data['enabled']) {
            $active = (int) Db::val('SELECT COUNT(*) FROM m3u_lists WHERE is_server = 1 AND enabled = 1' . ($id ? ' AND id <> ?' : ''), $id ? [$id] : []);
            if ($active >= 5) {
                Http::fail('Limite de 5 servidores ativos atingido.', 422, 'limit');
            }
        }
        if ($id) {
            $existing = Db::one('SELECT * FROM m3u_lists WHERE id = ? AND is_server = 1', [$id]);
            if (!$existing) {
                Http::fail('Servidor nao encontrado.', 404, 'not_found');
            }
            $changedUrl = $existing['url'] !== $url;
            Db::update('m3u_lists', $data, 'id = ?', [$id]);
            $result = null;
            if ($changedUrl && $data['enabled']) {
                $result = SyncService::start($id, 'manual');
            }
            Http::ok(['id' => $id, 'sync' => $result, 'message' => $changedUrl ? 'Servidor atualizado. Nova sincronizacao iniciada.' : 'Servidor atualizado.']);
            return;
        }
        $data['last_status'] = 'never';
        $newId = Db::insert('m3u_lists', $data);
        $sync = $data['enabled'] ? SyncService::start($newId, 'manual') : null;
        Http::ok(['id' => $newId, 'sync' => $sync, 'message' => $data['enabled'] ? 'Servidor criado. Processamento iniciado.' : 'Servidor criado desativado.']);
        return;
    }

    if ($path === 'servers/delete') {
        $id = (int) Http::input($body, 'id', 0);
        $srv = Db::one('SELECT * FROM m3u_lists WHERE id = ? AND is_server = 1', [$id]);
        if (!$srv) {
            Http::fail('Servidor nao encontrado.', 404, 'not_found');
        }
        Db::q('DELETE FROM m3u_lists WHERE id = ?', [$id]);
        Auth::log(null, 'info', "Servidor removido: {$srv['name']}");
        Http::ok(['message' => 'Servidor excluido. Os conteudos ja importados foram mantidos.']);
        return;
    }

    if ($path === 'servers/toggle') {
        $id = (int) Http::input($body, 'id', 0);
        $srv = Db::one('SELECT * FROM m3u_lists WHERE id = ? AND is_server = 1', [$id]);
        if (!$srv) {
            Http::fail('Servidor nao encontrado.', 404, 'not_found');
        }
        if (!(int) $srv['enabled']) {
            $active = (int) Db::val('SELECT COUNT(*) FROM m3u_lists WHERE is_server = 1 AND enabled = 1');
            if ($active >= 5) {
                Http::fail('Limite de 5 servidores ativos atingido.', 422, 'limit');
            }
        }
        Db::update('m3u_lists', ['enabled' => $srv['enabled'] ? 0 : 1], 'id = ?', [$id]);
        Http::ok(['enabled' => !$srv['enabled']]);
        return;
    }

    if ($path === 'servers/sync') {
        $id = (int) Http::input($body, 'id', 0);
        $srv = Db::one('SELECT * FROM m3u_lists WHERE id = ? AND is_server = 1', [$id]);
        if (!$srv) {
            Http::fail('Servidor nao encontrado.', 404, 'not_found');
        }
        $result = SyncService::start($id, 'manual');
        Http::ok($result);
        return;
    }

    if ($path === 'servers/sync-all') {
        $servers = Db::all('SELECT id FROM m3u_lists WHERE is_server = 1 AND enabled = 1');
        $started = 0;
        foreach ($servers as $s) {
            try {
                SyncService::start((int) $s['id'], 'manual');
                $started++;
            } catch (Throwable $e) {
                // continua
            }
        }
        Http::ok(['message' => "Sincronizacao iniciada para {$started} servidor(es).", 'started' => $started]);
        return;
    }

    if ($path === 'servers/bulk') {
        $text = (string) Http::input($body, 'text', '');
        $lines = preg_split('/\r?\n/', $text);
        $added = 0;
        $skipped = 0;
        $errors = [];
        $total = (int) Db::val('SELECT COUNT(*) FROM m3u_lists WHERE is_server = 1');
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $name = '';
            $url = $line;
            if (str_contains($line, '|')) {
                [$name, $url] = array_map('trim', explode('|', $line, 2));
            } elseif (str_contains($line, ';')) {
                [$name, $url] = array_map('trim', explode(';', $line, 2));
            }
            if ($url === '') {
                $skipped++;
                continue;
            }
            try {
                $url = Http::safeUrl($url);
            } catch (Throwable $e) {
                $errors[] = $line . ': ' . $e->getMessage();
                $skipped++;
                continue;
            }
            if ($name === '') {
                $parts = parse_url($url);
                $name = $parts['host'] ?? 'Servidor';
            }
            if ($total >= 5) {
                $errors[] = 'Limite de 5 servidores atingido.';
                break;
            }
            $dupe = Db::one('SELECT id FROM m3u_lists WHERE is_server = 1 AND url = ?', [$url]);
            if ($dupe) {
                $skipped++;
                continue;
            }
            $active = (int) Db::val('SELECT COUNT(*) FROM m3u_lists WHERE is_server = 1 AND enabled = 1');
            $enabled = $active < 5 ? 1 : 0;
            $newId = Db::insert('m3u_lists', [
                'name' => mb_substr($name, 0, 150),
                'url' => $url,
                'enabled' => $enabled,
                'priority' => 100,
                'interval_hours' => 12,
                'is_server' => 1,
                'last_status' => 'never',
            ]);
            $total++;
            $added++;
            if ($enabled) {
                try {
                    SyncService::start((int) $newId, 'manual');
                } catch (Throwable $e) {
                    // segue
                }
            }
        }
        Http::ok(['added' => $added, 'skipped' => $skipped, 'errors' => $errors, 'message' => "{$added} servidor(es) adicionado(s), {$skipped} ignorado(s)."]);
        return;
    }

    if ($path === 'runs') {
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $per = 25;
        $listId = (int) ($_GET['list_id'] ?? 0);
        $where = $listId ? 'WHERE r.list_id = ' . $listId : '';
        $total = (int) Db::val("SELECT COUNT(*) FROM sync_runs r $where");
        $runs = Db::all(
            "SELECT r.*, l.name AS list_name FROM sync_runs r LEFT JOIN m3u_lists l ON l.id = r.list_id
             $where ORDER BY r.id DESC LIMIT $per OFFSET " . (($page - 1) * $per)
        );
        Http::ok(['items' => $runs, 'pagination' => Http::paginate($total, $page, $per)]);
        return;
    }

    if ($path === 'errors') {
        $items = Db::all(
            'SELECT e.*, l.name AS list_name FROM error_log e LEFT JOIN m3u_lists l ON l.id = e.list_id
             ORDER BY e.id DESC LIMIT 200'
        );
        Http::ok($items);
        return;
    }

    // ---------------- Erros reportados pelos usuarios ----------------
    if ($path === 'reports/list') {
        $items = Db::all(
            'SELECT id, user_id, user_name, user_email, title, description, created_at
             FROM error_reports ORDER BY created_at DESC, id DESC LIMIT 500'
        );
        Http::ok($items);
        return;
    }
    if ($path === 'reports/delete' && $method === 'POST') {
        $id = (int) Http::input($body, 'id', 0);
        if ($id <= 0) {
            throw new InvalidArgumentException('Relatorio invalido.');
        }
        $found = Db::one('SELECT id FROM error_reports WHERE id = ?', [$id]);
        if (!$found) {
            Http::fail('Relatorio nao encontrado.', 404, 'not_found');
        }
        Db::q('DELETE FROM error_reports WHERE id = ?', [$id]);
        Auth::log(null, 'info', 'Relatorio de erro excluido pelo administrador.', 'report_id=' . $id . '; admin_id=' . (int) $user['id']);
        Http::ok(['message' => 'Relatorio excluido com sucesso.']);
        return;
    }

    // ---------------- Conteudos ----------------
    if ($path === 'contents') {
        $type = (string) ($_GET['type'] ?? 'movie');
        if (!in_array($type, ['movie', 'series', 'live'], true)) {
            $type = 'movie';
        }
        $q = trim((string) ($_GET['q'] ?? ''));
        $status = (string) ($_GET['status'] ?? '');
        $category = (int) ($_GET['category'] ?? 0);
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $per = max(5, min(100, (int) ($_GET['per_page'] ?? 25)));
        $where = ['c.type = ?'];
        $params = [$type];
        if ($q !== '') {
            $where[] = '(c.name LIKE ? OR c.normalized LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, '%' . M3U::normalize($q) . '%');
        }
        if (in_array($status, ['active', 'hidden'], true)) {
            $where[] = 'c.status = ?';
            $params[] = $status;
        }
        if ($category) {
            $where[] = 'c.category_id = ?';
            $params[] = $category;
        }
        $whereSql = implode(' AND ', $where);
        $total = (int) Db::val("SELECT COUNT(*) FROM contents c WHERE $whereSql", $params);
        $rows = Db::all(
            "SELECT c.*, cat.name AS category_name, l.name AS list_name,
                    (SELECT COUNT(*) FROM content_sources s WHERE s.content_id = c.id) AS source_count
             FROM contents c
             LEFT JOIN categories cat ON cat.id = c.category_id
             LEFT JOIN m3u_lists l ON l.id = c.source_list_id
             WHERE $whereSql ORDER BY c.sort_name ASC LIMIT $per OFFSET " . (($page - 1) * $per),
            $params
        );
        Http::ok([
            'items' => $rows,
            'pagination' => Http::paginate($total, $page, $per),
            'categories' => cat_categories($type),
        ]);
        return;
    }

    if ($path === 'content/get') {
        $id = (int) ($_GET['id'] ?? 0);
        $content = Db::one('SELECT * FROM contents WHERE id = ?', [$id]);
        if (!$content) {
            Http::fail('Conteudo nao encontrado.', 404, 'not_found');
        }
        $sources = Db::all(
            'SELECT s.*, l.name AS list_name, l.priority FROM content_sources s JOIN m3u_lists l ON l.id = s.list_id
             WHERE s.content_id = ? ORDER BY s.episode_id IS NULL DESC, l.priority ASC',
            [$id]
        );
        $episodes = $content['type'] === 'series'
            ? Db::all('SELECT * FROM episodes WHERE series_id = ? ORDER BY season, episode', [$id]) : [];
        Http::ok(['content' => $content, 'sources' => $sources, 'episodes' => $episodes]);
        return;
    }

    if ($path === 'content/save') {
        $id = (int) Http::input($body, 'id', 0);
        $content = $id ? Db::one('SELECT * FROM contents WHERE id = ?', [$id]) : null;
        if ($id && !$content) {
            Http::fail('Conteudo nao encontrado.', 404, 'not_found');
        }
        $name = trim((string) Http::input($body, 'name', $content['name'] ?? ''));
        if ($name === '') {
            Http::fail('Informe o nome do conteudo.', 422, 'validation');
        }
        $year = Http::input($body, 'year', null);
        $year = ($year === null || $year === '') ? null : max(1880, min(2100, (int) $year));
        $platform = trim((string) Http::input($body, 'platform', ''));
        $releaseDate = trim((string) Http::input($body, 'release_date', ''));
        if ($releaseDate === '') {
            $releaseDate = null;
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $releaseDate) || strtotime($releaseDate) === false) {
            Http::fail('Data de lancamento invalida. Use AAAA-MM-DD.', 422, 'validation');
        }
        $data = [
            'name' => mb_substr($name, 0, 255),
            'sort_name' => self_sort($name),
            'normalized' => M3U::normalize($name),
            'description' => mb_substr((string) Http::input($body, 'description', ''), 0, 5000) ?: null,
            'year' => $year,
            'release_date' => $releaseDate,
            'platform' => $platform !== '' ? mb_substr($platform, 0, 60) : null,
            'genre' => mb_substr((string) Http::input($body, 'genre', ''), 0, 100) ?: null,
            'age_rating' => mb_substr((string) Http::input($body, 'age_rating', ''), 0, 10) ?: null,
            'poster' => adm_safeImage(Http::input($body, 'poster', '')),
            'backdrop' => adm_safeImage(Http::input($body, 'backdrop', '')),
            'category_id' => ((int) Http::input($body, 'category_id', 0)) ?: null,
            'status' => in_array(($body['status'] ?? ''), ['active', 'hidden'], true) ? $body['status'] : 'active',
            'featured' => !empty($body['featured']) ? 1 : 0,
            'manual_locked' => 1,
        ];
        if (array_key_exists('stream_url', $body)) {
            $data['stream_url'] = adm_safeStream((string) $body['stream_url']);
        }
        if ($id) {
            Db::update('contents', $data, 'id = ?', [$id]);
            Http::ok(['id' => $id, 'message' => 'Conteudo atualizado. Os dados editados nao serao sobrescritos pela sincronizacao.']);
            return;
        }
        $type = (string) Http::input($body, 'type', 'movie');
        if (!in_array($type, ['movie', 'series', 'live'], true)) {
            $type = 'movie';
        }
        $data['type'] = $type;
        $data['stream_url'] = adm_safeStream((string) Http::input($body, 'stream_url', ''));
        $data['dedupe_key'] = md5($type . '|manual|' . M3U::normalize($name) . '|' . bin2hex(random_bytes(4)));
        $data['source_list_id'] = null;
        $newId = Db::insert('contents', $data);
        try {
            FcmPush::notifyNewArrivals([$newId]);
        } catch (Throwable $e) {
            // O conteudo ja foi salvo; falha de push nao pode invalida-lo.
        }
        Http::ok(['id' => $newId, 'message' => 'Conteudo criado.']);
        return;
    }

    if ($path === 'content/delete') {
        $id = (int) Http::input($body, 'id', 0);
        $content = Db::one('SELECT * FROM contents WHERE id = ?', [$id]);
        if (!$content) {
            Http::fail('Conteudo nao encontrado.', 404, 'not_found');
        }
        Db::q('DELETE FROM contents WHERE id = ?', [$id]);
        Auth::log(null, 'info', "Conteudo removido pelo admin: {$content['name']}");
        Http::ok(['message' => 'Conteudo excluido.']);
        return;
    }

    if ($path === 'content/toggle') {
        $id = (int) Http::input($body, 'id', 0);
        $content = Db::one('SELECT * FROM contents WHERE id = ?', [$id]);
        if (!$content) {
            Http::fail('Conteudo nao encontrado.', 404, 'not_found');
        }
        $new = $content['status'] === 'active' ? 'hidden' : 'active';
        Db::update('contents', ['status' => $new], 'id = ?', [$id]);
        Http::ok(['status' => $new]);
        return;
    }

    if ($path === 'sources/activate') {
        $sourceId = (int) Http::input($body, 'source_id', 0);
        $src = Db::one('SELECT * FROM content_sources WHERE id = ?', [$sourceId]);
        if (!$src) {
            Http::fail('Fonte nao encontrada.', 404, 'not_found');
        }
        $force = (bool) Http::input($body, 'force', false);
        if (!$force && !Http::isReachable((string) $src['stream_url'])) {
            Http::fail('Link da fonte indisponivel. Use force=1 para forcar.', 409, 'unreachable');
        }
        $sql = 'UPDATE content_sources SET is_active = 0 WHERE content_id = ? AND episode_id ' . ($src['episode_id'] === null ? 'IS NULL' : '= ?');
        Db::q($sql, $src['episode_id'] === null ? [$src['content_id']] : [$src['content_id'], $src['episode_id']]);
        Db::update('content_sources', ['is_active' => 1], 'id = ?', [$sourceId]);
        if ($src['episode_id'] === null) {
            Db::update('contents', ['stream_url' => $src['stream_url'], 'source_list_id' => $src['list_id']], 'id = ?', [$src['content_id']]);
        } else {
            Db::update('episodes', ['stream_url' => $src['stream_url'], 'source_list_id' => $src['list_id']], 'id = ?', [$src['episode_id']]);
        }
        Http::ok(['message' => 'Fonte ativa alterada.']);
        return;
    }

    if ($path === 'duplicates') {
        $groups = Db::all(
            'SELECT c.id, c.name, c.type, COUNT(DISTINCT s.list_id) AS lists_count
             FROM contents c JOIN content_sources s ON s.content_id = c.id
             GROUP BY c.id, c.name, c.type HAVING lists_count > 1 ORDER BY lists_count DESC LIMIT 100'
        );
        foreach ($groups as &$g) {
            $g['sources'] = Db::all(
                'SELECT s.id, s.list_id, s.stream_url, s.is_active, l.name AS list_name, l.priority
                 FROM content_sources s JOIN m3u_lists l ON l.id = s.list_id
                 WHERE s.content_id = ? AND s.episode_id IS NULL ORDER BY s.is_active DESC, l.priority ASC',
                [$g['id']]
            );
        }
        unset($g);
        Http::ok($groups);
        return;
    }

    // ---------------- Episodios ----------------
    if ($path === 'episodes') {
        $seriesId = (int) ($_GET['series_id'] ?? 0);
        $series = Db::one('SELECT id, name, poster, season_count, episode_count FROM contents WHERE id = ?', [$seriesId]);
        if (!$series) {
            Http::fail('Serie nao encontrada.', 404, 'not_found');
        }
        $eps = Db::all('SELECT * FROM episodes WHERE series_id = ? ORDER BY season ASC, episode ASC', [$seriesId]);
        Http::ok(['series' => $series, 'episodes' => $eps]);
        return;
    }

    if ($path === 'episode/save') {
        $id = (int) Http::input($body, 'id', 0);
        $ep = $id ? Db::one('SELECT * FROM episodes WHERE id = ?', [$id]) : null;
        if ($id && !$ep) {
            Http::fail('Episodio nao encontrado.', 404, 'not_found');
        }
        $data = [
            'season' => max(0, (int) Http::input($body, 'season', $ep['season'] ?? 1)),
            'episode' => max(0, (int) Http::input($body, 'episode', $ep['episode'] ?? 1)),
            'name' => mb_substr(trim((string) Http::input($body, 'name', $ep['name'] ?? '')) ?: 'Episodio', 0, 255),
            'description' => mb_substr((string) Http::input($body, 'description', ''), 0, 5000) ?: null,
            'still' => adm_safeImage(Http::input($body, 'still', '')),
            'status' => in_array(($body['status'] ?? ''), ['active', 'hidden'], true) ? $body['status'] : ($ep['status'] ?? 'active'),
            'manual_locked' => 1,
        ];
        if (array_key_exists('stream_url', $body)) {
            $data['stream_url'] = adm_safeStream((string) $body['stream_url']);
        }
        if ($id) {
            Db::update('episodes', $data, 'id = ?', [$id]);
            Db::q('UPDATE contents c SET c.episode_count = (SELECT COUNT(*) FROM episodes e WHERE e.series_id = c.id), c.season_count = (SELECT COUNT(DISTINCT season) FROM episodes e WHERE e.series_id = c.id) WHERE c.id = ?', [$ep['series_id']]);
            Http::ok(['message' => 'Episodio atualizado.']);
            return;
        }
        $seriesId = (int) Http::input($body, 'series_id', 0);
        if (!Db::val('SELECT id FROM contents WHERE id = ? AND type = "series"', [$seriesId])) {
            Http::fail('Serie invalida.', 422, 'validation');
        }
        $data['series_id'] = $seriesId;
        $data['stream_url'] = adm_safeStream((string) Http::input($body, 'stream_url', ''));
        $data['dedupe_key'] = md5('manual|' . $seriesId . '|s' . $data['season'] . 'e' . $data['episode'] . '|' . bin2hex(random_bytes(4)));
        $newId = Db::insert('episodes', $data);
        Db::q('UPDATE contents c SET c.episode_count = (SELECT COUNT(*) FROM episodes e WHERE e.series_id = c.id), c.season_count = (SELECT COUNT(DISTINCT season) FROM episodes e WHERE e.series_id = c.id) WHERE c.id = ?', [$seriesId]);
        Http::ok(['id' => $newId, 'message' => 'Episodio criado.']);
        return;
    }

    if ($path === 'episode/delete') {
        $id = (int) Http::input($body, 'id', 0);
        $ep = Db::one('SELECT * FROM episodes WHERE id = ?', [$id]);
        if (!$ep) {
            Http::fail('Episodio nao encontrado.', 404, 'not_found');
        }
        Db::q('DELETE FROM episodes WHERE id = ?', [$id]);
        Db::q('UPDATE contents c SET c.episode_count = (SELECT COUNT(*) FROM episodes e WHERE e.series_id = c.id), c.season_count = (SELECT COUNT(DISTINCT season) FROM episodes e WHERE e.series_id = c.id) WHERE c.id = ?', [$ep['series_id']]);
        Http::ok(['message' => 'Episodio excluido.']);
        return;
    }

    // ---------------- Categorias ----------------
    if ($path === 'categories/list') {
        $type = (string) ($_GET['type'] ?? '');
        if (in_array($type, ['movie', 'series', 'live'], true)) {
            $rows = Db::all(
                'SELECT cat.*, (SELECT COUNT(*) FROM contents c WHERE c.category_id = cat.id) AS total
                 FROM categories cat WHERE cat.type = ? ORDER BY cat.sort ASC, cat.name ASC',
                [$type]
            );
        } else {
            $rows = Db::all(
                'SELECT cat.*, (SELECT COUNT(*) FROM contents c WHERE c.category_id = cat.id) AS total
                 FROM categories cat ORDER BY cat.type ASC, cat.sort ASC, cat.name ASC'
            );
        }
        Http::ok($rows);
        return;
    }

    if ($path === 'category/save') {
        $id = (int) Http::input($body, 'id', 0);
        $name = trim((string) Http::input($body, 'name', ''));
        if ($name === '') {
            Http::fail('Informe o nome da categoria.', 422, 'validation');
        }
        $type = (string) Http::input($body, 'type', 'movie');
        if (!in_array($type, ['movie', 'series', 'live'], true)) {
            $type = 'movie';
        }
        $data = ['name' => mb_substr($name, 0, 120), 'slug' => M3U::normalize($name) ?: 'cat', 'sort' => (int) Http::input($body, 'sort', 50), 'is_custom' => 1];
        $data['slug'] = mb_substr($data['slug'], 0, 140);
        $dupe = Db::one('SELECT id FROM categories WHERE type = ? AND slug = ? AND id <> ?', [$type, $data['slug'], $id]);
        if ($dupe) {
            Http::fail('Ja existe uma categoria com esse nome.', 409, 'exists');
        }
        if ($id) {
            Db::update('categories', $data, 'id = ?', [$id]);
            Http::ok(['id' => $id, 'message' => 'Categoria atualizada.']);
            return;
        }
        $data['type'] = $type;
        $newId = Db::insert('categories', $data);
        Http::ok(['id' => $newId, 'message' => 'Categoria criada.']);
        return;
    }

    if ($path === 'category/delete') {
        $id = (int) Http::input($body, 'id', 0);
        Db::update('contents', ['category_id' => null], 'category_id = ?', [$id]);
        Db::q('DELETE FROM categories WHERE id = ?', [$id]);
        Http::ok(['message' => 'Categoria excluida. Os conteudos ficaram sem categoria.']);
        return;
    }

    // ---------------- Usuarios (superadmin) ----------------
    if (str_starts_with($path, 'users/')) {
        adm_superonly($user);
    }

    if ($path === 'users/list') {
        $q = trim((string) ($_GET['q'] ?? ''));
        $params = [];
        $where = '';
        if ($q !== '') {
            $where = 'WHERE u.name LIKE ? OR u.email LIKE ?';
            $params = ['%' . $q . '%', '%' . $q . '%'];
        }
        $rows = Db::all(
            "SELECT u.id, u.name, u.email, u.role, u.status, u.last_login_at, u.created_at,
                    (SELECT COUNT(*) FROM profiles p WHERE p.user_id = u.id) AS profiles_count
             FROM users u $where ORDER BY u.id ASC",
            $params
        );
        Http::ok($rows);
        return;
    }

    if ($path === 'users/get') {
        $id = (int) ($_GET['id'] ?? 0);
        $u = Db::one('SELECT id, name, email, role, status, last_login_at, created_at FROM users WHERE id = ?', [$id]);
        if (!$u) {
            Http::fail('Usuario nao encontrado.', 404, 'not_found');
        }
        $u['profiles'] = Db::all('SELECT id, name, avatar, is_kids, max_age FROM profiles WHERE user_id = ?', [$id]);
        Http::ok($u);
        return;
    }

    if ($path === 'users/save') {
        $id = (int) Http::input($body, 'id', 0);
        $name = trim((string) Http::input($body, 'name', ''));
        $email = Auth::validateEmail((string) Http::input($body, 'email', ''));
        $role = (string) Http::input($body, 'role', 'user');
        if (!in_array($role, ['superadmin', 'admin', 'user'], true)) {
            $role = 'user';
        }
        if ($name === '') {
            Http::fail('Informe o nome do usuario.', 422, 'validation');
        }
        $dupe = Db::one('SELECT id FROM users WHERE email = ? AND id <> ?', [$email, $id]);
        if ($dupe) {
            Http::fail('Ja existe um usuario com esse e-mail.', 409, 'exists');
        }
        if ($id) {
            $target = Db::one('SELECT * FROM users WHERE id = ?', [$id]);
            if (!$target) {
                Http::fail('Usuario nao encontrado.', 404, 'not_found');
            }
            if ($target['role'] === 'superadmin' && $role !== 'superadmin') {
                $count = (int) Db::val("SELECT COUNT(*) FROM users WHERE role='superadmin' AND status='active'");
                if ($count <= 1) {
                    Http::fail('E necessario manter ao menos um superadministrador ativo.', 422, 'validation');
                }
            }
            Db::update('users', ['name' => mb_substr($name, 0, 120), 'email' => $email, 'role' => $role], 'id = ?', [$id]);
            Http::ok(['id' => $id, 'message' => 'Usuario atualizado.']);
            return;
        }
        $password = Auth::validatePassword((string) Http::input($body, 'password', ''));
        $newId = Db::insert('users', [
            'name' => mb_substr($name, 0, 120),
            'email' => $email,
            'password_hash' => Auth::hash($password),
            'role' => $role,
            'status' => 'active',
        ]);
        Db::insert('profiles', ['user_id' => $newId, 'name' => 'Principal', 'avatar' => 'red']);
        Http::ok(['id' => $newId, 'message' => 'Usuario criado.']);
        return;
    }

    if ($path === 'users/toggle') {
        $id = (int) Http::input($body, 'id', 0);
        $target = Db::one('SELECT * FROM users WHERE id = ?', [$id]);
        if (!$target) {
            Http::fail('Usuario nao encontrado.', 404, 'not_found');
        }
        if ($id === (int) $user['id']) {
            Http::fail('Voce nao pode bloquear a propria conta.', 422, 'validation');
        }
        $new = $target['status'] === 'active' ? 'blocked' : 'active';
        Db::update('users', ['status' => $new], 'id = ?', [$id]);
        Http::ok(['status' => $new]);
        return;
    }

    if ($path === 'users/delete') {
        $id = (int) Http::input($body, 'id', 0);
        if ($id === (int) $user['id']) {
            Http::fail('Voce nao pode excluir a propria conta.', 422, 'validation');
        }
        $target = Db::one('SELECT * FROM users WHERE id = ?', [$id]);
        if (!$target) {
            Http::fail('Usuario nao encontrado.', 404, 'not_found');
        }
        if ($target['role'] === 'superadmin') {
            $count = (int) Db::val("SELECT COUNT(*) FROM users WHERE role='superadmin'");
            if ($count <= 1) {
                Http::fail('E necessario manter ao menos um superadministrador.', 422, 'validation');
            }
        }
        Db::q('DELETE FROM users WHERE id = ?', [$id]);
        Http::ok(['message' => 'Usuario excluido.']);
        return;
    }

    if ($path === 'users/reset-password') {
        $id = (int) Http::input($body, 'id', 0);
        $password = Auth::validatePassword((string) Http::input($body, 'password', ''));
        if (!Db::val('SELECT id FROM users WHERE id = ?', [$id])) {
            Http::fail('Usuario nao encontrado.', 404, 'not_found');
        }
        Db::update('users', ['password_hash' => Auth::hash($password)], 'id = ?', [$id]);
        Http::ok(['message' => 'Senha redefinida. Informe a nova senha ao usuario.']);
        return;
    }

    if ($path === 'users/profiles') {
        $userId = (int) ($_GET['user_id'] ?? 0);
        Http::ok(Db::all('SELECT id, name, avatar, is_kids, max_age, created_at FROM profiles WHERE user_id = ?', [$userId]));
        return;
    }

    // ---------------- Configuracoes (superadmin) ----------------
    if ($path === 'settings') {
        if ($method === 'GET') {
            $rows = Db::all('SELECT k, v FROM settings');
            $out = [];
            foreach ($rows as $r) {
                $out[$r['k']] = $r['v'];
            }
            // O App Secret nunca volta para o navegador. So informamos se ja existe.
            $fbSecretSet = trim((string) ($out['facebook_app_secret'] ?? '')) !== '';
            $gSecretSet = trim((string) ($out['google_client_secret'] ?? '')) !== '';
            $fcmSecretSet = trim((string) ($out['fcm_service_account_json'] ?? '')) !== '';
            // Segredos de Google/Facebook nunca voltam ao navegador. O JSON do
            // FCM volta apenas ao superadministrador para que o campo do painel
            // mostre o que ja esta gravado (sem isso parece que nao salvou).
            unset($out['facebook_app_secret'], $out['google_client_secret']);
            if (($user['role'] ?? '') !== 'superadmin') {
                unset($out['fcm_service_account_json']);
            }
            Http::ok([
                'settings' => $out,
                'intervals' => Config::get('intervals'),
                'dev' => (bool) Config::get('app.dev'),
                'facebook_redirect_uri' => FacebookAuth::redirectUri(),
                'facebook_secret_set' => $fbSecretSet,
                'google_secret_set' => $gSecretSet,
                'fcm_secret_set' => $fcmSecretSet,
            ]);
            return;
        }
        adm_superonly($user);

        // Valida o FCM antes de gravar: uma configuracao invalida nao pode
        // deixar o painel parcialmente salvo (enabled sem service account).
        $incomingSa = array_key_exists('fcm_service_account_json', $body)
            ? trim((string) $body['fcm_service_account_json'])
            : null;
        $savedSa = trim((string) Db::val('SELECT v FROM settings WHERE k = ?', ['fcm_service_account_json']));
        $saJson = ($incomingSa !== null && $incomingSa !== '') ? $incomingSa : $savedSa;
        $sa = $saJson !== '' ? json_decode($saJson, true) : null;
        $saValid = is_array($sa) && !empty($sa['client_email']) && !empty($sa['private_key']);
        if ($incomingSa !== null && $incomingSa !== '' && !$saValid) {
            Http::fail('JSON da conta de servico do Firebase invalido.', 422, 'validation');
        }
        $enableRequested = array_key_exists('fcm_enabled', $body)
            ? (!empty($body['fcm_enabled']) && $body['fcm_enabled'] !== '0')
            : FcmPush::enabled();
        if ($enableRequested && !$saValid) {
            Http::fail('Informe o JSON da conta de servico do Firebase antes de ativar as notificacoes.', 422, 'validation');
        }

        $allowed = [
            'site_name', 'kids_max_age', 'auto_sync_enabled', 'default_interval_hours',
            'ads_enabled', 'ads_provider', 'adsense_client_id', 'adsense_auto_code', 'adsense_banner_code', 'adsense_footer_code', 'adsense_in_article_code',
            'adsterra_banner_code', 'adsterra_footer_code', 'adsterra_popunder_code', 'adsterra_social_bar_code', 'adsterra_native_code', 'adsterra_smart_link_url',
            'hilltopads_banner_code', 'hilltopads_footer_code', 'hilltopads_mobile_banner_code',
            'ad_video_url', 'ad_image_url', 'ad_click_url', 'ad_skip_seconds',
            'google_login_enabled', 'google_client_id', 'google_client_secret',
            'facebook_login_enabled', 'facebook_app_id', 'facebook_app_secret',
            'trakt_enabled', 'trakt_client_id', 'trakt_cache_minutes',
            'fcm_enabled', 'fcm_project_id', 'fcm_service_account_json',
        ];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $body)) {
                $value = is_bool($body[$key]) ? ($body[$key] ? '1' : '0') : (string) $body[$key];
                if ($key === 'google_client_id' && $value !== '') {
                    if (!preg_match('/^[\w.\-]+\.apps\.googleusercontent\.com$/', $value)) {
                        Http::fail('O Client ID do Google deve terminar em .apps.googleusercontent.com.', 422, 'validation');
                    }
                }
                if ($key === 'facebook_app_id' && $value !== '' && !preg_match('/^\d{6,30}$/', $value)) {
                    Http::fail('O App ID do Facebook deve ter apenas numeros.', 422, 'validation');
                }
                // App Secret em branco mantem o segredo ja salvo.
                if ($key === 'facebook_app_secret' && trim($value) === '') {
                    continue;
                }
                if ($key === 'google_client_secret' && trim($value) === '') {
                    continue;
                }
                if ($key === 'fcm_service_account_json' && trim($value) === '') {
                    continue;
                }
                if ($key === 'trakt_client_id' && $value !== '' && !preg_match('/^[A-Za-z0-9_-]{10,80}$/', $value)) {
                    Http::fail('O Client ID da Trakt deve ter apenas letras, numeros, hifen e sublinhado.', 422, 'validation');
                }
                                if ($key === 'trakt_cache_minutes') {
                    $value = (string) max(5, min(1440, (int) $value));
                }
                if (in_array($key, ['auto_sync_enabled', 'ads_enabled', 'google_login_enabled', 'facebook_login_enabled', 'trakt_enabled', 'fcm_enabled'], true)) {
                    $value = !empty($body[$key]) && $body[$key] !== '0' ? '1' : '0';
                }
                if ($key === 'ad_skip_seconds') {
                    $value = (string) max(0, min(120, (int) $body[$key]));
                }
                if (str_starts_with($key, 'ad_') && $key !== 'ad_skip_seconds' && $value !== '') {
                    if ($key === 'ad_click_url' || $key === 'adsterra_smart_link_url' || str_starts_with($key, 'ad_video_url') || $key === 'ad_image_url') {
                        if (!preg_match('~^https?://~i', $value)) {
                            Http::fail('As URLs de anuncio devem ser http(s).', 422, 'validation');
                        }
                    }
                }
                if ($key === 'adsense_client_id' && $value !== '' && !preg_match('/^ca-pub-\d{10,20}$/i', $value)) {
                    Http::fail('O ID do AdSense deve ter o formato ca-pub-0000000000000000.', 422, 'validation');
                }
                if ($key === 'ads_provider' && $value !== '' && !in_array($value, ['adsterra', 'adsense', 'hilltopads'], true)) {
                    Http::fail('Plataforma de anuncios invalida.', 422, 'validation');
                }
                $maxLen = 255;
                if (str_ends_with($key, '_code') || $key === 'fcm_service_account_json') {
                    $maxLen = 65535;
                }
                Db::q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$key, mb_substr($value, 0, $maxLen)]);
            }
        }
        Http::ok(['message' => 'Configuracoes salvas.']);
        return;
    }

    // ---------------- Push notifications (FCM) ----------------
    if ($path === 'push/tokens' && $method === 'GET') {
        $count = (int) Db::val('SELECT COUNT(*) FROM push_tokens');
        $recent = Db::all('SELECT id, user_id, profile_id, platform, app_version, created_at, last_seen_at FROM push_tokens ORDER BY id DESC LIMIT 20');
        Http::ok([
            'count' => $count,
            'tokens' => $recent,
            'configured' => FcmPush::configured(),
            'enabled' => FcmPush::enabled(),
        ]);
        return;
    }

    if ($path === 'push/users' && $method === 'GET') {
        // Envio de push e permitido a qualquer administrador; so a configuracao
        // da conta de servico continua restrita ao superadministrador.
        $rows = Db::all(
            "SELECT u.id, u.name, u.email,
                    COUNT(t.id) AS devices,
                    MAX(t.last_seen_at) AS last_seen_at
             FROM users u
             JOIN push_tokens t ON t.user_id = u.id
             GROUP BY u.id, u.name, u.email
             ORDER BY u.name ASC, u.id ASC"
        );
        Http::ok($rows);
        return;
    }

    if (in_array($path, ['push/send', 'push/send-user'], true) && $method === 'POST') {
        $title = trim((string) Http::input($body, 'title', ''));
        $text = trim((string) Http::input($body, 'body', ''));
        $link = trim((string) Http::input($body, 'link', ''));
        $image = trim((string) Http::input($body, 'image', ''));
        $userId = (int) Http::input($body, 'user_id', 0);
        if ($title === '' || $text === '') {
            Http::fail('Titulo e texto sao obrigatorios.', 422, 'validation');
        }
        // Link pode ser uma URL ou uma rota interna do app (#/home, #/movies, ...).
        if ($link !== '' && !preg_match('~^(?:https?://|#/)~i', $link)) {
            Http::fail('Link invalido.', 422, 'validation');
        }
        if ($image !== '' && !preg_match('~^https?://~i', $image)) {
            Http::fail('Imagem invalida.', 422, 'validation');
        }
        try {
            if ($path === 'push/send-user') {
                if ($userId <= 0) {
                    Http::fail('Selecione um usuario.', 422, 'validation');
                }
                $result = FcmPush::sendToUser($userId, $title, $text, $link, $image);
            } else {
                $result = FcmPush::sendBroadcast($title, $text, $link, $image);
            }
        } catch (Throwable $e) {
            Http::fail($e->getMessage(), 502, 'fcm');
        }
        Http::ok(array_merge(['message' => 'Notificacao enviada.'], $result));
        return;
    }

    // ---------------- Integracao Trakt (titulos em alta) ----------------
    if ($path === 'trakt/test' && $method === 'POST') {
        adm_superonly($user);
        $clientId = trim((string) Http::input($body, 'client_id', ''));
        try {
            Http::ok(Trakt::test($clientId !== '' ? $clientId : null));
        } catch (Throwable $e) {
            Http::fail($e->getMessage(), 502, 'upstream');
        }
        return;
    }

    if ($path === 'trakt/refresh' && $method === 'POST') {
        adm_superonly($user);
        Trakt::flush();
        Http::ok(['message' => 'Lista em alta da Trakt atualizada.']);
        return;
    }

    // ---------------- E-mail: SMTP e boas-vindas ----------------
    if (str_starts_with($path, 'email/')) {
        $sub = substr($path, 6);

        if ($sub === 'config' && $method === 'GET') {
            $out = [
                'smtp_enabled' => Mailer::setting('smtp_enabled', '0'),
                'smtp_host' => Mailer::setting('smtp_host'),
                'smtp_port' => Mailer::setting('smtp_port', '587'),
                'smtp_secure' => Mailer::setting('smtp_secure', 'tls'),
                'smtp_user' => Mailer::setting('smtp_user'),
                'smtp_from_email' => Mailer::setting('smtp_from_email'),
                'smtp_from_name' => Mailer::setting('smtp_from_name', 'RECFLIX'),
                'site_url' => Mailer::setting('site_url'),
                'has_password' => Mailer::setting('smtp_pass') !== '',
                'ready' => Mailer::ready(),
                'subject' => Mailer::subject(),
                'body' => Mailer::body(),
                'default_body' => Mailer::DEFAULT_BODY,
                'login_url' => Mailer::loginUrl(),
                'logo_url' => Mailer::logoUrl(),
            ];
            Http::ok($out);
            return;
        }

        if ($sub === 'config' && $method === 'POST') {
            adm_superonly($user);
            $email = trim((string) Http::input($body, 'smtp_from_email', ''));
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                Http::fail('O e-mail do remetente e invalido.', 422, 'validation');
            }
            $site = trim((string) Http::input($body, 'site_url', ''));
            if ($site !== '' && !preg_match('~^https?://~i', $site)) {
                Http::fail('A URL do site deve comecar com http:// ou https://.', 422, 'validation');
            }
            $secure = (string) Http::input($body, 'smtp_secure', 'tls');
            if (!in_array($secure, ['tls', 'ssl', 'none'], true)) {
                $secure = 'tls';
            }
            $port = max(1, min(65535, (int) Http::input($body, 'smtp_port', 587)));
            Mailer::save('smtp_enabled', !empty($body['smtp_enabled']) && $body['smtp_enabled'] !== '0' ? '1' : '0');
            Mailer::save('smtp_host', mb_substr(trim((string) Http::input($body, 'smtp_host', '')), 0, 190));
            Mailer::save('smtp_port', (string) $port);
            Mailer::save('smtp_secure', $secure);
            Mailer::save('smtp_user', mb_substr(trim((string) Http::input($body, 'smtp_user', '')), 0, 190));
            Mailer::save('smtp_from_email', $email);
            Mailer::save('smtp_from_name', mb_substr(trim((string) Http::input($body, 'smtp_from_name', 'RECFLIX')) ?: 'RECFLIX', 0, 120));
            Mailer::save('site_url', mb_substr(rtrim($site, '/'), 0, 190));
            if (array_key_exists('smtp_pass', $body) && (string) $body['smtp_pass'] !== '') {
                Mailer::save('smtp_pass', (string) $body['smtp_pass']);
            }
            if (array_key_exists('subject', $body)) {
                $subject = trim((string) $body['subject']);
                Mailer::save('welcome_email_subject', $subject !== '' ? mb_substr($subject, 0, 190) : Mailer::DEFAULT_SUBJECT);
            }
            if (array_key_exists('body', $body)) {
                $html = trim((string) $body['body']);
                Mailer::save('welcome_email_body', $html !== '' ? $html : Mailer::DEFAULT_BODY);
            }
            Http::ok(['message' => 'Configuracao de e-mail salva.', 'ready' => Mailer::ready()]);
            return;
        }

        if ($sub === 'test' && $method === 'POST') {
            adm_superonly($user);
            $to = trim((string) Http::input($body, 'to', ''));
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
                Http::fail('Informe um e-mail de destino valido.', 422, 'validation');
            }
            $res = Mailer::test($to);
            if (!$res['ok']) {
                Http::fail($res['message'], 422, 'smtp');
            }
            Http::ok(['message' => $res['message']]);
            return;
        }

        if ($sub === 'preview') {
            $html = trim((string) Http::input($body, 'body', ''));
            if ($html === '') {
                $html = Mailer::body();
            }
            $sample = Mailer::fill($html, [
                'nome' => 'Maria Silva',
                'email' => 'maria@exemplo.com',
                'senha' => 'SenhaExemplo2026',
                'link_login' => htmlspecialchars(Mailer::loginUrl(), ENT_QUOTES, 'UTF-8'),
                'site' => htmlspecialchars(Mailer::setting('site_name', 'RECFLIX'), ENT_QUOTES, 'UTF-8'),
            ]);
            Http::ok(['html' => Mailer::wrap($sample)]);
            return;
        }

        Http::fail('Acao de e-mail desconhecida.', 404, 'not_found');
        return;
    }

    // ---------------- Integracao TMDB ----------------
    if (str_starts_with($path, 'tmdb/')) {
        $sub = substr($path, 5);

        if ($sub === 'config' && $method === 'GET') {
            $out = [
                'tmdb_enabled' => Tmdb::setting('tmdb_enabled', '1'),
                'tmdb_auto_sync' => Tmdb::setting('tmdb_auto_sync', '0'),
                'tmdb_language' => Tmdb::language(),
                'tmdb_cache_days' => Tmdb::setting('tmdb_cache_days', '30'),
                'tmdb_auto_interval_minutes' => Tmdb::setting('tmdb_auto_interval_minutes', '15'),
                'tvmaze_enabled' => Tvmaze::setting('tvmaze_enabled', '1'),
                'configured' => Tmdb::configured(),
                'token_hint' => Tmdb::configured() ? '••••' . substr(Tmdb::token(), -4) : '',
            ];
            Http::ok($out);
            return;
        }

        if ($sub === 'config' && $method === 'POST') {
            adm_superonly($user);
            if (array_key_exists('token', $body)) {
                $token = trim((string) $body['token']);
                if ($token !== '') {
                    if (strlen($token) < 20) {
                        Http::fail('A credencial do TMDB parece invalida. Cole a API Key ou o Read Access Token completo.', 422, 'validation');
                    }
                    Db::q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', ['tmdb_token', mb_substr($token, 0, 500)]);
                }
            }
            $toggle = ['tmdb_enabled', 'tmdb_auto_sync', 'tvmaze_enabled'];
            foreach ($toggle as $key) {
                if (array_key_exists($key, $body)) {
                    $value = !empty($body[$key]) && $body[$key] !== '0' ? '1' : '0';
                    Db::q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$key, $value]);
                }
            }
            if (array_key_exists('language', $body)) {
                $lang = (string) $body['language'];
                if (!in_array($lang, ['pt-BR', 'en-US', 'es-ES'], true)) {
                    $lang = 'pt-BR';
                }
                Db::q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', ['tmdb_language', $lang]);
            }
            $numbers = [
                'cache_days' => ['tmdb_cache_days', 1, 365],
                'auto_interval_minutes' => ['tmdb_auto_interval_minutes', 5, 1440],
            ];
            foreach ($numbers as $field => [$key, $min, $max]) {
                if (array_key_exists($field, $body)) {
                    $value = max($min, min($max, (int) $body[$field]));
                    Db::q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$key, (string) $value]);
                }
            }
            Http::ok(['message' => 'Integracao TMDB/TVmaze atualizada.']);
            return;
        }

        if ($sub === 'test' && $method === 'POST') {
            adm_superonly($user);
            $token = trim((string) Http::input($body, 'token', ''));
            Http::ok(Tmdb::test($token !== '' ? $token : null));
            return;
        }

        if ($sub === 'tvmaze-test' && $method === 'POST') {
            adm_superonly($user);
            try {
                Http::ok(Tvmaze::test());
            } catch (Throwable $e) {
                Http::fail('TVmaze indisponivel: ' . $e->getMessage(), 502, 'upstream');
            }
            return;
        }

        if ($sub === 'stats' && $method === 'GET') {
            Http::ok(Tmdb::stats());
            return;
        }

        if ($sub === 'items' && $method === 'GET') {
            $tab = (string) ($_GET['tab'] ?? 'matched');
            $q = trim((string) ($_GET['q'] ?? ''));
            $res = Tmdb::items($tab === 'unmatched' ? 'unmatched' : 'matched', $q, (int) ($_GET['page'] ?? 1), (int) ($_GET['per_page'] ?? 25));
            Http::ok($res);
            return;
        }

        if ($sub === 'errors' && $method === 'GET') {
            Http::ok(Tmdb::errors());
            return;
        }

        if ($sub === 'search' && $method === 'GET') {
            $q = trim((string) ($_GET['q'] ?? ''));
            if (mb_strlen($q) < 2) {
                Http::ok([]);
                return;
            }
            $type = (string) ($_GET['type'] ?? 'movie');
            Http::ok(Tmdb::searchList($q, $type === 'series' ? 'series' : 'movie'));
            return;
        }

        if ($sub === 'match' && $method === 'POST') {
            adm_superonly($user);
            $contentId = (int) Http::input($body, 'content_id', 0);
            $tmdbId = (int) Http::input($body, 'tmdb_id', 0);
            if ($contentId <= 0 || $tmdbId <= 0) {
                Http::fail('Informe o conteudo e o titulo do TMDB.', 422, 'validation');
            }
            Http::ok(Tmdb::manualMatch($contentId, $tmdbId, (string) Http::input($body, 'media_type', 'movie')));
            return;
        }

        if ($sub === 'unmatch' && $method === 'POST') {
            adm_superonly($user);
            Http::ok(Tmdb::unmatch((int) Http::input($body, 'content_id', 0)));
            return;
        }

        if ($sub === 'enrich' && $method === 'POST') {
            adm_superonly($user);
            $contentId = (int) Http::input($body, 'content_id', 0);
            $force = !empty($body['force']);
            $result = Tmdb::enrich($contentId, $force);
            Cache::flush();
            Http::ok($result);
            return;
        }

        if ($sub === 'batch' && $method === 'POST') {
            adm_superonly($user);
            if (!Tmdb::enabled()) {
                Http::fail('Ative a integracao e configure a credencial do TMDB antes de processar.', 422, 'validation');
            }
            $limit = max(1, min(20, (int) Http::input($body, 'limit', 5)));
            $lockFile = RECFLIX_LOCKS . '/tmdb_batch.lock';
            $lock = @fopen($lockFile, 'c');
            if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
                Http::fail('Ja existe um processamento TMDB em andamento.', 409, 'busy');
            }
            try {
                $rows = Db::all(
                    "SELECT c.id FROM contents c LEFT JOIN tmdb_meta m ON m.content_id = c.id
                     WHERE c.type IN ('movie','series') AND c.status = 'active' AND m.content_id IS NULL
                     ORDER BY c.views_count DESC, c.id ASC LIMIT $limit"
                );
                $matched = 0;
                $failed = 0;
                $errors = [];
                foreach ($rows as $row) {
                    $res = Tmdb::enrich((int) $row['id'], true);
                    if ($res['status'] === 'matched') {
                        $matched++;
                    } elseif ($res['status'] === 'error' || $res['status'] === 'not_found') {
                        $failed++;
                        if (count($errors) < 5) {
                            $errors[] = $res['message'];
                        }
                    }
                }
                Cache::flush();
                Http::ok([
                    'processed' => count($rows),
                    'matched' => $matched,
                    'failed' => $failed,
                    'errors' => $errors,
                    'message' => count($rows) === 0 ? 'Nenhum titulo pendente encontrado.' : 'Processados ' . count($rows) . ' titulo(s): ' . $matched . ' com correspondencia.',
                ]);
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
            return;
        }

        Http::fail('Acao TMDB nao encontrada.', 404, 'not_found');
    }

    // ---------------- Planos e assinaturas ----------------
    if ($path === 'plans/list') {
        $rows = Db::all(
            "SELECT p.*,
                    (SELECT COUNT(*) FROM subscriptions s WHERE s.plan_id = p.id AND s.status = 'pending') AS pending_count,
                    (SELECT COUNT(*) FROM subscriptions s WHERE s.plan_id = p.id AND s.status = 'active' AND (s.expires_at IS NULL OR s.expires_at > NOW())) AS active_count
             FROM plans p ORDER BY p.sort ASC, p.price ASC, p.id ASC"
        );
        foreach ($rows as &$r) {
            $r['benefits'] = (string) $r['benefits'];
            $r['price'] = (float) $r['price'];
            $r['period_label'] = Plans::periodLabel((int) $r['period_days']);
        }
        unset($r);
        Http::ok($rows);
        return;
    }

    if ($path === 'plans/save') {
        $id = (int) Http::input($body, 'id', 0);
        $name = trim((string) Http::input($body, 'name', ''));
        if ($name === '') {
            Http::fail('Informe o nome do plano.', 422, 'validation');
        }
        $existing = $id ? Db::one('SELECT * FROM plans WHERE id = ?', [$id]) : null;
        if ($id && !$existing) {
            Http::fail('Plano nao encontrado.', 404, 'not_found');
        }
        $price = max(0, (float) Http::input($body, 'price', 0));
        $code = $existing ? $existing['code'] : preg_replace('/[^a-z0-9_]+/', '_', strtolower((string) Http::input($body, 'code', 'plan' . random_int(100, 999))));
        if ($code === 'free') {
            $price = 0;
        } elseif ($price <= 0) {
            Http::fail('Planos pagos devem ter valor maior que zero.', 422, 'validation');
        }
        $dupe = Db::one('SELECT id FROM plans WHERE code = ? AND id <> ?', [$code, $id]);
        if ($dupe) {
            Http::fail('Ja existe um plano com esse identificador.', 409, 'exists');
        }
        $data = [
            'name' => mb_substr($name, 0, 120),
            'description' => mb_substr(trim((string) Http::input($body, 'description', '')), 0, 500) ?: null,
            'price' => number_format($price, 2, '.', ''),
            'period_days' => max(0, min(3650, (int) Http::input($body, 'period_days', 30))),
            'benefits' => mb_substr((string) Http::input($body, 'benefits', ''), 0, 4000) ?: null,
            'show_ads' => !empty($body['show_ads']) ? 1 : 0,
            'is_active' => !isset($body['is_active']) || !empty($body['is_active']) ? 1 : 0,
            'sort' => max(0, min(999, (int) Http::input($body, 'sort', 50))),
        ];
        if ($existing) {
            Db::update('plans', $data, 'id = ?', [$id]);
            Http::ok(['id' => $id, 'message' => 'Plano atualizado.']);
            return;
        }
        $data['code'] = $code;
        $newId = Db::insert('plans', $data);
        Http::ok(['id' => $newId, 'message' => 'Plano criado.']);
        return;
    }

    if ($path === 'plans/delete') {
        $id = (int) Http::input($body, 'id', 0);
        $plan = Db::one('SELECT * FROM plans WHERE id = ?', [$id]);
        if (!$plan) {
            Http::fail('Plano nao encontrado.', 404, 'not_found');
        }
        if ($plan['code'] === 'free') {
            Http::fail('O plano gratuito nao pode ser excluido. Desative-o se necessario.', 422, 'validation');
        }
        $count = (int) Db::val('SELECT COUNT(*) FROM subscriptions WHERE plan_id = ?', [$id]);
        if ($count > 0) {
            Http::fail('Este plano tem assinaturas vinculadas. Desative-o em vez de excluir.', 409, 'exists');
        }
        Db::q('DELETE FROM plans WHERE id = ?', [$id]);
        Http::ok(['message' => 'Plano excluido.']);
        return;
    }

    if ($path === 'subscriptions/list') {
        $rows = Db::all(
            "SELECT u.id AS user_id, u.name, u.email, u.status AS user_status, u.created_at AS user_created,
                    s.id AS subscription_id, s.status AS subscription_status, s.started_at, s.expires_at,
                    p.name AS plan_name, p.price, p.period_days
             FROM users u
             LEFT JOIN subscriptions s ON s.id = (
                SELECT s2.id FROM subscriptions s2
                WHERE s2.user_id = u.id AND (s2.status = 'pending' OR s2.status = 'active')
                ORDER BY (s2.status = 'active') DESC, s2.id DESC LIMIT 1
             )
             LEFT JOIN plans p ON p.id = s.plan_id
             ORDER BY u.id ASC LIMIT 500"
        );
        $free = Plans::free();
        foreach ($rows as &$r) {
            $r['is_paid'] = $r['subscription_status'] === 'active' && $r['price'] !== null && (float) $r['price'] > 0;
            $r['effective_plan'] = $r['is_paid'] ? $r['plan_name'] : ($free['name'] ?? 'Gratuito');
            $r['price'] = $r['price'] !== null ? (float) $r['price'] : 0.0;
        }
        unset($r);
        Http::ok($rows);
        return;
    }

    if ($path === 'subscriptions/set') {
        $id = (int) Http::input($body, 'id', 0);
        $action = (string) Http::input($body, 'action', 'activate');
        $sub = Db::one('SELECT s.*, p.period_days, p.name AS plan_name FROM subscriptions s JOIN plans p ON p.id = s.plan_id WHERE s.id = ?', [$id]);
        if (!$sub) {
            Http::fail('Assinatura nao encontrada.', 404, 'not_found');
        }
        if ($action === 'activate') {
            $days = (int) $sub['period_days'];
            if ($days <= 0) {
                Http::fail('Defina o periodo de validade do plano antes de ativar.', 422, 'validation');
            }
            Db::q("UPDATE subscriptions SET status = 'expired' WHERE user_id = ? AND id <> ? AND status = 'active'", [$sub['user_id'], $id]);
            Db::update('subscriptions', [
                'status' => 'active',
                'started_at' => date('Y-m-d H:i:s'),
                'expires_at' => date('Y-m-d H:i:s', strtotime('+' . $days . ' days')),
            ], 'id = ?', [$id]);
            Auth::log(null, 'info', "Assinatura ativada: usuario {$sub['user_id']} / plano {$sub['plan_name']}");
            Http::ok(['message' => 'Assinatura ativada por ' . $days . ' dias.']);
            return;
        }
        if ($action === 'cancel') {
            Db::update('subscriptions', ['status' => 'canceled'], 'id = ?', [$id]);
            Http::ok(['message' => 'Assinatura cancelada.']);
            return;
        }
        Http::fail('Acao invalida.', 422, 'validation');
        return;
    }

    // ---------------- Pagamento Mercado Pago ----------------
    if (str_starts_with($path, 'payment/')) {
        $sub = substr($path, 8);

        if ($sub === 'config' && $method === 'GET') {
            $out = [
                'mp_environment' => MercadoPago::environment(),
                'mp_public_key' => MercadoPago::publicKey(),
                'mp_client_id' => MercadoPago::setting('mp_client_id'),
                'mp_webhook_url' => MercadoPago::webhookUrl(),
                'mp_webhook_secret' => MercadoPago::webhookSecret() !== '' ? '••••' : '',
                'configured' => MercadoPago::configured(),
                'access_token_hint' => MercadoPago::configured() ? '••••' . substr(MercadoPago::accessToken(), -4) : '',
                'client_secret_hint' => MercadoPago::setting('mp_client_secret') !== '' ? '••••' : '',
            ];
            Http::ok($out);
            return;
        }

        if ($sub === 'config' && $method === 'POST') {
            adm_superonly($user);
            $secretFields = ['mp_access_token', 'mp_client_secret'];
            $allowed = [
                'mp_access_token', 'mp_public_key', 'mp_client_id', 'mp_client_secret',
                'mp_environment', 'mp_webhook_url', 'mp_webhook_secret',
            ];
            foreach ($allowed as $key) {
                if (!array_key_exists($key, $body)) {
                    continue;
                }
                $value = trim((string) $body[$key]);
                if (in_array($key, $secretFields, true) && $value === '') {
                    // Campo vazio mantem o valor atual (nao apaga segredo).
                    continue;
                }
                if ($key === 'mp_environment') {
                    $value = $value === 'production' ? 'production' : 'test';
                }
                if (in_array($key, ['mp_access_token', 'mp_public_key', 'mp_client_id', 'mp_client_secret', 'mp_webhook_url', 'mp_webhook_secret'], true)) {
                    $value = mb_substr($value, 0, 500);
                }
                Db::q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$key, $value]);
            }
            Http::ok(['message' => 'Configuracao de pagamento atualizada.']);
            return;
        }

        if ($sub === 'test' && $method === 'POST') {
            adm_superonly($user);
            $token = trim((string) Http::input($body, 'token', ''));
            try {
                Http::ok(MercadoPago::test($token !== '' ? $token : null));
            } catch (Throwable $e) {
                Http::fail('Falha na conexao: ' . $e->getMessage(), 502, 'upstream');
            }
            return;
        }

        // Historico de pagamentos para o admin.
        if ($sub === 'payments' && $method === 'GET') {
            $status = (string) ($_GET['status'] ?? '');
            $where = [];
            $params = [];
            if (in_array($status, ['pending', 'approved', 'rejected', 'cancelled', 'refunded'], true)) {
                $where[] = 'p.status = ?';
                $params[] = $status;
            }
            $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
            $rows = Db::all(
                "SELECT p.*, u.name AS user_name, u.email AS user_email, pl.name AS plan_name
                 FROM payments p
                 JOIN users u ON u.id = p.user_id
                 JOIN plans pl ON pl.id = p.plan_id
                 $whereSql
                 ORDER BY p.id DESC LIMIT 200",
                $params
            );
            Http::ok($rows);
            return;
        }

        // Ajuste manual de assinatura com auditoria.
        if ($sub === 'subscription/adjust' && $method === 'POST') {
            adm_superonly($user);
            $userId = (int) Http::input($body, 'user_id', 0);
            $planId = (int) Http::input($body, 'plan_id', 0);
            $days = (int) Http::input($body, 'days', 0);
            $action = (string) Http::input($body, 'action', 'activate');
            if ($userId <= 0) {
                Http::fail('Usuario invalido.', 422, 'validation');
            }
            if ($action === 'activate') {
                if ($planId <= 0) {
                    Http::fail('Plano invalido.', 422, 'validation');
                }
                $plan = Db::one('SELECT * FROM plans WHERE id = ?', [$planId]);
                if (!$plan) {
                    Http::fail('Plano nao encontrado.', 404, 'not_found');
                }
                $period = $days > 0 ? $days : (int) $plan['period_days'];
                if ($period <= 0) {
                    Http::fail('Defina o periodo de validade.', 422, 'validation');
                }
                Db::q("UPDATE subscriptions SET status = 'expired' WHERE user_id = ? AND status = 'active'", [$userId]);
                $subId = Db::insert('subscriptions', [
                    'user_id' => $userId,
                    'plan_id' => $planId,
                    'status' => 'active',
                    'started_at' => date('Y-m-d H:i:s'),
                    'expires_at' => date('Y-m-d H:i:s', strtotime('+' . $period . ' days')),
                ]);
                Db::insert('audit_log', [
                    'user_id' => $userId,
                    'admin_id' => (int) $user['id'],
                    'action' => 'manual_subscription_adjust',
                    'entity' => 'subscription',
                    'entity_id' => $subId,
                    'details' => json_encode(['plan_id' => $planId, 'days' => $period, 'by' => $user['email']], JSON_UNESCAPED_UNICODE),
                ]);
                Http::ok(['message' => 'Assinatura ajustada por ' . $period . ' dias.']);
                return;
            }
            if ($action === 'cancel') {
                Db::q("UPDATE subscriptions SET status = 'canceled' WHERE user_id = ? AND status IN ('active','pending')", [$userId]);
                Db::insert('audit_log', [
                    'user_id' => $userId,
                    'admin_id' => (int) $user['id'],
                    'action' => 'manual_subscription_cancel',
                    'entity' => 'user',
                    'entity_id' => $userId,
                    'details' => json_encode(['by' => $user['email']], JSON_UNESCAPED_UNICODE),
                ]);
                Http::ok(['message' => 'Assinaturas canceladas.']);
                return;
            }
            Http::fail('Acao invalida.', 422, 'validation');
            return;
        }

        Http::fail('Acao de pagamento nao encontrada.', 404, 'not_found');
    }

    // ---------------- Privacidade (superadmin) ----------------
    if (str_starts_with($path, 'privacy/')) {
        $sub = substr($path, 8);
        if ($sub === 'config' && $method === 'GET') {
            $keys = ['privacy_company_name','privacy_app_name','privacy_contact_email','privacy_privacy_email','privacy_address','privacy_published_at','privacy_updated_at','privacy_version'];
            $out = [];
            foreach ($keys as $k) {
                $out[$k] = (string) (Db::val('SELECT v FROM settings WHERE k = ?', [$k]) ?? '');
            }
            Http::ok($out);
            return;
        }
        if ($sub === 'config' && $method === 'POST') {
            adm_superonly($user);
            $allowed = ['privacy_company_name','privacy_app_name','privacy_contact_email','privacy_privacy_email','privacy_address','privacy_published_at','privacy_updated_at','privacy_version'];
            foreach ($allowed as $key) {
                if (array_key_exists($key, $body)) {
                    $value = trim((string) $body[$key]);
                    Db::q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$key, mb_substr($value, 0, 500)]);
                }
            }
            Http::ok(['message' => 'Configuracoes de privacidade salvas.']);
            return;
        }
        Http::fail('Acao de privacidade nao encontrada.', 404, 'not_found');
    }

    // ---------------- Exclusoes de conta (auditoria) ----------------
    if ($path === 'deletions/list') {
        $rows = Db::all('SELECT * FROM account_deletion_requests ORDER BY id DESC LIMIT 200');
        Http::ok($rows);
        return;
    }

    // ---------------- Google Play Billing (superadmin) ----------------
    if (str_starts_with($path, 'googleplay/')) {
        $sub = substr($path, 11);
        if ($sub === 'config' && $method === 'GET') {
            $keys = ['gp_billing_enabled','gp_app_name','gp_package_name','gp_project_id','gp_service_account_json','gp_rtdn_topic','gp_last_communication','gp_last_test_result','gp_last_error','gp_status'];
            $out = [];
            foreach ($keys as $k) {
                $out[$k] = (string) (Db::val('SELECT v FROM settings WHERE k = ?', [$k]) ?? '');
            }
            $out['configured'] = GooglePlay::configured();
            $out['enabled'] = GooglePlay::enabled();
            // Nao expor segredo completo.
            if ($out['gp_service_account_json'] !== '') {
                $sa = json_decode($out['gp_service_account_json'], true);
                $out['gp_service_account_hint'] = is_array($sa) ? ($sa['client_email'] ?? '') : '';
                $out['gp_service_account_json'] = '';
            } else {
                $out['gp_service_account_hint'] = '';
            }
            Http::ok($out);
            return;
        }
        if ($sub === 'config' && $method === 'POST') {
            adm_superonly($user);
            $allowed = ['gp_billing_enabled','gp_app_name','gp_package_name','gp_project_id','gp_service_account_json','gp_rtdn_topic'];
            foreach ($allowed as $key) {
                if (!array_key_exists($key, $body)) continue;
                $value = trim((string) $body[$key]);
                if ($key === 'gp_billing_enabled') {
                    $value = !empty($body[$key]) && $body[$key] !== '0' ? '1' : '0';
                }
                if ($key === 'gp_service_account_json' && $value === '') {
                    // mantem atual
                    continue;
                }
                Db::q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$key, mb_substr($value, 0, 60000)]);
            }
            Http::ok(['message' => 'Configuracao do Google Play Billing salva.']);
            return;
        }
        if ($sub === 'test' && $method === 'POST') {
            adm_superonly($user);
            $json = trim((string) Http::input($body, 'service_account_json', ''));
            try {
                $res = GooglePlay::test($json !== '' ? $json : null);
                Http::ok($res);
            } catch (Throwable $e) {
                Http::fail($e->getMessage(), 502, 'upstream');
            }
            return;
        }
        if ($sub === 'products/list' && $method === 'GET') {
            $rows = Db::all('SELECT gp.*, p.name AS plan_name, p.code AS plan_code FROM google_play_products gp LEFT JOIN plans p ON p.id = gp.plan_id ORDER BY gp.sort_order ASC, gp.id ASC');
            Http::ok($rows);
            return;
        }
        if ($sub === 'products/save' && $method === 'POST') {
            adm_superonly($user);
            $id = (int) Http::input($body, 'id', 0);
            $productId = trim((string) Http::input($body, 'product_id', ''));
            if ($productId === '') {
                Http::fail('Informe o Product ID.', 422, 'validation');
            }
            $planId = (int) Http::input($body, 'plan_id', 0);
            $data = [
                'plan_id' => $planId > 0 ? $planId : null,
                'product_id' => mb_substr($productId, 0, 190),
                'base_plan_id' => trim((string) Http::input($body, 'base_plan_id', '')) ?: null,
                'offer_id' => trim((string) Http::input($body, 'offer_id', '')) ?: null,
                'billing_period' => trim((string) Http::input($body, 'billing_period', '')) ?: null,
                'reference_price' => Http::input($body, 'reference_price', null),
                'description' => mb_substr(trim((string) Http::input($body, 'description', '')), 0, 500) ?: null,
                'is_active' => !isset($body['is_active']) || !empty($body['is_active']) ? 1 : 0,
                'sort_order' => max(0, min(999, (int) Http::input($body, 'sort_order', 50))),
            ];
            if ($data['reference_price'] !== null && $data['reference_price'] !== '') {
                $data['reference_price'] = number_format((float) $data['reference_price'], 2, '.', '');
            } else {
                $data['reference_price'] = null;
            }
            if ($id) {
                Db::update('google_play_products', $data, 'id = ?', [$id]);
                Http::ok(['id' => $id, 'message' => 'Produto atualizado.']);
                return;
            }
            $newId = Db::insert('google_play_products', $data);
            Http::ok(['id' => $newId, 'message' => 'Produto criado.']);
            return;
        }
        if ($sub === 'products/delete' && $method === 'POST') {
            adm_superonly($user);
            $id = (int) Http::input($body, 'id', 0);
            Db::q('DELETE FROM google_play_products WHERE id = ?', [$id]);
            Http::ok(['message' => 'Produto removido.']);
            return;
        }
        Http::fail('Acao Google Play nao encontrada.', 404, 'not_found');
    }

    Http::fail('Acao administrativa nao encontrada.', 404, 'not_found');
}

function self_sort(string $name): string
{
    $n = M3U::normalize($name);
    $n = preg_replace('/^(o|a|os|as|the|an)\s+/', '', $n);
    return (string) $n;
}
