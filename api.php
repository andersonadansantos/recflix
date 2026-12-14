<?php
/**
 * API JSON unica da plataforma. Autenticacao por sessao + token CSRF.
 */

require_once __DIR__ . '/app/bootstrap.php';

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/app/handlers/auth.php';
require_once __DIR__ . '/app/handlers/catalog.php';
require_once __DIR__ . '/app/handlers/admin.php';
require_once __DIR__ . '/app/handlers/cast.php';

$action = isset($_GET['action']) ? (string) $_GET['action'] : '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($action === '' || !preg_match('#^[a-z0-9_/:-]+$#', $action)) {
    Http::fail('Acao invalida.', 404, 'not_found');
}

// CSRF obrigatorio para POST, exceto rotas publicas de autenticacao.
$csrfExempt = ['auth/login', 'auth/register', 'auth/forgot', 'auth/reset', 'auth/facebook/token', 'auth/request-deletion', 'auth/confirm-deletion', 'webhook/mercadopago', 'webhook/googleplay'];
if ($method === 'POST' && !in_array($action, $csrfExempt, true)) {
    Http::checkCsrf();
}

// Toda escrita invalida o cache de leitura. Escritas leves (progresso) usam
// invalidacao seletiva para nao derrubar o catalogo inteiro a cada segundo.
if ($method === 'POST') {
    $partialFlush = ['progress' => ['home', 'item']];
    register_shutdown_function(static function () use ($action, $partialFlush) {
        if (isset($partialFlush[$action])) {
            Cache::flushFor($partialFlush[$action]);
        } else {
            Cache::flush();
        }
    });
}

// Agendador de sincronizacoes (antes do cache, para nao ser ignorado em HIT).
if ($method === 'GET' && in_array($action, ['home', 'movies', 'series', 'live', 'search'], true)) {
    SyncService::tick();
}

// Cache de leitura do catalogo (por perfil). Escritas invalidam o cache.
$cacheable = ['home', 'movies', 'series', 'live', 'categories', 'search', 'item'];
if ($method === 'GET' && in_array($action, $cacheable, true)) {
    $params = $_GET;
    unset($params['action']);
    $profile = Auth::profile();
    $cacheKey = Cache::key($action, $params, $profile ? (int) $profile['id'] : 0);
    $cached = Cache::get($cacheKey);
    if ($cached !== null) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Cache: HIT');
        echo $cached;
        exit;
    }
    ob_start();
    register_shutdown_function(static function () use ($cacheKey) {
        $out = ob_get_clean();
        if (is_string($out) && $out !== '' && http_response_code() === 200) {
            // A home e a resposta mais pedida e a mais cara: fica por 5 minutos.
            // Importacoes e escritas invalidam o cache na hora.
            Cache::set($cacheKey, $out, $action === 'home' ? 300 : 90);
            header('X-Cache: MISS');
        }
        echo $out;
    });
}

try {
    if (str_starts_with($action, 'admin/')) {
        handle_admin($action, $method);
    } elseif (str_starts_with($action, 'tv/')) {
        handle_cast($action, $method);
    } elseif (str_starts_with($action, 'auth/') || str_starts_with($action, 'profiles/')) {
        handle_auth($action, $method);
    } else {
        handle_catalog($action, $method);
    }
} catch (InvalidArgumentException $e) {
    Http::fail($e->getMessage(), 422, 'validation');
} catch (RuntimeException $e) {
    Http::fail($e->getMessage(), 400, 'runtime');
} catch (PDOException $e) {
    Auth::log(null, 'error', 'Erro de banco: ' . $e->getMessage(), $e->getTraceAsString());
    Http::fail('Erro interno de banco de dados. Tente novamente.', 500, 'db');
} catch (Throwable $e) {
    Auth::log(null, 'error', 'Erro na API: ' . $e->getMessage(), $e->getTraceAsString());
    Http::fail('Erro interno. Tente novamente.', 500, 'internal');
}
