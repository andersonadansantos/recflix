<?php
/**
 * Migracao do limite diario de pushes automaticos por usuario.
 * Segura para executar mais de uma vez.
 * Uso: php bin/migrate_push_daily.php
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
        $db['user'], $db['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (Throwable $e) {
    fwrite(STDERR, "Erro de conexao: " . $e->getMessage() . "\n");
    exit(1);
}

$pdo->exec("CREATE TABLE IF NOT EXISTS push_send_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_key VARCHAR(255) NOT NULL,
    user_id INT UNSIGNED NULL,
    token VARCHAR(512) NOT NULL,
    content_id INT UNSIGNED NOT NULL,
    day DATE NOT NULL,
    sent_at DATETIME NOT NULL,
    KEY idx_day_user (day, user_key),
    KEY idx_user_day (user_key, day),
    KEY idx_token (token(191)),
    KEY idx_content (content_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

echo "Tabela push_send_log OK.\n";
echo "Migracao do limite diario de push concluida.\n";
