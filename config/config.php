<?php
/**
 * RECFLIX - plataforma IPTV premium
 * Configuracao central. Valores podem ser sobrescritos por variaveis de ambiente
 * ou por um arquivo .env na raiz do projeto (nao versionado).
 */

// Carrega .env (formato KEY=VALUE) sem sobrescrever variaveis ja definidas no ambiente.
$envFile = (defined('RECFLIX_ROOT') ? RECFLIX_ROOT : dirname(__DIR__)) . '/.env';
if (is_file($envFile) && is_readable($envFile)) {
    foreach ((array) file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if ($key === '') {
            continue;
        }
        if (preg_match('/^"(.*)"$/', $value, $m) || preg_match("/^'(.*)'$/", $value, $m)) {
            $value = $m[1];
        }
        if (getenv($key) === false) {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
        }
    }
}

$env = static function (string $key, $default) {
    $v = getenv($key);
    return ($v === false || $v === '') ? $default : $v;
};

return [
    'db' => [
        'host' => $env('RECFLIX_DB_HOST', '127.0.0.1'),
        'port' => $env('RECFLIX_DB_PORT', '3306'),
        'name' => $env('RECFLIX_DB_NAME', 'recflix'),
        'user' => $env('RECFLIX_DB_USER', 'root'),
        'pass' => $env('RECFLIX_DB_PASS', ''),
    ],
    'app' => [
        'name' => 'RECFLIX',
        'timezone' => 'America/Sao_Paulo',
        // Quando true, o link de redefinicao de senha aparece na tela (sem servidor de e-mail).
        // Padrao seguro: desligado. Habilite no .env local com RECFLIX_DEV=1.
        'dev' => $env('RECFLIX_DEV', '0') === '1',
        'max_profiles' => 5,
    ],
    'security' => [
        'session_name' => 'RECFLIXSESS',
        // Duracao do login salvo no navegador (em segundos). Padrao: 30 dias.
        'session_lifetime' => (int) $env('RECFLIX_SESSION_LIFETIME', '2592000'),
        'max_login_attempts' => 8,
        'lockout_minutes' => 15,
    ],
    'sync' => [
        // Caminho do executavel PHP usado pelo worker em segundo plano.
        // Deixe vazio para deteccao automatica (PHP_BINDIR/php.exe).
        'php_binary' => $env('RECFLIX_PHP_BINARY', ''),
        'timeout' => 300,
        'connect_timeout' => 30,
        'max_bytes' => 256 * 1024 * 1024, // 256 MB por lista
        'user_agent' => 'RECFLIX/1.0 (+IPTV manager)',
        'max_redirects' => 3,
        // Execucoes sem heartbeat por mais de X minutos sao consideradas mortas.
        'stale_minutes' => 60,
        'stale_queued_minutes' => 120,
    ],
    // Intervalos permitidos de atualizacao automatica (horas). 0 = manual.
    'intervals' => [0, 1, 6, 12, 24],
    'avatar' => [
        // API DiceBear self-hosted (avatares CC0). Lista separada por virgula.
        // Vazio usa os enderecos padrao: local (127.0.0.1:3100) e VPS (container recflix-dicebear).
        'api_urls' => array_values(array_filter(array_map('trim', explode(',', (string) $env('RECFLIX_DICEBEAR_URL', ''))))),
    ],
];
