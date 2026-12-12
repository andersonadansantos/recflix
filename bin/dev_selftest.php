<?php
/**
 * Teste automatizado do motor M3U (nao cria dados permanentes).
 * Uso: php bin/dev_selftest.php
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

$fails = 0;
function check(string $label, bool $cond, $detail = null): void
{
    global $fails;
    echo ($cond ? 'OK   ' : 'FALHA') . ' - ' . $label . ($detail !== null ? ' [' . (is_scalar($detail) ? $detail : json_encode($detail)) . ']' : '') . "\n";
    if (!$cond) {
        $fails++;
    }
}

$m3u = <<<M3U
#EXTM3U
#EXTINF:-1 tvg-id="canal.espn" tvg-name="ESPN" tvg-logo="https://img.example.com/espn.png" group-title="CANAIS | ESPORTES",ESPN HD
http://stream.example.com/live/espn/index.m3u8
#EXTINF:-1 tvg-id="canal.cnn" tvg-logo="https://img.example.com/cnn.png" group-title="CANAIS | NOTÍCIAS",CNN Brasil
http://stream.example.com/live/cnn/index.m3u8
#EXTINF:-1 tvg-id="filme.1" tvg-name="O Filme de Teste" tvg-logo="https://img.example.com/movie1.jpg" group-title="FILMES | AÇÃO",O Filme de Teste (2021)
http://stream.example.com/movie/1.mp4
#EXTINF:-1 group-title="FILMES | COMÉDIA",Rindo Alto (2019)
http://stream.example.com/movie/2.mkv
#EXTINF:-1 tvg-id="serie.1" tvg-logo="https://img.example.com/serie1.jpg" group-title="SÉRIES | DRAMA",Serie Exemplo S01E01
http://stream.example.com/series/e1.mp4
#EXTINF:-1 tvg-id="serie.1" tvg-logo="https://img.example.com/serie1.jpg" group-title="SÉRIES | DRAMA",Serie Exemplo S01E02
http://stream.example.com/series/e2.mp4
#EXTINF:-1 group-title="SÉRIES | DRAMA",Serie Exemplo 2x01
http://stream.example.com/series2/e1.mp4
#EXTINF:-1 group-title="INFANTIL",Desenho Legal
http://stream.example.com/live/kids/index.m3u8
#EXTINF:-1,Programa Ao Vivo
#EXTGRP:VARIEDADES
http://stream.example.com/live/variedades/index.m3u8
M3U;

// 1. Parser
$entries = M3U::parse($m3u);
check('parser encontra 9 entradas', count($entries) === 9, count($entries));
check('tvg-id lido', $entries[0]['tvg_id'] === 'canal.espn');
check('logo lido', $entries[0]['logo'] === 'https://img.example.com/espn.png');
check('group-title lido', $entries[0]['group'] === 'CANAIS | ESPORTES');
check('nome lido', $entries[0]['name'] === 'ESPN HD', $entries[0]['name']);
check('EXTGRP aplicado', $entries[8]['group'] === 'VARIEDADES', $entries[8]['group']);

// 2. Classificacao
$cls = array_map('M3U::classify', $entries);
check('canal esportes = live', $cls[0]['type'] === 'live', $cls[0]['type']);
check('canal noticias = live', $cls[1]['type'] === 'live');
check('filme de acao = movie', $cls[2]['type'] === 'movie', $cls[2]['type']);
check('filme comedia = movie', $cls[3]['type'] === 'movie');
check('serie S01E01 = series', $cls[4]['type'] === 'series', $cls[4]['type']);
check('temporada detectada', $cls[4]['season'] === 1 && $cls[4]['episode'] === 1);
check('titulo da serie limpo', $cls[4]['series_title'] === 'Serie Exemplo', $cls[4]['series_title']);
check('serie 2x01 detectada', $cls[6]['season'] === 2 && $cls[6]['episode'] === 1, $cls[6]);
check('genero acao', $cls[2]['genre'] === 'Ação', $cls[2]['genre']);
check('ano detectado', $cls[2]['year'] === 2021, $cls[2]['year']);
check('categoria de canal', M3U::liveCategory('CANAIS | ESPORTES') === 'Esportes');
check('canal infantil', $cls[7]['type'] === 'live', $cls[7]['type']);

// 3. Normalizacao e dedupe
check('normalizacao de acentos', M3U::normalize('Ação Épica') === 'acao epica', M3U::normalize('Ação Épica'));
check('chave de dedupe estavel', M3U::dedupeKey('movie', 'O Filme de Teste') === M3U::dedupeKey('movie', 'O FILME DE TESTE'));

// 4. SSRF
$blocked = 0;
foreach (['http://127.0.0.1/x.m3u', 'http://localhost/x.m3u', 'http://192.168.0.1/x.m3u', 'ftp://example.com/x', 'http://10.0.0.5/a'] as $bad) {
    try {
        Http::safeUrl($bad);
    } catch (Throwable $e) {
        $blocked++;
    }
}
check('SSRF bloqueia 5 URLs internas', $blocked === 5, $blocked);

// 5. Importacao completa em lista temporaria
$listId = Db::insert('m3u_lists', [
    'name' => '__selftest__',
    'url' => 'http://example.com/selftest.m3u',
    'enabled' => 0,
    'interval_hours' => 0,
]);
try {
    $r = Importer::run($listId, 'manual', $m3u);
    check('importacao sem erro', $r['stats']['errors'] === 0, $r['stats']);
    $movies = (int) Db::val("SELECT COUNT(*) FROM contents WHERE type='movie' AND source_list_id = ?", [$listId]);
    $series = (int) Db::val("SELECT COUNT(*) FROM contents WHERE type='series' AND source_list_id = ?", [$listId]);
    $live = (int) Db::val("SELECT COUNT(*) FROM contents WHERE type='live' AND source_list_id = ?", [$listId]);
    check('2 filmes importados', $movies === 2, $movies);
    check('1 serie importada (temporadas agrupadas)', $series === 1, $series);
    check('4 canais importados', $live === 4, $live);
    $seriesRow = Db::one("SELECT * FROM contents WHERE type='series' AND name = 'Serie Exemplo'");
    check('serie com 3 episodios e 2 temporadas', $seriesRow && (int) $seriesRow['episode_count'] === 3 && (int) $seriesRow['season_count'] === 2, [$seriesRow['episode_count'] ?? null, $seriesRow['season_count'] ?? null]);
    // Reimportacao: nao deve duplicar
    $before = (int) Db::val('SELECT COUNT(*) FROM contents');
    Importer::run($listId, 'manual', $m3u);
    $after = (int) Db::val('SELECT COUNT(*) FROM contents');
    check('reimportacao nao duplica conteudos', $before === $after, "$before -> $after");
    // Edicao manual preservada
    Db::update('contents', ['name' => 'Nome Editado', 'manual_locked' => 1], 'id = ?', [$seriesRow['id']]);
    Db::update('contents', ['poster' => null], 'id = ?', [$seriesRow['id']]);
    Importer::run($listId, 'manual', $m3u);
    $renamed = Db::val('SELECT name FROM contents WHERE id = ?', [$seriesRow['id']]);
    check('nome editado preservado na sincronizacao', $renamed === 'Nome Editado', $renamed);
    $last = Db::one('SELECT * FROM m3u_lists WHERE id = ?', [$listId]);
    check('lista registra ultima sincronizacao', !empty($last['last_sync_at']));
    check('lista registra status success', $last['last_status'] === 'success', $last['last_status']);
    // Fontes por lista
    $src = (int) Db::val('SELECT COUNT(*) FROM content_sources WHERE list_id = ?', [$listId]);
    check('fontes registradas', $src >= 9, $src);
} finally {
    Db::q('DELETE FROM contents WHERE source_list_id = ?', [$listId]);
    Db::q('DELETE FROM m3u_lists WHERE id = ?', [$listId]);
    Db::q('DELETE FROM sync_runs WHERE list_id IS NULL');
}

echo $fails === 0 ? "\nTODOS OS TESTES PASSARAM\n" : "\n$fails TESTE(S) FALHARAM\n";
exit($fails === 0 ? 0 : 1);
