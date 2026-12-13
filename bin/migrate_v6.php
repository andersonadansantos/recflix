<?php
/**
 * Migracao v6 - marca conteudos adultos por termos no nome/grupo.
 * Segura para executar mais de uma vez.
 * Uso: php bin/migrate_v6.php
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

function v6_hasColumn(PDO $pdo, string $table, string $column): bool
{
    $st = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
    $st->execute([$column]);
    return (bool) $st->fetch();
}

/** Converte texto UTF-8 para ASCII minusculo, sem depender de mbstring. */
function v6_ascii(string $text): string
{
    $text = mb_strtolower($text, 'UTF-8');
    if (function_exists('transliterator_transliterate')) {
        $converted = transliterator_transliterate('Any-Latin; Latin-ASCII;', $text);
        if (is_string($converted) && $converted !== '') {
            $text = $converted;
        }
    } else {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        if (is_string($converted) && $converted !== '') {
            $text = $converted;
        }
    }
    $text = strtolower($text);
    return (string) preg_replace('/[^a-z0-9]+/', ' ', $text);
}

if (!v6_hasColumn($pdo, 'contents', 'is_adult')) {
    $pdo->exec("ALTER TABLE contents ADD COLUMN is_adult TINYINT(1) NOT NULL DEFAULT 0");
    echo "Coluna contents.is_adult criada.\n";
} else {
    echo "Coluna contents.is_adult ja existe.\n";
}

// Marca conteudos existentes com termos adultos e oculta-os.
$terms = ['porn', 'porno', 'pornograf', 'xxx', 'adult', 'sexo', 'erot', 'nude', 'nsfw', 'xvideos', 'pornhub', 'xhamster', 'redtube', 'onlyfans'];
$all = $pdo->query("SELECT id, name, group_title FROM contents WHERE is_adult = 0")->fetchAll(PDO::FETCH_ASSOC);
$upd = $pdo->prepare("UPDATE contents SET is_adult = 1, status = 'hidden' WHERE id = ?");
$marked = 0;
foreach ($all as $row) {
    $hay = v6_ascii($row['name'] . ' ' . ($row['group_title'] ?? ''));
    foreach ($terms as $t) {
        if (str_contains($hay, v6_ascii($t))) {
            $upd->execute([$row['id']]);
            $marked++;
            break;
        }
    }
}
echo "Conteudos adultos marcados/ocultados: {$marked}\n";
echo "Migracao v6 concluida.\n";
