<?php
/**
 * RECFLIX - plataforma IPTV premium
 * Configuracao central. Valores podem ser sobrescritos por variaveis de ambiente.
 */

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
        'dev' => $env('RECFLIX_DEV', '1') === '1',
        'max_profiles' => 5,
    ],
    'security' => [
        'session_name' => 'RECFLIXSESS',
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
    ],
    // Intervalos permitidos de atualizacao automatica (horas). 0 = manual.
    'intervals' => [0, 1, 6, 12, 24],
];
