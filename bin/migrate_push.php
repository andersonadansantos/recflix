<?php
/**
 * Migracao push - tabela de tokens FCM e configuracoes.
 * Segura para executar mais de uma vez.
 * Uso: php bin/migrate_push.php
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

$pdo->exec("CREATE TABLE IF NOT EXISTS push_tokens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    profile_id INT UNSIGNED NULL,
    token VARCHAR(512) NOT NULL,
    platform VARCHAR(20) NOT NULL DEFAULT 'android',
    app_version VARCHAR(40) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    last_seen_at DATETIME NULL,
    UNIQUE KEY uq_token (token(191)),
    KEY idx_user (user_id),
    KEY idx_profile (profile_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

echo "Tabela push_tokens OK.\n";

$defaults = [
    'fcm_project_id' => 'recflix-52265',
    'fcm_service_account_json' => '',
    'fcm_enabled' => '0',
];
$ins = $pdo->prepare('INSERT IGNORE INTO settings (k, v) VALUES (?,?)');
foreach ($defaults as $k => $v) {
    $ins->execute([$k, $v]);
}
// Preenche apenas quando ainda nao foi configurado pelo admin.
$up = $pdo->prepare("UPDATE settings SET v = ? WHERE k = 'fcm_project_id' AND (v = '' OR v IS NULL)");
$up->execute(['recflix-52265']);
echo "Configuracoes FCM OK.\n";
echo "Migracao push concluida.\n";
