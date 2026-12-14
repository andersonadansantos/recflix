<?php
/**
 * Teste HTTP ponta a ponta (requer Apache ativo em http://127.0.0.1).
 * Cria dados temporarios e remove ao final.
 * Uso: php bin/dev_http_test.php
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
require_once dirname(__DIR__) . '/app/bootstrap.php';

$base = 'http://127.0.0.1/recflix/api.php';
$fails = 0;
$pass = 0;

function check(string $label, bool $cond, $detail = null): void
{
    global $fails, $pass;
    if ($cond) {
        $pass++;
        echo "OK   - $label\n";
    } else {
        $fails++;
        echo "FALHA - $label" . ($detail !== null ? ' [' . (is_scalar($detail) ? $detail : json_encode($detail, JSON_UNESCAPED_UNICODE)) . ']' : '') . "\n";
    }
}

class Client
{
    public string $jar;
    public string $csrf = '';
    public function __construct()
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'rfjar');
    }
    public function __destruct()
    {
        @unlink($this->jar);
    }
    public function call(string $action, string $method = 'GET', array $data = null, array $params = []): array
    {
        global $base;
        $url = $base . '?action=' . rawurlencode($action);
        foreach ($params as $k => $v) {
            if ($v !== null && $v !== '') {
                $url .= '&' . rawurlencode($k) . '=' . rawurlencode((string) $v);
            }
        }
        $ch = curl_init($url);
        $headers = ['Accept: application/json'];
        if ($this->csrf !== '') {
            $headers[] = 'X-CSRF-Token: ' . $this->csrf;
        }
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_COOKIEJAR => $this->jar,
            CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => false,
        ];
        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = json_encode($data ?: new stdClass());
            $headers[] = 'Content-Type: application/json';
        }
        $opts[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        $json = json_decode((string) $body, true);
        return ['status' => $status, 'json' => $json, 'raw' => $body, 'error' => $err];
    }
    public function syncCsrf(): void
    {
        $r = $this->call('auth/status');
        if (!empty($r['json']['data']['csrf'])) {
            $this->csrf = $r['json']['data']['csrf'];
        }
    }
}

$admin = new Client();
$r = $admin->call('auth/status');
check('auth/status responde 200', $r['status'] === 200 && !empty($r['json']['ok']), $r['raw']);
$admin->csrf = $r['json']['data']['csrf'] ?? '';
check('csrf gerado', strlen($admin->csrf) > 20);

$r = $admin->call('home');
check('catalogo permite visitante (200)', $r['status'] === 200 && ($r['json']['data']['guest'] ?? false) === true, $r['raw']);

$r = $admin->call('auth/login', 'POST', ['email' => 'admin@recflix.com.br', 'password' => 'errada']);
check('login invalido retorna 401', $r['status'] === 401, $r['status']);

$r = $admin->call('auth/login', 'POST', ['email' => 'admin@recflix.local', 'password' => 'Recflix@2026']);
check('login admin OK', $r['status'] === 200 && !empty($r['json']['ok']), $r['raw']);
$admin->csrf = $r['json']['data']['csrf'] ?? $admin->csrf;

$r = $admin->call('home');
check('home sem perfil selecionado retorna vazio', $r['status'] === 200 && ($r['json']['data']['profile'] ?? null) === null && empty($r['json']['data']['rows']), $r['raw']);

$r = $admin->call('profiles/list');
$profileId = $r['json']['data'][0]['id'] ?? 0;
check('admin possui perfil', $profileId > 0);

$r = $admin->call('profiles/select', 'POST', ['id' => $profileId]);
check('selecao de perfil OK', $r['status'] === 200, $r['raw']);

$r = $admin->call('home');
check('home vazio sem conteudos', $r['status'] === 200 && isset($r['json']['data']['rows']), $r['raw']);

// ---------- Importa catalogo de teste direto pelo motor ----------
$m3u = "#EXTM3U\n"
    . "#EXTINF:-1 tvg-id=\"t.movie1\" tvg-logo=\"https://img.example.com/m1.jpg\" group-title=\"FILMES | AÇÃO\",Filme Teste Um (2020)\nhttp://stream.example.com/m1.mp4\n"
    . "#EXTINF:-1 tvg-logo=\"https://img.example.com/m2.jpg\" group-title=\"FILMES | COMÉDIA\",Filme Teste Dois (2019)\nhttp://stream.example.com/m2.mp4\n"
    . "#EXTINF:-1 tvg-logo=\"https://img.example.com/s1.jpg\" group-title=\"SÉRIES | DRAMA\",Serie Teste S01E01\nhttp://stream.example.com/s1e1.mp4\n"
    . "#EXTINF:-1 tvg-logo=\"https://img.example.com/s1.jpg\" group-title=\"SÉRIES | DRAMA\",Serie Teste S01E02\nhttp://stream.example.com/s1e2.mp4\n"
    . "#EXTINF:-1 tvg-logo=\"https://img.example.com/ch1.png\" group-title=\"CANAIS | ESPORTES\",Canal Teste Esporte\nhttp://stream.example.com/live1.m3u8\n";
$listId = Db::insert('m3u_lists', ['name' => '__httptest__', 'url' => 'http://example.com/test.m3u', 'enabled' => 0, 'interval_hours' => 0]);
Importer::run($listId, 'manual', $m3u);
$movie = Db::one("SELECT * FROM contents WHERE type='movie' AND name='Filme Teste Um (2020)'");
$movie2 = Db::one("SELECT * FROM contents WHERE type='movie' AND name='Filme Teste Dois (2019)'");
$series = Db::one("SELECT * FROM contents WHERE type='series'");
$episode = Db::one('SELECT * FROM episodes WHERE series_id = ? ORDER BY episode LIMIT 1', [$series['id']]);
$live = Db::one("SELECT * FROM contents WHERE type='live'");
check('catalogo de teste importado', $movie && $movie2 && $series && $episode && $live);

$r = $admin->call('home');
$rows = $r['json']['data']['rows'] ?? [];
check('home retorna linhas com conteudo', count($rows) >= 3, count($rows));
check('home tem destaque', count($r['json']['data']['hero'] ?? []) > 0);

$r = $admin->call('movies');
check('lista de filmes pagina', $r['status'] === 200 && count($r['json']['data']['items']) === 2, $r['raw']);
check('filtro de categorias presente', count($r['json']['data']['categories']) >= 1);

$r = $admin->call('series');
check('lista de series', $r['status'] === 200 && count($r['json']['data']['items']) === 1, $r['raw']);

$r = $admin->call('live');
check('lista de canais', $r['status'] === 200 && count($r['json']['data']['items']) === 1, $r['raw']);

$r = $admin->call('search', 'GET', null, ['q' => 'teste']);
check('busca global encontra itens', $r['status'] === 200 && $r['json']['data']['total'] === 4, $r['json']['data']['total'] ?? null);

$r = $admin->call('item', 'GET', null, ['id' => $series['id']]);
$data = $r['json']['data'] ?? [];
check('detalhe de serie com temporadas', $r['status'] === 200 && count($data['seasons'] ?? []) === 1 && count($data['seasons'][0]['episodes']) === 2, $r['raw']);

$r = $admin->call('play', 'GET', null, ['content_id' => $movie['id']]);
check('play retorna URL do filme', $r['status'] === 200 && $r['json']['data']['url'] === 'http://stream.example.com/m1.mp4', $r['raw']);

$r = $admin->call('play', 'GET', null, ['content_id' => $series['id'], 'episode_id' => $episode['id']]);
check('play de episodio retorna proximo', $r['status'] === 200 && !empty($r['json']['data']['next_episode_id']), $r['raw']);

$r = $admin->call('list/toggle', 'POST', ['content_id' => $movie['id']]);
check('favorito adicionado', $r['status'] === 200 && $r['json']['data']['in_list'] === true, $r['raw']);
$r = $admin->call('list');
check('minha lista contem o filme', count($r['json']['data'] ?? []) === 1);

$r = $admin->call('progress', 'POST', ['content_id' => $movie['id'], 'position' => 120, 'duration' => 600]);
check('progresso salvo', $r['status'] === 200, $r['raw']);
$r = $admin->call('history');
check('historico contem o filme', count($r['json']['data']['items'] ?? []) === 1);
$r = $admin->call('home');
$continue = array_values(array_filter($r['json']['data']['rows'], fn ($x) => $x['id'] === 'continue'));
check('continue assistindo aparece', count($continue) === 1 && count($continue[0]['items']) === 1);

// ---------- Perfil infantil ----------
Db::update('contents', ['age_rating' => '18'], 'id = ?', [$movie['id']]);
$r = $admin->call('profiles/create', 'POST', ['name' => 'Kids Teste', 'avatar' => 'blue', 'is_kids' => true, 'max_age' => '10']);
$kidsId = $r['json']['data']['id'] ?? 0;
check('perfil infantil criado', $kidsId > 0, $r['raw']);
$admin->call('profiles/select', 'POST', ['id' => $kidsId]);
$r = $admin->call('movies');
$ids = array_column($r['json']['data']['items'] ?? [], 'id');
check('perfil infantil esconde conteudo 18 anos', !in_array((int) $movie['id'], array_map('intval', $ids), true), $ids);
$r = $admin->call('home');
$heroIds = array_column($r['json']['data']['hero'] ?? [], 'id');
check('destaque infantil sem conteudo 18 anos', !in_array((int) $movie['id'], array_map('intval', $heroIds), true), $heroIds);
$admin->call('profiles/select', 'POST', ['id' => $profileId]);

// ---------- Admin ----------
$r = $admin->call('admin/dashboard');
check('dashboard responde', $r['status'] === 200 && ($r['json']['data']['counts']['movies'] ?? 0) === 2, $r['raw']);

$r = $admin->call('admin/lists/list');
check('listas carregam', $r['status'] === 200 && is_array($r['json']['data']), $r['raw']);

$r = $admin->call('admin/lists/save', 'POST', ['name' => 'Lista invalida', 'url' => 'http://127.0.0.1/lista.m3u']);
check('SSRF bloqueado na criacao de lista', $r['status'] === 422 && str_contains($r['json']['error']['message'] ?? '', 'internos'), $r['raw']);

$r = $admin->call('admin/contents', 'GET', null, ['type' => 'movie']);
check('admin lista filmes', $r['status'] === 200 && $r['json']['data']['pagination']['total'] === 2, $r['raw']);

$r = $admin->call('admin/content/get', 'GET', null, ['id' => $movie2['id']]);
check('admin carrega conteudo', $r['status'] === 200 && !empty($r['json']['data']['sources']), $r['raw']);

$r = $admin->call('admin/content/save', 'POST', [
    'id' => $movie2['id'], 'name' => 'Filme Editado', 'year' => 2018, 'genre' => 'Ação',
    'age_rating' => '12', 'description' => 'Editado pelo painel', 'status' => 'active', 'featured' => true,
]);
check('edicao manual salva', $r['status'] === 200, $r['raw']);
Importer::run($listId, 'manual', $m3u);
check('sincronizacao preserva nome editado', Db::val('SELECT name FROM contents WHERE id = ?', [$movie2['id']]) === 'Filme Editado');

$r = $admin->call('admin/content/toggle', 'POST', ['id' => $movie2['id']]);
check('ocultar conteudo', $r['status'] === 200 && $r['json']['data']['status'] === 'hidden', $r['raw']);
$admin->call('admin/content/toggle', 'POST', ['id' => $movie2['id']]);

$r = $admin->call('admin/episodes', 'GET', null, ['series_id' => $series['id']]);
check('admin lista episodios', $r['status'] === 200 && count($r['json']['data']['episodes']) === 2, $r['raw']);

$r = $admin->call('admin/categories/list', 'GET', null, ['type' => 'movie']);
check('admin lista categorias', $r['status'] === 200 && count($r['json']['data']) >= 1, $r['raw']);

$r = $admin->call('admin/runs');
check('historico de sincronizacoes', $r['status'] === 200 && count($r['json']['data']['items']) >= 1, $r['raw']);

$r = $admin->call('admin/duplicates');
check('duplicidades carregam', $r['status'] === 200, $r['raw']);

$r = $admin->call('admin/errors');
check('logs de erro carregam', $r['status'] === 200, $r['raw']);

$r = $admin->call('admin/settings');
check('configuracoes carregam', $r['status'] === 200 && isset($r['json']['data']['settings']), $r['raw']);

$r = $admin->call('admin/users/list');
check('admin lista usuarios', $r['status'] === 200 && count($r['json']['data']) >= 1, $r['raw']);

// ---------- Cadastro e permissao ----------
$user = new Client();
$user->syncCsrf();
$email = 'teste' . bin2hex(random_bytes(3)) . '@recflix.local';
$r = $user->call('auth/register', 'POST', ['name' => 'Usuario Teste', 'email' => $email, 'password' => 'SenhaForte@123', 'privacy_accepted' => true, 'privacy_version' => '1.0']);
check('cadastro publico funciona', $r['status'] === 200, $r['raw']);
$r = $user->call('auth/status');
check('cadastro faz login automatico', !empty($r['json']['data']['authenticated']), $r['raw']);
$user->csrf = $r['json']['data']['csrf'] ?? '';
$userId = (int) ($r['json']['data']['user']['id'] ?? 0);
$r = $user->call('admin/dashboard');
check('usuario comum nao acessa admin (403)', $r['status'] === 403, $r['status']);
$r = $user->call('auth/forgot', 'POST', ['email' => $email]);
check('recuperacao de senha responde', $r['status'] === 200 && !empty($r['json']['data']['reset_link']), $r['raw']);
$token = '';
if (!empty($r['json']['data']['reset_link'])) {
    parse_str(parse_url($r['json']['data']['reset_link'], PHP_URL_QUERY) ?: '', $q);
    $token = $q['reset'] ?? '';
}
check('token de redefinicao gerado', strlen($token) === 64);
$r = $user->call('auth/reset', 'POST', ['token' => $token, 'password' => 'NovaSenha@456']);
check('redefinicao de senha funciona', $r['status'] === 200, $r['raw']);
$r = $user->call('auth/login', 'POST', ['email' => $email, 'password' => 'NovaSenha@456']);
check('login com nova senha', $r['status'] === 200, $r['raw']);
$user->csrf = $r['json']['data']['csrf'] ?? $user->csrf;

// ---------- Relatos de erro ----------
$r = $user->call('reports/create', 'POST', ['title' => '', 'description' => '']);
check('relato de erro vazio rejeitado', $r['status'] === 422, $r['raw']);
$r = $user->call('reports/create', 'POST', ['title' => 'Teste E2E relato', 'description' => 'Descricao do relato de teste E2E.']);
check('usuario autenticado cria relato', $r['status'] === 200, $r['raw']);
$reportId = (int) Db::val('SELECT id FROM error_reports WHERE title = ? ORDER BY id DESC LIMIT 1', ['Teste E2E relato']);
check('relato gravado no banco', $reportId > 0);
$r = $admin->call('admin/reports/list');
$reportTitles = array_column($r['json']['data'] ?? [], 'title');
check('admin lista erros reportados', $r['status'] === 200 && in_array('Teste E2E relato', $reportTitles, true), $reportTitles);
$r = $admin->call('admin/reports/delete', 'POST', ['id' => $reportId]);
check('admin exclui relato reportado', $r['status'] === 200, $r['raw']);
check('relato removido do banco', !Db::val('SELECT id FROM error_reports WHERE id = ?', [$reportId]));

$anon = new Client();
$anon->syncCsrf();
$r = $anon->call('reports/create', 'POST', ['title' => 'Anonimo', 'description' => 'Nao deve ser aceito.']);
check('visitante nao pode reportar (401)', $r['status'] === 401, $r['status']);

// ---------- Cleanup ----------
Db::q("DELETE FROM error_reports WHERE title LIKE 'Teste E2E%'");
Db::q('DELETE FROM contents WHERE source_list_id = ?', [$listId]);
Db::q('DELETE FROM m3u_lists WHERE id = ?', [$listId]);
Db::q('DELETE FROM categories WHERE id NOT IN (SELECT DISTINCT category_id FROM contents WHERE category_id IS NOT NULL)');
if ($userId) {
    Db::q('DELETE FROM users WHERE id = ?', [$userId]);
}
Db::q('DELETE FROM profiles WHERE name = ?', ['Kids Teste']);
Db::q('DELETE FROM login_attempts');
Db::q('DELETE FROM sync_runs');
Db::q('DELETE FROM error_log');
echo "\n$pass testes OK, $fails falha(s)\n";
exit($fails === 0 ? 0 : 1);
