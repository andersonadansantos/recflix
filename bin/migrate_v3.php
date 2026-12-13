<?php
/**
 * Migracao: indice para contagem rapida de fontes por lista no painel.
 * Seguro para executar mais de uma vez.
 * Uso: php bin/migrate_v3.php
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

$exists = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'content_sources' AND index_name = 'idx_list_active'")->fetchColumn();

if ($exists) {
    echo "Indice idx_list_active ja existe.\n";
} else {
    $pdo->exec('ALTER TABLE content_sources ADD KEY idx_list_active (list_id, is_active)');
    echo "Indice idx_list_active criado.\n";
}

try {
    $pdo->exec('ANALYZE TABLE content_sources');
    echo "Estatisticas atualizadas.\n";
} catch (Throwable $e) {
    // ANALYZE e opcional; em tabelas grandes pode estourar o tempo do servidor.
    echo "Aviso: ANALYZE TABLE content_sources nao concluiu (" . $e->getMessage() . ").\n";
}
