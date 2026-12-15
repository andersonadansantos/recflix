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
require_once RECFLIX_ROOT . '/app/TvCast.php';
require_once RECFLIX_ROOT . '/app/Mailer.php';

Config::load();
date_default_timezone_set(Config::get('app.timezone', 'America/Sao_Paulo'));

foreach ([RECFLIX_STORAGE, RECFLIX_STORAGE . '/logs', RECFLIX_STORAGE . '/locks'] as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
}

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', RECFLIX_STORAGE . '/logs/php.log');
ini_set('memory_limit', '512M');

if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
    session_name(Config::get('security.session_name', 'RECFLIXSESS'));
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_start();
}
