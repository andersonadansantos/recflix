<?php
/**
 * Inicializacao comum para web (api) e CLI (sync/cron).
 */

define('RECFLIX_ROOT', dirname(__DIR__));
define('RECFLIX_STORAGE', RECFLIX_ROOT . '/storage');

require_once RECFLIX_ROOT . '/app/Config.php';
require_once RECFLIX_ROOT . '/app/Db.php';
require_once RECFLIX_ROOT . '/app/Http.php';
require_once RECFLIX_ROOT . '/app/Auth.php';
require_once RECFLIX_ROOT . '/app/Cache.php';
require_once RECFLIX_ROOT . '/app/Avatars.php';
require_once RECFLIX_ROOT . '/app/Plans.php';
require_once RECFLIX_ROOT . '/app/M3U.php';
require_once RECFLIX_ROOT . '/app/Importer.php';
require_once RECFLIX_ROOT . '/app/SyncService.php';
require_once RECFLIX_ROOT . '/app/Tmdb.php';
require_once RECFLIX_ROOT . '/app/Tvmaze.php';
require_once RECFLIX_ROOT . '/app/Trakt.php';
require_once RECFLIX_ROOT . '/app/MercadoPago.php';
require_once RECFLIX_ROOT . '/app/GooglePlay.php';
require_once RECFLIX_ROOT . '/app/Turnstile.php';
require_once RECFLIX_ROOT . '/app/GoogleAuth.php';
require_once RECFLIX_ROOT . '/app/FacebookAuth.php';
require_once RECFLIX_ROOT . '/app/Mailer.php';
require_once RECFLIX_ROOT . '/app/FcmPush.php';

Config::load();
date_default_timezone_set(Config::get('app.timezone', 'America/Sao_Paulo'));

foreach ([RECFLIX_STORAGE, RECFLIX_STORAGE . '/logs', RECFLIX_STORAGE . '/locks'] as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
}

// Diretorio de locks gravavel pelo processo web. Em producao (deploy via docker cp)
// a pasta storage/locks pode ficar com dono diferente do Apache e bloquear o
// agendador; nesse caso usa-se o diretorio temporario do sistema.
$lockDir = RECFLIX_STORAGE . '/locks';
if (!is_dir($lockDir) || !is_writable($lockDir)) {
    $lockDir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . '/recflix-locks';
    if (!is_dir($lockDir)) {
        @mkdir($lockDir, 0777, true);
    }
}
if (!defined('RECFLIX_LOCKS')) {
    define('RECFLIX_LOCKS', $lockDir);
}

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', RECFLIX_STORAGE . '/logs/php.log');
ini_set('memory_limit', '512M');

if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
    // O login fica salvo no navegador mesmo depois de fechar a aba ou o aplicativo.
    // O cookie e a sessao no servidor duram 30 dias e sao renovados a cada acesso.
    $sessionLifetime = max(86400, (int) Config::get('security.session_lifetime', 2592000));
    $sessionDir = RECFLIX_STORAGE . '/sessions';
    if (!is_dir($sessionDir)) {
        @mkdir($sessionDir, 0775, true);
    }
    if (is_dir($sessionDir) && is_writable($sessionDir)) {
        session_save_path($sessionDir);
    }
    ini_set('session.gc_maxlifetime', (string) $sessionLifetime);
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');
    session_name(Config::get('security.session_name', 'RECFLIXSESS'));
    session_set_cookie_params([
        'lifetime' => $sessionLifetime,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_start();
    // Renova a validade do cookie a cada acesso (expira so depois de 30 dias sem usar).
    if (!empty($_SESSION['uid']) && !headers_sent()) {
        setcookie(session_name(), session_id(), [
            'expires' => time() + $sessionLifetime,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        ]);
    }
}
