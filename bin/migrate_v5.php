<?php
/**
 * Migracao v5 - coluna is_server nas listas M3U.
 * Segura para executar mais de uma vez.
 * Uso: php bin/migrate_v5.php
 */

if (PHP_SAPI !== 'cli') {
    exit("Execute pela linha de comando.\n");
}

define('RECFLIX_ROOT', dirname(__DIR__));
$cfg = require RECFLIX_ROOT . '/config/config.php';
$db = $cfg['db'];

try {
    $pdo = new PDO(
        "mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4",
        $db['user'],
        $db['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (Throwable $e) {
    fwrite(STDERR, "Erro de conexao: " . $e->getMessage() . "\n");
    exit(1);
}

$st = $pdo->prepare("SHOW COLUMNS FROM m3u_lists LIKE 'is_server'");
$st->execute();

if ($st->fetch()) {
    echo "Coluna m3u_lists.is_server ja existe.\n";
} else {
    $pdo->exec("ALTER TABLE m3u_lists ADD COLUMN is_server TINYINT(1) NOT NULL DEFAULT 0");
    echo "Coluna m3u_lists.is_server criada.\n";
}

echo "Migracao v5 concluida.\n";
