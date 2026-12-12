<?php
define('RECFLIX_ROOT', dirname(__DIR__));
$cfg = require RECFLIX_ROOT . '/config/config.php';
$db = $cfg['db'];
$pdo = new PDO(
    "mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4",
    $db['user'],
    $db['pass'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

function hasColumn(PDO $pdo, string $table, string $column): bool {
    $st = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
    $st->execute([$column]);
    return (bool) $st->fetch();
}

if (!hasColumn($pdo, 'contents', 'is_adult')) {
    $pdo->exec("ALTER TABLE contents ADD COLUMN is_adult TINYINT(1) NOT NULL DEFAULT 0");
    echo "Coluna contents.is_adult criada.\n";
} else {
    echo "Coluna contents.is_adult ja existe.\n";
}

// Marca conteudos existentes com termos adultos e oculta-os.
$terms = ['porn','porno','pornograf','xxx','adult','sexo','erot','nude','nsfw','xvideos','pornhub','xhamster','redtube','onlyfans'];
$all = $pdo->query("SELECT id, name, group_title FROM contents")->fetchAll(PDO::FETCH_ASSOC);
$upd = $pdo->prepare("UPDATE contents SET is_adult = 1, status = 'hidden' WHERE id = ?");
$marked = 0;
foreach ($all as $row) {
    $hay = mb_strtolower($row['name'] . ' ' . ($row['group_title'] ?? ''), 'UTF-8');
    foreach (['á','à','â','ã','ä','å','é','è','ê','ë','í','ì','î','ï','ó','ò','ô','õ','ö','ú','ù','û','ü','ç','ñ'] as $i => $a) {
        $hay = str_replace($a, ['a','a','a','a','a','a','e','e','e','e','i','i','i','i','o','o','o','o','o','u','u','u','u','c','n'][$i], $hay);
    }
    $hay = preg_replace('/[^a-z0-9]+/', ' ', $hay);
    foreach ($terms as $t) {
        if (str_contains($hay, $t)) {
            $upd->execute([$row['id']]);
            $marked++;
            break;
        }
    }
}
echo "Conteudos adultos marcados/ocultados: {$marked}\n";
echo "Migracao v6 concluida.\n";
